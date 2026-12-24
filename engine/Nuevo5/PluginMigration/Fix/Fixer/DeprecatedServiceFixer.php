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

namespace Nuevo5\PluginMigration\Fix\Fixer;

use Nuevo5\PluginMigration\Fix\FixContext;

/**
 * Adds the missing attributes "package" and "version" to <deprecated> in services.xml: the name of the plugin and the
 * version from the text ("since 6.0.3"), otherwise the version of the plugin.
 */
final class DeprecatedServiceFixer implements TextFixer
{
    public function fixText(string $text, array $lines, FixContext $context): string
    {
        return (string) preg_replace_callback(
            '/<!--.*?-->(*SKIP)(*FAIL)|<deprecated\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)(\s*\/?>)([^<]*)/s',
            static function (array $match) use ($context): string {
                [, $attributes, $end, $message] = $match;
                if (!preg_match('/\spackage\s*=/', $attributes)) {
                    $attributes .= ' package="' . self::escape($context->pluginName) . '"';
                }
                if (!preg_match('/\sversion\s*=/', $attributes)) {
                    $version = preg_match('/\b(?:since|seit)\s+(?:version\s+)?v?(\d+(?:\.\d+)*)/i', $message, $since) ? $since[1] : ($context->pluginVersion ?? '1.0');
                    $attributes .= ' version="' . self::escape($version) . '"';
                }

                return '<deprecated' . $attributes . $end . $message;
            },
            $text
        );
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, \ENT_QUOTES | \ENT_XML1, 'UTF-8');
    }
}
