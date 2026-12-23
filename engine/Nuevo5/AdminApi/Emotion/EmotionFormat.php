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

namespace Nuevo5\AdminApi\Emotion;

use DateTimeImmutable;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\Components\Emotion\AutofillConfig;

/**
 * Turns the stored rows of a shopping world into the format of the Admin API. Without database, so that the example
 * tests/Unit/AdminApi/Emotion/fixtures/emotion.json is checked against it.
 *
 * @phpstan-type Row array<string, mixed>
 * @phpstan-type Fields array<int, array{name: string, xType: string, json: bool, position: int|null}>
 * @phpstan-type Raw array{emotion: Row, elements: list<Row>, viewports: list<Row>, values: list<Row>, categoryIds: list<int>, shopIds: list<int>, attributes: Row, xTypes: array<int, string>, fields: Fields}
 */
final class EmotionFormat
{
    /**
     * Views by the name in s_emotion_element_viewports, from wide to narrow: number in s_emotion.device and width of
     * the window in pixels from which the shop uses the view.
     */
    public const DEVICES = [
        'xl' => ['id' => 0, 'minWidth' => 1260],
        'l' => ['id' => 1, 'minWidth' => 1024],
        'm' => ['id' => 2, 'minWidth' => 768],
        's' => ['id' => 3, 'minWidth' => 480],
        'xs' => ['id' => 4, 'minWidth' => 0],
    ];

    /**
     * Columns of s_emotion that change without a change of the shopping world
     */
    private const NOT_CONTENT = ['userID', 'modified', 'preview_id', 'preview_secret'];

    /**
     * Settings and elements; what other tables add (free text fields, children, addresses, media) comes from the reader.
     *
     * @param Raw                   $raw
     * @param array<int, list<int>> $translatedShops shops with a translation by id of the element
     *
     * @return array{id: int, changed: string, modifiedAt: string|null, createdAt: string|null, settings: array<string, mixed>, autofill: array<string, mixed>|null, elements: list<array<string, mixed>>}
     */
    public static function present(array $raw, array $translatedShops = []): array
    {
        $row = $raw['emotion'];

        return [
            'id' => (int) $row['id'],
            'changed' => self::fingerprint($raw),
            'modifiedAt' => self::time($row['modified']),
            'createdAt' => self::time($row['create_date']),
            'settings' => [
                'name' => (string) $row['name'],
                'active' => (bool) $row['active'],
                'position' => (int) $row['position'],
                'landingPage' => (bool) $row['is_landingpage'],
                'parentId' => (int) $row['parent_id'] ?: null,
                'categoryIds' => $raw['categoryIds'],
                'shopIds' => $raw['shopIds'],
                'showListing' => (bool) $row['show_listing'],
                'listingVisibility' => (string) $row['listing_visibility'],
                'validFrom' => self::time($row['valid_from']),
                'validTo' => self::time($row['valid_to']),
                'devices' => self::numbers($row['device']),
                'customerStreamIds' => self::ids($row['customer_stream_ids']),
                'replacementIds' => self::ids($row['replacement']),
                'seoTitle' => (string) $row['seo_title'],
                'seoKeywords' => (string) $row['seo_keywords'],
                'seoDescription' => (string) $row['seo_description'],
                'mode' => (string) $row['mode'],
                'templateId' => (int) $row['template_id'] ?: null,
                'fullscreen' => (bool) $row['fullscreen'],
                'cols' => (int) $row['cols'],
                'rows' => (int) $row['rows'],
                'cellSpacing' => (int) $row['cell_spacing'],
                'cellHeight' => (int) $row['cell_height'],
                'articleHeight' => (int) $row['article_height'],
            ],
            // Null also for settings that cannot be read, which count as "off"
            'autofill' => AutofillConfig::fromJson(self::text($row['autofill'] ?? null))?->toArray(),
            'elements' => self::elements($raw, $translatedShops),
        ];
    }

    /**
     * Fingerprint of everything that belongs to the shopping world, also of columns this class does not know. An empty
     * value counts like a missing one: a translation creates missing rows.
     *
     * @param Raw $raw
     */
    public static function fingerprint(array $raw): string
    {
        $fields = $raw['fields'];

        return ChangeGuard::fingerprint([
            'emotion' => self::texts(array_diff_key($raw['emotion'], array_flip(self::NOT_CONTENT))),
            'elements' => array_map(self::texts(...), $raw['elements']),
            'viewports' => array_map(self::texts(...), $raw['viewports']),
            'values' => array_map(self::texts(...), array_values(array_filter(
                $raw['values'],
                static fn (array $row): bool => !EmotionValues::isEmpty(self::text($row['value']), $fields[(int) $row['fieldID']]['json'] ?? false)
            ))),
            'categoryIds' => $raw['categoryIds'],
            'shopIds' => $raw['shopIds'],
            'attributes' => array_filter(
                self::texts(array_diff_key($raw['attributes'], ['id' => true, 'emotionID' => true])),
                static fn (?string $value): bool => $value !== null
            ),
        ]);
    }

