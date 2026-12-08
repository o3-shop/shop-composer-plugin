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

use OxidEsales\ComposerPlugin\Utilities\RelativeLink;
use Webmozart\PathUtil\Path;

/**
 * Public layout: the theme stays in vendor/. var/themes/<theme> links to the package,
 * public/out/<theme> links to its assets directory.
 */
class PublicThemePackageInstaller extends ThemePackageInstaller
{
    protected function copyPackage($packagePath)
    {
        RelativeLink::create($packagePath, $this->formThemeTargetPath());

        $assets = Path::join($packagePath, $this->formAssetsDirectoryName());
        if (file_exists($assets)) {
            RelativeLink::create(
                $assets,
                Path::join($this->getRootDirectory(), 'public', 'out', $this->formThemeDirectoryName($this->getPackage()))
            );
        }
    }

    protected function formThemeTargetPath()
    {
        return Path::join($this->getRootDirectory(), 'var', 'themes', $this->formThemeDirectoryName($this->getPackage()));
    }
}
