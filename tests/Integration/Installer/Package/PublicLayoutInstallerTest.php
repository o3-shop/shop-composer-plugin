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

use Composer\IO\NullIO;
use Composer\Package\Package;
use OxidEsales\ComposerPlugin\Installer\Package\PublicShopPackageInstaller;
use OxidEsales\ComposerPlugin\Installer\Package\PublicThemePackageInstaller;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Symlinks need a real filesystem, so these tests run in a temp project directory instead of vfsStream.
 */
class PublicLayoutInstallerTest extends TestCase
{
    private string $root;
    private string $previousWorkingDirectory;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/o3-public-layout-' . uniqid();
        $shop = $this->root . '/vendor/o3-shop/shop-ce';
        $this->write([
            "$shop/dist/public/index.php" => '<?php // stub',
            "$shop/dist/public/admin/index.php" => '<?php // admin stub',
            "$shop/dist/setup/index.php" => '<?php // setup stub',
            "$shop/source/.htaccess" => 'RewriteEngine On',
            "$shop/source/robots.txt" => 'User-agent: *',
            "$shop/source/tmp/.htaccess" => 'Require all denied',
            "$shop/source/log/.htaccess" => 'Require all denied',
            "$shop/source/Setup/.env.dist" => 'O3SHOP_CONF_DBHOST="<dbHost>"',
            "$shop/source/out/admin/src/style.css" => 'body{}',
            "$shop/source/out/pictures/master/nopic.jpg" => 'jpg',
            "$shop/source/Application/views/admin/tpl/start.tpl" => 'tpl',
            "{$this->root}/vendor/o3-shop/wave-theme/theme.php" => '<?php',
            "{$this->root}/vendor/o3-shop/wave-theme/out/wave/src/css/styles.css" => 'css',
        ]);
        $this->previousWorkingDirectory = getcwd();
        chdir($this->root);
    }

    protected function tearDown(): void
    {
        chdir($this->previousWorkingDirectory);
        (new Filesystem())->remove($this->root);
    }

    public function testShopInstallPublishesTheDocrootAndKeepsTheShopInVendor(): void
    {
        $installer = $this->getShopInstaller();
        $this->assertFalse($installer->isInstalled());

        $installer->install($this->root . '/vendor/o3-shop/shop-ce');

        $this->assertTrue($installer->isInstalled());
        $this->assertFileExists($this->root . '/public/index.php');
        $this->assertFileExists($this->root . '/public/admin/index.php');
        $this->assertFileExists($this->root . '/public/.htaccess');
        $this->assertFileExists($this->root . '/public/robots.txt');
        $this->assertStringEqualsFile($this->root . '/public/tmp/.htaccess', 'Require all denied', 'legacy protection kept');
        $this->assertStringEqualsFile($this->root . '/public/log/.htaccess', 'Require all denied');
        $this->assertFileDoesNotExist($this->root . '/public/cache/.htaccess', 'only what the shop ships');
        $this->assertFileExists($this->root . '/public/out/pictures/master/nopic.jpg');
        $this->assertLinksTo('../../vendor/o3-shop/shop-ce/source/out/admin', 'public/out/admin');
        $this->assertFileExists($this->root . '/public/out/admin/src/style.css');
        $this->assertLinksTo('../../vendor/o3-shop/shop-ce/source/Application/views/admin', 'var/themes/admin');
        $this->assertLinksTo('../var/modules', 'public/modules');
        $this->assertDirectoryDoesNotExist($this->root . '/modules', 'link farms live in var/');
        $this->assertDirectoryDoesNotExist($this->root . '/themes');
        $this->assertDirectoryExists($this->root . '/config');
        $this->assertFileDoesNotExist($this->root . '/config/config.inc.php');
        $this->assertFileExists($this->root . '/.env');
        $this->assertFileDoesNotExist($this->root . '/.env.dist', 'no template copy in the project root');
        $this->assertDirectoryExists($this->root . '/var/log');
        $this->assertDirectoryExists($this->root . '/var/tmp');
        $this->assertDirectoryDoesNotExist($this->root . '/source');
        $this->assertFileExists($this->root . '/public/Setup/index.php', 'unconfigured shop gets the setup wizard');
    }

    public function testConfiguredShopDoesNotGetTheSetupWizardBack(): void
    {
        $installer = $this->getShopInstaller();
        $installer->install($this->root . '/vendor/o3-shop/shop-ce');
        file_put_contents($this->root . '/.env', 'O3SHOP_CONF_DBHOST="db"');
        (new Filesystem())->remove($this->root . '/public/Setup');

        $installer->update($this->root . '/vendor/o3-shop/shop-ce');

        $this->assertFileDoesNotExist($this->root . '/public/Setup/index.php');
    }

    public function testShopUpdateKeepsCustomisedFilesAndRefreshesEntryPoints(): void
    {
        $installer = $this->getShopInstaller();
        $installer->install($this->root . '/vendor/o3-shop/shop-ce');
        file_put_contents($this->root . '/public/.htaccess', 'custom');
        file_put_contents($this->root . '/.env', 'O3SHOP_CONF_DBHOST="db"');
        file_put_contents($this->root . '/public/index.php', 'broken');

        $installer->update($this->root . '/vendor/o3-shop/shop-ce');

        $this->assertStringEqualsFile($this->root . '/public/.htaccess', 'custom');
        $this->assertStringEqualsFile($this->root . '/.env', 'O3SHOP_CONF_DBHOST="db"');
        $this->assertStringEqualsFile($this->root . '/public/index.php', '<?php // stub');
    }

    public function testThemeInstallLinksTemplatesAndAssets(): void
    {
        $installer = new PublicThemePackageInstaller(new NullIO(), $this->root, new Package('o3-shop/wave-theme', '1.0.0', '1.0.0'));
        $this->assertFalse($installer->isInstalled());

        $installer->install($this->root . '/vendor/o3-shop/wave-theme');

        $this->assertTrue($installer->isInstalled());
        $this->assertLinksTo('../../vendor/o3-shop/wave-theme', 'var/themes/wave-theme');
        $this->assertLinksTo('../../vendor/o3-shop/wave-theme/out', 'public/out/wave-theme');
        $this->assertFileExists($this->root . '/public/out/wave-theme/wave/src/css/styles.css');
    }

    public function testThemeInstallReplacesALegacyCopy(): void
    {
        $this->write([$this->root . '/var/themes/wave-theme/theme.php' => '<?php // old copy']);
        $installer = new PublicThemePackageInstaller(new NullIO(), $this->root, new Package('o3-shop/wave-theme', '1.0.0', '1.0.0'));

        $installer->install($this->root . '/vendor/o3-shop/wave-theme');

        $this->assertLinksTo('../../vendor/o3-shop/wave-theme', 'var/themes/wave-theme');
    }

    public function testShopWithoutPublicLayoutSupportIsRefused(): void
    {
        (new Filesystem())->remove($this->root . '/vendor/o3-shop/shop-ce/dist');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('o3-shop/shop-ce');

        $this->getShopInstaller()->install($this->root . '/vendor/o3-shop/shop-ce');
    }

    private function getShopInstaller(): PublicShopPackageInstaller
    {
        return new PublicShopPackageInstaller(new NullIO(), $this->root, new Package('o3-shop/shop-ce', '2.0.0', '2.0.0'));
    }

    private function assertLinksTo(string $expectedTarget, string $link): void
    {
        $this->assertTrue(is_link($this->root . '/' . $link), "$link is not a symlink");
        $this->assertSame($expectedTarget, readlink($this->root . '/' . $link));
    }

    private function write(array $files): void
    {
        foreach ($files as $path => $content) {
            (new Filesystem())->dumpFile($path, $content);
        }
    }
}
