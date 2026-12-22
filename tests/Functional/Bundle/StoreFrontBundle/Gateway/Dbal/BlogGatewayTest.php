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

namespace Shopware\Tests\Functional\Bundle\StoreFrontBundle\Gateway\Dbal;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StoreFrontBundle\Gateway\BlogGatewayInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class BlogGatewayTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testProductNumbersBelongToTheAssignedArticles(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        // An article whose ID is at the same time the ID of a variant of another article
        $article = $connection->fetchAssociative(
            'SELECT article.id, main.ordernumber, other.ordernumber AS other
             FROM s_articles article
             INNER JOIN s_articles_details main ON main.id = article.main_detail_id
             INNER JOIN s_articles_details other ON other.id = article.id
             WHERE main.id <> article.id AND other.articleID <> article.id
             ORDER BY article.id LIMIT 1'
        );
        static::assertIsArray($article);
        static::assertNotSame($article['other'], $article['ordernumber']);

        $connection->delete('s_blog_assigned_articles', ['blog_id' => 3]);
        $connection->insert('s_blog_assigned_articles', ['blog_id' => 3, 'article_id' => (int) $article['id']]);

        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);
        $blogs = $this->getContainer()->get(BlogGatewayInterface::class)->getList([3], $context);

        static::assertSame([$article['ordernumber']], $blogs[3]->getProductNumbers());
    }
}
