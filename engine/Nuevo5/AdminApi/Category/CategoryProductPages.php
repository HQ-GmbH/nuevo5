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

namespace Nuevo5\AdminApi\Category;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Shopware\Bundle\ESIndexingBundle\BacklogProcessorInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\Backlog;
use Shopware\Bundle\ESIndexingBundle\Subscriber\ORMBacklogSubscriber;

/**
 * What the shop has to renew when articles are assigned to categories or sorted by hand: the articles in the search
 * index, which holds their categories and positions, and the pages of the categories in the HTTP cache. Call it
 * after the commit.
 */
class CategoryProductPages
{
    private const CHUNK = 1000;

    /**
     * @param Closure(): BacklogProcessorInterface $backlog
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly CategoryPaths $paths,
        private readonly ContentRefresh $refresh,
        private readonly Closure $backlog,
        private readonly bool $searchIndex,
        private readonly bool $writeBacklog,
    ) {
    }

    /**
     * @param list<int> $articleIds
     */
    public function index(array $articleIds): void
    {
        if (!$this->searchIndex || !$this->writeBacklog) {
            return;
        }
        foreach (array_chunk(array_values(array_unique($articleIds)), self::CHUNK) as $chunk) {
            ($this->backlog)()->add(array_map(static fn (int $id): Backlog => new Backlog(ORMBacklogSubscriber::EVENT_ARTICLE_UPDATED, ['id' => $id]), $chunk));
        }
    }

    /**
     * All articles assigned to the categories.
     *
     * @param list<int> $categoryIds
     */
    public function indexAssigned(array $categoryIds): void
    {
        if (!$this->searchIndex || !$this->writeBacklog) {
            return;
        }
        $after = 0;
        do {
            $ids = array_map('intval', $this->connection->fetchFirstColumn(
                'SELECT DISTINCT articleID FROM s_articles_categories WHERE categoryID IN (?) AND articleID > ' . $after . ' ORDER BY articleID LIMIT ' . self::CHUNK,
                [$categoryIds],
                [ArrayParameterType::INTEGER]
            ));
            $this->index($ids);
            $after = $ids !== [] ? max($ids) : 0;
        } while (\count($ids) === self::CHUNK);
    }

    /**
     * The category and all categories above it, as they show its articles as well.
     */
    public function categories(int $categoryId): void
    {
        foreach ([$categoryId, ...$this->paths->ancestors($categoryId)] as $id) {
            $this->refresh->category($id);
        }
    }

    /**
     * @param list<int> $articleIds
     */
    public function articles(array $articleIds): void
    {
        $this->index($articleIds);
        // The page of an article names its category
        $this->refresh->articles($articleIds);
    }
}
