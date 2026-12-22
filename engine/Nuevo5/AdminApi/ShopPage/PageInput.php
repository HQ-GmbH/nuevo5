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

namespace Nuevo5\AdminApi\ShopPage;

use Nuevo5\AdminApi\Form\ArticleInput;

/**
 * Checks the fields of a shop page (docs/admin-api/shop-pages.md). A value equal to the stored one is always accepted, so
 * that a page of an older shop can be saved without repairing fields nobody touched.
 *
 * The content is HTML and stored exactly as sent, including Smarty tags such as {media} and {url}.
 */
final class PageInput
{
    public const ATTRIBUTE_TABLE = 's_cms_static_attributes';

    /**
     * API name => column and longest value; the columns cannot be null
     */
    private const TEXTS = [
        'name' => ['description', 255],
        'html' => ['html', ArticleInput::MAX_HTML_LENGTH],
        'link' => ['link', 255],
        'target' => ['target', 255],
        'pageTitle' => ['page_title', 255],
        'metaKeywords' => ['meta_keywords', 5000],
        'metaDescription' => ['meta_description', 255],
    ];

    private const TEMPLATES = 3;
    private const MAX_GROUPING = 255;
    private const MAX_POSITION = 1000000;

    /**
     * @param array<string, mixed>      $body    without "changed" and "force"
     * @param array<string, mixed>|null $stored  row of s_cms_static, null for a new page
     * @param array<int, string>        $groups  id => key of all groups
     * @param list<int>                 $shopIds all shops
     *
     * @return array{values: array<string, string|int|bool|null>, attributes: mixed, errors: list<array{field: string, code: string}>} values by column
     */
    public static function check(array $body, ?array $stored, array $groups, array $shopIds): array
    {
        $values = [];
        $errors = [];
        foreach ($body as $name => $value) {
            $name = (string) $name;
            if ($name === 'attributes') {
                continue;
            }
            $result = match (true) {
                isset(self::TEXTS[$name]) => self::text($name, $value, $stored),
                $name === 'active' => \is_bool($value) ? ['active' => $value] : 'type',
                $name === 'position' => \is_int($value) ? ($value >= 0 && $value <= self::MAX_POSITION ? ['position' => $value] : 'invalid') : 'type',
                // Existence and circles need the other pages, see PageWriter
                $name === 'parentId' => $value === null || \is_int($value) && $value > 0 ? ['parentID' => (int) $value] : 'type',
                $name === 'groupIds' => self::groups($value, $stored, $groups),
                $name === 'shopIds' => self::shops($value, $stored, $shopIds),
                $name === 'templates' => self::templates($value, $stored, $errors),
                default => 'unknown',
            };
            if (\is_string($result)) {
                $errors[] = ['field' => $name, 'code' => $result];
            } else {
                $values += $result;
            }
        }
        if ($stored === null) {
            foreach (['name', 'groupIds'] as $name) {
                if (!\array_key_exists($name, $body)) {
                    $errors[] = ['field' => $name, 'code' => 'required'];
                }
            }
        }

        return ['values' => $values, 'attributes' => $body['attributes'] ?? [], 'errors' => $errors];
    }

    /**
     * Keys of the groups of a page.
     *
     * @return list<string>
     */
    public static function keys(string $grouping): array
    {
        return array_values(array_unique(array_filter(explode('|', $grouping), static fn (string $key): bool => $key !== '')));
    }

