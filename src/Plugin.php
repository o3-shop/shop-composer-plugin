<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>.
 *
 * @copyright  Copyright (c) 2022 OXID eSales AG (https://www.oxid-esales.com)
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\ComposerPlugin;

use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\Installer\PackageEvent;
use Composer\IO\IOInterface;
use Composer\Package\AliasPackage;
use Composer\Package\Package;
use Composer\Package\PackageInterface;
use Composer\Plugin\PluginInterface;
use OxidEsales\ComposerPlugin\Installer\Package\AbstractPackageInstaller;
use OxidEsales\ComposerPlugin\Installer\Package\LegacyModuleAutoloadRewriter;
use OxidEsales\ComposerPlugin\Installer\PackageInstallerTrigger;
use OxidEsales\ComposerPlugin\Utilities\ProjectConfigurationFailure;
use OxidEsales\EshopCommunity\Internal\Container\BootstrapContainerFactory;
use OxidEsales\EshopCommunity\Internal\Framework\DIContainer\Service\ShopStateServiceInterface;
use OxidEsales\Facts\Facts;
use Symfony\Component\Process\Process;

/**
 * Class Plugin.
 */
class Plugin implements PluginInterface, EventSubscriberInterface
{
    /** @var Composer */
    private $composer;

    /** @var IOInterface */
    private $io;

    /** @var PackageInstallerTrigger */
    private $packageInstallerTrigger;

    /**
     * Register events.
     *
     * @return array
     */
    public static function getSubscribedEvents()
    {
        return [
            'post-install-cmd'      => 'installPackages',
            'post-update-cmd'       => 'updatePackages',
            'pre-package-uninstall' => 'uninstallPackage',
            'pre-autoload-dump'     => 'rewriteLegacyModuleAutoload',
        ];
    }

    /**
     * Register shop packages installer.
     *
     * @param Composer    $composer
     * @param IOInterface $io
     */
    public function activate(Composer $composer, IOInterface $io)
    {
        $packageInstallerTrigger = new PackageInstallerTrigger($io, $composer);
        $composer->getInstallationManager()->addInstaller($packageInstallerTrigger);

        $this->composer = $composer;
        $this->io = $io;
        $this->packageInstallerTrigger = $packageInstallerTrigger;

        $extraSettings = $this->composer->getPackage()->getExtra();
        if (isset($extraSettings[AbstractPackageInstaller::EXTRA_PARAMETER_KEY_ROOT])) {
            $this->packageInstallerTrigger->setSettings(
                $extraSettings[AbstractPackageInstaller::EXTRA_PARAMETER_KEY_ROOT]
            );
        }
    }

    public function deactivate(Composer $composer, IOInterface $io)
    {
    }

    public function uninstall(Composer $composer, IOInterface $io)
    {
    }

    /**
     * Run installation for oxid packages.
     */
    public function installPackages(): void
    {
        $this->autoloadInstalledPackages();
        // before the in-process bootstrap: the subprocess boots the shop too, so a broken project file
        // (config/bootstrap.custom.php) is reported readably instead of killing composer itself
        $this->generateDefaultProjectConfigurationIfMissing();
        $this->bootstrapOxidShopComponent();

        foreach ($this->getShopPackagesShopFirst() as $package) {
            $this->packageInstallerTrigger->installPackage($package);
        }
    }

    public function updatePackages(): void
    {
        $this->autoloadInstalledPackages();
        // before the in-process bootstrap: the subprocess boots the shop too, so a broken project file
        // (config/bootstrap.custom.php) is reported readably instead of killing composer itself
        $this->generateDefaultProjectConfigurationIfMissing();
        $this->bootstrapOxidShopComponent();

        foreach ($this->getShopPackagesShopFirst() as $package) {
            $this->packageInstallerTrigger->updatePackage($package);
        }
    }

    /**
     * @param PackageEvent $event
     */
    /**
     * Public layout: classic modules autoload from the legacy copy in source/modules, which does not exist.
     * Their autoload paths are pointed into the package before composer writes the autoloader.
     */
    public function rewriteLegacyModuleAutoload(): void
    {
        // literals, not PackageInstallerTrigger constants: while the plugin updates itself the previous
        // version's PackageInstallerTrigger class is already loaded and lacks them (beta1: "Undefined constant")
        $settings = $this->composer->getPackage()->getExtra()[AbstractPackageInstaller::EXTRA_PARAMETER_KEY_ROOT] ?? [];
        if (($settings['layout'] ?? null) !== 'public') {
            return;
        }

        foreach ($this->composer->getRepositoryManager()->getLocalRepository()->getPackages() as $package) {
            while ($package instanceof AliasPackage) {
                $package = $package->getAliasOf();
            }
            if ($package->getType() !== PackageInstallerTrigger::TYPE_MODULE || !$package instanceof Package) {
                continue;
            }
            $settings = $package->getExtra()[AbstractPackageInstaller::EXTRA_PARAMETER_KEY_ROOT] ?? [];
            $package->setAutoload(LegacyModuleAutoloadRewriter::rewrite(
                $package->getAutoload(),
                $settings[AbstractPackageInstaller::EXTRA_PARAMETER_KEY_TARGET] ?? $package->getName(),
                $settings[AbstractPackageInstaller::EXTRA_PARAMETER_KEY_SOURCE] ?? ''
            ));
        }
    }

    public function uninstallPackage(PackageEvent $event): void
    {
        $this->autoloadInstalledPackages();

        $package = $event->getOperation()->getPackage();
        if ($this->packageInstallerTrigger->supports($package->getType())) {
            $this->bootstrapOxidShopComponent();
            $this->packageInstallerTrigger->uninstallPackage($package);
        }
    }

    /**
     * Composer autoloads classes needed for its own tasks only. Classes of other packages installed need to be loaded
     * separately.
     */
    /**
     * The shop is installed first: in the public layout it creates public/index.php,
     * which tells the module installer to link modules instead of copying them.
     *
     * @return PackageInterface[]
     */
    private function getShopPackagesShopFirst(): array
    {
        $packages = array_filter(
            $this->composer->getRepositoryManager()->getLocalRepository()->getPackages(),
            fn (PackageInterface $package): bool => $this->packageInstallerTrigger->supports($package->getType())
        );
        usort(
            $packages,
            fn (PackageInterface $a, PackageInterface $b): int =>
                ($b->getType() === PackageInstallerTrigger::TYPE_ESHOP) <=> ($a->getType() === PackageInstallerTrigger::TYPE_ESHOP)
        );

        return $packages;
    }

    private function autoloadInstalledPackages(): void
    {
        $vendorDir = $this->composer->getConfig()->get('vendor-dir');
        require_once($vendorDir . '/autoload.php');
    }

    private function bootstrapOxidShopComponent(): void
    {
        if ($this->isShopLaunched()) {
            $bootstrapFilePath = (new Facts())->getSourcePath() . DIRECTORY_SEPARATOR . 'bootstrap.php';
            require_once $bootstrapFilePath;
        }
    }

    private function isShopLaunched(): bool
    {
        $container = BootstrapContainerFactory::getBootstrapContainer();
        $shopStateService = $container->get(ShopStateServiceInterface::class);

        return $shopStateService->isLaunched();
    }

    /**
     * Generates the default project configuration in a dedicated PHP subprocess.
     *
     * Compiling the shop DI container inside composer's own runtime breaks when
     * shop-ce upgrades itself in the same `composer update` (the runtime still
     * holds the pre-update classes/opcode cache), which previously forced a
     * second run. A fresh subprocess always loads the just-installed shop-ce
     * code, mirroring how MigrationsRunner isolates its work.
     */
    private function generateDefaultProjectConfigurationIfMissing(): void
    {
        $process = new Process([
            PHP_BINARY,
            __DIR__ . '/../bin/generate-project-configuration.php',
            $this->composer->getConfig()->get('vendor-dir'),
        ]);
        $process->setTimeout(null);

        $process->run(function (string $type, string $buffer): void {
            if ($type === Process::ERR) {
                $this->io->writeError($buffer, false);
            } else {
                $this->io->write($buffer, false);
            }
        });

        if (!$process->isSuccessful()) {
            throw new \RuntimeException(
                ProjectConfigurationFailure::message(
                    (int) $process->getExitCode(),
                    $process->getOutput() . $process->getErrorOutput(),
                    $this->composer->getConfig()->get('vendor-dir')
                ),
                (int) $process->getExitCode()
            );
        }
    }
}
