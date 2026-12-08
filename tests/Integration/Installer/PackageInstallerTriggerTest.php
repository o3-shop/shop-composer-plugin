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

namespace OxidEsales\ComposerPlugin\Tests\Integration\Installer;

use Composer\Composer;
use Composer\Config;
use Composer\IO\NullIO;
use Composer\Package\Package;
use OxidEsales\ComposerPlugin\Installer\Package\ModulePackageInstaller;
use OxidEsales\ComposerPlugin\Installer\Package\PublicShopPackageInstaller;
use OxidEsales\ComposerPlugin\Installer\Package\PublicThemePackageInstaller;
use OxidEsales\ComposerPlugin\Installer\Package\ShopPackageInstaller;
use OxidEsales\ComposerPlugin\Installer\PackageInstallerTrigger;

class PackageInstallerTriggerTest extends \PHPUnit\Framework\TestCase
{
    /**
     * The composer.json file already in source for 5.3.
     */
    public function testGetShopSourcePathByConfiguration()
    {
        $composerMock = $this->getMockBuilder(Composer::class)->getMock();
        $composerMock->method('getConfig')->withAnyParameters()->willReturn(new Config());

        $packageInstallerStub = new PackageInstallerTrigger(new NullIO(), $composerMock);
        $packageInstallerStub->setSettings([
            'source-path' => 'some/path/to/source'
        ]);
        $this->assertEquals($packageInstallerStub->getShopSourcePath(), 'some/path/to/source');
    }

    /**
     * The composer.json file is taken up from the source directory for 6.0, so we should add source to path.
     */
    public function testGetShopSourcePathFor60()
    {
        $composerMock = $this->getMockBuilder(Composer::class)->getMock();
        $composerMock->method('getConfig')->withAnyParameters()->willReturn(new Config());

        $packageInstallerStub = new PackageInstallerTrigger(new NullIO(), $composerMock);
        $result = $packageInstallerStub->getShopSourcePath();

        $this->assertEquals($result, getcwd() . '/source');
    }

    public function testPublicLayoutUsesThePublicInstallersForShopAndThemes(): void
    {
        $composerMock = $this->getMockBuilder(Composer::class)->getMock();
        $composerMock->method('getConfig')->withAnyParameters()->willReturn(new Config());
        $trigger = new class (new NullIO(), $composerMock) extends PackageInstallerTrigger {
            public function installerFor(string $type): object
            {
                $package = new Package('vendor/package', '1.0.0', '1.0.0');
                $package->setType($type);

                return $this->createInstaller($package);
            }
        };
        $this->assertFalse($trigger->isPublicLayout());
        $this->assertInstanceOf(ShopPackageInstaller::class, $trigger->installerFor('oxideshop'));

        $trigger->setSettings(['layout' => 'public']);

        $this->assertTrue($trigger->isPublicLayout());
        $this->assertInstanceOf(PublicShopPackageInstaller::class, $trigger->installerFor('oxideshop'));
        $this->assertInstanceOf(PublicThemePackageInstaller::class, $trigger->installerFor('oxideshop-theme'));
        $this->assertInstanceOf(PublicThemePackageInstaller::class, $trigger->installerFor('o3shop-theme'));
        $this->assertInstanceOf(ModulePackageInstaller::class, $trigger->installerFor('oxideshop-module'));
    }
}
