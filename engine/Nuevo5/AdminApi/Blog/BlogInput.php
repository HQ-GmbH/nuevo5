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

namespace Nuevo5\AdminApi\Blog;

use DateTimeImmutable;
use Nuevo5\AdminApi\Form\ArticleInput;
use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks the fields of a blog article (docs/admin-api/blog.md). A value equal to the stored one is always accepted, so
 * that an old article can be saved without repairing fields nobody touched.
 */
final class BlogInput
{
    /**
     * Most pictures or products of an article
     */
    public const MAX_RECORDS = 200;

    public const ATTRIBUTE_TABLE = 's_blog_attributes';

    public const MAX_META_DESCRIPTION = 150;

    /**
     * API name => column and longest value
     */
    private const TEXTS = [
        'title' => ['title', 255],
        // 65535 bytes, up to three for each character
        'shortDescription' => ['short_description', 20000],
        'description' => ['description', ArticleInput::MAX_HTML_LENGTH],
        'metaTitle' => ['meta_title', 255],
        'metaKeywords' => ['meta_keywords', 5000],
        'metaDescription' => ['meta_description', self::MAX_META_DESCRIPTION],
    ];

    private const REQUIRED = ['title', 'shortDescription', 'categoryId'];

    private const MAX_TAGS = 100;

    /**
     * @param array<string, mixed>      $body      without "changed" and "force"
     * @param array<string, mixed>|null $stored    row of s_blog, null for a new article
     * @param list<int>                 $shopIds   all shops
     * @param list<string>              $templates ids of the templates to choose from
     *
     * @return array{values: array<string, string|int|bool|null>, tags: list<string>|null, mediaIds: list<int>|null, previewMediaId: int|null, articleIds: list<int>|null, attributes: mixed, errors: list<array{field: string, code: string}>} values by column; lists are null if they were not sent
     */
    public static function check(array $body, ?array $stored, array $shopIds, array $templates): array
    {
        $values = [];
        $errors = [];
        $tags = \array_key_exists('tags', $body) ? self::tags($body['tags']) : null;
        $mediaIds = \array_key_exists('mediaIds', $body) ? self::ids($body['mediaIds']) : null;
        $articleIds = \array_key_exists('articleIds', $body) ? self::ids($body['articleIds']) : null;
        foreach (['tags' => $tags, 'mediaIds' => $mediaIds, 'articleIds' => $articleIds] as $name => $list) {
            if (\is_string($list)) {
                $errors[] = ['field' => $name, 'code' => $list];
            }
        }
        $preview = $body['previewMediaId'] ?? null;
        foreach ($body as $name => $value) {
            $name = (string) $name;
            if (\in_array($name, ['attributes', 'tags', 'mediaIds', 'articleIds'], true)) {
                continue;
            }
            $result = match (true) {
                isset(self::TEXTS[$name]) => self::text($name, $value, $stored),
                $name === 'active' => \is_bool($value) ? ['active' => $value] : 'type',
                // Whether the records exist is checked in BlogWriter
                $name === 'authorId' => $value === null || self::isId($value) ? ['author_id' => $value] : 'type',
                $name === 'categoryId' => $value === null ? 'required' : (self::isId($value) ? ['category_id' => $value] : 'type'),
                $name === 'displayDate' => self::date($value),
                $name === 'template' => self::template($value, $stored, $templates),
                $name === 'shopIds' => self::shops($value, $stored, $shopIds),
                $name === 'previewMediaId' => $value === null || self::isId($value) ? [] : 'type',
                default => 'unknown',
            };
            if (\is_string($result)) {
                $errors[] = ['field' => $name, 'code' => $result];
            } else {
                $values += $result;
            }
        }
        foreach ($stored === null ? self::REQUIRED : [] as $name) {
            if (!\array_key_exists($name, $body)) {
                $errors[] = ['field' => $name, 'code' => 'required'];
            }
        }

        return [
            'values' => $values,
            'tags' => \is_array($tags) ? $tags : null,
            'mediaIds' => \is_array($mediaIds) ? $mediaIds : null,
            'previewMediaId' => \is_int($preview) ? $preview : null,
            'articleIds' => \is_array($articleIds) ? $articleIds : null,
            'attributes' => $body['attributes'] ?? [],
            'errors' => $errors,
        ];
    }

    /**
     * The one picture lists show: the wanted one, else the one marked so far, else the first.
     *
     * @param list<int> $mediaIds all pictures of the article
     * @param list<int> $marked   pictures marked as preview so far; old articles can have none or several
     */
    public static function preview(array $mediaIds, ?int $wanted, array $marked): ?int
    {
        foreach ([$wanted, ...$marked] as $id) {
            if ($id !== null && \in_array($id, $mediaIds, true)) {
                return $id;
            }
        }

        return $mediaIds[0] ?? null;
    }

