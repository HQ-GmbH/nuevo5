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
use Nuevo5\PluginMigration\Scanner\Php\DecimalColumns;

/**
 * Adds the missing precision and scale to "decimal" columns, with the values DBAL 2 used without them. Works on the text
 * because annotations are comments; the argument of a finding names the missing settings.
 */
final class DecimalColumnFixer implements TextFixer
{
    public function fixText(string $text, array $lines, FixContext $context): string
    {
        $rows = explode("\n", $text);
        foreach ($lines as $line => $argument) {
            if (!\is_string($argument) || str_contains($argument, "\n") || !isset($rows[$line - 1])) {
                continue;
            }
            $rows[$line - 1] = preg_replace_callback(
                '/\btype(?:(\s*=\s*)"decimal"|\s*:\s*(?:\'decimal\'|"decimal"|[A-Za-z_\\\\]+::DECIMAL\b))/',
                static function (array $match) use ($argument): string {
                    $result = $match[0];
                    foreach (explode(',', $argument) as $name) {
                        $result .= ', ' . $name . (isset($match[1]) ? '=' : ': ') . (DecimalColumns::DEFAULTS[$name] ?? 0);
                    }

                    return $result;
                },
                $rows[$line - 1]
            ) ?? $rows[$line - 1];
        }

        return implode("\n", $rows);
    }
}
