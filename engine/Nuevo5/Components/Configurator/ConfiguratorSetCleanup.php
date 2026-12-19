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

namespace Nuevo5\Components\Configurator;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Shopware\Models\Article\Configurator\Set;

/**
 * Configurator sets that belong to no article any more. Shopware 5 created one set per article with variants
 * ("Set-<number>", not public) but left it in the database when the article was deleted; such a set keeps its
 * groups and options "in use" (s_article_configurator_set_group_relations / _option_relations), so they cannot be
 * deleted. Public sets are templates chosen in the classic article module and always stay.
 *
 * Since 19.12.2026 {@see ConfiguratorSetSubscriber} removes the set together with its last article; this class
 * finds and removes the remains of earlier deletions (console command nuevo5:configurator:cleanup).
 */
class ConfiguratorSetCleanup
{
    public function __construct(
        private readonly Connection $connection,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Ids of the given sets that an article other than the excluded ones still uses.
     *
     * @param list<int> $setIds
     * @param list<int> $excludedArticleIds
     *
     * @return array<int, true>
     */
    public static function usedSetIds(Connection $connection, array $setIds, array $excludedArticleIds): array
    {
        if ($setIds === []) {
            return [];
        }

        /** @var list<int|string> $rows */
        $rows = $connection->fetchFirstColumn(
            'SELECT DISTINCT configurator_set_id FROM s_articles WHERE configurator_set_id IN (:sets) AND id NOT IN (:articles)',
            // id NOT IN () is invalid SQL: 0 is never an article id
            ['sets' => $setIds, 'articles' => $excludedArticleIds === [] ? [0] : $excludedArticleIds],
            ['sets' => ArrayParameterType::INTEGER, 'articles' => ArrayParameterType::INTEGER]
        );

        $used = [];
        foreach ($rows as $id) {
            $used[(int) $id] = true;
        }

        return $used;
    }

    /**
     * Sets that are not public and that no article uses, ordered by id.
     *
     * @return list<array{id: int, name: string}>
     */
    public function findOrphans(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.name FROM s_article_configurator_sets s
             WHERE s.public = 0 AND NOT EXISTS (SELECT 1 FROM s_articles a WHERE a.configurator_set_id = s.id)
             ORDER BY s.id'
        );

        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
            $rows
        );
    }

    /**
     * Removes the orphaned sets through the models (with their group and option relations, dependencies and price
     * surcharges); the groups and options themselves stay. Returns the number of removed sets.
     */
    public function removeOrphans(): int
    {
        $removed = 0;
        foreach ($this->findOrphans() as $orphan) {
            $set = $this->entityManager->find(Set::class, $orphan['id']);
            if ($set instanceof Set) {
                $this->entityManager->remove($set);
                ++$removed;
            }
        }
        if ($removed > 0) {
            $this->entityManager->flush();
        }

        return $removed;
    }
}
