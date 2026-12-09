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

use Webmozart\PathUtil\Path;

/**
 * Classic modules autoload their classes from the legacy copy, e.g.
 * "psr-4": {"Vendor\\Module\\": "../../../source/modules/vendor/module"}.
 * The public layout has no such copy, so these paths are pointed back into the package itself.
 */
class LegacyModuleAutoloadRewriter
{
    private const LEGACY_MODULES_PATH = '../../../source/modules/';

    /**
     * @param array  $autoload        Composer autoload section of the module package
     * @param string $targetDirectory Module directory below modules/ (extra.oxideshop.target-directory)
     * @param string $sourceDirectory Module directory inside the package (extra.oxideshop.source-directory)
     */
    public static function rewrite(array $autoload, string $targetDirectory, string $sourceDirectory = ''): array
    {
        $legacyPrefix = self::LEGACY_MODULES_PATH . trim($targetDirectory, '/');

        foreach ($autoload as $type => $entries) {
            if (!is_array($entries)) {
                continue;
            }
            foreach ($entries as $key => $paths) {
                $autoload[$type][$key] = is_array($paths)
                    ? array_map(fn ($path) => self::rewritePath($path, $legacyPrefix, $sourceDirectory), $paths)
                    : self::rewritePath($paths, $legacyPrefix, $sourceDirectory);
            }
        }

        return $autoload;
    }

    private static function rewritePath($path, string $legacyPrefix, string $sourceDirectory)
    {
        if (!is_string($path)) {
            return $path;
        }
        $normalized = rtrim($path, '/');
        if ($normalized !== $legacyPrefix && !str_starts_with($normalized, $legacyPrefix . '/')) {
            return $path;
        }

        $rewritten = Path::join($sourceDirectory, substr($normalized, strlen($legacyPrefix)));

        return $rewritten !== '' && str_ends_with($path, '/') ? $rewritten . '/' : $rewritten;
    }
}
