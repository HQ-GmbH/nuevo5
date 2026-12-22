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

use Doctrine\DBAL\Connection;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article;
use Shopware\Models\Category\Category;

/**
 * Moves the articles of a category into its first subcategory, as the category module always did: articles belong to
 * the categories at the end of the tree. Through the models, so that the listeners of the core and of plugins run.
 */
class CategoryArticles
{
    public function __construct(private readonly Connection $connection, private readonly ModelManager $models)
    {
    }

    public function count(int $categoryId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_categories WHERE categoryID = ?', [$categoryId]);
    }

    /**
     * @param int $after articles up to this id are done
     *
     * @return list<int> ids of the articles worked on, sorted
     */
    public function take(int $from, int $to, int $after, int $limit): array
    {
        $ids = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT articleID FROM s_articles_categories WHERE categoryID = ? AND articleID > ? ORDER BY articleID LIMIT ' . max(1, $limit),
            [$from, $after]
        ));
        $source = $this->models->find(Category::class, $from);
        $target = $this->models->find(Category::class, $to);
        if ($ids === [] || !$source instanceof Category || !$target instanceof Category) {
            return [];
        }
        foreach ($this->models->getRepository(Article::class)->findBy(['id' => $ids]) as $article) {
            if ($article instanceof Article) {
                $article->removeCategory($source);
                $article->addCategory($target);
            }
        }
        $this->models->flush();

        return $ids;
    }
}
