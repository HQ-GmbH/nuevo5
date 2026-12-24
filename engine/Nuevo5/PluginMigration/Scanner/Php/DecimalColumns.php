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

namespace Nuevo5\PluginMigration\Scanner\Php;

use PhpParser\Comment\Doc;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;

/**
 * Finds the columns of Doctrine entities (annotation or attribute "Column") with the type "decimal" that lack
 * "precision" or "scale". Columns with their own "columnDefinition" are left out: DBAL does not build their type.
 */
final class DecimalColumns
{
    /**
     * Values that DBAL 2 (5.7.20: 2.13.9) used for a missing or empty setting.
     */
    public const DEFAULTS = ['precision' => 10, 'scale' => 0];

    /**
     * @param array<AttributeGroup> $attributes with resolved names
     *
     * @return array<int, list<string>> line of the type => missing settings
     */
    public static function find(?Doc $doc, array $attributes): array
    {
        $found = $doc === null ? [] : self::inDocblock($doc);
        foreach ($attributes as $group) {
            foreach ($group->attrs as $attribute) {
                if (strcasecmp(ltrim($attribute->name->toString(), '\\'), 'Doctrine\ORM\Mapping\Column') !== 0) {
                    continue;
                }
                $line = null;
                $given = [];
                foreach ($attribute->args as $arg) {
                    $name = $arg->name?->toString() ?? '';
                    $given[$name] = true;
                    $value = $arg->value;
                    if ($name === 'type' && (($value instanceof String_ && $value->value === 'decimal')
                        || ($value instanceof Expr\ClassConstFetch && $value->name instanceof Identifier && $value->name->toString() === 'DECIMAL'))) {
                        $line = $arg->getStartLine();
                    }
                }
                $missing = array_keys(array_diff_key(self::DEFAULTS, $given));
                if ($line !== null && $missing !== [] && !isset($given['columnDefinition'])) {
                    $found[$line] = $missing;
                }
            }
        }

        return $found;
    }

    /**
     * @return array<int, list<string>>
     */
    private static function inDocblock(Doc $doc): array
    {
        $text = $doc->getText();
        if (!preg_match_all('/^[\s\/*]*@(?:[A-Za-z_\\\\]+\\\\)?Column\s*(\((?:[^()"]|"[^"]*"|(?1))*\))/m', $text, $matches, \PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $found = [];
        foreach ($matches[1] as [$arguments, $offset]) {
            // Names of the settings outside of quoted values
            $names = (string) preg_replace('/"[^"]*"/', '""', $arguments);
            if (!preg_match('/\btype\s*=\s*"decimal"/', $arguments, $type, \PREG_OFFSET_CAPTURE) || preg_match('/\bcolumnDefinition\s*=/', $names)) {
                continue;
            }
            $missing = array_values(array_filter(array_keys(self::DEFAULTS), static fn (string $name): bool => !preg_match('/\b' . $name . '\s*=/', $names)));
            if ($missing !== []) {
                $found[$doc->getStartLine() + substr_count(substr($text, 0, $offset + $type[0][1]), "\n")] = $missing;
            }
        }

        return $found;
    }
}
