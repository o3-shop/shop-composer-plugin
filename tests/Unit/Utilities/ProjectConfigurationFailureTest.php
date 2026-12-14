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

namespace OxidEsales\ComposerPlugin\Tests\Unit\Utilities;

use OxidEsales\ComposerPlugin\Utilities\ProjectConfigurationFailure;
use PHPUnit\Framework\TestCase;

class ProjectConfigurationFailureTest extends TestCase
{
    public function testProjectOwnFileIsNamedAsSuch(): void
    {
        $output = "PHP Fatal error:  Uncaught Error: Failed opening required '/var/www/html/config/tronet/installTroLogger.php'"
            . " (include_path='.:/usr/share/php') in /var/www/html/config/bootstrap.custom.php on line 68\n";

        $message = ProjectConfigurationFailure::message(255, $output, '/var/www/html/vendor');

        $this->assertStringContainsString('(exit code 255)', $message);
        $this->assertStringContainsString('/var/www/html/config/bootstrap.custom.php:68', $message);
        $this->assertStringContainsString("your project's own file (config/bootstrap.custom.php)", $message);
        $this->assertStringContainsString('Not done yet: shop package install/update', $message);
        $this->assertStringContainsString('safe to rerun: composer install', $message);
    }

    public function testUncaughtExceptionLocationIsParsed(): void
    {
        $output = "Fatal error: Uncaught RuntimeException: boom in /app/config/bootstrap.custom.php:12\nStack trace:\n#0 {main}\n"
            . "  thrown in /app/config/bootstrap.custom.php on line 12\n";

        $message = ProjectConfigurationFailure::message(255, $output, '/app/vendor');

        $this->assertStringContainsString('/app/config/bootstrap.custom.php:12', $message);
        $this->assertStringContainsString("your project's own file", $message);
    }

    public function testVendorFileIsNotBlamedOnProject(): void
    {
        $output = "PHP Fatal error:  Call to undefined method X::y() in /app/vendor/o3-shop/shop-ce/source/Foo.php on line 7\n";

        $message = ProjectConfigurationFailure::message(255, $output, '/app/vendor');

        $this->assertStringContainsString('/app/vendor/o3-shop/shop-ce/source/Foo.php:7', $message);
        $this->assertStringNotContainsString("project's own file", $message);
    }

    public function testWithoutParsableLocationStillListsStepsAndKeepsExitCode(): void
    {
        $message = ProjectConfigurationFailure::message(1, 'something odd', '/app/vendor');

        $this->assertStringContainsString('(exit code 1)', $message);
        $this->assertStringNotContainsString('Failing code', $message);
        $this->assertStringContainsString('safe to rerun', $message);
    }
}
