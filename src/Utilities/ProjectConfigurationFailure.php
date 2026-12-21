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
        $root = self::real(dirname($vendorDir)) . '/';
        $vendor = self::real($vendorDir) . '/';

        // "Fatal error: ... in /file.php:12" or "... in /file.php on line 12" (greedy: last " in " wins)
        if (preg_match('/(?:Fatal|Parse) error:.* in ((?:\/|[A-Za-z]:[\\\\\/]).+?)(?::| on line )(\d+)/', $output, $match)) {
            $message .= "\nFailing code: " . $match[1] . ':' . $match[2];
            $own = self::ownLocation($match[1], $root, $vendor);
            if ($own === null) {
                // uncaught exception thrown in the shop, called from project code: "#3 /file.php(12): ..."
                preg_match_all('/^#\d+ (.+?)\((\d+)\): /m', $output, $frames, PREG_SET_ORDER);
                foreach ($frames as $frame) {
                    if (self::ownLocation($frame[1], $root, $vendor) !== null) {
                        $message .= "\nCalled from your project's own file " . $frame[1] . ':' . $frame[2]
                            . ' (' . self::ownLocation($frame[1], $root, $vendor) . '), not the shop: fix it there.';
                        break;
                    }
                }
            } else {
                $message .= "\nThis is your project's own file (" . $own . '), not the shop: fix it there.';
            }
        }

        return $message
            . "\nAlready done: packages downloaded and autoloader generated."
            . "\nNot done yet: shop package install/update (publishing public/, linking admin theme),"
            . ' linking modules and themes, default project configuration.'
            . "\nAfter fixing the cause it is safe to rerun your composer command";
    }

    /**
     * Path relative to the project root if the file is the project's own, else null. Not own: vendor/ and the
     * shop copies in source/ (legacy layout) and public/, except source/bootstrap.custom.php.
     */
    private static function ownLocation(string $file, string $root, string $vendor): ?string
    {
        $file = self::real($file);
        if (strpos($file, $root) !== 0 || strpos($file, $vendor) === 0) {
            return null;
        }
        $relative = substr($file, strlen($root));
        if (preg_match('#^(source|public)/#', $relative) && $relative !== 'source/bootstrap.custom.php') {
            return null;
        }

        return $relative;
    }

    /** realpath() that also works for a file that does not exist (resolves its directory). */
    private static function real(string $path): string
    {
        $real = realpath($path);
        if ($real === false) {
            $dir = realpath(dirname($path));
            $real = $dir === false ? $path : $dir . '/' . basename($path);
        }

        return rtrim(str_replace('\\', '/', $real), '/');
    }
}
