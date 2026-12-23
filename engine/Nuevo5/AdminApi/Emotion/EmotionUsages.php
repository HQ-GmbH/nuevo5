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
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Usage\LinkSearch;
use Nuevo5\AdminApi\Usage\TableUsageProvider;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;
use Nuevo5\AdminApi\Usage\UsageRule;

/**
 * Where shopping worlds are used: landing pages for other devices, settings such as the page for unknown addresses,
 * customer streams and links. Copies made for the preview do not count.
 */
final class EmotionUsages implements UsageProvider
{
    public const TYPE = 'emotion';

    /**
     * Condition for shopping worlds that replace the one of the parameter for customer streams ("|12|14|")
     */
    public const REPLACES = "CONCAT('|', replacement, '|') LIKE CONCAT('%|', ?, '|%')";

    /**
     * Page for unknown addresses: its choices are special values and landing pages
     */
    private const NOT_FOUND_SETTING = 'PageNotFoundDestination';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordType(): string
    {
        return self::TYPE;
    }

    public function usages(array $ids): array
    {
        $records = new TableUsageProvider($this->connection, self::TYPE, 's_emotion', [
            new UsageRule('emotion', Usage::EFFECT_BLOCKS, 'JOIN s_emotion u ON u.parent_id = r.id AND u.id <> r.id AND u.is_landingpage = 1 AND u.preview_id IS NULL', suggestion: Usage::SUGGEST_REASSIGN),
            new UsageRule('emotion', Usage::EFFECT_RESETS, "JOIN s_emotion u ON CONCAT('|', u.replacement, '|') LIKE CONCAT('%|', r.id, '|%') AND u.id <> r.id AND u.preview_id IS NULL"),
        ]);
        $usages = $records->usages($ids);
        $links = LinkSearch::usages($ids, (new LinkSearch($this->connection, 'emotionId', 'sViewport=campaign&emotionId=', self::TYPE))->find($ids));
        foreach ([$this->settings($ids), $links] as $more) {
            foreach ($more as $id => $found) {
                $usages[$id] = [...($usages[$id] ?? []), ...$found];
            }
        }

        return $usages;
    }

    /**
     * Settings of the core and of plugins whose value is a landing page.
     *
     * @param list<int> $ids
     *
     * @return array<int, list<Usage>>
     */
    private function settings(array $ids): array
    {
        $defaults = [];
        foreach ($this->connection->fetchAllAssociative("SELECT id, name, value, options FROM s_core_config_elements WHERE name = ? OR options LIKE '%landingpage%'", [self::NOT_FOUND_SETTING]) as $element) {
            if ($element['name'] === self::NOT_FOUND_SETTING || self::choosesEmotion($element['options'])) {
                $defaults[(int) $element['id']] = $element['value'];
            }
        }
        if ($defaults === []) {
            return [];
        }
        $found = [];
        $values = $this->connection->fetchAllAssociative('SELECT element_id, shop_id, value FROM s_core_config_values WHERE element_id IN (?)', [array_keys($defaults)], [ArrayParameterType::INTEGER]);
        foreach ($values as $row) {
            foreach (array_intersect($ids, self::chosen($row['value'])) as $id) {
                $found[$id][(int) $row['element_id']] = true;
            }
            // The main shop has its own value, so the default is used nowhere
            if ((int) $row['shop_id'] === 1) {
                unset($defaults[(int) $row['element_id']]);
            }
        }
        foreach ($defaults as $elementId => $default) {
            foreach (array_intersect($ids, self::chosen($default)) as $id) {
                $found[$id][$elementId] = true;
            }
        }

        return array_map(static fn (array $elements): array => [
            new Usage('setting', \count($elements), Usage::EFFECT_BLOCKS, \array_slice(array_keys($elements), 0, Usage::MAX_EXAMPLES), null, Usage::SUGGEST_REASSIGN),
        ], $found);
    }

    private static function choosesEmotion(mixed $options): bool
    {
        $options = \is_string($options) ? @unserialize($options, ['allowed_classes' => false]) : null;
        $store = \is_array($options) ? ($options['store'] ?? null) : null;

        return \is_string($store) && (ConfigFieldMapper::storeEntity($store, $options['valueField'] ?? 'id')['type'] ?? null) === self::TYPE;
    }

    /**
     * IDs in a stored setting, also of one with several values.
     *
     * @return list<int>
     */
    private static function chosen(mixed $stored): array
    {
        $value = \is_string($stored) ? @unserialize($stored, ['allowed_classes' => false]) : null;
        $ids = [];
        foreach (\is_array($value) ? $value : [$value] as $entry) {
            if (\is_int($entry) || (\is_string($entry) && ctype_digit($entry))) {
                $ids[] = (int) $entry;
            }
        }

        return $ids;
    }
}
