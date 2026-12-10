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

namespace OxidEsales\ComposerPlugin\Installer\Package;

use OxidEsales\ComposerPlugin\Utilities\RelativeLink;
use Symfony\Component\Filesystem\Filesystem;
use Webmozart\PathUtil\Path;

/**
 * Public layout: the shop stays in vendor/o3-shop/shop-ce. Instead of copying the shop to source/, this installer
 * publishes the docroot public/ (entry points, .htaccess, out/), links the admin theme and its assets,
 * and creates config/ (for bootstrap.custom.php) and var/ (incl. the link farms var/modules, var/themes).
 */
class PublicShopPackageInstaller extends ShopPackageInstaller
{
    /** Files the shop owner may customise: copied once, never overwritten. */
    private const PUBLIC_FILES = ['.htaccess', 'robots.txt', 'favicon.ico', 'offline.html'];

    /** Writable directories with default files (placeholder pictures, deny .htaccess). */
    private const WRITABLE_OUT_DIRECTORIES = ['pictures', 'media', 'downloads'];

    /**
     * The legacy docroot denied web access to these through .htaccess. Code that still writes below the shop
     * base path (now public/) keeps that protection.
     */
    private const DENIED_DIRECTORIES = ['tmp', 'log', 'cache'];

    public function isInstalled()
    {
        return is_link($this->getProjectPath('public/out/admin'));
    }

    public function install($packagePath)
    {
        $this->writeInstallingMessage('shop package (public layout)');
        $this->publish($packagePath);
        $this->writeDoneMessage();
    }

    public function update($packagePath)
    {
        $this->writeUpdatingMessage('shop package (public layout)');
        $this->publish($packagePath);
        $this->writeDoneMessage();
    }

    private function publish(string $packagePath): void
    {
        $this->assertPublicLayoutIsSupported($packagePath);
        $fileSystem = new Filesystem();
        $shopSource = Path::join($packagePath, self::SHOP_SOURCE_DIRECTORY);
        $public = $this->getProjectPath('public');

        $fileSystem->mkdir([
            $this->getProjectPath('config'),
            $this->getProjectPath('var/modules'),
            $this->getProjectPath('var/themes'),
            $this->getProjectPath('var/log'),
            $this->getProjectPath('var/tmp'),
            Path::join($public, 'export'),
        ]);

        // entry points belong to the shop: always overwritten
        $fileSystem->mirror(Path::join($packagePath, 'dist', 'public'), $public, null, ['override' => true]);

        foreach (self::PUBLIC_FILES as $file) {
            $this->copyIfMissing(Path::join($shopSource, $file), Path::join($public, $file));
        }
        foreach (self::DENIED_DIRECTORIES as $directory) {
            $this->copyIfMissing(
                Path::join($shopSource, $directory, '.htaccess'),
                Path::join($public, $directory, '.htaccess')
            );
        }
        foreach (self::WRITABLE_OUT_DIRECTORIES as $directory) {
            $target = Path::join($public, 'out', $directory);
            $fileSystem->mkdir($target);
            $origin = Path::join($shopSource, 'out', $directory);
            if (is_dir($origin)) {
                // without override only files missing or older in public/ are copied: uploads stay untouched
                $fileSystem->mirror($origin, $target);
            }
        }

        RelativeLink::create(Path::join($shopSource, 'out', 'admin'), Path::join($public, 'out', 'admin'));
        RelativeLink::create(
            Path::join($shopSource, 'Application', 'views', 'admin'),
            $this->getProjectPath('var/themes/admin')
        );
        RelativeLink::create($this->getProjectPath('var/modules'), Path::join($public, 'modules'));

        // .env straight from the shop's template: no .env.dist copy in the project root
        $this->copyIfMissing(
            Path::join($shopSource, self::SHOP_SOURCE_SETUP_DIRECTORY, self::ENVIRONMENT_FILE . self::DISTRIBUTION_FILE_EXTENSION_MARK),
            $this->getProjectPath(self::ENVIRONMENT_FILE)
        );

        $this->copyConsoleEntryPoint($packagePath, $this->getProjectPath(''));

        if ($this->isShopNotConfigured()) {
            $fileSystem->copy(
                Path::join($packagePath, 'dist', 'setup', 'index.php'),
                Path::join($public, self::SHOP_SOURCE_SETUP_DIRECTORY, 'index.php'),
                true
            );
        }
    }

    /**
     * The setup wizard writes the database and paths into .env; until then .env holds placeholders.
     */
    private function isShopNotConfigured(): bool
    {
        $environmentFile = $this->getProjectPath(self::ENVIRONMENT_FILE);

        return !is_file($environmentFile) || str_contains((string) file_get_contents($environmentFile), '<dbHost>');
    }

    /**
     * Older shop-ce releases know only source/; a half-published public/ would break the shop.
     */
    private function assertPublicLayoutIsSupported(string $packagePath): void
    {
        if (!is_file(Path::join($packagePath, 'dist', 'public', 'index.php'))) {
            throw new \RuntimeException(
                'The public layout ("extra": {"oxideshop": {"layout": "public"}}) needs a release of '
                . 'o3-shop/shop-ce (and o3-shop/shop-facts, o3-shop/shop-db-views-generator) that supports it. '
                . 'Update them or remove the layout setting.'
            );
        }
    }

    private function copyIfMissing(string $source, string $target): void
    {
        if (file_exists($source) && !file_exists($target)) {
            (new Filesystem())->copy($source, $target);
        }
    }

    private function getProjectPath(string $path): string
    {
        return Path::join($this->getRootDirectory(), $path);
    }
}
