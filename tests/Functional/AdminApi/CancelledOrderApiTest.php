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

namespace Shopware\Tests\Functional\AdminApi;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\ListExport\ListExportRuns;
use Nuevo5\AdminApi\Order\CancelledOrderContact;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Mail\Mail;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Zend_Mail_Transport_Abstract;
use Zend_Mail_Transport_Exception;

/**
 * Cancelled orders (docs/backend/cancelled-orders.md): list, details, converting, deleting, mails to the customer and the
 * figures. No test sends a mail: the transport is replaced. Figures are read for days in March 2001, for which there is no
 * other data.
 */
class CancelledOrderApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PERIOD = 'from=2001-03-05&to=2001-03-11';

    private Connection $connection;

    private Zend_Mail_Transport_Abstract $transport;

    private bool $refuse = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->transport = new class(fn (): bool => $this->refuse) extends Zend_Mail_Transport_Abstract {
            /**
             * @var list<array{recipients: string, body: string}>
             */
            public array $sent = [];

            /**
             * @param Closure(): bool $refuses
             */
            public function __construct(private readonly Closure $refuses)
            {
            }

            protected function _sendMail(): void
            {
                if (($this->refuses)()) {
                    throw new Zend_Mail_Transport_Exception('550 ' . $this->recipients . ' refused');
                }
                $this->sent[] = ['recipients' => (string) $this->recipients, 'body' => quoted_printable_decode((string) $this->body)];
            }
        };
        $this->getContainer()->get(CancelledOrderContact::class)->transport = $this->transport;
    }

    /**
     * Sending registers the shop of the order; other tests expect the default shop.
     */
    protected function tearDown(): void
    {
        $this->getContainer()->get(CancelledOrderContact::class)->transport = null;
        $models = $this->getContainer()->get('models');
        $models->clear();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($models->getRepository(Shop::class)->getActiveDefault());
        parent::tearDown();
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('cancelled-orders');
    }

    public function testPrivilegesAreSeparate(): void
    {
        $id = $this->order();
        $path = '/v1/orders/cancelled/' . $id;
        $this->signInWithPrivileges(['canceledorder' => ['read']]);
        $this->requestJson(200, 'GET', $path);
        $this->requestJson(200, 'GET', '/v1/reports/exit-pages?' . self::PERIOD);
        $this->requestJson(403, 'GET', $path . '/vouchers');
        $this->requestJson(403, 'POST', $path . '/contact', ['type' => 'question', 'consent' => true]);
        $this->requestJson(403, 'POST', $path . '/convert', []);
        $this->requestJson(403, 'DELETE', $path);
        $this->requestJson(403, 'GET', '/v1/reports/month?' . self::PERIOD);

        $this->signInWithPrivileges(['order' => ['read', 'update'], 'analytics' => ['read']]);
        $this->requestJson(403, 'POST', $path . '/convert', []);
        foreach (['cancelled-orders-daily', 'cancelled-orders-monthly', 'cancelled-payment-methods', 'baskets-daily', 'baskets-monthly', 'basket-articles', 'exit-pages'] as $report) {
            $this->requestJson(403, 'GET', '/v1/reports/' . $report . '?' . self::PERIOD);
        }
    }

    public function testListHasFiltersAndTheStateOfTheMails(): void
    {
        $this->signIn();
        $id = $this->order(['transactionID' => 'TX-n5-4711', 'deviceType' => 'mobile', 'invoice_amount' => 20.5, 'comment' => 'Frage gesendet Gutschein gesendet']);
        $regular = $this->order(['status' => 0]);

        $list = $this->requestJson(200, 'GET', '/v1/orders/cancelled?q=TX-n5-4711');
        static::assertSame(1, $list['meta']['total']);
        static::assertSame($id, $list['data'][0]['id']);
        static::assertSame(['both', 'mobile', 'TX-n5-4711', 1], [$list['data'][0]['contact'], $list['data'][0]['deviceType'], $list['data'][0]['transactionId'], $list['data'][0]['positions']]);
        $total = fn (string $filter): int => $this->requestJson(200, 'GET', '/v1/orders/cancelled?filter[id]=' . $id . '&' . $filter)['meta']['total'];
        static::assertSame(1, $total('filter[contact]=both&filter[invoiceAmount][gte]=20&filter[orderTime][lt]=2001-03-07&filter[shopId]=1'));
        static::assertSame(0, $total('filter[contact]=none'));
        static::assertSame(0, $total('filter[orderTime][gte]=2001-03-07'));
        static::assertSame(0, $this->requestJson(200, 'GET', '/v1/orders/cancelled?filter[id]=' . $regular)['meta']['total'], 'regular orders are not listed');

        $schema = array_column($this->requestJson(200, 'GET', '/v1/orders/cancelled/schema')['columns'], null, 'name');
        static::assertSame(['none', 'question', 'voucher', 'both'], array_column($schema['contact']['options'], 'value'));
    }

    /**
     * People read the file: yes and no instead of the names of the interface.
     */
    public function testExportSaysWhichMailsWereSent(): void
    {
        $this->signIn();
        $this->order(['transactionID' => 'TX-n5-4712', 'comment' => 'Frage gesendet']);
        $export = $this->requestJson(201, 'POST', '/v1/list-exports', [
            'list' => '/orders/cancelled', 'query' => 'q=TX-n5-4712', 'format' => 'csv', 'language' => 'de',
            'columns' => [['name' => 'transactionId', 'title' => 'Transaktion'], ['name' => 'questionSent', 'title' => 'Rückfrage'], ['name' => 'voucherSent', 'title' => 'Gutschein']],
        ]);
        $file = $this->request('GET', '/v1/list-exports/' . $export['id'] . '/download');
        static::assertInstanceOf(BinaryFileResponse::class, $file);
        $content = (string) file_get_contents($file->getFile()->getPathname());
        $this->getContainer()->get(ListExportRuns::class)->delete((int) $export['id']);
        static::assertStringContainsString('TX-n5-4712;ja;nein', $content);
    }

    public function testDetailsNameWhatIsPossible(): void
    {
        $this->signIn();
        $id = $this->order(['comment' => 'Bitte anrufen', 'invoice_shipping' => 3.9]);
        $detail = $this->requestJson(200, 'GET', '/v1/orders/cancelled/' . $id);
        static::assertSame(['Bitte anrufen', 'none', ['question', 'voucher'], 0, false], [$detail['comment'], $detail['contact'], $detail['possibleContacts'], $detail['otherContactedOrders'], $detail['running']]);
        static::assertCount(1, $detail['items']);
        static::assertSame(3.9, $detail['shipping']);

        $this->order(['comment' => 'Frage gesendet', 'ordertime' => date('Y-m-d H:i:s')]);
        $recent = $this->order(['comment' => 'Gutschein gesendet', 'ordertime' => date('Y-m-d H:i:s')]);
        static::assertSame(2, $this->requestJson(200, 'GET', '/v1/orders/cancelled/' . $id)['otherContactedOrders']);
        $detail = $this->requestJson(200, 'GET', '/v1/orders/cancelled/' . $recent);
        static::assertSame([true, [], ''], [$detail['running'], $detail['possibleContacts'], $detail['comment']]);
        $this->requestJson(404, 'GET', '/v1/orders/cancelled/' . $this->order(['status' => 0]));

        // Account deleted since then
        $gone = $this->order(['userID' => 999999]);
        $detail = $this->requestJson(200, 'GET', '/v1/orders/cancelled/' . $gone);
        static::assertSame([null, []], [$detail['customer'], $detail['possibleContacts']]);
        static::assertSame('customer_missing', $this->requestJson(409, 'POST', '/v1/orders/cancelled/' . $gone . '/convert', [])['code']);
        static::assertSame('customer_missing', $this->requestJson(409, 'POST', '/v1/orders/cancelled/' . $gone . '/contact', ['type' => 'question', 'consent' => true])['code']);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/orders/cancelled/' . $gone . '/vouchers')['data']);
        $this->requestJson(204, 'DELETE', '/v1/orders/cancelled/' . $gone);
    }

    public function testConvertsOnce(): void
    {
        $this->signIn();
        $regular = $this->order(['status' => 0]);
        $id = $this->order(['temporaryID' => 'n5session']);
        $path = '/v1/orders/cancelled/' . $id . '/convert';
        $this->requestJson(403, 'POST', $path, [], false);
        $this->requestJson(404, 'POST', '/v1/orders/cancelled/' . $regular . '/convert', []);
        $errors = $this->requestJson(422, 'POST', $path, ['refreshInStock' => 'yes', 'x' => 1])['errors'];
        static::assertSame([['field' => 'x', 'code' => 'unknown'], ['field' => 'refreshInStock', 'code' => 'type']], $errors);

        $result = $this->requestJson(200, 'POST', $path, []);
        static::assertSame($id, $result['id']);
        static::assertEquals(['ordernumber' => $result['number'], 'status' => 1], $this->connection->fetchAssociative('SELECT ordernumber, status FROM s_order WHERE id = ?', [$id]));
        static::assertSame($result['number'], (string) $this->connection->fetchOne('SELECT ordernumber FROM s_order_details WHERE orderID = ?', [$id]));
        static::assertSame('', $this->connection->fetchOne('SELECT temporaryID FROM s_order WHERE id = ?', [$id]), 'the checkout would delete the order of the session');
        foreach (['s_order_billingaddress', 's_order_shippingaddress'] as $table) {
            static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE orderID = ?', [$id]));
        }
        $this->requestJson(404, 'POST', $path, []);
        $this->requestJson(404, 'DELETE', '/v1/orders/cancelled/' . $id);
    }

    public function testATotalBelowZeroIsNotConverted(): void
    {
        $this->signIn();
        $id = $this->order(['invoice_amount' => -10.61]);
        static::assertSame('negative_amount', $this->requestJson(409, 'POST', '/v1/orders/cancelled/' . $id . '/convert', [])['code']);
        static::assertSame(-1, (int) $this->connection->fetchOne('SELECT status FROM s_order WHERE id = ?', [$id]));
    }

    public function testVoucherCodeOfAConvertedOrderIsUsed(): void
    {
        $this->signIn();
        $voucher = $this->voucher(['N5-H', 'N5-I']);
        $this->connection->update('s_emarketing_vouchers', ['ordercode' => 'n5code'], ['id' => $voucher]);
        $codes = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_emarketing_voucher_codes WHERE voucherID = ? ORDER BY id', [$voucher]));
        $id = $this->order();
        $position = $this->connection->fetchAssociative('SELECT * FROM s_order_details WHERE orderID = ?', [$id]);
        static::assertIsArray($position);
        unset($position['id']);
        $this->insert('s_order_details', ['articleordernumber' => 'n5code', 'articleID' => $codes[0], 'modus' => 2, 'quantity' => 1, 'price' => -5] + $position);
        // The same id as a product is no code
        $this->connection->update('s_order_details', ['articleID' => $codes[1], 'modus' => 0], ['orderID' => $id, 'articleordernumber' => $position['articleordernumber']]);

        $this->requestJson(200, 'POST', '/v1/orders/cancelled/' . $id . '/convert', []);
        static::assertEquals([['cashed' => 1, 'userID' => 1], ['cashed' => 0, 'userID' => null]], $this->connection->fetchAllAssociative('SELECT cashed, userID FROM s_emarketing_voucher_codes WHERE voucherID = ? ORDER BY id', [$voucher]));
    }

    public function testStockIsCheckedForAllPositions(): void
    {
        $this->signIn();
        [$first, $second] = $this->connection->fetchFirstColumn('SELECT ordernumber FROM s_articles_details WHERE kind = 1 ORDER BY id LIMIT 2');
        $stock = fn (string $number): int => (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$number]);
        $this->connection->executeStatement('UPDATE s_articles_details SET instock = 5, laststock = 1 WHERE ordernumber IN (?, ?)', [$first, $second]);
        $id = $this->order();
        $position = $this->connection->fetchAssociative('SELECT * FROM s_order_details WHERE orderID = ?', [$id]);
        static::assertIsArray($position);
        unset($position['id']);
        $this->connection->update('s_order_details', ['articleordernumber' => $first, 'quantity' => 2, 'modus' => 0], ['orderID' => $id]);
        // The same variant once more and one with too few pieces
        $this->insert('s_order_details', ['articleordernumber' => $first, 'quantity' => 1, 'modus' => 0] + $position);
        $this->insert('s_order_details', ['articleordernumber' => $second, 'quantity' => 6, 'modus' => 0] + $position);

        $problem = $this->requestJson(409, 'POST', '/v1/orders/cancelled/' . $id . '/convert', ['refreshInStock' => true]);
        static::assertSame(['not_enough_stock', [$second]], [$problem['code'], $problem['numbers']]);
        static::assertSame([5, 5], [$stock($first), $stock($second)]);
        $this->connection->executeStatement('UPDATE s_articles_details SET laststock = 0 WHERE ordernumber = ?', [$second]);
        $this->getContainer()->get('models')->clear();
        $this->requestJson(200, 'POST', '/v1/orders/cancelled/' . $id . '/convert', ['refreshInStock' => true]);
        static::assertSame([2, -1], [$stock($first), $stock($second)]);
    }

    public function testDeletesOnlyCancelledOrdersWithoutDocuments(): void
    {
        $this->signIn();
        [$single, $a, $b, $regular, $documented] = [$this->order(), $this->order(), $this->order(), $this->order(['status' => 0]), $this->order()];
        $this->insert('s_order_documents', ['date' => '2001-03-06', 'type' => 1, 'userID' => 1, 'orderID' => $documented, 'amount' => 1, 'docID' => '1', 'hash' => 'n5' . bin2hex(random_bytes(15))]);

        $this->requestJson(204, 'DELETE', '/v1/orders/cancelled/' . $single);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_details WHERE orderID = ?', [$single]));
        $this->requestJson(404, 'DELETE', '/v1/orders/cancelled/' . $regular);
        static::assertSame('accounting_documents', $this->requestJson(409, 'DELETE', '/v1/orders/cancelled/' . $documented)['code']);

        $this->requestJson(400, 'POST', '/v1/orders/cancelled/delete', ['ids' => []]);
        static::assertSame(['deleted' => 2, 'kept' => [$regular, $documented]], $this->requestJson(200, 'POST', '/v1/orders/cancelled/delete', ['ids' => [$a, $regular, $b, $documented]]));
        static::assertSame([$regular, $documented], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_order WHERE id IN (?, ?, ?, ?) ORDER BY id', [$a, $b, $regular, $documented])));
    }

    public function testQuestionNeedsConsentAndIsSentOnce(): void
    {
        $this->signIn();
        $id = $this->order(['comment' => 'Notiz']);
        $path = '/v1/orders/cancelled/' . $id . '/contact';
        static::assertSame([['field' => 'consent', 'code' => 'required']], $this->requestJson(422, 'POST', $path, ['type' => 'question'])['errors']);
        static::assertSame([['field' => 'consent', 'code' => 'required']], $this->requestJson(422, 'POST', $path, ['type' => 'question', 'consent' => false])['errors']);
        $this->requestJson(422, 'POST', $path, ['type' => 'question', 'consent' => true, 'mail' => 'other@example.org']);
        $this->requestJson(422, 'POST', $path, ['type' => 'x', 'consent' => true]);

        $preview = $this->requestJson(200, 'POST', $path . '/preview', ['type' => 'question']);
        static::assertSame([$this->email(), null], [$preview['to'], $preview['error']]);
        static::assertNotSame('', $preview['subject']);
        static::assertSame([], $this->sent(), 'a preview sends nothing');

        static::assertSame(['contact' => 'question'], $this->requestJson(200, 'POST', $path, ['type' => 'question', 'consent' => true]));
        static::assertSame([$this->email()], array_column($this->sent(), 'recipients'));
        static::assertSame('Notiz Frage gesendet', $this->comment($id), 'other comments stay');
        static::assertSame('already_sent', $this->requestJson(409, 'POST', $path, ['type' => 'question', 'consent' => true])['code']);
        static::assertCount(1, $this->sent());
    }

    public function testVoucherCodeIsReservedForTheCustomer(): void
    {
        $this->signIn();
        $voucher = $this->voucher(['N5-A', 'N5-B']);
        $other = $this->voucher(['N5-C'], ['valid_to' => '2001-01-01']);
        $foreign = $this->voucher(['N5-D'], ['subshopID' => 987]);
        $empty = $this->voucher([]);
        $stream = $this->voucher(['N5-E'], ['customer_stream_ids' => '|987654|']);
        $id = $this->order();
        $path = '/v1/orders/cancelled/' . $id;

        $offered = array_column($this->requestJson(200, 'GET', $path . '/vouchers')['data'], null, 'id');
        static::assertSame([15.0, true, true], [(float) $offered[$voucher]['value'], $offered[$voucher]['percental'], $offered[$voucher]['free']]);
        static::assertSame([], array_intersect([$other, $foreign, $empty, $stream], array_keys($offered)));
        $preview = $this->requestJson(200, 'POST', $path . '/contact/preview', ['type' => 'voucher', 'voucherId' => $voucher]);
        static::assertStringContainsString('XXXXXXXX', $preview['text'] . $preview['html']);
        static::assertSame(0, $this->reserved($voucher), 'a preview reserves nothing');
        static::assertSame('voucher_unavailable', $this->requestJson(409, 'POST', $path . '/contact/preview', ['type' => 'voucher', 'voucherId' => $foreign])['code']);

        $body = ['type' => 'voucher', 'voucherId' => $voucher, 'consent' => true];
        static::assertSame('voucher_unavailable', $this->requestJson(409, 'POST', $path . '/contact', ['voucherId' => $empty] + $body)['code']);
        static::assertSame(['contact' => 'voucher'], $this->requestJson(200, 'POST', $path . '/contact', $body));
        static::assertStringContainsString('N5-A', $this->sent()[0]['body']);
        static::assertSame(1, $this->reserved($voucher));
        static::assertSame('already_sent', $this->requestJson(409, 'POST', $path . '/contact', $body)['code']);
        static::assertSame('already_sent', $this->requestJson(409, 'POST', $path . '/contact', ['type' => 'question', 'consent' => true])['code']);

        // Another cancelled order of the same customer: the unused code again, no second one
        $second = $this->order(['comment' => 'Frage gesendet']);
        static::assertFalse(array_column($this->requestJson(200, 'GET', '/v1/orders/cancelled/' . $second . '/vouchers')['data'], 'free', 'id')[$voucher]);
        static::assertSame(['contact' => 'both'], $this->requestJson(200, 'POST', '/v1/orders/cancelled/' . $second . '/contact', $body));
        static::assertStringContainsString('N5-A', $this->sent()[1]['body']);
        static::assertSame(1, $this->reserved($voucher));
    }

    public function testPreviewNamesTheEndOfTheVoucherAndReportsFixedDetails(): void
    {
        $this->signIn();
        $end = new DateTimeImmutable('+3 weeks');
        $voucher = $this->voucher(['N5-H'], ['valid_to' => $end->format('Y-m-d')]);
        $path = '/v1/orders/cancelled/' . $this->order() . '/contact/preview';
        $body = ['type' => 'voucher', 'voucherId' => $voucher];

        $this->voucherMail('Bis {$sVouchervalidto|date_format:"%d.%m.%Y"}: {$sVouchervalue} %');
        $preview = $this->requestJson(200, 'POST', $path, $body);
        static::assertStringContainsString('Bis ' . $end->format('d.m.Y') . ': 15 %', $preview['text']);
        static::assertSame([], $preview['fixedDetails']);

        $this->voucherMail('Der Gutschein über 5 € ist 2 Monate gültig.');
        static::assertSame(['5 €', '2 Monate'], $this->requestJson(200, 'POST', $path, $body)['fixedDetails']);
    }

    public function testRefusedMailCanBeSentAgain(): void
    {
        $this->signIn();
        $voucher = $this->voucher(['N5-F', 'N5-G']);
        $id = $this->order();
        $path = '/v1/orders/cancelled/' . $id . '/contact';
        $body = ['type' => 'voucher', 'voucherId' => $voucher, 'consent' => true];
        $this->refuse = true;
        $problem = $this->requestJson(502, 'POST', $path, $body);
        static::assertSame('send_failed', $problem['code']);
        static::assertStringNotContainsString($this->email(), (string) json_encode($problem));
        static::assertSame('', $this->comment($id));
        $this->refuse = false;
        $this->requestJson(200, 'POST', $path, $body);
        static::assertStringContainsString('N5-F', $this->sent()[0]['body'], 'the code of the first attempt');
        static::assertSame(1, $this->reserved($voucher));
    }

    public function testFiguresOfCancelledOrders(): void
    {
        $this->signIn();
        $this->order(['invoice_amount' => 119, 'invoice_amount_net' => 100, 'currencyFactor' => 1]);
        $this->order(['invoice_amount' => 59.5, 'invoice_amount_net' => 50, 'currencyFactor' => 0.5, 'paymentID' => 987]);
        $this->order(['status' => 0]);
        $this->order(['status' => 0]);

        $days = $this->report('cancelled-orders-daily');
        static::assertCount(7, $days['rows']);
        static::assertEquals(['name' => '2001-03-06', 'cancelledOrders' => 2, 'amount' => 238, 'average' => 119, 'share' => 50], self::numbers($days['rows'][5]));
        static::assertEquals(['cancelledOrders' => 2, 'amount' => 238, 'average' => 119, 'share' => 50], self::numbers($days['totals']));
        static::assertEquals(200, $this->report('cancelled-orders-monthly', '&amount=net')['rows'][0]['amount']);
        static::assertSame(2, $this->report('cancelled-orders-daily', '&shops[]=1')['totals']['cancelledOrders']);

        $payments = $this->report('cancelled-payment-methods');
        static::assertSame([1, 1], array_column($payments['rows'], 'cancelledOrders'));
        static::assertContains('ohne Angabe', array_column($payments['rows'], 'name'));
        static::assertSame(1, $this->report('cancelled-payment-methods', '&q=' . rawurlencode('OHNE'))['total']);
        $names = [];
        foreach ($this->requestJson(200, 'GET', '/v1/reports')['groups'] as $group) {
            array_push($names, ...array_column($group['reports'], 'name'));
        }
        static::assertNotContains('cancelled-orders-daily', $names, 'only on the page of cancelled orders');
    }

    public function testFiguresOfCarts(): void
    {
        $this->signIn();
        $article = $this->connection->fetchAssociative('SELECT a.id, a.name, d.ordernumber FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id ORDER BY a.id LIMIT 1');
        static::assertIsArray($article);
        $known = ['articleID' => $article['id'], 'ordernumber' => $article['ordernumber'], 'articlename' => 'old name'];
        $this->basket('a', $known + ['quantity' => 2, 'price' => 11.9, 'netprice' => 10, 'lastviewport' => 'checkout']);
        // On another day, just added: the page is still empty
        $this->basket('a', ['ordernumber' => 'N5GONE', 'articlename' => 'Früher 100%', 'price' => 11.9, 'netprice' => 10, 'datum' => '2001-03-07 10:00:00', 'lastviewport' => '']);
        // Customer with net prices, currency with a factor
        $this->basket('b', $known + ['price' => 20, 'netprice' => 20, 'currencyFactor' => 2, 'lastviewport' => 'AcmeRadar']);
        // Voucher, and a cart somebody is still filling
        $this->basket('b', ['modus' => 2, 'price' => -5, 'netprice' => -5]);
        $this->basket('c', $known + ['price' => 1, 'netprice' => 1]);
        $this->basket('c', $known + ['price' => 1, 'netprice' => 1, 'datum' => date('Y-m-d H:i:s')]);

        $days = $this->report('baskets-daily');
        static::assertSame([2, 1], [$days['rows'][5]['baskets'], $days['rows'][4]['baskets']]);
        static::assertEquals(['baskets' => 2, 'amount' => 47.6, 'average' => 23.8, 'quantity' => 4, 'price' => 11.9], $days['totals'], 'each cart once');
        static::assertEquals(40, $this->report('baskets-monthly', '&amount=net')['totals']['amount']);

        $articles = $this->report('basket-articles');
        static::assertSame([[$article['name'], (int) $article['id'], 2, 3], ['Früher 100%', null, 1, 1]], array_map(static fn (array $row): array => [$row['name'], $row['articleId'], $row['baskets'], $row['quantity']], $articles['rows']));
        static::assertSame(['N5GONE'], array_column($this->report('basket-articles', '&q=' . rawurlencode('0%'))['rows'], 'ordernumber'));
        static::assertSame(0, $this->report('basket-articles', '&q=_')['total'], 'no wildcards');
        static::assertSame('N5GONE', $this->report('basket-articles', '&sort=quantity')['rows'][0]['ordernumber']);

        $pages = array_column($this->report('exit-pages')['rows'], null, 'page');
        static::assertEquals(['name' => 'Warenkorb und Kasse', 'baskets' => 1, 'share' => 50, 'page' => 'checkout'], $pages['checkout']);
        static::assertSame('acmeradar', $pages['acmeradar']['name']);
        static::assertCount(2, $pages);
        static::assertSame(['checkout'], array_column($this->report('exit-pages', '&q=kasse')['rows'], 'page'));
    }

    /**
     * @return array<string, mixed>
     */
    private function report(string $name, string $query = ''): array
    {
        return $this->requestJson(200, 'GET', '/v1/reports/' . $name . '?' . self::PERIOD . $query);
    }

    /**
     * Whole numbers as integers, as JSON does not keep the difference.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function numbers(array $values): array
    {
        return array_map(static fn (mixed $value): mixed => \is_float($value) && floor($value) === $value ? (int) $value : $value, $values);
    }

    /**
     * Cancelled order of customer 1 on 6 March 2001 with one position, without addresses like those from the checkout.
     *
     * @param array<string, mixed> $values
     */
    private function order(array $values = []): int
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1 ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        $position = $this->connection->fetchAssociative('SELECT * FROM s_order_details WHERE orderID = ? ORDER BY id LIMIT 1', [$order['id']]);
        static::assertIsArray($position);
        unset($order['id'], $position['id']);
        $id = $this->insert('s_order', $values + [
            'ordernumber' => ($values['status'] ?? -1) === -1 ? '0' : 'n5c' . bin2hex(random_bytes(5)), 'status' => -1, 'userID' => 1, 'comment' => '', 'transactionID' => '',
            'ordertime' => '2001-03-06 14:30:00', 'language' => '1', 'subshopID' => 1,
        ] + $order);
        $this->insert('s_order_details', ['orderID' => $id, 'ordernumber' => '0'] + $position);

        return $id;
    }

    /**
     * Voucher over 15 % with individual codes.
     *
     * @param list<string>         $codes
     * @param array<string, mixed> $values
     */
    private function voucher(array $codes, array $values = []): int
    {
        $id = $this->insert('s_emarketing_vouchers', $values + [
            'description' => 'n5 test', 'vouchercode' => '', 'numberofunits' => \count($codes), 'value' => 15, 'minimumcharge' => 0, 'ordercode' => 'n5' . bin2hex(random_bytes(5)),
            'modus' => 1, 'percental' => 1, 'numorder' => 1, 'restrictarticles' => '', 'strict' => 0, 'taxconfig' => 'default',
        ]);
        foreach ($codes as $code) {
            $this->insert('s_emarketing_voucher_codes', ['voucherID' => $id, 'code' => $code, 'cashed' => 0]);
        }

        return $id;
    }

    private function reserved(int $voucherId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emarketing_voucher_codes WHERE voucherID = ? AND userID = 1', [$voucherId]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function basket(string $session, array $values): void
    {
        $this->insert('s_order_basket', $values + [
            'sessionID' => 'n5test' . $session, 'articlename' => '', 'articleID' => 0, 'ordernumber' => 'N5X', 'quantity' => 1, 'tax_rate' => 19, 'datum' => '2001-03-06 10:00:00', 'modus' => 0,
            'esdarticle' => 0, 'partnerID' => '', 'lastviewport' => '', 'useragent' => '', 'config' => '', 'currencyFactor' => 1,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insert(string $table, array $row): int
    {
        $columns = array_map(fn (string $column): string => $this->connection->quoteIdentifier($column), array_keys($row));
        $this->connection->executeStatement(sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $columns), implode(', ', array_fill(0, \count($row), '?'))), array_values($row));

        return (int) $this->connection->lastInsertId();
    }

    private function email(): string
    {
        return (string) $this->connection->fetchOne('SELECT email FROM s_user WHERE id = 1');
    }

    private function comment(int $id): string
    {
        return (string) $this->connection->fetchOne('SELECT comment FROM s_order WHERE id = ?', [$id]);
    }

    /**
     * @return list<array{recipients: string, body: string}>
     */
    private function sent(): array
    {
        return $this->transport->sent ?? [];
    }

    private function voucherMail(string $text): void
    {
        $this->connection->executeStatement("UPDATE s_core_config_mails SET content = ?, contentHTML = ? WHERE name = 'sCANCELEDVOUCHER'", [$text, '<p>' . $text . '</p>']);
        $models = $this->getContainer()->get(ModelManager::class);
        $mail = $models->getRepository(Mail::class)->findOneBy(['name' => 'sCANCELEDVOUCHER']);
        static::assertInstanceOf(Mail::class, $mail);
        $models->refresh($mail);
    }
}
