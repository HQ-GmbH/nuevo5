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

use Smarty_Resource_Custom;

/**
 * Block added through Enlight_Template_Default::extendsBlock().
 *
 * Smarty 3.1 kept such blocks in the template object ($block_data); Smarty 4 resolves the
 * inheritance at runtime. The block is therefore registered as a small template
 * "{block name=... append|prepend}...{/block}" and added to the inheritance chain as its own
 * component. The name of the resource is the SHA-1 hash of the template source.
 */
class ExtendsBlockResource extends Smarty_Resource_Custom
{
    public const TYPE = 'extendsblock';

    /**
     * @var array<string, string>
     */
    private static array $sources = [];

    /**
     * Registers the source of a block template and returns its resource name.
     */
    public static function register(string $source): string
    {
        $name = sha1($source);
        self::$sources[$name] = $source;

        return $name;
    }

    /**
     * @param string      $name
     * @param string|null $source
     * @param int|null    $mtime
     *
     * @return void
     */
    protected function fetch($name, &$source, &$mtime)
    {
        if (!isset(self::$sources[$name])) {
            $source = null;
            $mtime = null;

            return;
        }

        $source = self::$sources[$name];
        // The name is the hash of the source; the source of a name never changes.
        $mtime = 1;
    }
}
