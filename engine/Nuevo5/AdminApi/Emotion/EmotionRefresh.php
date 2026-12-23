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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;

/**
 * Renews the pages of the shop that show a shopping world after a change: the shopping world itself, the categories that
 * list it and the landing page it belongs to.
 *
 * @phpstan-import-type Raw from EmotionFormat
 *
 * @phpstan-type Pages array{emotions: list<int>, categories: list<int>}
 */
final class EmotionRefresh
{
    /**
     * Columns that only the shopping world itself shows. All others decide where and whether it appears, or the page of
     * the category shows them as well (fullscreen: the look of the link to the articles).
     */
    private const OWN_PAGE = [
        'userID', 'modified', 'create_date', 'seo_title', 'seo_keywords', 'seo_description', 'template_id', 'mode',
        'cols', 'rows', 'cell_spacing', 'cell_height', 'article_height', 'autofill',
    ];

    public function __construct(private readonly Connection $connection, private readonly ContentRefresh $refresh)
    {
    }

    /**
     * The shopping world, the landing page it belongs to and its categories, to read before it is deleted.
     *
     * @return Pages
     */
    public function pages(int $id): array
    {
        $parentId = (int) $this->connection->fetchOne('SELECT parent_id FROM s_emotion WHERE id = ?', [$id]);

        return [
            'emotions' => $parentId > 0 && $parentId !== $id ? [$id, $parentId] : [$id],
            'categories' => array_map(intval(...), $this->connection->fetchFirstColumn('SELECT DISTINCT category_id FROM s_emotion_categories WHERE emotion_id = ?', [$id])),
        ];
    }

    /**
     * Call it after the commit.
     *
     * @param list<Pages> $changes
     */
    public function renew(array $changes): void
    {
        $emotions = array_unique(array_merge(...array_column($changes, 'emotions')));
        $categories = array_unique(array_merge(...array_column($changes, 'categories')));
        if (\count($emotions) + \count($categories) > ContentRefresh::MAX_SINGLE) {
            $this->refresh->everything();

            return;
        }
        array_map($this->refresh->emotion(...), $emotions);
        array_map($this->refresh->category(...), $categories);
    }

    /**
     * Call it after the commit.
     *
     * @param Raw|null $before null for a new shopping world
     * @param Raw      $after
     */
    public function afterSave(?array $before, array $after): void
    {
        $id = (int) $after['emotion']['id'];
        $changed = $before === null ? array_keys($after['emotion']) : array_keys(array_filter(
            $after['emotion'],
            static fn (mixed $value, string $column): bool => (string) $value !== (string) ($before['emotion'][$column] ?? null) || ($value === null) !== (($before['emotion'][$column] ?? null) === null),
            \ARRAY_FILTER_USE_BOTH
        ));
        $isMoved = $before === null || $before['categoryIds'] !== $after['categoryIds'] || $before['shopIds'] !== $after['shopIds'];
        $masters = [];
        foreach ([$before, $after] as $raw) {
            if ($raw !== null && (int) $raw['emotion']['is_landingpage'] === 1) {
                $masters[] = (int) $raw['emotion']['parent_id'] ?: $id;
            }
        }
        $masters = array_values(array_unique($masters));
        $this->renew([[
            'emotions' => [$id, ...$masters],
            'categories' => $isMoved || array_diff($changed, self::OWN_PAGE) !== [] ? [...($before['categoryIds'] ?? []), ...$after['categoryIds']] : [],
        ]]);
        // The address can contain every setting and free text field. Last, because it registers other shops
        if ($isMoved || array_diff($changed, ['userID', 'modified']) !== [] || $before['attributes'] !== $after['attributes']) {
            foreach ($masters as $master) {
                $this->refresh->seo('emotion', $master);
            }
        }
    }
}
