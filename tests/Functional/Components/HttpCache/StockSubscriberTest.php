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

namespace Shopware\Tests\Functional\Components\HttpCache;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\Components\HttpCache\StockSubscriber;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Config;

/**
 * Pages that do not list a hidden closeout product and have to show it again once it is available.
 */
class StockSubscriberTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testPagesOfAReturningProduct(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $variant = $connection->fetchAssociative('SELECT d.id, d.articleID, d.ordernumber FROM s_articles_details d INNER JOIN s_articles_categories_ro c ON c.articleID = d.articleID WHERE d.kind = 1 LIMIT 1');
        static::assertIsArray($variant);
        $connection->update('s_articles_details', ['laststock' => 1, 'minpurchase' => 2], ['id' => (int) $variant['id']]);
        $connection->executeStatement('DELETE FROM s_articles_similar WHERE relatedarticle = ?', [$variant['articleID']]);
        $connection->insert('s_articles_similar', ['articleID' => 900001, 'relatedarticle' => (string) $variant['articleID']]);
        foreach ([900002 => $variant['ordernumber'], 900003 => '|OTHER|' . $variant['ordernumber'] . '|', 900004 => '|OTHER|' . $variant['ordernumber'] . '0|'] as $emotionId => $value) {
            $connection->insert('s_emotion_element', ['emotionID' => $emotionId, 'componentID' => 4, 'start_row' => 1, 'start_col' => 1, 'end_row' => 1, 'end_col' => 1]);
            $connection->insert('s_emotion_element_value', ['emotionID' => $emotionId, 'elementID' => (int) $connection->lastInsertId(), 'componentID' => 4, 'fieldID' => 5, 'value' => $value]);
        }

        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturn(true);
        $subscriber = new StockSubscriber($connection, static::createStub(Enlight_Event_EventManager::class), $config, new NullLogger());

        $cacheIds = $subscriber->pageIdsOfReturningProduct((int) $variant['id'], 1, 2);
        foreach ($connection->fetchFirstColumn('SELECT categoryID FROM s_articles_categories_ro WHERE articleID = ?', [$variant['articleID']]) as $categoryId) {
            static::assertContains('c' . $categoryId, $cacheIds);
        }
        static::assertContains('e900002', $cacheIds);
        static::assertContains('e900003', $cacheIds);
        static::assertNotContains('e900004', $cacheIds);
        static::assertContains('a900001', $cacheIds);

        static::assertSame([], $subscriber->pageIdsOfReturningProduct((int) $variant['id'], 0, 1), 'below the minimum purchase');
        static::assertSame([], $subscriber->pageIdsOfReturningProduct((int) $variant['id'], 2, 5), 'was available before');
    }
}