    /**
     * Ids of the shops an article is limited to; none: every shop.
     *
     * @return list<int>
     */
    public static function shopIds(?string $stored): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter(explode('|', (string) $stored), ctype_digit(...)))));
    }

    /**
     * Templates of the setting "blogdetailtemplates": "file:name;", an empty file is the one of the theme.
     *
     * @return list<array{id: string, name: string}>
     */
    public static function templates(string $setting): array
    {
        $templates = [];
        foreach (explode(';', $setting) as $entry) {
            if (trim($entry) === '') {
                continue;
            }
            [$file, $name] = explode(':', $entry, 2) + [1 => ''];
            $file = trim($file);
            $templates[$file] ??= ['id' => $file, 'name' => trim($name) !== '' ? trim($name) : $file];
        }

        return array_values($templates);
    }

    /**
     * @return list<int>|string values or the code of the error
     */
    public static function ids(mixed $value): array|string
    {
        if (!\is_array($value) || !array_is_list($value) || array_filter($value, static fn (mixed $id): bool => !self::isId($id)) !== []) {
            return 'type';
        }
        $ids = array_values(array_unique($value));

        return \count($ids) > self::MAX_RECORDS ? 'too_many' : $ids;
    }

    /**
     * Tags without spaces around them, empty ones and repetitions. A comma separates tags, as in the Ext JS module.
     *
     * @return list<string>|string values or the code of the error
     */
    private static function tags(mixed $value): array|string
    {
        if (!\is_array($value) || !array_is_list($value)) {
            return 'type';
        }
        $tags = [];
        foreach ($value as $entry) {
            if (!\is_string($entry)) {
                return 'type';
            }
            if (!TranslationStore::isStorable($entry)) {
                return 'characters';
            }
            foreach (explode(',', $entry) as $tag) {
                $tag = trim((string) preg_replace('/\s+/u', ' ', $tag));
                if (mb_strlen($tag) > 255) {
                    return 'length';
                }
                if ($tag !== '') {
                    $tags[mb_strtolower($tag)] ??= $tag;
                }
            }
        }

        return \count($tags) > self::MAX_TAGS ? 'too_many' : array_values($tags);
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
        if ($stored !== null && (string) $value === (string) $stored[$column]) {
            return [$column => (string) $value];
        }
        if ($name === 'description') {
            // The column cannot store characters above U+FFFF such as emojis; in HTML an entity shows the same
            $text = (string) preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', static fn (array $match): string => \sprintf('&#x%X;', mb_ord($match[0], 'UTF-8')), (string) $value);
        } else {
            $text = trim(str_replace("\r\n", "\n", (string) $value));
        }

        return match (true) {
            $text === '' && \in_array($name, self::REQUIRED, true) => 'required',
            mb_strlen($text) > $maxLength => 'length',
            !TranslationStore::isStorable($text) => 'characters',
            default => [$column => $text],
        };
    }

    /**
     * "2026-01-15 08:05", also with seconds or "T".
     *
     * @return array<string, string>|string
     */
    private static function date(mixed $value): array|string
    {
        if ($value === null || $value === '') {
            return 'required';
        }
        if (!\is_string($value)) {
            return 'type';
        }
        if (preg_match('/^([1-9]\d{3}-\d{2}-\d{2})[ T](\d{2}:\d{2})(:\d{2})?$/D', $value, $match) !== 1) {
            return 'invalid';
        }
        $text = $match[1] . ' ' . $match[2] . ($match[3] ?? ':00');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $text);

        return $date !== false && $date->format('Y-m-d H:i:s') === $text ? ['display_date' => $text] : 'invalid';
    }

    /**
     * @param array<string, mixed>|null $stored
     * @param list<string>              $templates
     *
     * @return array<string, string>|string
     */
    private static function template(mixed $value, ?array $stored, array $templates): array|string
    {
        if ($value !== null && !\is_string($value)) {
            return 'type';
        }
        $template = (string) $value;

        return $template === '' || \in_array($template, $templates, true) || $stored !== null && $template === (string) $stored['template'] ? ['template' => $template] : 'not_found';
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
        if (\is_string($ids)) {
            return $ids;
        }
        if (array_diff($ids, $shopIds, self::shopIds($stored !== null ? (string) $stored['shop_ids'] : null)) !== []) {
            return 'not_found';
        }
        // The shop compares with "|1|" and shows an article without shops (null) everywhere
        $column = $ids === [] ? null : '|' . implode('|', $ids) . '|';

        return mb_strlen((string) $column) > 255 ? 'length' : ['shop_ids' => $column];
    }

    private static function isId(mixed $value): bool
    {
        return \is_int($value) && $value > 0;
    }
}
