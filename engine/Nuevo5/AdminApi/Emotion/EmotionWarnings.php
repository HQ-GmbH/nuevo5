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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * What a saved shopping world will not show as expected. Nothing of it prevents saving.
 *
 * @phpstan-import-type Raw from EmotionFormat
 * @phpstan-import-type Component from EmotionInput
 */
final class EmotionWarnings
{
    private const MAX_NAMED = 20;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param Raw                   $raw
     * @param array<int, Component> $components by id
     *
     * @return list<array<string, mixed>>
     */
    public function find(array $raw, array $components): array
    {
        $presented = EmotionFormat::present($raw);
        $settings = $presented['settings'];
        $warnings = [];
        if ($settings['landingPage'] === true) {
            if ($settings['parentId'] === null && $settings['shopIds'] === []) {
                $warnings[] = ['code' => 'no_shop'];
            }
            if ($settings['parentId'] !== null
                && $this->connection->fetchOne('SELECT 1 FROM s_emotion WHERE id = ? AND active = 1 AND is_landingpage = 1 AND preview_id IS NULL', [$settings['parentId']]) === false
            ) {
                $warnings[] = ['code' => 'parent_inactive'];
            }
        } else {
            if ($settings['replacementIds'] !== [] && $settings['customerStreamIds'] === []) {
                $warnings[] = ['code' => 'replacement_without_streams'];
            }
            // The shop then shows the shopping world to nobody
            if ($raw['emotion']['customer_stream_ids'] !== null && !$this->hasStream($settings['customerStreamIds'])) {
                $warnings[] = ['code' => $settings['customerStreamIds'] === [] ? 'stream_list_empty' : 'stream_missing'];
            }
            $others = $settings['active'] === true ? $this->sameCategoryAndDevice($raw) : [];
            if ($others !== []) {
                $warnings[] = ['code' => 'same_category_device', 'emotions' => $others];
            }
        }
        $outside = EmotionGrid::outside(EmotionInput::grid($settings, EmotionInput::places($presented['elements'], $components)));
        if ($outside !== []) {
            $warnings[] = ['code' => 'outside_grid', 'elementIds' => array_map(static fn (int|string $key): int => (int) substr((string) $key, 1), $outside)];
        }
        foreach ($presented['elements'] as $element) {
            $fields = self::missing($element, $components[$element['componentId']] ?? null);
            if ($fields !== []) {
                $warnings[] = ['code' => 'value_missing', 'elementIds' => [$element['id']], 'fields' => $fields];
            }
        }

        return $warnings;
    }

    /**
     * Names of the required fields without a value.
     *
     * @param array<string, mixed> $element
     * @param Component|null       $component
     *
     * @return list<string>
     */
    private static function missing(array $element, ?array $component): array
    {
        $forms = array_values(array_filter(array_column($component['fields'] ?? [], 'form')));
        $values = array_column($element['values'], 'value', 'name');

        return $forms === [] ? [] : array_values(array_unique(EmotionFieldMapper::missing(EmotionFieldMapper::resolve($forms, $values), $values)));
    }

    /**
     * @param list<int> $ids
     */
    private function hasStream(array $ids): bool
    {
        return $ids !== [] && $this->connection->fetchOne('SELECT 1 FROM s_customer_streams WHERE id IN (?) LIMIT 1', [$ids], [ArrayParameterType::INTEGER]) !== false;
    }

    /**
     * Other active shopping worlds a customer would see at the same time in the same place.
     *
     * @param Raw $raw
     *
     * @return list<array{id: int, name: string}>
     */
    private function sameCategoryAndDevice(array $raw): array
    {
        if ($raw['categoryIds'] === []) {
            return [];
        }
        $own = $raw['emotion'];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.id, e.name, e.device, e.customer_stream_ids, e.valid_from, e.valid_to, GROUP_CONCAT(DISTINCT s.shop_id) AS shop_ids
             FROM s_emotion e
             INNER JOIN s_emotion_categories c ON c.emotion_id = e.id AND c.category_id IN (:categories)
             LEFT JOIN s_emotion_shops s ON s.emotion_id = e.id
             WHERE e.id <> :id AND e.active = 1 AND e.is_landingpage = 0 AND e.preview_id IS NULL AND (e.valid_to IS NULL OR e.valid_to >= NOW())
             GROUP BY e.id ORDER BY e.`position`, e.id',
            ['categories' => $raw['categoryIds'], 'id' => (int) $own['id']],
            ['categories' => ArrayParameterType::INTEGER]
        );
        $found = [];
        foreach ($rows as $row) {
            if (array_intersect(EmotionFormat::numbers($own['device']), EmotionFormat::numbers($row['device'])) !== []
                && self::meet($raw['shopIds'], EmotionFormat::ids($row['shop_ids']))
                && self::meetStreams(EmotionFormat::ids($own['customer_stream_ids']), EmotionFormat::ids($row['customer_stream_ids']))
                && self::overlap($own, $row)
            ) {
                $found[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
            }
        }

        return \array_slice($found, 0, self::MAX_NAMED);
    }

    /**
     * No shops means every shop.
     *
     * @param list<int> $a
     * @param list<int> $b
     */
    private static function meet(array $a, array $b): bool
    {
        return $a === [] || $b === [] || array_intersect($a, $b) !== [];
    }

    /**
     * One for certain customers next to one for all is intended.
     *
     * @param list<int> $a
     * @param list<int> $b
     */
    private static function meetStreams(array $a, array $b): bool
    {
        return ($a === [] && $b === []) || array_intersect($a, $b) !== [];
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function overlap(array $a, array $b): bool
    {
        return ($a['valid_from'] === null || $b['valid_to'] === null || (string) $a['valid_from'] <= (string) $b['valid_to'])
            && ($b['valid_from'] === null || $a['valid_to'] === null || (string) $b['valid_from'] <= (string) $a['valid_to']);
    }
}
