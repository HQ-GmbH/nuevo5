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

namespace Shopware\Tests\Functional\PluginSdk;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Enlight_Components_Mail;
use Enlight_Event_EventManager;
use Enlight_Event_Handler_Default;
use Nuevo5\PluginSdk\Internal\ChangeCollector;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Nuevo5\PluginSdk\Internal\OrderStatusChanger;
use Nuevo5\PluginSdk\Internal\OriginStack;
use Nuevo5\PluginSdk\Internal\StockBookings;
use Nuevo5\PluginSdk\Internal\StockChanger;
use Nuevo5\PluginSdk\Order\OrderStatusUpdate;
use Nuevo5\PluginSdk\Order\OrderStatusWriter;
use Nuevo5\PluginSdk\Order\StatusMail;
use Nuevo5\PluginSdk\Stock\StockChange;
use Nuevo5\PluginSdk\Stock\StockLimitException;
use Nuevo5\PluginSdk\Stock\StockWriter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Bundle\EsBackendBundle\BacklogService;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Components\Model\Configuration as ModelConfiguration;
use Shopware\Components\Model\ModelManager;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Zend_Locale;
use Zend_Mail_Transport_Abstract;
use Zend_Mail_Transport_Exception;

/**
 * Stock and status changed over two connections, as two requests do. Another connection only sees what is committed, so
 * these tests run without a transaction and put everything back themselves.
 */
class ParallelWritesTest extends TestCase
{
    use ContainerTrait;

    private const NUMBER = 'n5-parallel-writes';

    private const PLUGIN = 'N5ParallelWrites';

    private Connection $connection;

    private Connection $other;

    private int $variantId;

    private int $orderId;

    /**
     * @var array{int, int, string} order status, payment status, time of the last change
     */
    private array $order;

