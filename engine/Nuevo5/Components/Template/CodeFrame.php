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

declare(strict_types=1);

namespace Nuevo5\Components\Template;

use Smarty_Internal_Runtime_CodeFrame;
use Smarty_Internal_Template;
use Smarty_Internal_TemplateCompilerBase;

/**
 * Code frame of compiled templates.
 *
 * Smarty 3.1 always dropped the first line break of a template, because PHP removes a line break
 * directly after "?>". Smarty 4 keeps it if the compiled code starts with initialisation code
 * (templates with {block} tags or with plugins from plugin files). For core templates and themes
 * the first line break is dropped again, as with Smarty 3.1.
 */
class CodeFrame extends Smarty_Internal_Runtime_CodeFrame
{
    /**
     * @param string $content   optional template content
     * @param string $functions compiled template function and block code
     * @param bool   $cache     flag for cache file
     *
     * @return string
     */
    public function create(
        Smarty_Internal_Template $_template,
        $content = '',
        $functions = '',
        $cache = false,
        ?Smarty_Internal_TemplateCompilerBase $compiler = null
    ) {
        if (!$cache) {
            $content = self::joinInitialisationCode((string) $content);
        }

        return parent::create($_template, $content, $functions, $cache, $compiler);
    }

    /**
     * Removes the line break after the initialisation code at the start of the compiled code.
     */
    public static function joinInitialisationCode(string $content): string
    {
        $offset = 0;
        while (preg_match(
            '/\G<\?php (?:\$_smarty_tpl->_checkPlugins\(|\$_smarty_tpl->_loadInheritance\(\);)/',
            $content,
            $match,
            0,
            $offset
        )) {
            $end = strpos($content, "?>\n", $offset);
            if ($end === false) {
                break;
            }
            $offset = $end + 3;
        }

        if ($offset === 0) {
            return $content;
        }

        return substr($content, 0, $offset - 1) . substr($content, $offset);
    }
}
