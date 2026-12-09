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

namespace OxidEsales\ComposerPlugin\Tests\Unit\Installer;

use OxidEsales\ComposerPlugin\Installer\Package\LegacyModuleAutoloadRewriter;
use PHPUnit\Framework\TestCase;

class LegacyModuleAutoloadRewriterTest extends TestCase
{
    public function testLegacyCopyPathPointsToThePackageRoot(): void
    {
        $autoload = ['psr-4' => ['Vendor\\Module\\' => '../../../source/modules/oe/gdproptin']];

        $this->assertSame(
            ['psr-4' => ['Vendor\\Module\\' => '']],
            LegacyModuleAutoloadRewriter::rewrite($autoload, 'oe/gdproptin')
        );
    }

    public function testSubdirectoriesAndSourceDirectoryAreKept(): void
    {
        $autoload = [
            'psr-4' => ['Vendor\\Module\\' => ['../../../source/modules/vendor/module/src/', 'lib/']],
            'files' => ['../../../source/modules/vendor/module/functions.php'],
        ];

        $this->assertSame(
            [
                'psr-4' => ['Vendor\\Module\\' => ['module/src/', 'lib/']],
                'files' => ['module/functions.php'],
            ],
            LegacyModuleAutoloadRewriter::rewrite($autoload, 'vendor/module', 'module')
        );
    }

    public function testPackageRelativeAutoloadIsUntouched(): void
    {
        $autoload = ['psr-4' => ['Vendor\\Module\\' => 'src/'], 'classmap' => ['../../../source/modules/other/module']];

        $this->assertSame($autoload, LegacyModuleAutoloadRewriter::rewrite($autoload, 'vendor/module'));
    }
}