    /**
     * Paths of the media the elements show, as stored.
     *
     * @param Raw          $raw
     * @param list<string> $mediaTypes form fields (x_type) whose value is the path of a medium
     *
     * @return list<string>
     */
    public static function mediaPaths(array $raw, array $mediaTypes): array
    {
        $paths = [];
        foreach ($raw['values'] as $row) {
            $field = $raw['fields'][(int) $row['fieldID']] ?? null;
            if ($field !== null) {
                $value = EmotionValues::present(self::text($row['value']), $field['json'])['value'];
                $paths = [...$paths, ...EmotionValues::mediaPaths($value, \in_array($field['xType'], $mediaTypes, true))];
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Ids of a stored list ("|1|2|").
     *
     * @return list<int>
     */
    public static function ids(mixed $stored): array
    {
        return array_values(array_filter(self::numbers($stored), static fn (int $id): bool => $id > 0));
    }

    /**
     * Views of a stored list ("0,1,2"). The view 0 counts.
     *
     * @return list<int>
     */
    public static function numbers(mixed $stored): array
    {
        $parts = preg_split('/[|,]/', (string) self::text($stored)) ?: [];

        return array_values(array_unique(array_map(intval(...), array_filter(array_map(trim(...), $parts), ctype_digit(...)))));
    }

    /**
     * @param Row $row of s_emotion_element_viewports
     *
     * @return array{startRow: int, startCol: int, endRow: int, endCol: int, visible: bool}
     */
    public static function view(array $row): array
    {
        return self::position($row) + ['visible' => (bool) $row['visible']];
    }

    /**
     * @param Row $row of s_emotion_element or s_emotion_element_viewports
     *
     * @return array{startRow: int, startCol: int, endRow: int, endCol: int}
     */
    public static function position(array $row): array
    {
        return ['startRow' => (int) $row['start_row'], 'startCol' => (int) $row['start_col'], 'endRow' => (int) $row['end_row'], 'endCol' => (int) $row['end_col']];
    }

    /**
     * @param Raw                   $raw
     * @param array<int, list<int>> $translatedShops
     *
     * @return list<array<string, mixed>>
     */
    private static function elements(array $raw, array $translatedShops): array
    {
        $viewports = [];
        foreach ($raw['viewports'] as $row) {
            // Two rows of the same view cannot be shown: the first one applies
            $viewports[(int) $row['elementID']][(string) $row['alias']] ??= self::view($row);
        }
        $values = [];
        $unknown = [];
        foreach ($raw['values'] as $row) {
            $elementId = (int) $row['elementID'];
            $fieldId = (int) $row['fieldID'];
            $field = $raw['fields'][$fieldId] ?? null;
            if ($field === null) {
                $unknown[$elementId] = ($unknown[$elementId] ?? 0) + 1;
                continue;
            }
            // The shop reads the values by name, the last row wins
            $values[$elementId][$field['name']] = [
                'order' => [$field['position'] ?? -1, $fieldId],
                'value' => ['fieldId' => $fieldId, 'name' => $field['name']] + EmotionValues::present(self::text($row['value']), $field['json']),
            ];
        }

        $elements = $raw['elements'];
        usort($elements, static fn (array $a, array $b): int => [(int) $a['start_row'], (int) $a['start_col'], (int) $a['id']] <=> [(int) $b['start_row'], (int) $b['start_col'], (int) $b['id']]);

        return array_map(static function (array $row) use ($raw, $viewports, $values, $unknown, $translatedShops): array {
            $id = (int) $row['id'];
            $own = array_values($values[$id] ?? []);
            usort($own, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

            return [
                'id' => $id,
                'componentId' => (int) $row['componentID'],
                'xType' => $raw['xTypes'][(int) $row['componentID']] ?? null,
                'cssClass' => self::text($row['css_class']),
                'position' => self::position($row),
                'viewports' => (object) ($viewports[$id] ?? []),
                'values' => array_column($own, 'value'),
                'unknownValues' => $unknown[$id] ?? 0,
                'translatedShopIds' => $translatedShops[$id] ?? [],
            ];
        }, $elements);
    }

    private static function time(mixed $stored): ?string
    {
        $text = (string) self::text($stored);

        return $text === '' || str_starts_with($text, '0000') ? null : (new DateTimeImmutable($text))->format(\DATE_ATOM);
    }

    private static function text(mixed $value): ?string
    {
        return \is_scalar($value) ? (string) $value : null;
    }

    /**
     * Same fingerprint whatever types the driver returns.
     *
     * @param Row $row
     *
     * @return array<string, string|null>
     */
    private static function texts(array $row): array
    {
        return array_map(self::text(...), $row);
    }
}
