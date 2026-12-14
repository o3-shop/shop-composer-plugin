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
use OxidEsales\ComposerPlugin\Installer\Package\ShopPackageInstaller;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The console entry point is copied to the project root (the working directory), so this runs in a temp project.
 */
class ConsoleEntryPointTest extends TestCase
{
    private string $root;
    private string $previousWorkingDirectory;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/o3-console-entry-' . uniqid();
        $shop = $this->root . '/vendor/o3-shop/shop-ce';
        mkdir("$shop/source/Setup", 0777, true);
        mkdir("$shop/dist/public", 0777, true);
        mkdir("$shop/dist/setup", 0777, true);
        file_put_contents("$shop/source/index.php", '<?php');
        file_put_contents("$shop/source/bootstrap.php", '<?php');
        file_put_contents("$shop/source/Setup/.env.dist", 'O3SHOP_CONF_DBHOST="<dbHost>"');
        file_put_contents("$shop/dist/public/index.php", '<?php');
        file_put_contents("$shop/dist/setup/index.php", '<?php');
        $this->previousWorkingDirectory = getcwd();
        chdir($this->root);
    }

    protected function tearDown(): void
    {
        chdir($this->previousWorkingDirectory);
        (new Filesystem())->remove($this->root);
    }

    public function installers(): array
    {
        $package = fn () => new Package('o3-shop/shop-ce', '2.0.0', '2.0.0');

        return [
            'legacy' => [fn (string $root) => new ShopPackageInstaller(new NullIO(), $root . '/source', $package())],
            'public' => [fn (string $root) => new PublicShopPackageInstaller(new NullIO(), $root, $package())],
        ];
    }

    /**
     * @dataProvider installers
     */
    public function testInstallCopiesTheConsoleEntryPointAndMakesItExecutable(callable $createInstaller): void
    {
        $this->addConsoleFileToPackage('stub');

        $createInstaller($this->root)->install($this->shopPath());

        $this->assertStringEqualsFile($this->root . '/o3', 'stub');
        $this->assertSame(0755, fileperms($this->root . '/o3') & 0777);
    }

    /**
     * @dataProvider installers
     */
    public function testUpdateDoesNotOverwriteAnExistingConsoleEntryPoint(callable $createInstaller): void
    {
        $this->addConsoleFileToPackage('stub');
        file_put_contents($this->root . '/o3', 'custom');

        $createInstaller($this->root)->update($this->shopPath());

        $this->assertStringEqualsFile($this->root . '/o3', 'custom');
    }

    /**
     * @dataProvider installers
     */
    public function testShopWithoutConsoleEntryPointIsSkippedSilently(callable $createInstaller): void
    {
        $createInstaller($this->root)->install($this->shopPath());

        $this->assertFileDoesNotExist($this->root . '/o3');
    }

    private function shopPath(): string
    {
        return $this->root . '/vendor/o3-shop/shop-ce';
    }

    private function addConsoleFileToPackage(string $content): void
    {
        file_put_contents($this->shopPath() . '/o3', $content);
    }
}
