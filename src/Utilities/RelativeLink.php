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

use Symfony\Component\Filesystem\Filesystem;
use Webmozart\PathUtil\Path;

/**
 * Public layout: composer packages stay in vendor/, the project only links to them.
 */
class RelativeLink
{
    /**
     * Points $link at $target with a relative symlink. A directory copied by the legacy layout is replaced.
     * shortcut: needs a filesystem with symlinks (not plain Windows), add a copy fallback when needed.
     */
    public static function create(string $target, string $link): void
    {
        $fileSystem = new Filesystem();
        if (!is_link($link) && file_exists($link)) {
            $fileSystem->remove($link);
        }

        $fileSystem->symlink(Path::makeRelative($target, dirname($link)), $link);
    }
}
