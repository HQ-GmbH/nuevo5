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

namespace Shopware\Tests\Functional\Performance;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Dbal\Connection as NuevoConnection;
use Nuevo5\Components\Dbal\ReferenceRows;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StoreFrontBundle\Gateway\CountryGatewayInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ListProductServiceInterface;
use Shopware\Components\Routing\Context;
use Shopware\Components\Routing\Matchers\RewriteMatcher;
use Shopware\Components\SitePageMenu;
use Shopware\Components\Theme\Inheritance;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Limits for the database: how many queries places need that run several times per page, and how many rows they read.
 * The numbers come from the server itself, so queries of every adapter count.
 */
class QueryCountTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(NuevoConnection::class, $this->connection);
        $this->connection->referenceRows()->clear();
    }

    public function testWritesOfAllAdaptersEndTheMemory(): void
    {
        $name = fn (): string => (string) ReferenceRows::fetch($this->connection, 'SELECT countryname FROM s_core_countries WHERE id = ?', [2])[0]['countryname'];
        $name();
        static::assertSame(0, $this->queries($name));

        $this->connection->update('s_core_countries', ['countryname' => 'dbal'], ['id' => 2]);
        static::assertSame('dbal', $name());

        Shopware()->Db()->query('UPDATE s_core_countries SET countryname = ? WHERE id = ?', ['zend', 2]);
        static::assertSame('zend', $name());

        Shopware()->Db()->update('s_core_countries', ['countryname' => 'update'], ['id = ?' => 2]);
        static::assertSame('update', $name());

        $statement = $this->connection->prepare('UPDATE s_core_countries SET countryname = ? WHERE id = 2');
        $statement->bindValue(1, 'prepared');
        static::assertSame('update', $name());
        $statement->executeStatement();
        static::assertSame('prepared', $name());

        // A prepared statement of this adapter tells nothing of its executions: its table is not remembered any more
        $document = fn (): string => (string) ReferenceRows::fetch($this->connection, 'SELECT name FROM s_core_documents WHERE id = ?', [1])[0]['name'];
        $document();
        $prepared = Shopware()->Db()->prepare('UPDATE s_core_documents SET name = ? WHERE id = 1');
        $document();
        $prepared->execute(['zend prepared']);
        static::assertSame('zend prepared', $document());
    }

    public function testRiskRulesOfAllPaymentMethodsNeedOneQuery(): void
    {
        $admin = Shopware()->Modules()->Admin();
        $basket = ['content' => 1, 'AmountNumeric' => 10];
        $this->connection->insert('s_core_rulesets', ['paymentID' => 3, 'rule1' => 'ORDERVALUEMORE', 'value1' => '5', 'rule2' => '', 'value2' => '']);

        $result = [];
        $queries = $this->queries(static function () use ($admin, $basket, &$result): void {
            foreach (range(1, 12) as $paymentId) {
                $result[$paymentId] = $admin->sManageRisks($paymentId, $basket, []);
            }
        });

        static::assertLessThanOrEqual(1, $queries);
        static::assertTrue($result[3]);
        static::assertFalse($result[11]);
    }

    public function testMenuOfShopPagesUsesTheContextOfTheShop(): void
    {
        $this->getContainer()->get(ContextServiceInterface::class)->getShopContext();
        $menu = $this->getContainer()->get(SitePageMenu::class);

        // The pages themselves and the addresses of their links
        static::assertLessThanOrEqual(3, $this->queries(static fn () => $menu->getTree(1, null)));
    }

    public function testThemesOfThePageAreReadOnce(): void
    {
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        static::assertInstanceOf(Shop::class, $shop);
        $inheritance = $this->getContainer()->get(Inheritance::class);
        $template = $shop->getTemplate();
        static::assertInstanceOf(Template::class, $template);
        $inheritance->getTemplateDirectories($template);

        static::assertSame(0, $this->queries(static fn () => $inheritance->getTemplateDirectories($template)));
    }

    public function testFallbackCountryIsTheFirstOneWithDeliveries(): void
    {
        $context = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext();
        $gateway = $this->getContainer()->get(CountryGatewayInterface::class);
        $this->connection->executeStatement('UPDATE s_core_countries SET position = 10, active = 1, allow_shipping = 1');
        $this->connection->update('s_core_countries', ['position' => 1, 'active' => 0], ['id' => 5]);
        $this->connection->update('s_core_countries', ['position' => 2, 'allow_shipping' => 0], ['id' => 7]);
        $this->connection->update('s_core_countries', ['position' => 3], ['id' => 23]);

        static::assertSame(23, $gateway->getFallbackCountry($context)?->getId());
        static::assertSame(0, $this->queries(static fn () => $gateway->getFallbackCountry($context)));

        $this->connection->executeStatement('UPDATE s_core_countries SET active = 0');
        static::assertNull($gateway->getFallbackCountry($context));
    }

    public function testNoQueriesForAnEmptyListOfProducts(): void
    {
        $context = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext();
        $service = $this->getContainer()->get(ListProductServiceInterface::class);
        $products = null;

        static::assertSame(0, $this->queries(static function () use ($service, $context, &$products): void {
            $products = $service->getList([], $context);
        }));
        static::assertSame([], $products);
    }

    public function testAddressIsFoundWithoutReadingAllAddresses(): void
    {
        for ($number = 0; $number < 300; ++$number) {
            $this->connection->insert('s_core_rewrite_urls', ['org_path' => 'sViewport=perf&id=' . $number, 'path' => 'performance-' . $number . '/', 'main' => 1, 'subshopID' => 1]);
        }
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        static::assertInstanceOf(Shop::class, $shop);
        $context = Context::createFromShop($shop, $this->getContainer()->get('config'));
        $matcher = $this->getContainer()->get('shopware.routing.matchers.rewrite_matcher');
        static::assertInstanceOf(RewriteMatcher::class, $matcher);

        $found = null;
        $rows = $this->rowsRead(static function () use ($matcher, $context, &$found): void {
            $found = $matcher->match('/performance-250', $context);
        });
        static::assertIsArray($found);
        static::assertSame('perf', $found['controller']);
        static::assertLessThan(50, $rows);

        static::assertLessThan(50, $this->rowsRead(static fn () => $matcher->match('/account', $context)));
    }

    public function testNumberOfOrdersInTheAccountDoesNotChangeTheNumberOfQueries(): void
    {
        $session = $this->getContainer()->get('session');
        $userBefore = $session->offsetGet('sUserId');
        $this->getContainer()->get(ContextServiceInterface::class)->getShopContext();
        $products = $this->connection->fetchFirstColumn('SELECT ordernumber FROM s_articles_details WHERE active = 1 AND kind = 1 ORDER BY id LIMIT 6');
        $userId = 900001;

        try {
            $session->offsetSet('sUserId', $userId);
            $this->addOrder($userId, 'PERF-1', \array_slice($products, 0, 2));
            $admin = Shopware()->Modules()->Admin();
            $admin->sGetOpenOrderData();
            $one = $this->queries(static fn () => $admin->sGetOpenOrderData());

            $this->addOrder($userId, 'PERF-2', \array_slice($products, 2, 2));
            $this->addOrder($userId, 'PERF-3', \array_slice($products, 4, 2));
            $this->addOrder($userId, 'PERF-4', []);
            $orders = [];
            $several = $this->queries(static function () use ($admin, &$orders): void {
                $orders = $admin->sGetOpenOrderData()['orderData'];
            });
        } finally {
            $session->offsetSet('sUserId', $userBefore);
        }

        static::assertLessThanOrEqual($one + 1, $several);
        $numbers = [];
        foreach ($orders as $order) {
            foreach ($order['details'] ?? [] as $detail) {
                $numbers[$order['ordernumber']][] = $detail['articleordernumber'];
                static::assertSame($detail['articleordernumber'], $detail['article']['ordernumber'] ?? $detail['articleordernumber']);
            }
        }
        ksort($numbers);
        static::assertSame([
            'PERF-1' => \array_slice($products, 0, 2),
            'PERF-2' => \array_slice($products, 2, 2),
            'PERF-3' => \array_slice($products, 4, 2),
        ], $numbers);
    }

    /**
     * @param list<string> $products
     */
    private function addOrder(int $userId, string $number, array $products): void
    {
        $this->connection->insert('s_order', [
            'ordernumber' => $number, 'userID' => $userId, 'invoice_amount' => 10, 'invoice_amount_net' => 8, 'invoice_shipping' => 0, 'invoice_shipping_net' => 0,
            'ordertime' => '2026-01-01 10:00:0' . substr($number, -1), 'status' => 0, 'cleared' => 17, 'paymentID' => 5, 'transactionID' => '', 'comment' => '', 'customercomment' => '',
            'internalcomment' => '', 'net' => 0, 'taxfree' => 0, 'partnerID' => '', 'temporaryID' => '', 'referer' => '', 'trackingcode' => '', 'language' => '1',
            'dispatchID' => 9, 'currency' => 'EUR', 'currencyFactor' => 1, 'subshopID' => 1, 'remote_addr' => '',
        ]);
        $orderId = (int) $this->connection->lastInsertId();
        foreach ($products as $product) {
            $this->connection->insert('s_order_details', [
                'orderID' => $orderId, 'ordernumber' => $number, 'articleID' => 1, 'articleordernumber' => $product, 'price' => 5, 'quantity' => 1, 'name' => $product,
                'status' => 0, 'shipped' => 0, 'shippedgroup' => 0, 'modus' => 0, 'esdarticle' => 0, 'taxID' => 1, 'tax_rate' => 19, 'config' => '',
            ]);
        }
    }

    /**
     * Number of statements the server got from this connection
     */
    private function queries(Closure $run): int
    {
        $before = $this->counters('Questions')['Questions'];
        $run();

        // The question for the number counts as well
        return $this->counters('Questions')['Questions'] - $before - 1;
    }

    private function rowsRead(Closure $run): int
    {
        $before = array_sum($this->counters('Handler_read%'));
        $run();
        $after = array_sum($this->counters('Handler_read%'));

        // The question itself reads its few rows
        return $after - $before;
    }

    /**
     * @return array<string, int>
     */
    private function counters(string $pattern): array
    {
        return array_map('intval', $this->connection->fetchAllKeyValue('SHOW SESSION STATUS LIKE ' . $this->connection->quote($pattern)));
    }
}