    /**
     * Ids of the shops a page is limited to; none: every shop.
     *
     * @return list<int>
     */
    public static function shopIds(?string $stored): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter(explode('|', (string) $stored), ctype_digit(...)))));
    }

    /**
     * An address the shop may write into href and redirect to: a web address, mailto:, tel: or a path of the shop
     * ("/impressum", "shopware.php?sViewport=ticket&sFid=5"), but no script and nothing that ends the attribute.
     */
    public static function isLink(string $value): bool
    {
        if (preg_match('/[\s<>"\'`\\\\{}\x00-\x1f]/u', $value) !== 0) {
            return false;
        }
        if (preg_match('~^([a-z][a-z0-9+.-]*):~i', $value, $scheme) !== 1) {
            return true;
        }

        return match (strtolower($scheme[1])) {
            'http', 'https' => (string) parse_url($value, PHP_URL_HOST) !== '',
            'mailto', 'tel' => \strlen($value) > \strlen($scheme[0]),
            default => false,
        };
    }

    /**
     * @param array<string, mixed>|null $stored
     *
     * @return array<string, string>|string values or the code of the error
     */
    private static function text(string $name, mixed $value, ?array $stored): array|string
    {
        if ($value !== null && !\is_string($value)) {
            return 'type';
        }
        [$column, $maxLength] = self::TEXTS[$name];
        $text = $name === 'html' ? (string) $value : trim(str_replace("\r\n", "\n", (string) $value));
        if ($stored !== null && (string) $value === (string) $stored[$column]) {
            return [$column => (string) $value];
        }
        if (mb_strlen($text) > $maxLength) {
            return 'length';
        }

        return match (true) {
            $name === 'name' && $text === '' => 'required',
            $name === 'link' && !self::isLink($text) => 'invalid',
            $name === 'target' && $text !== '' && preg_match('/^[A-Za-z0-9_-]+$/D', $text) !== 1 => 'invalid',
            default => [$column => $text],
        };
    }

    /**
     * Keys without a group (e.g. of a plugin that was removed) stay with the page.
     *
     * @param array<string, mixed>|null $stored
     * @param array<int, string>        $groups
     *
     * @return array<string, string>|string
     */
    private static function groups(mixed $value, ?array $stored, array $groups): array|string
    {
        $ids = self::ids($value);
        if ($ids === null) {
            return 'type';
        }
        $known = [];
        foreach ($ids as $id) {
            if (!isset($groups[$id])) {
                return 'not_found';
            }
            $known[] = $groups[$id];
        }
        $before = self::keys((string) ($stored['grouping'] ?? ''));
        $keys = array_values(array_filter($before, static fn (string $key): bool => \in_array($key, $known, true) || !\in_array($key, $groups, true)));
        $keys = array_values(array_unique([...$keys, ...$known]));
        $grouping = implode('|', $keys);
        if ($keys === $before) {
            return ['grouping' => (string) ($stored['grouping'] ?? '')];
        }
        if ($known === []) {
            return 'required';
        }

        return mb_strlen($grouping) > self::MAX_GROUPING ? 'length' : ['grouping' => $grouping];
    }

    /**
     * @param array<string, mixed>|null $stored
     * @param list<int>                 $shopIds
     *
     * @return array<string, string|null>|string
     */
    private static function shops(mixed $value, ?array $stored, array $shopIds): array|string
    {
        $ids = self::ids($value);
        if ($ids === null) {
            return 'type';
        }
        $before = self::shopIds($stored !== null ? (string) $stored['shop_ids'] : null);
        if (array_diff($ids, $shopIds, $before) !== []) {
            return 'not_found';
        }
        $column = $ids === [] ? null : '|' . implode('|', $ids) . '|';

        return mb_strlen((string) $column) > 255 ? 'length' : ['shop_ids' => $column];
    }

    /**
     * Three pairs of a template and the variable that takes its output.
     *
     * @param array<string, mixed>|null                $stored
     * @param list<array{field: string, code: string}> $errors
     *
     * @return array<string, string>|string
     */
    private static function templates(mixed $value, ?array $stored, array &$errors): array|string
    {
        if (!\is_array($value) || !array_is_list($value) || \count($value) !== self::TEMPLATES) {
            return 'type';
        }
        $values = [];
        foreach ($value as $index => $pair) {
            $number = $index + 1;
            $variable = \is_array($pair) ? $pair['variable'] ?? null : false;
            $path = \is_array($pair) ? $pair['path'] ?? null : false;
            if ($variable !== null && !\is_string($variable) || $path !== null && !\is_string($path)) {
                $errors[] = ['field' => 'templates.' . $index, 'code' => 'type'];
                continue;
            }
            $variable = trim((string) $variable);
            $path = trim((string) $path);
            if ($stored === null || $variable !== $stored['tpl' . $number . 'variable'] || $path !== $stored['tpl' . $number . 'path']) {
                $wrong = [
                    'variable' => self::templateError($variable, $path, '/^[A-Za-z_][A-Za-z0-9_]*$/D'),
                    // Only a file of the theme, no other Smarty resource such as "string:"
                    'path' => self::templateError($path, $variable, '~^(?!/)(?!.*\.\.)[A-Za-z0-9_./-]+\.tpl$~D'),
                ];
                foreach (array_filter($wrong) as $field => $code) {
                    $errors[] = ['field' => 'templates.' . $index . '.' . $field, 'code' => $code];
                }
            }
            $values['tpl' . $number . 'variable'] = $variable;
            $values['tpl' . $number . 'path'] = $path;
        }

        return $values;
    }

    private static function templateError(string $value, string $partner, string $pattern): ?string
    {
        return match (true) {
            $value === '' => $partner !== '' ? 'required' : null,
            mb_strlen($value) > 255 => 'length',
            preg_match($pattern, $value) !== 1 => 'invalid',
            default => null,
        };
    }

    /**
     * @return list<int>|null
     */
    private static function ids(mixed $value): ?array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            return null;
        }
        foreach ($value as $id) {
            if (!\is_int($id) || $id < 1) {
                return null;
            }
        }

        return array_values(array_unique($value));
    }
}
