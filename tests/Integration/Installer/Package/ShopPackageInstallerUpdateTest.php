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

namespace OxidEsales\ComposerPlugin\Tests\Integration\Installer\Package;

use Composer\IO\IOInterface;
use Composer\IO\NullIO;
use Composer\Package\Package;
use OxidEsales\ComposerPlugin\Installer\Package\ShopPackageInstaller;

/**
 * A non-interactive `composer update` (CI, deploy scripts, --no-interaction)
 * used to answer the overwrite question with its default "N": shop-ce moved
 * on in vendor/, but source/ kept the old admin templates and language files
 * (seen upgrading a 1.7.1 shop to 2.0).
 */
class ShopPackageInstallerUpdateTest extends AbstractShopPackageInstallerTest
{
    protected function tearDown(): void
    {
        putenv('O3SHOP_SKIP_SOURCE_OVERWRITE');
        parent::tearDown();
    }

    public function testNonInteractiveUpdateOverwritesTheShopFilesAndKeepsProjectFiles(): void
    {
        $this->setUpOutdatedInstallation();

        $this->getPackageInstaller()->update($this->getVirtualFileSystemRootPath('vendor/test-vendor/test-package'));

        $this->assertVirtualFileEquals('vendor/test-vendor/test-package/source/index.php', 'source/index.php');
        $this->assertVirtualFileEquals(
            'vendor/test-vendor/test-package/source/Application/views/admin/en/lang.php',
            'source/Application/views/admin/en/lang.php'
        );
        $this->assertVirtualFileNotEquals('vendor/test-vendor/test-package/source/.htaccess', 'source/.htaccess');
        $this->assertVirtualFileNotEquals('vendor/test-vendor/test-package/source/robots.txt', 'source/robots.txt');
        $this->assertSame('project config', file_get_contents($this->getVirtualFileSystemRootPath('source/config.inc.php')));
    }

    public function testNonInteractiveOverwriteCanBeSkipped(): void
    {
        $this->setUpOutdatedInstallation();
        putenv('O3SHOP_SKIP_SOURCE_OVERWRITE=1');

        $this->getPackageInstaller()->update($this->getVirtualFileSystemRootPath('vendor/test-vendor/test-package'));

        $this->assertVirtualFileNotEquals('vendor/test-vendor/test-package/source/index.php', 'source/index.php');
    }

    public function testInteractiveUpdateStillAsks(): void
    {
        $this->setUpOutdatedInstallation();
        $io = $this->createMock(IOInterface::class);
        $io->method('isInteractive')->willReturn(true);
        $io->expects($this->once())->method('ask')->willReturn('n');

        $this->getPackageInstallerWithIo($io)->update($this->getVirtualFileSystemRootPath('vendor/test-vendor/test-package'));

        $this->assertVirtualFileNotEquals('vendor/test-vendor/test-package/source/index.php', 'source/index.php');
    }

    private function setUpOutdatedInstallation(): void
    {
        $this->setupVirtualProjectRoot('vendor/test-vendor/test-package/source', [
            'index.php' => '<?php // new',
            'Application/views/admin/en/lang.php' => '<?php // new texts',
            'config.inc.php.dist' => 'dist',
            '.htaccess' => 'package htaccess',
            'robots.txt' => 'package robots',
        ]);
        $this->setupVirtualProjectRoot('source', [
            'index.php' => '<?php // old',
            'Application/views/admin/en/lang.php' => '<?php // old texts',
            'config.inc.php' => 'project config',
            '.htaccess' => 'project htaccess',
            'robots.txt' => 'project robots',
        ]);
    }

    private function getPackageInstallerWithIo(IOInterface $io): ShopPackageInstaller
    {
        $package = new Package('test-vendor/test-package', '1.0.0', '1.0.0');

        return new ShopPackageInstaller($io, $this->getVirtualShopSourcePath(), $package);
    }
}