    private int $lastHistory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        static::assertFalse($this->connection->isTransactionActive());
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $this->other = Db::createDbalConnection($config, new Configuration(), new EventManager(), Db::createPDO($config));
        $this->connection->delete('s_articles_details', ['ordernumber' => self::NUMBER]);
        $this->connection->insert('s_articles_details', ['articleID' => 0, 'ordernumber' => self::NUMBER, 'kind' => 2, 'instock' => 10, 'position' => 0]);
        $this->variantId = (int) $this->connection->lastInsertId();
        $order = $this->connection->fetchAssociative("SELECT id, status, cleared, changed FROM s_order WHERE ordernumber = '20001'");
        static::assertIsArray($order);
        $this->orderId = (int) $order['id'];
        $this->order = [(int) $order['status'], (int) $order['cleared'], (string) $order['changed']];
        $this->lastHistory = (int) $this->connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM s_order_history');
        $this->connection->update('s_order', ['status' => 0, 'cleared' => 17], ['id' => $this->orderId]);
        foreach ([$this->connection, $this->other] as $connection) {
            $connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
        }
        $this->getContainer()->get('models')->clear();
    }

    protected function tearDown(): void
    {
        $this->other->close();
        $this->connection->executeStatement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        $this->connection->delete('s_articles_details', ['id' => $this->variantId]);
        $this->connection->delete(StockBookings::TABLE, ['source' => self::PLUGIN]);
        $this->connection->executeStatement('DELETE FROM s_order_history WHERE orderID = ? AND id > ?', [$this->orderId, $this->lastHistory]);
        $this->connection->update('s_order', ['status' => $this->order[0], 'cleared' => $this->order[1], 'changed' => $this->order[2]], ['id' => $this->orderId]);
        $this->getContainer()->get('models')->clear();
        parent::tearDown();
    }

    public function testStock(): void
    {
        $first = $this->getContainer()->get(StockWriter::class);
        $second = $this->secondWriter();

        // The second request has read the stock before the first one books
        $this->other->beginTransaction();
        static::assertSame(10, (int) $this->other->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$this->variantId]));
        $result = $first->changeById('AcmeOne', $this->variantId, new StockChange(-3, 0));
        static::assertSame([10, 7], [$result->before, $result->after]);
        $result = $second->changeByNumber('AcmeTwo', self::NUMBER, new StockChange(-4, 0));
        static::assertSame([7, 3], [$result->before, $result->after]);

        // Not committed yet: the first request waits
        try {
            $first->changeById('AcmeOne', $this->variantId, new StockChange(-1));
            static::fail('The booking has to wait for the other one.');
        } catch (LockWaitTimeoutException) {
        }
        $this->other->commit();

        // Together they would sell more than there is
        try {
            $first->changeById('AcmeOne', $this->variantId, new StockChange(-4, 0));
            static::fail('Only 3 are left.');
        } catch (StockLimitException $exception) {
            static::assertSame(3, $exception->stock);
        }

        $before = [];
        foreach (range(1, 20) as $number) {
            $writer = $number % 2 === 0 ? $first : $second;
            $before[] = $writer->changeById('Acme', $this->variantId, new StockChange(1))->before;
        }
        static::assertSame(range(3, 22), $before);
        static::assertSame(23, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$this->variantId]));
    }

    /**
     * An external system sends the same booking twice, before the first request has ended.
     */
    public function testBookingWithAKey(): void
    {
        $first = $this->getContainer()->get(StockWriter::class);
        $second = $this->secondWriter();
        $change = new StockChange(-3, 0, 'n5-delivery');

        // The second request has begun and read the table before the first one books
        $this->other->beginTransaction();
        static::assertSame(0, (int) $this->other->fetchOne('SELECT COUNT(*) FROM ' . StockBookings::TABLE . ' WHERE source = ?', [self::PLUGIN]));
        static::assertFalse($first->changeById(self::PLUGIN, $this->variantId, $change)->repeated);
        $result = $second->changeById(self::PLUGIN, $this->variantId, $change);
        static::assertSame([10, 7, true], [$result->before, $result->after, $result->repeated]);
        $this->other->commit();

        // Not committed yet: the same booking waits, whether that one is saved is still open
        foreach ([[false, 'n5-rolled-back'], [true, 'n5-committed']] as [$commit, $key]) {
            $change = new StockChange(-1, 0, $key);
            $this->other->beginTransaction();
            static::assertFalse($second->changeById(self::PLUGIN, $this->variantId, $change)->repeated);
            try {
                $first->changeById(self::PLUGIN, $this->variantId, $change);
                static::fail('The booking has to wait for the other one.');
            } catch (LockWaitTimeoutException) {
            }
            $commit ? $this->other->commit() : $this->other->rollBack();
            static::assertSame($commit, $first->changeById(self::PLUGIN, $this->variantId, $change)->repeated);
        }
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$this->variantId]));
    }

    public function testStatus(): void
    {
        $first = $this->getContainer()->get(OrderStatusWriter::class);
        $container = $this->getContainer();
        $second = new OrderStatusChanger(
            $this->other,
            ModelManager::createInstance($this->other, $container->get(ModelConfiguration::class), $container->get(EventManager::class)),
            $container->get(OriginStack::class),
            static fn () => $container->get('modules'),
            $container,
            new NullLogger()
        );

        // Two equal messages of a payment provider: only one counts, although both have read the old status
        $this->other->beginTransaction();
        static::assertSame(17, (int) $this->other->fetchOne('SELECT cleared FROM s_order WHERE id = ?', [$this->orderId]));
        static::assertTrue($first->change('AcmeOne', $this->orderId, new OrderStatusUpdate(paymentStatusId: 12))->changed());
        static::assertFalse($second->change('AcmeTwo', $this->orderId, new OrderStatusUpdate(paymentStatusId: 12))->changed());

        $result = $second->change('AcmeTwo', $this->orderId, new OrderStatusUpdate(1, 12, 'second'));
        static::assertSame([0, 1, null], [$result->status?->orderFrom, $result->status?->orderTo, $result->status?->paymentFrom]);
        try {
            $first->change('AcmeOne', $this->orderId, new OrderStatusUpdate(2));
            static::fail('The change has to wait for the other one.');
        } catch (LockWaitTimeoutException) {
        }
        $this->other->commit();

        // The order object of the first request is older
        $result = $first->change('AcmeOne', $this->orderId, new OrderStatusUpdate(2));
        static::assertSame([1, 2, 12], [$result->status?->orderFrom, $result->status?->orderTo, $result->paymentStatusId]);
        $history = $this->connection->fetchAllNumeric(
            'SELECT previous_order_status_id, order_status_id, previous_payment_status_id, payment_status_id, comment FROM s_order_history WHERE orderID = ? AND id > ? ORDER BY id',
            [$this->orderId, $this->lastHistory]
        );
        static::assertSame(['0 0 17 12 ', '0 1 12 12 second', '1 2 12 12 '], array_map(static fn (array $row): string => implode(' ', $row), $history));
    }

    public function testMail(): void
    {
        $transport = new class() extends Zend_Mail_Transport_Abstract {
            /**
             * @var list<string>
             */
            public array $delivered = [];

            public bool $broken = false;

            protected function _sendMail(): void
            {
                if ($this->broken) {
                    throw new Zend_Mail_Transport_Exception('550 refused');
                }
                $this->delivered[] = (string) $this->recipients;
            }
        };
        // Right before each mail: registering the shop of the order creates the transport of the shop again
        $container = $this->getContainer();
        $shopOfTheMail = null;
        $listener = new Enlight_Event_Handler_Default('Enlight_Components_Mail_Send', static function () use ($transport, $container, &$shopOfTheMail): void {
            Enlight_Components_Mail::setDefaultTransport($transport);
            $shopOfTheMail = $container->get('shop')->getId();
        });
        $events = $container->get('events');
        $events->registerListener($listener);
        $writer = $this->getContainer()->get(OrderStatusWriter::class);
        try {
            static::assertSame(StatusMail::None, $writer->change('AcmeOne', $this->orderId, new OrderStatusUpdate(1))->mail);
            static::assertSame(StatusMail::Sent, $writer->change('AcmeOne', $this->orderId, new OrderStatusUpdate(2, sendMail: true))->mail);
            static::assertCount(1, $transport->delivered);
            static::assertSame(StatusMail::None, $writer->change('AcmeOne', $this->orderId, new OrderStatusUpdate(2, sendMail: true))->mail);

            // In a transaction of the plugin: after its commit, not at all if it is rolled back
            foreach ([false, true] as $commit) {
                $this->connection->beginTransaction();
                static::assertSame(StatusMail::AfterCommit, $writer->change('AcmeOne', $this->orderId, new OrderStatusUpdate(1, sendMail: true))->mail);
                static::assertCount(1, $transport->delivered);
                $commit ? $this->connection->commit() : $this->connection->rollBack();
                static::assertCount($commit ? 2 : 1, $transport->delivered);
            }

            // Rolled back inside a transaction that is committed: nothing was saved, so no mail
            $this->connection->beginTransaction();
            $this->connection->beginTransaction();
            static::assertSame(StatusMail::AfterCommit, $writer->change('AcmeOne', $this->orderId, new OrderStatusUpdate(3, sendMail: true))->mail);
            $this->connection->rollBack();
            $this->connection->commit();
            static::assertCount(2, $transport->delivered);

            // The status stays
            $transport->broken = true;
            static::assertSame(StatusMail::Failed, $writer->change('AcmeOne', $this->orderId, new OrderStatusUpdate(2, sendMail: true))->mail);
            static::assertSame(2, (int) $this->connection->fetchOne('SELECT status FROM s_order WHERE id = ?', [$this->orderId]));

            // The operator has removed the template
            $template = $this->connection->fetchAssociative("SELECT id, name FROM s_core_config_mails WHERE name = 'sORDERSTATEMAIL1'");
            static::assertIsArray($template);
            $this->connection->update('s_core_config_mails', ['name' => 'n5removed'], ['id' => (int) $template['id']]);
            try {
                static::assertSame(StatusMail::NoTemplate, $writer->change('AcmeOne', $this->orderId, new OrderStatusUpdate(1, sendMail: true))->mail);
            } finally {
                $this->connection->update('s_core_config_mails', ['name' => $template['name']], ['id' => (int) $template['id']]);
            }

            // The order of another shop: its mail is made in that shop, the request goes on in its own
            $transport->broken = false;
            $shop = $container->get('shop');
            $locale = $container->get(Zend_Locale::class)->toString();
            $language = (string) $this->connection->fetchOne('SELECT language FROM s_order WHERE id = ?', [$this->orderId]);
            $this->connection->update('s_order', ['language' => '2'], ['id' => $this->orderId]);
            try {
                static::assertSame(StatusMail::Sent, $writer->change('AcmeOne', $this->orderId, new OrderStatusUpdate(2, sendMail: true))->mail);
            } finally {
                $this->connection->update('s_order', ['language' => $language], ['id' => $this->orderId]);
            }
            static::assertSame(2, $shopOfTheMail);
            static::assertSame($shop, $container->get('shop'));
            static::assertSame($locale, $container->get(Zend_Locale::class)->toString());
        } finally {
            $events->removeListener($listener);
            $this->getContainer()->reset('mailtransport');
            $this->getContainer()->load('mailtransport');
        }
    }

    private function secondWriter(): StockChanger
    {
        $container = $this->getContainer();

        return new StockChanger(
            $this->other,
            new Enlight_Event_EventManager(),
            new ChangeReports($container->get(ChangeCollector::class), $this->other, new NullLogger()),
            $container->get(OriginStack::class),
            new StockBookings($this->other),
            new BacklogService($this->other),
            false
        );
    }
}
