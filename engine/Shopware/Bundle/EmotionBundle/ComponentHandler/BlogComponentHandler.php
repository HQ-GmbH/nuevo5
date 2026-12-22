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

namespace Shopware\Bundle\EmotionBundle\ComponentHandler;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Blog\BlogVisibility;
use Shopware\Bundle\EmotionBundle\Struct\Collection\PrepareDataCollection;
use Shopware\Bundle\EmotionBundle\Struct\Collection\ResolvedDataCollection;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\StoreFrontBundle\Service\BlogServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Blog\Blog;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContext;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

class BlogComponentHandler implements ComponentHandlerInterface
{
    public const COMPONENT_NAME = 'emotion-components-blog';

    private BlogServiceInterface $blogService;

    private Connection $connection;

    public function __construct(BlogServiceInterface $blogService, Connection $connection)
    {
        $this->blogService = $blogService;
        $this->connection = $connection;
    }

    /**
     * @return bool
     */
    public function supports(Element $element)
    {
        return $element->getComponent()->getType() === self::COMPONENT_NAME;
    }

    /**
     * @param ShopContext|ShopContextInterface $context
     */
    public function prepare(PrepareDataCollection $collection, Element $element, ShopContextInterface $context)
    {
    }

    public function handle(ResolvedDataCollection $collection, Element $element, ShopContextInterface $context)
    {
        $numberOfEntries = (int) $element->getConfig()->get('entry_amount');
        $categoryId = (int) $element->getConfig()->get('blog_entry_selection');

        $blogEntries = $this->getRandomBlogEntries($numberOfEntries, $categoryId, $context);

        $element->getData()->set('entries', $blogEntries);
    }

    /**
     * @return Blog[]
     */
    private function getRandomBlogEntries(int $numberOfEntries, int $categoryId, ShopContextInterface $context): array
    {
        $blogIds = $this->findBlogIds($numberOfEntries, $categoryId, $context);

        return $this->blogService->getList($blogIds, $context);
    }

    /**
     * @return array<int>
     */
    private function findBlogIds(int $numberOfEntries, int $categoryId, ShopContextInterface $context): array
    {
        $builder = $this->connection->createQueryBuilder();
        $builder->select('blog.id')
                ->from('s_blog', 'blog')
                ->innerJoin('blog', 's_categories', 'category', 'blog.category_id = category.id')
                ->where('(category.path LIKE :path OR category.id = :categoryId)')
                ->orderBy('blog.display_date', 'DESC')
                ->setMaxResults($numberOfEntries)
                ->setParameter('categoryId', $categoryId)
                ->setParameter('path', '%|' . $categoryId . '|%');
        BlogVisibility::restrict($builder, $context);

        return $builder->executeQuery()->fetchFirstColumn();
    }
}
