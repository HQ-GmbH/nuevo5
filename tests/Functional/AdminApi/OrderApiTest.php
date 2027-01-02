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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Controller\OrderDetailController;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\Components\Order\ShippingTaxStore;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Order list, positions, documents and deleting (step C3b1), detail, changing and status history (step C3b2),
 * status and status mail (step C3b3), positions (step C3b5) through the Admin API (docs/admin-api/orders.md).
 */
class OrderApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->marker = 'n5o' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testListSearchFilterAndSort(): void
    {
        $customerId = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $first = $this->insertOrder($customerId, 'A', '2025-03-10 09:00:00', 100.5, 0, 17);
        $second = $this->insertOrder($customerId, 'B', '2025-05-20 18:30:00', 20.0, 2, 12);
        $this->insertOrder($customerId, 'C', '2025-05-21 10:00:00', 999.0, -1, 17);
        $this->insertPosition($first, $this->marker . 'ART1', 2, 10.0);
        $this->insertPosition($second, $this->marker . 'ART2', 1, 20.0);
        $this->insertDocument($second, $this->marker . 'DOC');
        $this->connection->update('s_order', ['internalcomment' => $this->marker . ' Rückruf'], ['id' => $first]);
        $this->login();
        $cookies = $this->sessionCookie();
        $mine = '&filter[number][contains]=' . $this->marker;

        // Cancelled orders (-1) are not in the list; newest first
        $response = $this->request('GET', '/v1/orders?limit=10' . $mine, $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $list = $this->decode($response);
        static::assertSame(2, $list['meta']['total']);
        static::assertSame([$this->marker . 'B', $this->marker . 'A'], array_column($list['data'], 'number'));
        $order = $list['data'][0];
        static::assertSame('2025-05-20 18:30:00', $order['orderTime']);
        static::assertSame(20.0, $order['invoiceAmount']);
        static::assertSame(2, $order['orderStatus']['id']);
        static::assertNotSame('', $order['orderStatus']['name']);
        static::assertSame(12, $order['paymentStatus']['id']);
        static::assertSame($customerId, $order['customer']['id']);
        static::assertFalse($order['customer']['deleted']);
        static::assertArrayHasKey('changed', $order);

        $sorted = $this->decode($this->request('GET', '/v1/orders?sort=invoiceAmount' . $mine, $cookies));
        static::assertSame([20.0, 100.5], array_column($sorted['data'], 'invoiceAmount'));

        // Search in comments, document numbers; filters on the positions and the states
        $found = $this->decode($this->request('GET', '/v1/orders?q=' . urlencode($this->marker . ' Rück'), $cookies));
        static::assertSame([$first], array_column($found['data'], 'id'));
        $found = $this->decode($this->request('GET', '/v1/orders?q=' . $this->marker . 'DOC', $cookies));
        static::assertSame([$second], array_column($found['data'], 'id'));
        $found = $this->decode($this->request('GET', '/v1/orders?filter[articleNumber][contains]=' . $this->marker . 'ART1', $cookies));
        static::assertSame([$first], array_column($found['data'], 'id'));
        $found = $this->decode($this->request('GET', '/v1/orders?filter[orderStatusId]=2' . $mine, $cookies));
        static::assertSame([$second], array_column($found['data'], 'id'));
        $found = $this->decode($this->request('GET', '/v1/orders?filter[orderTime][gte]=2025-04-01&filter[orderTime][lt]=2025-06-01' . $mine, $cookies));
        static::assertSame([$second], array_column($found['data'], 'id'));

        foreach (['?sort=comment', '?filter[articleNumber]=x', '?filter[invoiceAmount]=1', '?limit=501'] as $invalid) {
            static::assertSame(400, $this->request('GET', '/v1/orders' . $invalid, $cookies)->getStatusCode(), $invalid);
        }

        $schema = $this->decode($this->request('GET', '/v1/orders/schema', $cookies));
        static::assertSame('-orderTime', $schema['defaultSort']);
        $options = $this->decode($this->request('GET', '/v1/orders/filter-options', $cookies));
        foreach (['orderStates', 'paymentStates', 'payments', 'dispatches', 'shops', 'countries', 'customerGroups', 'suppliers', 'partners'] as $key) {
            static::assertArrayHasKey($key, $options);
        }
        static::assertNotContains(-1, array_column($options['orderStates'], 'id'));
    }

    public function testPositionsDocumentsAndDelete(): void
    {
        $customerId = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $id = $this->insertOrder($customerId, 'D', '2025-06-01 12:00:00', 30.0, 0, 17);
        $cancelled = $this->insertOrder($customerId, 'E', '2025-06-02 12:00:00', 30.0, -1, 17);
        $this->insertPosition($id, $this->marker . 'ART3', 3, 9.99);
        $this->insertDocument($id, $this->marker . 'DOC2');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $positions = $this->decode($this->request('GET', '/v1/orders/' . $id . '/positions', $cookies))['items'];
        static::assertCount(1, $positions);
        static::assertSame($this->marker . 'ART3', $positions[0]['number']);
        static::assertSame(3, $positions[0]['quantity']);
        static::assertSame(29.97, $positions[0]['total']);
        static::assertNull($positions[0]['voucherType']);
        foreach (['discount' => 'discount', 'later-type' => null] as $stored => $type) {
            $this->connection->update('s_order_details', ['modus' => 2, 'voucher_type' => $stored], ['orderID' => $id]);
            $position = $this->decode($this->request('GET', '/v1/orders/' . $id . '/positions', $cookies))['items'][0];
            static::assertSame([2, $type], [$position['mode'], $position['voucherType']]);
        }

        $documents = $this->decode($this->request('GET', '/v1/orders/' . $id . '/documents', $cookies))['items'];
        static::assertSame([$this->marker . 'DOC2'], array_column($documents, 'number'));
        static::assertArrayNotHasKey('hash', $documents[0]);

        // Cancelled orders and unknown ids are not reachable
        static::assertSame(404, $this->request('GET', '/v1/orders/' . $cancelled . '/positions', $cookies)->getStatusCode());
        static::assertSame(404, $this->request('DELETE', '/v1/orders/' . $cancelled, $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/orders/999999999/documents', $cookies)->getStatusCode());

        static::assertSame(403, $this->request('DELETE', '/v1/orders/' . $id, $cookies)->getStatusCode(), 'without CSRF token');

        // An invoice must be kept (GoBD): the order is not deleted
        $kept = $this->request('DELETE', '/v1/orders/' . $id, $cookies, $writing);
        static::assertSame(409, $kept->getStatusCode());
        $problem = $this->decode($kept);
        static::assertSame('accounting_documents', $problem['code']);
        static::assertSame([$this->marker . 'DOC2'], $problem['documents']);
        static::assertSame($id, (int) $this->connection->fetchOne('SELECT id FROM s_order WHERE id = ?', [$id]));
        static::assertNotFalse($this->connection->fetchOne('SELECT id FROM s_order_documents WHERE orderID = ?', [$id]));

        // Delivery notes do not keep an order
        $deliveryNote = (int) $this->connection->fetchOne("SELECT id FROM s_core_documents WHERE `key` = 'delivery_note'");
        $this->connection->update('s_order_documents', ['type' => $deliveryNote], ['orderID' => $id]);
        static::assertSame(204, $this->request('DELETE', '/v1/orders/' . $id, $cookies, $writing)->getStatusCode());
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ?', [$id]));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_order_details WHERE orderID = ?', [$id]));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_order_documents WHERE orderID = ?', [$id]));
        static::assertSame(404, $this->request('DELETE', '/v1/orders/' . $id, $cookies, $writing)->getStatusCode());
    }

    public function testDetailUpdateAndHistory(): void
    {
        $customerId = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $id = $this->insertOrder($customerId, 'F', '2025-07-01 08:00:00', 0.0, 0, 17);
        $cancelled = $this->insertOrder($customerId, 'G', '2025-07-01 09:00:00', 0.0, -1, 17);
        $this->connection->update('s_order', [
            'changed' => '2025-07-01 08:05:00',
            'remote_addr' => '192.168.10.25',
            'net' => 0,
            'taxfree' => 0,
            'is_proportional_calculation' => 0,
            'trackingcode' => '',
            'cleareddate' => null,
        ], ['id' => $id]);
        $this->insertPosition($id, $this->marker . 'ART4', 3, 9.99);
        $this->connection->insert('s_order_history', [
            'orderID' => $id,
            'userID' => null,
            'previous_order_status_id' => 0,
            'order_status_id' => 2,
            'previous_payment_status_id' => 17,
            'payment_status_id' => 12,
            'comment' => '',
            'change_date' => '2025-07-02 10:00:00',
        ]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $response = $this->request('GET', '/v1/orders/' . $id, $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $order = $this->decode($response);
        static::assertSame($this->marker . 'F', $order['number']);
        static::assertSame('2025-07-01 08:05:00', $order['changed']);
        static::assertSame('192.168.10.xxx', $order['remoteAddress']);
        static::assertNull($order['clearedDate']);
        static::assertIsArray($order['billingAddress']);
        static::assertSame($customerId, $order['customer']['id']);
        static::assertSame(404, $this->request('GET', '/v1/orders/' . $cancelled, $cookies)->getStatusCode());

        $path = '/v1/orders/' . $id;
        static::assertSame(400, $this->request('PUT', $path, $cookies, $writing, ['trackingCode' => 'x'])->getStatusCode(), 'without "changed"');
        $response = $this->request('PUT', $path, $cookies, $writing, ['changed' => '2025-07-01 08:00:00', 'trackingCode' => 'x']);
        static::assertSame(409, $response->getStatusCode());
        static::assertSame('changed', $this->decode($response)['code']);

        $response = $this->request('PUT', $path, $cookies, $writing, ['changed' => $order['changed'], 'invoiceShipping' => -1, 'status' => 2, 'clearedDate' => '03.07.2025']);
        static::assertSame(422, $response->getStatusCode());
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'invoiceShipping', 'code' => 'range'], $errors);
        static::assertContains(['field' => 'status', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'clearedDate', 'code' => 'type'], $errors);

        $response = $this->request('PUT', $path, $cookies, $writing, [
            'changed' => $order['changed'],
            'trackingCode' => ' TR-1 ',
            'internalComment' => "Zeile 1\nZeile 2",
            'clearedDate' => '2025-07-03',
            'invoiceShipping' => 5.95,
            'invoiceShippingNet' => 5.0,
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame('TR-1', $saved['trackingCode']);
        static::assertSame("Zeile 1\nZeile 2", $saved['internalComment']);
        static::assertSame('2025-07-03', $saved['clearedDate']);
        // totals recalculated from the positions and the new shipping costs
        static::assertSame(35.92, $saved['invoiceAmount']);
        static::assertNotSame($order['changed'], $saved['changed']);
        // the old value of "changed" no longer fits, unless overwriting is forced
        static::assertSame(409, $this->request('PUT', $path, $cookies, $writing, ['changed' => $order['changed'], 'comment' => 'x'])->getStatusCode());
        static::assertSame(200, $this->request('PUT', $path, $cookies, $writing, ['changed' => $order['changed'], 'force' => true, 'comment' => 'x'])->getStatusCode());

        $this->connection->update('s_order', ['is_proportional_calculation' => 1], ['id' => $id]);
        $response = $this->request('PUT', $path, $cookies, $writing, ['changed' => null, 'force' => true, 'invoiceShippingTaxRate' => 7]);
        static::assertSame([['field' => 'invoiceShippingTaxRate', 'code' => 'readOnly']], $this->decode($response)['errors']);

        $history = $this->decode($this->request('GET', $path . '/history', $cookies))['items'];
        static::assertCount(1, $history);
        static::assertSame('2025-07-02 10:00:00', $history[0]['date']);
        static::assertNull($history[0]['user']);
        static::assertSame(0, $history[0]['previousOrderStatus']['id']);
        static::assertSame(2, $history[0]['orderStatus']['id']);
        static::assertSame(12, $history[0]['paymentStatus']['id']);
    }

    public function testShippingTaxes(): void
    {
        $customerId = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $id = $this->insertOrder($customerId, 'S', '2025-07-01 08:00:00', 108.9, 0, 17);
        $this->connection->update('s_order', [
            'changed' => null, 'net' => 0, 'taxfree' => 0, 'is_proportional_calculation' => 1,
            'invoice_shipping' => 8.9, 'invoice_shipping_net' => 7.9, 'invoice_shipping_tax_rate' => 0.0,
        ], ['id' => $id]);
        foreach ([19.0, 7.0] as $rate) {
            $this->insertPosition($id, $this->marker . 'TAX' . $rate, 1, 50.0);
            $this->connection->update('s_order_details', ['tax_rate' => $rate, 'taxID' => 0, 'modus' => 0], ['articleordernumber' => $this->marker . 'TAX' . $rate]);
        }
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $path = '/v1/orders/' . $id;

        static::assertSame([], $this->decode($this->request('GET', $path, $cookies))['shippingTaxes'], 'order from before');
        $this->getContainer()->get(ShippingTaxStore::class)->rebuild($id, true);
        $lines = $this->decode($this->request('GET', $path, $cookies))['shippingTaxes'];
        static::assertEquals([['taxRate' => 7, 'gross' => 4.45, 'net' => 4.16, 'tax' => 0.29], ['taxRate' => 19, 'gross' => 4.45, 'net' => 3.74, 'tax' => 0.71]], $lines);

        $response = $this->request('PUT', $path, $cookies, $writing, ['changed' => null, 'force' => true, 'invoiceShippingNet' => 5, 'invoiceShippingTaxRate' => 7]);
        static::assertSame([['field' => 'invoiceShippingNet', 'code' => 'readOnly'], ['field' => 'invoiceShippingTaxRate', 'code' => 'readOnly']], $this->decode($response)['errors']);

        $response = $this->request('PUT', $path, $cookies, $writing, ['changed' => null, 'force' => true, 'invoiceShipping' => 4.99]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertCount(2, $saved['shippingTaxes']);
        static::assertEqualsWithDelta(4.99, array_sum(array_column($saved['shippingTaxes'], 'gross')), 0.0001);
        static::assertEqualsWithDelta($saved['invoiceShippingNet'], array_sum(array_column($saved['shippingTaxes'], 'net')), 0.0001);
        static::assertEquals(104.99, $saved['invoiceAmount']);

        // without the product with 7 % one rate is left
        $position = (int) $this->connection->fetchOne('SELECT id FROM s_order_details WHERE orderID = ? AND tax_rate = 7', [$id]);
        $response = $this->request('POST', $path . '/positions/delete', $cookies, $writing, ['changed' => null, 'force' => true, 'ids' => [$position]]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $order = $this->decode($response)['order'];
        static::assertEquals([['taxRate' => 19, 'gross' => 4.99, 'net' => 4.19, 'tax' => 0.8]], $order['shippingTaxes']);
        static::assertSame([false, 4.19, 54.99, 46.21], [$order['proportionalTaxCalculation'], $order['invoiceShippingNet'], $order['invoiceAmount'], $order['invoiceAmountNet']]);
    }

    public function testStatusAndMail(): void
    {
        $customerId = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $id = $this->insertOrder($customerId, 'H', '2025-08-01 08:00:00', 30.0, 0, 17);
        $other = $this->insertOrder($customerId, 'I', '2025-08-01 09:00:00', 30.0, 0, 17);
        $this->connection->update('s_order', ['changed' => '2025-08-01 08:05:00'], ['id' => $id]);
        $this->insertPosition($id, $this->marker . 'ART5', 1, 30.0);
        $this->insertDocument($id, $this->marker . 'DOC3');
        $this->insertDocument($other, $this->marker . 'DOC4');
        $document = (int) $this->connection->fetchOne('SELECT id FROM s_order_documents WHERE docID = ?', [$this->marker . 'DOC3']);
        $foreign = (int) $this->connection->fetchOne('SELECT id FROM s_order_documents WHERE docID = ?', [$this->marker . 'DOC4']);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $path = '/v1/orders/' . $id;

        static::assertSame(400, $this->request('PUT', $path . '/status', $cookies, $writing, ['orderStatusId' => 1])->getStatusCode(), 'without "changed"');
        $response = $this->request('PUT', $path . '/status', $cookies, $writing, ['changed' => '2025-08-01 08:05:00', 'orderStatusId' => -1, 'paymentStatusId' => 1, 'comment' => 'x']);
        static::assertSame(422, $response->getStatusCode());
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'orderStatusId', 'code' => 'option'], $errors);
        // 1 is an order status, not a payment status
        static::assertContains(['field' => 'paymentStatusId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'comment', 'code' => 'unknown'], $errors);

        $response = $this->request('PUT', $path . '/status', $cookies, $writing, ['changed' => '2025-08-01 08:05:00', 'orderStatusId' => 1]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $result = $this->decode($response);
        static::assertSame(1, $result['orderStatus']['id']);
        static::assertSame(17, $result['paymentStatus']['id']);
        static::assertNotSame('2025-08-01 08:05:00', $result['changed']);
        static::assertFalse($result['mailError']);
        static::assertIsArray($result['mail']);
        static::assertSame('sORDERSTATEMAIL1', $result['mail']['template']);
        static::assertStringContainsString('@', $result['mail']['to']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT status FROM s_order WHERE id = ?', [$id]));
        // the history records the change with the backend user
        $history = $this->decode($this->request('GET', $path . '/history', $cookies))['items'];
        static::assertSame(1, $history[0]['orderStatus']['id']);
        static::assertSame(0, $history[0]['previousOrderStatus']['id']);
        static::assertNotNull($history[0]['user']);
        static::assertSame(409, $this->request('PUT', $path . '/status', $cookies, $writing, ['changed' => '2025-08-01 08:05:00', 'orderStatusId' => 2])->getStatusCode());

        // a document template of a plugin (type 4) and a template the operator created in the mail module (type 1)
        // are offered by their names, the system templates are not
        foreach ([4 => $this->marker . 'custom', 1 => $this->marker . 'user'] as $type => $name) {
            $this->connection->insert('s_core_config_mails', [
                'name' => $name, 'frommail' => '{config name=mail}', 'fromname' => '{config name=shopName}',
                'subject' => 'Hallo {$sUser.lastname}', 'content' => 'Text', 'contentHTML' => '', 'ishtml' => 0,
                'attachment' => '', 'mailtype' => $type, 'dirty' => 1,
            ]);
        }
        $templates = $this->decode($this->request('GET', '/v1/orders/mail-templates', $cookies))['items'];
        $names = array_column($templates, 'name');
        static::assertSame('sORDERDOCUMENTS', $templates[0]['name']);
        static::assertContains('sORDERSTATEMAIL1', $names);
        static::assertContains('document_invoice', $names);
        static::assertContains($this->marker . 'custom', $names);
        static::assertContains($this->marker . 'user', $names);
        static::assertNotContains('sREGISTERCONFIRMATION', $names);
        static::assertSame(200, $this->request('GET', $path . '/mail?template=' . $this->marker . 'custom', $cookies)->getStatusCode());
        static::assertSame(200, $this->request('GET', $path . '/mail?template=' . $this->marker . 'user', $cookies)->getStatusCode());
        static::assertSame(400, $this->request('GET', $path . '/mail?template=sREGISTERCONFIRMATION', $cookies)->getStatusCode());
        $draft = $this->decode($this->request('GET', $path . '/mail?template=sORDERDOCUMENTS', $cookies));
        static::assertNotSame('', $draft['subject']);

        $mail = ['template' => 'sORDERDOCUMENTS', 'subject' => 'Ihre Bestellung', 'isHtml' => false, 'bodyText' => 'Hallo', 'attachments' => [$foreign]];
        $response = $this->request('POST', $path . '/mail', $cookies, $writing, $mail);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'attachments', 'code' => 'option']], $this->decode($response)['errors'], 'documents of another order');
        $response = $this->request('POST', $path . '/mail', $cookies, $writing, ['subject' => "a\r\nBcc: x@example.org", 'bodyText' => '', 'to' => 'x@example.org'] + $mail);
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'subject', 'code' => 'length'], $errors);
        static::assertContains(['field' => 'bodyText', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'to', 'code' => 'unknown'], $errors);
        $response = $this->request('POST', $path . '/mail', $cookies, $writing, ['attachments' => [$document]] + $mail);
        static::assertSame(204, $response->getStatusCode(), (string) $response->getContent());
    }

    public function testDetailsAndAddresses(): void
    {
        $customerId = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $id = $this->insertOrder($customerId, 'H', '2025-07-01 08:00:00', 0.0, 0, 17);
        $this->connection->update('s_order', ['changed' => '2025-07-01 08:05:00'], ['id' => $id]);
        $country = (int) $this->connection->fetchOne('SELECT id FROM s_core_countries WHERE force_state_in_registration = 0 ORDER BY id LIMIT 1');
        $otherCountry = (int) $this->connection->fetchOne('SELECT id FROM s_core_countries WHERE id <> ? ORDER BY id LIMIT 1', [$country]);
        $foreignState = $this->connection->fetchOne('SELECT id FROM s_core_countries_states WHERE countryID <> ? ORDER BY id LIMIT 1', [$country]);
        $shop = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops ORDER BY id DESC LIMIT 1');
        $payment = (int) $this->connection->fetchOne('SELECT id FROM s_core_paymentmeans ORDER BY id DESC LIMIT 1');
        $dispatch = (int) $this->connection->fetchOne('SELECT id FROM s_premium_dispatch ORDER BY id DESC LIMIT 1');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $response = $this->request('GET', '/v1/orders/form-options', $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $options = $this->decode($response);
        static::assertNotEmpty($options['countries']);
        static::assertArrayHasKey('phoneRequired', $options['settings']);
        static::assertArrayHasKey('fields', $options['attributes']['billingAddress']);
        static::assertArrayHasKey('fields', $options['attributes']['shippingAddress']);

        $order = $this->decode($this->request('GET', '/v1/orders/' . $id, $cookies));
        static::assertIsInt($order['billingAddress']['countryId']);
        static::assertIsArray($order['billingAddress']['attributes']);
        $billing = array_intersect_key($order['billingAddress'], array_flip(['salutation', 'title', 'company', 'department', 'vatId', 'firstname', 'lastname', 'street', 'additionalAddressLine1', 'additionalAddressLine2', 'zipcode', 'city', 'phone']));
        $path = '/v1/orders/' . $id;

        $response = $this->request('PUT', $path, $cookies, $writing, [
            'changed' => $order['changed'],
            'shopId' => 999999,
            'paymentId' => 'x',
            'billingAddress' => ['firstname' => '', 'countryId' => $country, 'stateId' => $foreignState === false ? 999999 : (int) $foreignState, 'unknown' => 'x'],
            'shippingAddress' => ['vatId' => 'DE1', 'countryId' => 999999],
        ]);
        static::assertSame(422, $response->getStatusCode());
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'shopId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'paymentId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'billingAddress.firstname', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'billingAddress.stateId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'billingAddress.unknown', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'shippingAddress.vatId', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'shippingAddress.countryId', 'code' => 'option'], $errors);

        $response = $this->request('PUT', $path, $cookies, $writing, [
            'changed' => $order['changed'],
            'shopId' => $shop,
            'paymentId' => $payment,
            'dispatchId' => $dispatch,
            'billingAddress' => array_merge($billing, ['firstname' => 'Erika', 'lastname' => 'Muster', 'street' => 'Weg 2', 'zipcode' => '04109', 'city' => 'Leipzig', 'vatId' => 'DE123456789', 'countryId' => $country, 'stateId' => null, 'attributes' => []]),
            'shippingAddress' => array_merge(array_diff_key($billing, ['vatId' => true]), ['firstname' => 'Max', 'lastname' => 'Muster', 'street' => 'Weg 3', 'zipcode' => '04109', 'city' => 'Leipzig', 'company' => 'Probe GmbH', 'countryId' => $otherCountry, 'stateId' => null]),
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame($shop, $saved['shop']['id']);
        static::assertSame('Erika', $saved['billingAddress']['firstname']);
        static::assertSame('DE123456789', $saved['billingAddress']['vatId']);
        static::assertSame($country, $saved['billingAddress']['countryId']);
        static::assertSame('Probe GmbH', $saved['shippingAddress']['company']);
        static::assertSame($otherCountry, $saved['shippingAddress']['countryId']);
        static::assertNull($saved['shippingAddress']['vatId']);
        static::assertSame($payment, (int) $this->connection->fetchOne('SELECT paymentID FROM s_order WHERE id = ?', [$id]));
        static::assertSame($dispatch, (int) $this->connection->fetchOne('SELECT dispatchID FROM s_order WHERE id = ?', [$id]));
        static::assertSame('Weg 2', $this->connection->fetchOne('SELECT street FROM s_order_billingaddress WHERE orderID = ?', [$id]));
        // the address of the customer account stays as it was
        static::assertNotSame('Erika', $this->connection->fetchOne('SELECT firstname FROM s_user_addresses WHERE user_id = ? ORDER BY id LIMIT 1', [$customerId]));
    }

    public function testAddressesAreShortened(): void
    {
        static::assertSame('10.0.0.xxx', OrderDetailController::maskAddress('10.0.0.7'));
        static::assertSame('2001:db8:85a3::', OrderDetailController::maskAddress('2001:db8:85a3::8a2e:370:7334'));
        static::assertSame('anonym', OrderDetailController::maskAddress('anonym'));
        static::assertNull(OrderDetailController::maskAddress(null));
    }

    public function testPositions(): void
    {
        $customerId = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $id = $this->insertOrder($customerId, 'K', '2025-09-01 08:00:00', 29.97, 0, 17);
        $other = $this->insertOrder($customerId, 'L', '2025-09-01 09:00:00', 10.0, 0, 17);
        $this->connection->update('s_order', [
            'changed' => '2025-09-01 08:05:00',
            'net' => 0,
            'taxfree' => 0,
            'is_proportional_calculation' => 0,
            'invoice_shipping' => 0,
            'invoice_shipping_net' => 0,
        ], ['id' => $id]);
        $this->insertPosition($id, $this->marker . 'ART6', 3, 9.99);
        $this->insertPosition($other, $this->marker . 'ART7', 1, 10.0);
        $foreign = (int) $this->connection->fetchOne('SELECT id FROM s_order_details WHERE orderID = ?', [$other]);
        $variant = $this->connection->fetchAssociative(
            "SELECT d.id, d.ordernumber, d.instock, a.taxID FROM s_articles_details d
             INNER JOIN s_articles a ON a.id = d.articleID
             INNER JOIN s_articles_prices p ON p.articledetailsID = d.id AND p.pricegroup = 'EK' AND p.`from` = 1
             WHERE d.kind = 1 AND a.active = 1 ORDER BY d.id LIMIT 1"
        );
        static::assertIsArray($variant);
        $stock = static fn (Connection $connection): int => (int) $connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$variant['id']]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $path = '/v1/orders/' . $id . '/positions';

        $items = $this->decode($this->request('GET', $path, $cookies))['items'];
        static::assertCount(1, $items);
        static::assertArrayHasKey('taxId', $items[0]);
        static::assertSame([], $items[0]['attributes']);

        $options = $this->decode($this->request('GET', '/v1/orders/position-options', $cookies));
        static::assertContains(0, array_column($options['statuses'], 'id'));
        static::assertContains((int) $variant['taxID'], array_column($options['taxes'], 'id'));

        $response = $this->request('GET', '/v1/orders/' . $id . '/product-search?search=' . urlencode((string) $variant['ordernumber']), $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $found = $this->decode($response)['items'];
        static::assertSame((string) $variant['ordernumber'], $found[0]['number']);
        static::assertSame((int) $variant['id'], $found[0]['variantId']);
        static::assertIsFloat($found[0]['price']);
        static::assertSame(400, $this->request('GET', '/v1/orders/' . $id . '/product-search?search=x', $cookies)->getStatusCode());

        $response = $this->request('POST', $path, $cookies, $writing, ['changed' => '2025-09-01 08:05:00', 'articleNumber' => '', 'quantity' => -1, 'price' => 'x', 'taxId' => 999999, 'note' => 1]);
        static::assertSame(422, $response->getStatusCode());
        $errors = $this->decode($response)['errors'];
        foreach ([['articleNumber', 'required'], ['articleName', 'required'], ['quantity', 'range'], ['price', 'type'], ['taxId', 'option'], ['note', 'unknown']] as [$field, $code]) {
            static::assertContains(['field' => $field, 'code' => $code], $errors);
        }
        static::assertSame(409, $this->request('POST', $path, $cookies, $writing, ['changed' => '2025-09-01 08:00:00'])->getStatusCode());

        $before = $stock($this->connection);
        $response = $this->request('POST', $path, $cookies, $writing, [
            'changed' => '2025-09-01 08:05:00',
            'articleNumber' => $variant['ordernumber'],
            'articleName' => ' Neu ',
            'quantity' => 2,
            'price' => 10.0,
            'taxId' => (int) $variant['taxID'],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $created = $this->decode($response);
        static::assertCount(2, $created['items']);
        $new = $created['items'][1];
        static::assertSame($created['id'], $new['id']);
        static::assertSame('Neu', $new['name']);
        static::assertSame((int) $variant['id'], $new['variantId']);
        static::assertSame(0, $new['status']['id']);
        // stock booked by the core, totals recalculated
        static::assertSame($before - 2, $stock($this->connection));
        static::assertSame(49.97, $created['order']['invoiceAmount']);
        static::assertNotSame('2025-09-01 08:05:00', $created['order']['changed']);

        $changed = $created['order']['changed'];
        static::assertSame(404, $this->request('PUT', $path . '/' . $foreign, $cookies, $writing, ['changed' => $changed, 'quantity' => 1])->getStatusCode());
        $response = $this->request('PUT', $path . '/' . $new['id'], $cookies, $writing, ['changed' => $changed, 'quantity' => 3, 'statusId' => 1]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $updated = $this->decode($response);
        static::assertSame(3, $updated['items'][1]['quantity']);
        static::assertSame(1, $updated['items'][1]['status']['id']);
        static::assertSame($before - 3, $stock($this->connection));
        static::assertSame(59.97, $updated['order']['invoiceAmount']);

        $changed = $updated['order']['changed'];
        $response = $this->request('POST', $path . '/delete', $cookies, $writing, ['changed' => $changed, 'ids' => [$new['id'], $foreign]]);
        static::assertSame([['field' => 'ids', 'code' => 'option']], $this->decode($response)['errors']);
        $response = $this->request('POST', $path . '/delete', $cookies, $writing, ['changed' => $changed, 'ids' => [$new['id']]]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $deleted = $this->decode($response);
        static::assertCount(1, $deleted['items']);
        static::assertSame($before, $stock($this->connection));
        static::assertSame(29.97, $deleted['order']['invoiceAmount']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_details WHERE orderID = ?', [$other]));
    }

    /**
     * A copy of the first order of the test shop with its billing and shipping address, marked for the search.
     */
    private function insertOrder(int $customerId, string $suffix, string $time, float $amount, int $status, int $cleared): int
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        $source = (int) $order['id'];
        unset($order['id']);
        $id = $this->insertRow('s_order', array_merge($order, [
            'ordernumber' => $this->marker . $suffix,
            'userID' => $customerId,
            'ordertime' => $time,
            'invoice_amount' => $amount,
            'status' => $status,
            'cleared' => $cleared,
            'comment' => '',
            'customercomment' => '',
            'internalcomment' => '',
        ]));
        foreach (['s_order_billingaddress', 's_order_shippingaddress'] as $table) {
            $address = $this->connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE orderID = ?', [$source]);
            if (\is_array($address)) {
                unset($address['id']);
                $this->insertRow($table, array_merge($address, ['orderID' => $id, 'userID' => $customerId]));
            }
        }

        return $id;
    }

    private function insertPosition(int $orderId, string $number, int $quantity, float $price): void
    {
        $position = $this->connection->fetchAssociative('SELECT * FROM s_order_details ORDER BY id LIMIT 1');
        static::assertIsArray($position);
        unset($position['id']);
        $this->insertRow('s_order_details', array_merge($position, [
            'orderID' => $orderId,
            'ordernumber' => (string) $this->connection->fetchOne('SELECT ordernumber FROM s_order WHERE id = ?', [$orderId]),
            'articleordernumber' => $number,
            'quantity' => $quantity,
            'price' => $price,
        ]));
    }

    private function insertDocument(int $orderId, string $number): void
    {
        $this->connection->insert('s_order_documents', [
            'date' => '2025-06-01',
            'type' => 1,
            'userID' => (int) $this->connection->fetchOne('SELECT userID FROM s_order WHERE id = ?', [$orderId]),
            'orderID' => $orderId,
            'amount' => 30.0,
            'docID' => $number,
            'hash' => md5($number),
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insertRow(string $table, array $row): int
    {
        $columns = array_map(fn (string $column): string => $this->connection->quoteIdentifier($column), array_map('strval', array_keys($row)));
        $this->connection->executeStatement(
            'INSERT INTO ' . $this->connection->quoteIdentifier($table) . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')',
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }

    private function login(): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $csrf = $this->decode($response)['csrfToken'];
        static::assertIsString($csrf);

        return $csrf;
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => 'http://localhost'];
        }

        return $this->handler->handle(Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $json !== null ? (string) json_encode($json) : null));
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookie(): array
    {
        $session = $this->getContainer()->get('backendsession');

        return [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
