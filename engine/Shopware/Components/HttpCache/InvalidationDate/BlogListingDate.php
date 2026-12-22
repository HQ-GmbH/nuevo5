<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\HttpCache\InvalidationDate;

use Doctrine\DBAL\Connection;
use Enlight_Controller_Request_Request as Request;

class BlogListingDate implements InvalidationDateInterface
{
    use InvalidationDateTrait;

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var string
     */
    private $route;

    /**
     * @param string $route
     */
    public function __construct(Connection $connection, $route = 'frontend/blog/index')
    {
        $this->connection = $connection;
        $this->route = $route;
    }

    /**
     * {@inheritdoc}
     */
    public function getInvalidationDate(Request $request)
    {
        $categoryId = (int) $request->getParam('sCategory');
        $displayDates = $this->getQuery($categoryId)->executeQuery()->fetchAllAssociative();

        $dates = array_column($displayDates, 'display_date');

        return $this->getMostRecentDate($dates);
    }

    /**
     * {@inheritdoc}
     */
    public function supportsRoute($route)
    {
        return $route === $this->route;
    }

    /**
     * {@inheritdoc}
     */
    private function getQuery($resourceId)
    {
        $query = $this->connection->createQueryBuilder();

        $query->select('display_date')
            ->from('s_blog', 'blog')
            ->innerJoin('blog', 's_categories', 'category', 'category.id = blog.category_id')
            // The listing shows the articles of all categories below as well
            ->where('category.id = :resourceId OR category.path LIKE :path')
            ->andWhere('blog.active = 1')
            ->andWhere('blog.display_date > :now')
            ->orderBy('blog.display_date', 'ASC')
            ->setMaxResults(1)
            ->setParameter('resourceId', $resourceId)
            ->setParameter('path', '%|' . $resourceId . '|%')
            ->setParameter('now', date('Y-m-d H:i:s'));

        return $query;
    }
}
