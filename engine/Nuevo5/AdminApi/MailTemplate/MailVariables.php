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

namespace Nuevo5\AdminApi\MailTemplate;

/**
 * Variables of a mail template with an example and the text to insert into the template, from the invented data of
 * MailSampleData.
 *
 * @phpstan-type Variable array{path: string, kind: 'value'|'list'|'setting', example: string, insert: string, group: string}
 */
final class MailVariables
{
    private const MAX = 400;
    private const MAX_EXAMPLE = 80;

    /**
     * Shop settings offered in the list; the preview shows more (MailPreviewSettings::VISIBLE)
     */
    private const SETTINGS = ['shopName', 'mail', 'address', 'bankAccount', 'emailheaderhtml', 'emailfooterhtml', 'emailheaderplain', 'emailfooterplain'];

    /**
     * @param array<string, mixed> $context invented data
     *
     * @return list<Variable>
     */
    public static function describe(array $context, MailPreviewSettings $settings): array
    {
        $variables = [];
        foreach ($context as $name => $value) {
            // "sUser.firstname" as one name cannot be written as a Smarty variable
            if (self::isName($name)) {
                self::add($variables, $name, '$' . $name, $value, $name);
            }
        }
        $variables = \array_slice($variables, 0, self::MAX);
        $variables[] = ['path' => 'sShop', 'kind' => 'value', 'example' => self::example($settings->value('shopName')), 'insert' => '{$sShop}', 'group' => 'shop'];
        $variables[] = ['path' => 'sShopURL', 'kind' => 'value', 'example' => 'https://…', 'insert' => '{$sShopURL}', 'group' => 'shop'];
        foreach (self::SETTINGS as $name) {
            $include = str_starts_with($name, 'email');
            $variables[] = [
                'path' => $name,
                'kind' => 'setting',
                'example' => $include ? '' : self::example($settings->value($name)),
                // Header and footer contain variables themselves
                'insert' => $include ? '{include file="string:{config name=' . $name . '}"}' : '{config name=' . $name . '}',
                'group' => 'shop',
            ];
        }

        return $variables;
    }

    /**
     * @param list<Variable> $variables
     */
    private static function add(array &$variables, string $path, string $expression, mixed $value, string $group): void
    {
        if (!\is_array($value)) {
            $variables[] = ['path' => $path, 'kind' => 'value', 'example' => self::example($value), 'insert' => '{' . $expression . '}', 'group' => $group];

            return;
        }
        if ($value !== [] && array_is_list($value)) {
            $entry = $value[0];
            // Numbered by depth, so that a list within a list does not overwrite the outer variable
            $depth = substr_count($path, '[]');
            $item = '$item' . ($depth > 0 ? (string) ($depth + 1) : '');
            $first = \is_array($entry) ? array_key_first(array_filter($entry, static fn (mixed $field): bool => !\is_array($field))) : null;
            $variables[] = [
                'path' => $path,
                'kind' => 'list',
                'example' => '',
                'insert' => '{foreach ' . $expression . ' as ' . $item . "}\n{" . $item . (\is_string($first) ? '.' . $first : '') . "}\n{/foreach}",
                'group' => $group,
            ];
            if (\is_array($entry)) {
                self::addFields($variables, $path . '[]', $item, $entry, $group);
            }

            return;
        }
        self::addFields($variables, $path, $expression, $value, $group);
    }

    /**
     * @param list<Variable>          $variables
     * @param array<array-key, mixed> $fields
     */
    private static function addFields(array &$variables, string $path, string $expression, array $fields, string $group): void
    {
        foreach ($fields as $name => $value) {
            if (self::isName((string) $name)) {
                self::add($variables, $path . '.' . $name, $expression . '.' . $name, $value, $group);
            }
        }
    }

    private static function isName(string $name): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
    }

    private static function example(mixed $value): string
    {
        $text = match (true) {
            \is_bool($value) => $value ? '1' : '',
            \is_scalar($value) => trim((string) preg_replace('/\s+/u', ' ', (string) $value)),
            default => '',
        };

        return mb_strlen($text) > self::MAX_EXAMPLE ? mb_substr($text, 0, self::MAX_EXAMPLE) . '…' : $text;
    }
}
