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

namespace OxidEsales\ComposerPlugin\Utilities;

/**
 * Builds the error message for a failed bin/generate-project-configuration.php subprocess.
 */
class ProjectConfigurationFailure
{
    public static function message(int $exitCode, string $output, string $vendorDir): string
    {
        $message = 'Generating the default project configuration failed (exit code ' . $exitCode . ').';

        // "Fatal error: ... in /file.php:12", "... thrown in /file.php on line 12", "... in /file.php on line 12"
        if (preg_match('/(?:Fatal|Parse) error:.*? in (\S+?)(?::| on line )(\d+)/', $output, $match)) {
            $file = $match[1];
            $projectRoot = dirname($vendorDir) . '/';
            $message .= "\nFailing code: " . $file . ':' . $match[2];
            if (strpos($file, $projectRoot) === 0 && strpos($file, rtrim($vendorDir, '/') . '/') !== 0) {
                $message .= "\nThis is your project's own file (" . substr($file, strlen($projectRoot))
                    . '), not the shop: fix it there.';
            }
        }

        return $message
            . "\nAlready done: packages downloaded and autoloader generated."
            . "\nNot done yet: shop package install/update (publishing public/, linking admin theme),"
            . ' linking modules and themes, default project configuration.'
            . "\nAfter fixing the cause it is safe to rerun: composer install";
    }
}
