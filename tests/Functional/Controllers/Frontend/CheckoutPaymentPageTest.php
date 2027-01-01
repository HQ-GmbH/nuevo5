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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use ArrayObject;
use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Plugin_TestCase;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\CustomerLoginTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Controllers_Frontend_Payment;

/**
 * Shopware_Controllers_Frontend_Checkout::finishAction() with payment methods that have an own payment page
 */
class CheckoutPaymentPageTest extends Enlight_Components_Test_Plugin_TestCase
{
    use ContainerTrait;
    use CustomerLoginTrait;
    use DatabaseTransactionBehaviour;

    private const CUSTOMER_ID = 1;
    private const PRODUCT_NUMBER = 'SW10239';
    private const USER_AGENT = 'Mozilla/5.0 (Android; Tablet; rv:14.0) Gecko/14.0 Firefox/14.0';
    private const EVENT = 'Nuevo5_Checkout_OrderWithoutPaymentPage';

    private Connection $connection;

    private int $paymentId;

    private ?Enlight_Event_Handler_Default $listener = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->usePayment('prepayment');
        $this->loginCustomer();
    }

    protected function tearDown(): void
    {
        if ($this->listener !== null) {
            $this->getContainer()->get('events')->removeListener($this->listener);
        }
        $this->getContainer()->get('modules')->Basket()->sDeleteBasket();
        $this->getContainer()->get('modules')->Admin()->logout();
        $this->reset();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function methods(): iterable
    {
        yield 'POST' => ['POST'];
        yield 'PUT' => ['PUT'];
        yield 'DELETE' => ['DELETE'];
        yield 'HEAD' => ['HEAD'];
        yield 'OPTIONS' => ['OPTIONS'];
    }

    #[DataProvider('methods')]
    public function testOrderFormLeadsToPaymentPage(string $method): void
    {
        $this->setPaymentPage(['action' => 'acme_payment/start']);
        $this->openConfirmPage();
        $orders = $this->countOrders();

        $this->finish($method, ['sComment' => 'Bitte klingeln']);

        static::assertSame($orders, $this->countOrders());
        static::assertTrue($this->Response()->isRedirect());
        static::assertStringEndsWith('/acme_payment/start', (string) $this->Response()->getHeader('Location'));
        static::assertSame('Bitte klingeln', $this->getContainer()->get('session')->get('sComment'));
    }

    public function testUnknownPaymentIdLeadsToPaymentPage(): void
    {
        $this->setPaymentPage(['action' => 'acme_payment']);
        $this->openConfirmPage();
        $orders = $this->countOrders();

        $this->finish('POST', ['sUniqueID' => 'unknown']);

        static::assertSame($orders, $this->countOrders());
        static::assertStringEndsWith('/acme_payment', (string) $this->Response()->getHeader('Location'));
    }

    public function testOrderFormLeadsToEmbeddedPaymentPage(): void
    {
        $this->setPaymentPage(['embediframe' => 'engine/connectors/pay/form.php']);
        $this->openConfirmPage();
        $orders = $this->countOrders();

        $this->finish('POST');

        static::assertSame($orders, $this->countOrders());
        static::assertSame('payment', $this->Request()->getActionName());
        static::assertStringContainsString('engine/connectors/pay/form.php', (string) $this->View()->getAssign('sEmbedded'));
    }

    /**
     * Only the order form starts a payment
     */
    public function testOpeningTheFinishPageStartsNoPayment(): void
    {
        $this->setPaymentPage(['action' => 'acme_payment']);
        $this->openConfirmPage();
        $orders = $this->countOrders();

        $this->finish('GET');

        static::assertSame($orders, $this->countOrders());
        static::assertFalse($this->Response()->isRedirect());
        static::assertSame('confirm', $this->Request()->getActionName());
    }

    public function testAgreementsAreCheckedFirst(): void
    {
        $this->setPaymentPage(['action' => 'acme_payment']);
        $this->openConfirmPage();
        $orders = $this->countOrders();

        $this->finish('POST', ['sAGB' => null]);

        static::assertSame($orders, $this->countOrders());
        static::assertFalse($this->Response()->isRedirect());
        static::assertSame('confirm', $this->Request()->getActionName());
        static::assertTrue($this->View()->getAssign('sAGBError'));
    }

    public function testStockIsCheckedFirst(): void
    {
        $this->setPaymentPage(['action' => 'acme_payment']);
        $this->openConfirmPage();
        $orders = $this->countOrders();
        $this->connection->executeStatement(
            'UPDATE s_articles_details d INNER JOIN s_articles a ON a.id = d.articleID SET d.laststock = 1, a.laststock = 1, d.instock = 0 WHERE d.ordernumber = ?',
            [self::PRODUCT_NUMBER]
        );

        $this->finish('POST');

        static::assertSame($orders, $this->countOrders());
        static::assertFalse($this->Response()->isRedirect());
        static::assertNotSame('payment', $this->Request()->getActionName());
    }

    public function testReturnFromPaymentShowsTheOrder(): void
    {
        $this->setPaymentPage(['action' => 'acme_payment']);
        $this->openConfirmPage();

        $payment = new class() extends Shopware_Controllers_Frontend_Payment {};
        $payment->setContainer($this->getContainer());
        $payment->setRequest($this->Request());
        $number = $payment->saveOrder('transaction-1', 'unique-1');
        static::assertNotEmpty($number);
        $orders = $this->countOrders();

        foreach (['GET', 'POST'] as $method) {
            $this->finish($method, ['sUniqueID' => 'unique-1', 'sAGB' => null]);

            static::assertSame($orders, $this->countOrders());
            static::assertFalse($this->Response()->isRedirect());
            static::assertSame('finish', $this->Request()->getActionName());
            static::assertSame((string) $number, (string) $this->View()->getAssign('sOrderNumber'));
            $body = $this->Response()->getBody();
            static::assertIsString($body);
            static::assertStringContainsString((string) $number, $body);
        }
    }

    /**
     * The return of the customer and the message of the payment provider can arrive at the same moment.
     */
    public function testOneRequestAfterTheOtherSavesAPayment(): void
    {
        $this->setPaymentPage(['action' => 'acme_payment']);
        $this->openConfirmPage();
        $orders = $this->countOrders();
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = Db::createPDO($config);
        $isFree = static function () use ($other): int {
            $name = "'nuevo5_payment_" . substr(hash('sha256', 'transaction-2'), 0, 32) . "'";
            $answer = $other->query('SELECT IS_FREE_LOCK(' . \sprintf(ShopLock::NAME, $name) . ')');
            static::assertNotFalse($answer);

            return (int) $answer->fetchColumn();
        };
        $during = new ArrayObject();
        foreach (['Shopware_Modules_Order_SaveOrder_ProcessDetails', 'Shopware_Controllers_Backend_OrderState_Notify'] as $event) {
            $this->getContainer()->get('events')->addListener($event, static function () use ($during, $isFree, $event): void {
                $during->append([$event, $isFree()]);
            });
        }
        $payment = new class() extends Shopware_Controllers_Frontend_Payment {};
        $payment->setContainer($this->getContainer());
        $payment->setRequest($this->Request());

        static::assertSame(1, $isFree());
        $number = $payment->saveOrder('transaction-2', 'unique-2', 12, true);
        static::assertNotEmpty($number);
        // Both the order and the mail about the status belong to the locked part
        $expected = [['Shopware_Modules_Order_SaveOrder_ProcessDetails', 0], ['Shopware_Controllers_Backend_OrderState_Notify', 0]];
        static::assertSame($expected, $during->getArrayCopy());
        static::assertSame(1, $isFree());

        // The second request finds the order and its status, so there is no second mail
        static::assertSame((string) $number, (string) $payment->saveOrder('transaction-2', 'unique-2', 12, true));
        static::assertSame($expected, $during->getArrayCopy());
        static::assertSame($orders + 1, $this->countOrders());
        static::assertSame(12, (int) $this->connection->fetchOne('SELECT cleared FROM s_order WHERE ordernumber = ?', [$number]));
        static::assertSame(1, $isFree());
    }

    public function testWaitingForTheOtherRequestEnds(): void
    {
        $this->setPaymentPage(['action' => 'acme_payment']);
        $this->openConfirmPage();
        $orders = $this->countOrders();
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = Db::createPDO($config);
        $name = \sprintf(ShopLock::NAME, "'nuevo5_payment_" . substr(hash('sha256', 'transaction-3'), 0, 32) . "'");
        $answer = $other->query('SELECT GET_LOCK(' . $name . ', 0)');
        static::assertNotFalse($answer);
        static::assertSame(1, (int) $answer->fetchColumn());
        $payment = new class() extends Shopware_Controllers_Frontend_Payment {
            protected const NUEVO5_LOCK_SECONDS = 1;
        };
        $payment->setContainer($this->getContainer());
        $payment->setRequest($this->Request());

        $start = hrtime(true);
        try {
            $payment->saveOrder('transaction-3', 'unique-3', 12);
            static::fail('The order was saved during the other request.');
        } catch (RuntimeException $exception) {
            static::assertSame('Another request is still processing this payment.', $exception->getMessage());
        }
        $seconds = (hrtime(true) - $start) / 1_000_000_000;
        static::assertGreaterThan(0.9, $seconds);
        static::assertLessThan(10, $seconds);
        static::assertSame($orders, $this->countOrders());

        $other->exec('DO RELEASE_LOCK(' . $name . ')');
        static::assertNotEmpty($payment->saveOrder('transaction-3', 'unique-3', 12));
        static::assertSame($orders + 1, $this->countOrders());
    }

    public function testPaymentWithoutPaymentPageCreatesTheOrder(): void
    {
        $asked = false;
        $this->listen(static function () use (&$asked): bool {
            $asked = true;

            return false;
        });
        $this->openConfirmPage();
        $orders = $this->countOrders();

        $this->finish('POST');

        static::assertSame($orders + 1, $this->countOrders());
        static::assertSame('finish', $this->Request()->getActionName());
        static::assertSame($this->paymentId, $this->getPaymentOfLastOrder());
        static::assertFalse($asked);
    }

    public function testReadingTheFinishPageCreatesNoOrder(): void
    {
        $this->usePayment('prepayment');
        $this->openConfirmPage();
        $orders = $this->countOrders();

        $this->finish('HEAD');

        static::assertSame($orders, $this->countOrders());
    }

    public function testPaymentWithOwnClassCreatesTheOrder(): void
    {
        $this->usePayment('debit');
        static::assertSame('debit.php', $this->connection->fetchOne('SELECT class FROM s_core_paymentmeans WHERE id = ?', [$this->paymentId]));
        $this->connection->delete('s_core_payment_data', ['user_id' => self::CUSTOMER_ID, 'payment_mean_id' => $this->paymentId]);
        $this->connection->insert('s_core_payment_data', [
            'payment_mean_id' => $this->paymentId,
            'user_id' => self::CUSTOMER_ID,
            'bankname' => 'Testbank',
            'account_number' => '1234',
            'bank_code' => '5678',
            'account_holder' => 'Test',
            'created_at' => '2026-01-01',
        ]);
        $this->openConfirmPage();
        $orders = $this->countOrders();

        $this->finish('POST');

        static::assertSame($orders + 1, $this->countOrders());
        static::assertSame($this->paymentId, $this->getPaymentOfLastOrder());
    }

    /**
     * @return iterable<string, array{array{action?: string, embediframe?: string}}>
     */
    public static function paymentPages(): iterable
    {
        yield 'page of a controller' => [['action' => 'acme_payment']];
        yield 'embedded page' => [['embediframe' => 'engine/connectors/pay/form.php']];
    }

    /**
     * @param array{action?: string, embediframe?: string} $page
     */
    #[DataProvider('paymentPages')]
    public function testPluginCanAllowTheOrder(array $page): void
    {
        $arguments = null;
        $this->listen(static function (Enlight_Event_EventArgs $args) use (&$arguments): bool {
            $arguments = [$args->get('payment')['name'], $args->get('request')->getMethod(), $args->getReturn()];

            return true;
        });
        $this->setPaymentPage($page);
        $this->openConfirmPage();
        $orders = $this->countOrders();

        $this->finish('POST');

        static::assertSame(['prepayment', 'POST', false], $arguments);
        static::assertSame($orders + 1, $this->countOrders());
        static::assertSame('finish', $this->Request()->getActionName());
    }

    private function usePayment(string $name): void
    {
        $this->paymentId = (int) $this->connection->fetchOne('SELECT id FROM s_core_paymentmeans WHERE name = ?', [$name]);
        $this->connection->update('s_core_paymentmeans', ['active' => 1], ['id' => $this->paymentId]);
        $this->connection->update('s_user', ['paymentID' => $this->paymentId], ['id' => self::CUSTOMER_ID]);
        $this->connection->executeStatement(
            'INSERT IGNORE INTO s_premium_dispatch_paymentmeans (dispatchID, paymentID) SELECT id, ? FROM s_premium_dispatch',
            [$this->paymentId]
        );
    }

    /**
     * @param array{action?: string, embediframe?: string} $page
     */
    private function setPaymentPage(array $page): void
    {
        $this->connection->update('s_core_paymentmeans', $page, ['id' => $this->paymentId]);
    }

    private function openConfirmPage(): void
    {
        $this->reset();
        $this->Request()->setMethod('POST');
        $this->Request()->setHeader('User-Agent', self::USER_AGENT);
        $this->Request()->setParam('sQuantity', 1);
        $this->Request()->setParam('sAdd', self::PRODUCT_NUMBER);
        $this->dispatch('/checkout/addArticle', true);

        $this->reset();
        $this->Request()->setHeader('User-Agent', self::USER_AGENT);
        $this->dispatch('/checkout/confirm');
        static::assertSame('confirm', $this->Request()->getActionName());
        static::assertSame($this->paymentId, (int) $this->getContainer()->get('session')->get('sOrderVariables')['sPayment']['id']);
    }

    /**
     * @param array<string, string|null> $parameters
     */
    private function finish(string $method, array $parameters = []): void
    {
        $this->reset();
        $this->Request()->setMethod($method);
        $this->Request()->setHeader('User-Agent', self::USER_AGENT);
        foreach ($parameters + ['sAGB' => 'on'] as $name => $value) {
            if ($value !== null) {
                $this->Request()->setParam($name, $value);
            }
        }
        if ($this->listener !== null) {
            // reset() removes all listeners
            $this->getContainer()->get('events')->registerListener($this->listener);
        }
        $this->dispatch('/checkout/finish');
    }

    private function countOrders(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order WHERE ordernumber != 0 AND status != -1');
    }

    private function getPaymentOfLastOrder(): int
    {
        return (int) $this->connection->fetchOne('SELECT paymentID FROM s_order WHERE status != -1 ORDER BY id DESC LIMIT 1');
    }

    private function listen(callable $listener): void
    {
        $this->listener = new Enlight_Event_Handler_Default(self::EVENT, $listener);
    }
}
