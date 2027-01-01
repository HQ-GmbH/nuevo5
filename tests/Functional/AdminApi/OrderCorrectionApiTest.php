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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\Components\Datev\DatevDocumentLoader;
use Nuevo5\Components\Document\CorrectionException;
use Nuevo5\Components\Document\DocumentCorrections;
use Nuevo5\Components\Document\DocumentLockedException;
use Nuevo5\Components\Document\DocumentPositions;
use Nuevo5\Components\Document\InvoiceBalances;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Shopware_Components_Document;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cancellations and credit notes over parts of an invoice through the Admin API and the document component.
 *
 * The order: 3 x 19.99 (19 %), 2 x 10.70 (7 %), voucher -10.00 (19 %), shipping 4.90 (19 %) = 76.27, net 66.11.
 */
class OrderCorrectionApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const CONFIG = [
        'netto' => false,
        'bid' => '',
        'date' => '15.01.2027',
        'delivery_date' => '14.01.2027',
        'shippingCostsAsPosition' => true,
        '_renderer' => 'pdf',
        '_preview' => false,
    ];

    private AdminApiHandler $handler;

    private Connection $connection;

    private FilesystemOperator $files;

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
        $this->files = $container->get('shopware.filesystem.private');
        $this->marker = 'n5d' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        // the rows go with the transaction, the files written by the tests are removed here
        foreach ($this->connection->fetchFirstColumn('SELECT doc.hash FROM s_order_documents doc INNER JOIN s_order o ON o.id = doc.orderID WHERE o.ordernumber LIKE ?', [$this->marker . '%']) as $hash) {
            $file = sprintf('documents/%s.pdf', basename((string) $hash));
            if ((string) $hash !== '' && $this->files->fileExists($file)) {
                $this->files->delete($file);
            }
        }
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    /**
     * The address and the positions are stored and shown, but no sign-in data of the customer, see EntityAccess.
     */
    public function testStoredDocumentsContainNoSecretFields(): void
    {
        $id = $this->insertOrder();
        $secret = $this->marker . '-secret';
        $this->connection->update('s_order', ['temporaryID' => $secret], ['id' => $id]);
        $this->connection->executeStatement('UPDATE s_user SET sessionID = ?, confirmationkey = ?, password = ? WHERE id = (SELECT userID FROM s_order WHERE id = ?)', [$secret, $secret, $secret, $id]);
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);

        $texts = [];
        foreach (['s_nuevo5_documents', 's_nuevo5_document_contents', 's_nuevo5_document_positions'] as $table) {
            $rows = $this->connection->fetchAllAssociative('SELECT * FROM ' . $table . ' WHERE document_id = ?', [$invoice['id']]);
            static::assertNotEmpty($rows, $table);
            $texts[$table] = (string) json_encode($rows, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);
        }
        static::assertStringContainsString('countryiso', $texts['s_nuevo5_document_contents']);
        foreach (['', '/documents', '/documents/history', '/corrections'] as $path) {
            $response = $this->request('GET', '/v1/orders/' . $id . $path, $cookies);
            static::assertSame(200, $response->getStatusCode(), $path);
            $texts[$path] = (string) $response->getContent();
        }
        foreach ($texts as $source => $text) {
            static::assertStringNotContainsString($secret, $text, $source);
        }
    }

    public function testReturnsThatArriveOneAfterAnother(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $path = '/v1/orders/' . $id . '/corrections';
        static::assertStringContainsString('"invoices":[]', (string) $this->request('GET', $path, $cookies)->getContent());
        $invoice = $this->createInvoice($id, $cookies, $writing);

        $overview = $this->decode($this->request('GET', $path, $cookies));
        $balance = $overview['invoices'][0];
        static::assertSame([$invoice['id'], 76.27, 76.27, true, false, null, 'EUR'], [$balance['id'], (float) $balance['amount'], (float) $balance['openAmount'], $balance['open'], $balance['derived'], $balance['problem'], $balance['currency']]);
        static::assertSame(['product', 'product', 'discount', 'shipping'], array_column($balance['positions'], 'kind'));
        static::assertSame(['cancellation', 'credit'], array_column($overview['types'], 'key'));

        // First return: one of three, as cancellation
        $choice = ['invoiceId' => $invoice['id'], 'state' => $balance['state'], 'positions' => [['position' => 1, 'quantity' => 1]]];
        $proposal = $this->decode($this->request('POST', $path . '/proposal', $cookies, $writing, $choice));
        static::assertEquals([['position' => 1, 'quantity' => 1, 'amount' => 19.99], ['position' => 3, 'quantity' => 1, 'amount' => -2.46]], $proposal['positions']);
        static::assertEquals([14.73, 17.53, 58.74], [$proposal['net'], $proposal['gross'], $proposal['left']]);
        static::assertEquals([['rate' => 19, 'net' => 14.73, 'tax' => 2.8]], $proposal['taxes']);
        $choice['typeId'] = $this->typeId('cancellation');
        $preview = $this->request('POST', $path . '/preview', $cookies, $writing, $choice);
        static::assertSame(200, $preview->getStatusCode(), (string) $preview->getContent());
        static::assertStringStartsWith('%PDF', (string) $preview->getContent());
        static::assertSame(1, $this->documentCount($id), 'nothing saved');

        $response = $this->request('POST', $path, $cookies, $writing, $choice);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $first = $this->decode($response)['document'];
        static::assertEquals([-17.53, $invoice['number']], [$first['amount'], $first['referenceNumber']]);
        static::assertEquals(58.74, array_column($this->decode($response)['items'], null, 'id')[$invoice['id']]['openAmount']);

        // The same request again, as after a double click
        $response = $this->request('POST', $path, $cookies, $writing, $choice);
        static::assertSame([409, 'correction_changed'], [$response->getStatusCode(), $this->decode($response)['code']]);
        static::assertSame(2, $this->documentCount($id));

        // Second return: a credit note with the other article
        $state = $this->decode($this->request('GET', $path, $cookies))['invoices'][0]['state'];
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $this->typeId('credit'), 'state' => $state, 'positions' => [['position' => 2, 'quantity' => 2]]] + $choice);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $second = $this->decode($response)['document'];
        static::assertEquals([18.77, $invoice['number']], [$second['amount'], $second['referenceNumber']]);

        // More than is left
        $balance = $this->decode($this->request('GET', $path, $cookies))['invoices'][0];
        static::assertSame([2, 0, 1, 1], array_column($balance['positions'], 'openQuantity'));
        static::assertEquals([39.98, 0, -4.91, 4.9], array_column($balance['positions'], 'openAmount'));
        $response = $this->request('POST', $path, $cookies, $writing, ['state' => $balance['state'], 'positions' => [['position' => 1, 'quantity' => 3]]] + $choice);
        static::assertSame([422, 'correction_exceeds', 1], [$response->getStatusCode(), $this->decode($response)['code'], $this->decode($response)['position']]);

        // The rest
        $response = $this->request('POST', $path, $cookies, $writing, ['state' => $balance['state'], 'everything' => true, 'positions' => [], 'comment' => 'Rest'] + $choice);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $third = $this->decode($response)['document'];
        static::assertEquals(-39.97, $third['amount']);
        static::assertSame((int) $first['number'] + 1, (int) $third['number'], 'the next number of its range');
        $balance = $this->decode($this->request('GET', $path, $cookies))['invoices'][0];
        static::assertSame([false, 0.0], [$balance['open'], (float) $balance['openAmount']]);
        static::assertSame([$first['id'], $second['id'], $third['id']], array_column($balance['corrections'], 'id'));
        $response = $this->request('POST', $path, $cookies, $writing, ['state' => $balance['state'], 'everything' => true, 'positions' => []] + $choice);
        static::assertSame([409, 'correction_nothing_left'], [$response->getStatusCode(), $this->decode($response)['code']]);

        // Stored positions: the sums are those of the invoice, DATEV reads them
        $contents = $this->contents([$invoice['id'], $first['id'], $second['id'], $third['id']]);
        static::assertSame([7627, 1753, 1877, 3997], array_map(static fn (array $entry): int => $entry['content']->sum(false), array_values($contents)));
        static::assertSame([6611, 1473, 1779, 3359], array_map(static fn (array $entry): int => $entry['content']->sum(true), array_values($contents)));
        $this->connection->executeStatement('UPDATE s_order_details SET price = 1, quantity = 1 WHERE orderID = ?', [$id]);
        $documents = $this->getContainer()->get(DatevDocumentLoader::class)->load([$first['id'], $third['id']])['documents'];
        static::assertEquals([[19.99, -2.46], [39.98, -4.91, 4.9]], [array_column($documents[$first['id']]->positions, 'amount'), array_column($documents[$third['id']]->positions, 'amount')]);
        static::assertSame(1753, $documents[$first['id']]->amountCents);
    }

    public function testValidationAndRights(): void
    {
        $id = $this->insertOrder();
        static::assertSame(401, $this->request('GET', '/v1/orders/' . $id . '/corrections')->getStatusCode());
        [$cookies, $writing] = $this->signIn();
        $path = '/v1/orders/' . $id . '/corrections';
        static::assertSame(404, $this->request('GET', '/v1/orders/999999999/corrections', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('POST', $path, $cookies, [], [])->getStatusCode(), 'without CSRF token');
        $errors = $this->decode($this->request('POST', $path, $cookies, $writing, [
            'typeId' => $this->typeId('invoice'), 'everything' => 'yes', 'displayDate' => '2027-02-30', 'comment' => 1, 'netto' => true,
            'positions' => [['position' => 1], ['position' => 1, 'quantity' => 1, 'amount' => 2], ['position' => 2, 'quantity' => 1.5], ['position' => 3, 'amount' => 1.234], ['position' => 4, 'quantity' => 1], ['position' => 4, 'quantity' => 1]],
        ]))['errors'];
        static::assertSame(['netto', 'invoiceId', 'state', 'everything', 'positions.0', 'positions.1', 'positions.2', 'positions.3', 'positions.5', 'typeId', 'displayDate', 'comment'], array_column($errors, 'field'));
        $response = $this->request('POST', $path . '/proposal', $cookies, $writing, ['invoiceId' => 1, 'state' => '']);
        static::assertSame([422, 'correction_unknown_invoice'], [$response->getStatusCode(), $this->decode($response)['code']]);
    }

    /**
     * The full documents of the document form, batch and classic backend.
     */
    public function testFullDocumentsAsBefore(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        // The order is changed after the invoice; the cancellation has the amounts of the invoice
        $this->connection->executeStatement('UPDATE s_order_details SET price = 1 WHERE orderID = ? AND modus = 0', [$id]);
        $response = $this->request('POST', '/v1/orders/' . $id . '/documents', $cookies, $writing, ['typeId' => $this->typeId('cancellation')]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        static::assertEquals(-76.27, $this->decode($response)['document']['amount']);

        $response = $this->request('POST', '/v1/orders/' . $id . '/documents', $cookies, $writing, ['typeId' => $this->typeId('credit')]);
        static::assertSame([409, 'accounting_document_exists'], [$response->getStatusCode(), $this->decode($response)['code']]);
        $numbers = array_column($this->decode($this->request('GET', '/v1/orders/' . $id . '/documents/numbers', $cookies))['types'], null, 'id');
        static::assertFalse($numbers[$this->typeId('cancellation')]['kept']);
        static::assertSame($invoice['number'], $numbers[$this->typeId('invoice')]['nextNumber']);
        static::assertSame(2, $this->documentCount($id));
    }

    public function testACancellationNeedsAnInvoice(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $response = $this->request('POST', '/v1/orders/' . $id . '/documents', $cookies, $writing, ['typeId' => $this->typeId('cancellation')]);
        static::assertSame([422, 'correction_invoice_missing'], [$response->getStatusCode(), $this->decode($response)['code'] ?? null], (string) $response->getContent());
        $batch = $this->decode($this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$id], 'document' => ['typeId' => $this->typeId('cancellation')]]));
        static::assertSame([false, 'invoice_missing'], [$batch['items'][0]['ok'], $batch['items'][0]['error']['code'] ?? null], json_encode($batch, \JSON_THROW_ON_ERROR));
        static::assertSame(0, $this->documentCount($id));

        // A credit note without an invoice is still possible, and so are documents of plugins with their own rules
        $this->render($id, 'credit');
        $this->render($id, 'cancellation', ['_allowMultipleDocuments' => true]);
        static::assertSame(2, $this->documentCount($id));
    }

    public function testAFullDocumentIsRefusedAfterAPart(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $this->createPart($id, $invoice['id'], [1 => 1]);
        try {
            $this->render($id, 'cancellation');
            static::fail('The invoice has a correction already.');
        } catch (DocumentLockedException $exception) {
            static::assertSame(DocumentLockedException::CORRECTED, $exception->reason);
        }
        $batch = $this->decode($this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$id], 'document' => ['typeId' => $this->typeId('credit')]]));
        static::assertSame('accounting_document_exists', $batch['items'][0]['documentSkipped'] ?? null, json_encode($batch, \JSON_THROW_ON_ERROR));
        // No mail about a credit note that does not exist
        $batch = $this->decode($this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$id], 'document' => ['typeId' => $this->typeId('credit')], 'mail' => true, 'attachDocument' => true]));
        static::assertSame([true, null, 'nothing_changed', []], [$batch['items'][0]['ok'], $batch['items'][0]['mail'], $batch['items'][0]['mailSkipped'], $batch['items'][0]['attachments']]);
        static::assertSame(2, $this->documentCount($id));
    }

    /**
     * Two requests that both read the same state before one of them creates its document.
     */
    public function testTheSecondOfTwoRequestsIsRefused(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $range = $this->ranges();
        $first = $this->initPart($id, $invoice['id'], [1 => 1]);
        $second = $this->initPart($id, $invoice['id'], [1 => 1]);
        $first->render();
        $afterFirst = $this->ranges();
        static::assertNotSame($range, $afterFirst);
        try {
            $second->render();
            static::fail('The invoice has changed.');
        } catch (CorrectionException $exception) {
            static::assertSame(CorrectionException::CHANGED, $exception->reason);
        }
        static::assertSame($afterFirst, $this->ranges(), 'no gap in the number range');
        static::assertSame(2, $this->documentCount($id));
    }

    public function testInvoicesFromBeforeThePositionsWereStored(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $this->forget($invoice['id']);
        $path = '/v1/orders/' . $id . '/corrections';

        // The order still has the amount of the invoice
        $balance = $this->decode($this->request('GET', $path, $cookies))['invoices'][0];
        static::assertSame([true, null, 4], [$balance['derived'], $balance['problem'], \count($balance['positions'])]);
        static::assertSame([], $this->contents([$invoice['id']]), 'reading saves nothing');

        // Changed: nothing until the order has the amount of the invoice again
        $this->connection->executeStatement('UPDATE s_order_details SET price = 1 WHERE orderID = ? AND modus = 0', [$id]);
        $changed = $this->decode($this->request('GET', $path, $cookies))['invoices'][0];
        static::assertSame([false, 'positions_unknown', true, []], [$changed['derived'], $changed['problem'], $changed['open'], $changed['positions']]);
        $response = $this->request('POST', $path . '/proposal', $cookies, $writing, ['invoiceId' => $invoice['id'], 'state' => $changed['state'], 'everything' => true]);
        static::assertSame([422, 'correction_positions_unknown'], [$response->getStatusCode(), $this->decode($response)['code']]);

        $this->restorePrices($id);
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $this->typeId('credit'), 'invoiceId' => $invoice['id'], 'state' => $balance['state'], 'positions' => [['position' => 2, 'quantity' => 1]]]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $stored = $this->contents([$invoice['id']])[$invoice['id']];
        static::assertSame(['derived', 7627, true], [$stored['content']->source, $stored['content']->sum(false), $stored['intact']]);
        static::assertSame(1, $this->decode($this->request('GET', $path, $cookies))['invoices'][0]['positions'][1]['openQuantity']);
    }

    /**
     * Prices of the order were raised or lowered after an invoice without stored positions: a full document would have
     * another amount than the invoice.
     */
    public function testAFullDocumentAlwaysHasTheAmountOfTheInvoice(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $this->forget($invoice['id']);
        $ranges = $this->ranges();
        $create = fn (string $type): Response => $this->request('POST', '/v1/orders/' . $id . '/documents', $cookies, $writing, ['typeId' => $this->typeId($type)]);
        foreach ([100.0, 1.0] as $price) {
            $this->connection->executeStatement('UPDATE s_order_details SET price = ? WHERE orderID = ? AND modus = 0', [$price, $id]);
            foreach (['cancellation', 'credit'] as $type) {
                $response = $create($type);
                static::assertSame([422, 'correction_positions_unknown'], [$response->getStatusCode(), $this->decode($response)['code']]);
            }
            $batch = $this->decode($this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$id], 'document' => ['typeId' => $this->typeId('credit')], 'mail' => true]));
            static::assertSame(['correction_positions_unknown', null], [$batch['items'][0]['error']['code'], $batch['items'][0]['mail']]);
        }
        static::assertSame([1, $ranges], [$this->documentCount($id), $this->ranges()], 'nothing saved, no number taken');

        $this->restorePrices($id);
        $response = $create('cancellation');
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        static::assertEquals(-76.27, $this->decode($response)['document']['amount']);
        static::assertSame('derived', $this->contents([$invoice['id']])[$invoice['id']]['content']->source);
    }

    public function testNoFullDocumentForAnInvoiceWithChangedPositions(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $this->connection->executeStatement('UPDATE ' . DocumentPositions::POSITIONS . ' SET amount_gross = 1 WHERE document_id = ? AND position = 1', [$invoice['id']]);
        $response = $this->request('POST', '/v1/orders/' . $id . '/documents', $cookies, $writing, ['typeId' => $this->typeId('cancellation')]);
        static::assertSame([422, 'correction_positions_changed'], [$response->getStatusCode(), $this->decode($response)['code']]);
        static::assertSame(1, $this->documentCount($id));
        // Plugins that add documents have no limit, as before
        $this->render($id, 'cancellation', ['_allowMultipleDocuments' => true]);
        static::assertSame(2, $this->documentCount($id));
    }

    /**
     * A plugin has changed the amount of the documents, but not their positions.
     */
    public function testAnInvoiceWithAnotherAmountThanItsPositions(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $events = $this->getContainer()->get('events');
        $listener = new Enlight_Event_Handler_Default('Shopware_Models_Order_Document_Filter_Parameters', static function (Enlight_Event_EventArgs $args): array {
            return ['amount' => 70.0] + $args->getReturn();
        });
        $events->registerListener($listener);
        try {
            $invoice = $this->createInvoice($id, $cookies, $writing);
            static::assertSame('whole_only', $this->decode($this->request('GET', '/v1/orders/' . $id . '/corrections', $cookies))['invoices'][0]['problem']);
            $this->forget($invoice['id']);
            static::assertSame('whole_only', $this->decode($this->request('GET', '/v1/orders/' . $id . '/corrections', $cookies))['invoices'][0]['problem']);
            $response = $this->request('POST', '/v1/orders/' . $id . '/documents', $cookies, $writing, ['typeId' => $this->typeId('cancellation')]);
        } finally {
            $events->removeListener($listener);
        }
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        static::assertNotEquals(76.27, $invoice['amount']);
        static::assertEquals(-$invoice['amount'], $this->decode($response)['document']['amount']);
        static::assertFalse($this->decode($this->request('GET', '/v1/orders/' . $id . '/corrections', $cookies))['invoices'][0]['open']);
    }

    /**
     * A plugin that cancels parts of old invoices: as before, but never more than the invoice.
     */
    public function testAPluginChoosesPartsOfAnOldInvoice(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $this->forget($invoice['id']);
        $this->connection->executeStatement('UPDATE s_order_details SET price = 30 WHERE orderID = ? AND modus = 0', [$id]);
        $amount = 80.0;
        $events = $this->getContainer()->get('events');
        $listener = new Enlight_Event_Handler_Default('Shopware_Models_Order_Document_Filter_Parameters', static function (Enlight_Event_EventArgs $args) use (&$amount): array {
            return ['amount' => $amount] + $args->getReturn();
        });
        $events->registerListener($listener);
        try {
            try {
                $this->render($id, 'cancellation');
                static::fail('More than the invoice.');
            } catch (CorrectionException $exception) {
                static::assertSame(CorrectionException::POSITIONS_UNKNOWN, $exception->reason);
            }
            $amount = 20.0;
            $this->render($id, 'cancellation');
        } finally {
            $events->removeListener($listener);
        }
        static::assertSame(2, $this->documentCount($id));
    }

    public function testOrdersOfDeletedCustomers(): void
    {
        $id = $this->insertOrder(['userID' => 987654321]);
        $this->connection->executeStatement('UPDATE s_order_billingaddress SET userID = 987654321 WHERE orderID = ?', [$id]);
        $this->connection->executeStatement('UPDATE s_order_shippingaddress SET userID = 987654321 WHERE orderID = ?', [$id]);
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $this->forget($invoice['id']);
        $response = $this->request('GET', '/v1/orders/' . $id . '/corrections', $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertTrue($this->decode($response)['invoices'][0]['derived']);
        $this->createPart($id, $invoice['id'], [1 => 1]);
        static::assertSame(2, $this->documentCount($id));
    }

    public function testAnOldCancellationCountsForTheWholeInvoice(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $this->connection->insert('s_order_documents', ['date' => date('Y-m-d'), 'type' => $this->typeId('cancellation'), 'userID' => 1, 'orderID' => $id, 'amount' => -10, 'docID' => (string) $invoice['number'], 'hash' => '']);
        $balance = $this->decode($this->request('GET', '/v1/orders/' . $id . '/corrections', $cookies))['invoices'][0];
        static::assertSame([false, 0.0], [$balance['open'], (float) $balance['openAmount']]);
        $response = $this->request('POST', '/v1/orders/' . $id . '/corrections/proposal', $cookies, $writing, ['invoiceId' => $invoice['id'], 'state' => $balance['state'], 'everything' => true]);
        static::assertSame([409, 'correction_nothing_left'], [$response->getStatusCode(), $this->decode($response)['code']]);
    }

    public function testNetOrdersAndForeignCurrency(): void
    {
        $id = $this->insertOrder(['net' => 1, 'currency' => 'USD', 'currencyFactor' => 1.25]);
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $balance = $this->decode($this->request('GET', '/v1/orders/' . $id . '/corrections', $cookies))['invoices'][0];
        static::assertSame([true, 'USD'], [$balance['net'], $balance['currency']]);
        static::assertSame((float) $balance['amount'], (float) $balance['openAmount'], 'net prices, but the amount of the document is gross');
        static::assertEquals(59.97, $balance['positions'][0]['amount'], 'net, as the order shows it');
        $this->connection->executeStatement('UPDATE s_order SET currencyFactor = 1.5 WHERE id = ?', [$id]);
        $this->createPart($id, $invoice['id'], [1 => 3]);
        $this->createPart($id, $invoice['id'], null);
        $ids = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_order_documents WHERE orderID = ? ORDER BY id', [$id]));
        $contents = $this->contents($ids);
        static::assertSame($contents[$ids[0]]['content']->sum(false), $contents[$ids[1]]['content']->sum(false) + $contents[$ids[2]]['content']->sum(false));
        static::assertSame($contents[$ids[0]]['content']->sum(true), $contents[$ids[1]]['content']->sum(true) + $contents[$ids[2]]['content']->sum(true));
        static::assertSame(1.25, $contents[$ids[2]]['content']->currencyFactor, 'rate of the invoice');
        $amounts = array_map(floatval(...), $this->connection->fetchFirstColumn('SELECT amount FROM s_order_documents WHERE orderID = ? ORDER BY id', [$id]));
        static::assertSame(0.0, round(array_sum($amounts), 2));
    }

    public function testTaxFreeOrders(): void
    {
        $id = $this->insertOrder(['net' => 1, 'taxfree' => 1]);
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $this->createPart($id, $invoice['id'], [1 => 1, 2 => 1]);
        $this->createPart($id, $invoice['id'], null);
        $amounts = array_map(floatval(...), $this->connection->fetchFirstColumn('SELECT amount FROM s_order_documents WHERE orderID = ? ORDER BY id', [$id]));
        static::assertCount(3, $amounts);
        static::assertSame(0.0, round(array_sum($amounts), 2));
    }

    public function testPluginsChooseThePositionsThemselves(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $events = $this->getContainer()->get('events');
        // A plugin takes the article of the second position out of the document
        $listener = new Enlight_Event_Handler_Default('Shopware_Models_Order_Document_Filter_Parameters', static function (Enlight_Event_EventArgs $args): array {
            $parameters = $args->getReturn();
            $position = $parameters['positions'][1];
            unset($parameters['positions'][1]);
            $parameters['amount'] -= $position['amount'];
            $parameters['amountNetto'] -= $position['amount_netto'];

            return $parameters;
        });
        $events->registerListener($listener);
        try {
            $document = $this->render($id, 'cancellation');
        } finally {
            $events->removeListener($listener);
        }
        $content = $this->contents([(int) $document->_documentRowID])[(int) $document->_documentRowID]['content'];
        static::assertSame([1, 3, 4], array_column(array_map(static fn ($position): array => ['p' => $position->invoicePosition], $content->positions), 'p'));
        static::assertSame(7627 - 2140, $content->sum(false));
        $balance = $this->getContainer()->get(InvoiceBalances::class)->byId($id, $invoice['id']);
        static::assertSame(2, $balance?->left[2]['quantity']);

        // Plugins may still add as many documents as they want
        $this->render($id, 'cancellation', ['_allowMultipleDocuments' => true]);
        static::assertSame(3, $this->documentCount($id));
    }

    public function testThePdfHasThePartOnly(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $events = $this->getContainer()->get('events');
        $html = '';
        $listener = new Enlight_Event_Handler_Default('Shopware_Components_Document_Render_FilterHtml', static function (Enlight_Event_EventArgs $args) use (&$html): void {
            $html = (string) $args->getReturn();
        });
        $events->registerListener($listener);
        try {
            $this->createPart($id, $invoice['id'], [2 => 1], 'cancellation');
        } finally {
            $events->removeListener($listener);
        }
        static::assertStringContainsString($this->marker . 'B', $html);
        static::assertStringNotContainsString($this->marker . 'A', $html);
        static::assertStringContainsString($invoice['number'], $html);
        static::assertMatchesRegularExpression('/-\s*9,39/', $html, 'the amount of the part');
    }

    public function testChangedPositionsAreNoticed(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $positions = $this->getContainer()->get(DocumentPositions::class);
        $states = static function () use ($positions): array {
            $states = [];
            foreach ($positions->verify() as $document) {
                $states[$document['id']] = $document['intact'];
            }

            return $states;
        };
        static::assertTrue($states()[$invoice['id']]);
        $this->connection->executeStatement('UPDATE ' . DocumentPositions::POSITIONS . ' SET amount_gross = 1 WHERE document_id = ? AND position = 1', [$invoice['id']]);
        static::assertFalse($states()[$invoice['id']]);
        static::assertArrayHasKey($invoice['id'], $this->getContainer()->get(DatevDocumentLoader::class)->load([$invoice['id']])['failed']);
        static::assertSame('positions_changed', $this->decode($this->request('GET', '/v1/orders/' . $id . '/corrections', $cookies))['invoices'][0]['problem']);
    }

    public function testArticlesOfAWithdrawal(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $detail = (int) $this->connection->fetchOne('SELECT id FROM s_order_details WHERE orderID = ? ORDER BY id LIMIT 1', [$id]);
        $row = ['shop_id' => 1, 'order_id' => $id, 'order_number' => 'x', 'name' => 'Test', 'email' => 'test@example.com', 'received_at' => '2027-01-01 10:00:00'];
        $this->connection->insert('s_nuevo5_withdrawal', $row + ['positions' => json_encode([['id' => $detail, 'number' => 'x', 'name' => 'x', 'quantity' => 5]], \JSON_THROW_ON_ERROR)]);
        $this->connection->insert('s_nuevo5_withdrawal', ['received_at' => '2027-01-01 09:00:00', 'scope' => 'Nur das Blaue'] + $row);
        $this->connection->insert('s_nuevo5_withdrawal', ['received_at' => '2027-01-01 08:00:00'] + $row);
        $this->connection->insert('s_nuevo5_withdrawal', ['received_at' => '2027-01-01 07:00:00', 'processed_at' => '2027-01-02 00:00:00'] + $row);

        $withdrawals = $this->decode($this->request('GET', '/v1/orders/' . $id . '/corrections', $cookies))['withdrawals'];
        static::assertSame([false, false, true], array_column($withdrawals, 'everything'));
        static::assertSame([['invoiceId' => $invoice['id'], 'positions' => [['position' => 1, 'quantity' => 3]]]], $withdrawals[0]['invoices']);
        static::assertSame([], $withdrawals[1]['invoices'][0]['positions']);
        static::assertSame([['position' => 1, 'quantity' => 3], ['position' => 2, 'quantity' => 2]], $withdrawals[2]['invoices'][0]['positions']);
    }

    /**
     * Goods of a withdrawal that come back in several parcels: what was corrected since counts.
     */
    public function testAWithdrawalIsCorrectedInParts(): void
    {
        $id = $this->insertOrder();
        [$cookies, $writing] = $this->signIn();
        $invoice = $this->createInvoice($id, $cookies, $writing);
        $detail = (int) $this->connection->fetchOne('SELECT id FROM s_order_details WHERE orderID = ? ORDER BY id LIMIT 1', [$id]);
        $insert = function (string $received, int $quantity) use ($id, $detail): int {
            return $this->insertRow('s_nuevo5_withdrawal', [
                'shop_id' => 1, 'order_id' => $id, 'order_number' => 'x', 'name' => 'Test', 'email' => 'test@example.com', 'received_at' => $received,
                'positions' => json_encode([['id' => $detail, 'number' => 'x', 'name' => 'x', 'quantity' => $quantity]], \JSON_THROW_ON_ERROR),
            ]);
        };
        // Quantities of the first article, by withdrawal, newest first
        $proposed = fn (): array => array_map(
            static fn (array $withdrawal): int => $withdrawal['invoices'][0]['positions'][0]['quantity'] ?? 0,
            $this->decode($this->request('GET', '/v1/orders/' . $id . '/corrections', $cookies))['withdrawals']
        );
        $time = static fn (string $offset): string => (new DateTimeImmutable($offset))->format('Y-m-d H:i:s');

        $first = $insert($time('-2 days'), 2);
        static::assertSame([2], $proposed());
        $this->createPart($id, $invoice['id'], [1 => 1]);
        static::assertSame([1], $proposed());
        $this->createPart($id, $invoice['id'], [1 => 1]);
        static::assertSame([0], $proposed(), 'one is left of the invoice, but it was not withdrawn');

        // Another withdrawal for the third one, sent before the cancellations: they belong to the first
        $insert($time('-1 day'), 1);
        static::assertSame([1, 0], $proposed());
        $this->connection->update('s_nuevo5_withdrawal', ['processed_at' => $time('+1 minute')], ['id' => $first]);
        static::assertSame([1], $proposed());
        $this->createPart($id, $invoice['id'], [1 => 1]);
        static::assertSame([0], $proposed());
    }

    /**
     * @return array{array<string, string>, array<string, string>}
     */
    private function signIn(): array
    {
        $csrf = $this->login();

        return [$this->sessionCookie(), ['HTTP_X_CSRF_TOKEN' => $csrf]];
    }

    /**
     * @param array<string, string> $cookies
     * @param array<string, string> $writing
     *
     * @return array<string, mixed>
     */
    private function createInvoice(int $id, array $cookies, array $writing): array
    {
        $response = $this->request('POST', '/v1/orders/' . $id . '/documents', $cookies, $writing, ['typeId' => $this->typeId('invoice')]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());

        return $this->decode($response)['document'];
    }

    /**
     * @param array<int, int>|null $quantities null: everything that is left
     */
    private function initPart(int $id, int $invoiceId, ?array $quantities, string $type = 'cancellation'): Shopware_Components_Document
    {
        $balance = $this->getContainer()->get(InvoiceBalances::class)->byId($id, $invoiceId, true);
        static::assertNotNull($balance);

        return Shopware_Components_Document::initDocument($id, $this->typeId($type), self::CONFIG + [DocumentCorrections::SELECTION => [
            'invoiceId' => $invoiceId, 'state' => $balance->state(), 'everything' => $quantities === null, 'quantities' => $quantities ?? [], 'amounts' => [],
        ]]);
    }

    /**
     * @param array<int, int>|null $quantities null: everything that is left
     */
    private function createPart(int $id, int $invoiceId, ?array $quantities, string $type = 'cancellation'): void
    {
        $this->initPart($id, $invoiceId, $quantities, $type)->render();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function render(int $id, string $type, array $config = []): Shopware_Components_Document
    {
        $document = Shopware_Components_Document::initDocument($id, $this->typeId($type), $config + self::CONFIG);
        $document->render();

        return $document;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array{content: \Nuevo5\Components\Document\DocumentContent, intact: bool, createdAt: string}>
     */
    private function contents(array $ids): array
    {
        $contents = $this->getContainer()->get(DocumentPositions::class)->find($ids);
        ksort($contents);

        return $contents;
    }

    /**
     * As if the document had been created before the positions were stored.
     */
    private function forget(int $documentId): void
    {
        foreach ([DocumentPositions::POSITIONS, DocumentPositions::CONTENTS] as $table) {
            $this->connection->delete($table, ['document_id' => $documentId]);
        }
    }

    private function documentCount(int $id): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ?', [$id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ranges(): array
    {
        return $this->connection->fetchAllKeyValue('SELECT name, number FROM s_order_number ORDER BY name');
    }

    private function restorePrices(int $id): void
    {
        foreach (['A' => 19.99, 'B' => 10.70] as $suffix => $price) {
            $this->connection->executeStatement('UPDATE s_order_details SET price = ? WHERE orderID = ? AND articleordernumber = ?', [$price, $id, $this->marker . $suffix]);
        }
    }

    private function typeId(string $key): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_core_documents WHERE `key` = ?', [$key]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insertOrder(array $values = []): int
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1 ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        $source = (int) $order['id'];
        unset($order['id']);
        $id = $this->insertRow('s_order', $values + [
            'ordernumber' => $this->marker, 'status' => 0, 'cleared' => 17, 'net' => 0, 'taxfree' => 0, 'currency' => 'EUR', 'currencyFactor' => 1,
            'invoice_amount' => 76.27, 'invoice_amount_net' => 66.11, 'invoice_shipping' => 4.9, 'invoice_shipping_net' => 4.12, 'invoice_shipping_tax_rate' => 19, 'is_proportional_calculation' => 0,
        ] + $order);
        foreach (['s_order_billingaddress', 's_order_shippingaddress'] as $table) {
            $row = $this->connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE orderID = ? ORDER BY id LIMIT 1', [$source]);
            static::assertIsArray($row);
            unset($row['id']);
            $this->insertRow($table, ['orderID' => $id] + $row);
        }
        $detail = $this->connection->fetchAssociative('SELECT * FROM s_order_details WHERE orderID = ? ORDER BY id LIMIT 1', [$source]);
        static::assertIsArray($detail);
        unset($detail['id']);
        foreach ([['A', 3, 19.99, 19, 1, 0], ['B', 2, 10.70, 7, 4, 0], ['V', 1, -10.0, 19, 1, 2]] as [$suffix, $quantity, $price, $rate, $taxId, $modus]) {
            $this->insertRow('s_order_details', [
                'orderID' => $id, 'ordernumber' => $this->marker, 'articleordernumber' => $this->marker . $suffix, 'name' => 'Position ' . $suffix,
                'quantity' => $quantity, 'price' => $price, 'tax_rate' => $rate, 'taxID' => $taxId, 'modus' => $modus,
            ] + $detail);
        }

        return $id;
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
