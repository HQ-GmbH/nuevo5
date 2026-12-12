<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

use MatthiasMullie\Minify\JS;

/**
 * Compatibility wrapper for the former JSMin library.
 *
 * The bundled JSMin port was licensed under the JSON license, which is not
 * compatible with the AGPL. It has been replaced by matthiasmullie/minify (MIT).
 * This class keeps the public static API so that plugins calling
 * JSMin::minify() continue to work.
 *
 * @deprecated Use Shopware\Components\Theme\Compressor\Js or matthiasmullie/minify directly.
 */
class JSMin
{
    /**
     * Minify JavaScript.
     *
     * @param string $js JavaScript to be minified
     *
     * @return string
     */
    public static function minify($js)
    {
        return (new JS((string) $js))->minify();
    }
}
