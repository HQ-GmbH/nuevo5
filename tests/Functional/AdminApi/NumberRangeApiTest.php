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
use Nuevo5\AdminApi\NumberRange\NumberRangeLog;
use Nuevo5\AdminApi\NumberRange\NumberRanges;
use PHPUnit\Framework\TestCase;
use Shopware\Components\NumberRangeIncrementerInterface;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Number ranges through the Admin API: password, numbers already given, numbers given meanwhile and the log.
 */
class NumberRangeApiTest extends TestCase
{
    use AdminApiBehaviour;

    public function testListAndDetailNameThePurpose(): void
    {
        $this->signIn();
        $ranges = array_column($this->requestJson(200, 'GET', '/v1/number-ranges')['data'], null, 'name');
        static::assertSame(['customers', false], [$ranges['user']['kind'], $ranges['user']['accounting']]);
        static::assertSame(['orders', false], [$ranges['invoice']['kind'], $ranges['invoice']['accounting']]);
        static::assertSame(['documents', true, ['invoice']], [$ranges['doc_0']['kind'], $ranges['doc_0']['accounting'], array_column($ranges['doc_0']['documentTypes'], 'key')]);
        static::assertSame(['documents', false, ['delivery_note']], [$ranges['doc_1']['kind'], $ranges['doc_1']['accounting'], array_column($ranges['doc_1']['documentTypes'], 'key')]);
        static::assertSame(['cancellation'], array_column($ranges['doc_3']['documentTypes'], 'key'));
        static::assertSame('unused', $ranges['sSERVICE1']['kind']);
        static::assertSame($ranges['user']['number'] + 1, $ranges['user']['next']);

        $detail = $this->requestJson(200, 'GET', '/v1/number-ranges/' . $ranges['user']['id']);
        static::assertSame([false, $detail['number'] + 1], [$detail['deletable'], $detail['check']['next']]);
        $detail = $this->requestJson(200, 'PUT', '/v1/number-ranges/' . $detail['id'], ['description' => 'n5 customers', 'changed' => $detail['changed']]);
        static::assertSame('n5 customers', $detail['description']);
        $errors = $this->requestJson(422, 'PUT', '/v1/number-ranges/' . $detail['id'], ['number' => 1, 'changed' => $detail['changed']])['errors'];
        static::assertSame(['number' => 'unknown'], array_column($errors, 'code', 'field'));
        $this->requestJson(200, 'GET', '/v1/number-ranges/schema');
    }

    public function testCriticalActionsNeedThePassword(): void
    {
        $this->signIn();
        $path = '/v1/number-ranges/' . $this->range('user')['id'];
        foreach ([['PUT', $path . '/number', ['number' => 1, 'expected' => 1]], ['POST', '/v1/number-ranges', []], ['DELETE', $path, null]] as [$method, $url, $body]) {
            static::assertSame('password_required', $this->requestJson(403, $method, $url, $body)['code'], $method);
        }
    }

    public function testNumbersOfInvoicesAreNeverGivenTwice(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $range = $this->range('doc_0');
        $path = '/v1/number-ranges/' . $range['id'];
        $this->connection()->update('s_order_number', ['number' => 900000], ['id' => $range['id']]);
        $order = (int) $this->connection()->fetchOne('SELECT id FROM s_order WHERE status <> -1 LIMIT 1');
        $this->document($order, 1, '900000');

        $check = $this->requestJson(200, 'GET', $path . '/check?number=899999');
        static::assertSame([900000, 900000, 900000, 1, true, 'refused'], [$check['current'], $check['next'], $check['highest'], $check['issuedAbove'], $check['nextTaken'], $check['decision']]);
        $answer = $this->requestJson(409, 'PUT', $path . '/number', ['number' => 899999, 'expected' => 900000, 'confirmed' => true]);
        static::assertSame(['numbers_issued', 1], [$answer['code'], $answer['check']['issuedAbove']]);
        static::assertSame(900000, $this->range('doc_0')['number']);

        // Raising always works, lowering down to the last issued number as well
        static::assertSame(900010, $this->requestJson(200, 'PUT', $path . '/number', ['number' => 900010, 'expected' => 900000])['number']);
        static::assertSame(900000, $this->requestJson(200, 'PUT', $path . '/number', ['number' => 900000, 'expected' => 900010])['number']);
    }

    public function testRaisingToANumberThatIsStillTooLowNeedsAConfirmation(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $range = $this->range('doc_0');
        $path = '/v1/number-ranges/' . $range['id'] . '/number';
        $this->connection()->update('s_order_number', ['number' => 900000], ['id' => $range['id']]);
        $this->document($this->order(), 1, '900010');
        $body = ['number' => 900009, 'expected' => 900000];
        $answer = $this->requestJson(409, 'PUT', $path, $body);
        static::assertSame(['confirm_lower', true], [$answer['code'], $answer['check']['nextTaken']]);
        static::assertSame(900009, $this->requestJson(200, 'PUT', $path, $body + ['confirmed' => true])['number']);
        $this->requestJson(200, 'PUT', $path, ['number' => 900010, 'expected' => 900009]);
    }

    public function testLoweringNeedsAConfirmationIfNotAllNumbersAreKnown(): void
    {
        $this->signIn();
        $this->confirmPassword();
        // A plugin has added letters to the number of an invoice
        $invoices = $this->range('doc_0');
        $this->connection()->update('s_order_number', ['number' => 900000], ['id' => $invoices['id']]);
        $this->document($this->order(), 1, 'RE-900000');
        $own = $this->requestJson(201, 'POST', '/v1/number-ranges', ['name' => 'n5_plugin', 'description' => 'n5', 'number' => 900000]);
        foreach ([$invoices['id'], $own['id']] as $id) {
            $path = '/v1/number-ranges/' . $id;
            static::assertFalse($this->requestJson(200, 'GET', $path)['check']['complete']);
            $body = ['number' => 899999, 'expected' => 900000];
            static::assertSame('confirm_lower', $this->requestJson(409, 'PUT', $path . '/number', $body)['code']);
            static::assertSame(899999, $this->requestJson(200, 'PUT', $path . '/number', $body + ['confirmed' => true])['number']);
        }
    }

    public function testInvoicesWithTheNumbersOfOrdersCountBoth(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $this->connection()->update('s_core_documents', ['numbers' => 'invoice'], ['id' => 1]);
        $range = $this->range('invoice');
        $path = '/v1/number-ranges/' . $range['id'];
        $this->connection()->update('s_order_number', ['number' => 900000], ['id' => $range['id']]);
        $this->connection()->executeStatement('UPDATE s_order SET ordernumber = ? WHERE id = ?', ['900000', $this->order()]);
        $detail = $this->requestJson(200, 'GET', $path);
        static::assertSame(['orders', true, [1], 900000], [$detail['kind'], $detail['accounting'], array_column($detail['documentTypes'], 'id'), $detail['check']['highest']]);
        static::assertSame('numbers_issued', $this->requestJson(409, 'PUT', $path . '/number', ['number' => 899999, 'expected' => 900000, 'confirmed' => true])['code']);
        $this->document($this->order(), 1, '900005');
        static::assertSame(900005, $this->requestJson(200, 'GET', $path)['check']['highest']);
    }

    public function testCancellationWithTheNumberOfTheInvoiceDoesNotCount(): void
    {
        $order = (int) $this->connection()->fetchOne('SELECT id FROM s_order WHERE status <> -1 LIMIT 1');
        $this->document($order, 1, '910000');
        $this->document($order, 4, '910000');
        $ranges = new NumberRanges($this->connection(), $this->getContainer()->get('config'));
        static::assertSame(0, $ranges->check('doc_3', 0, 900000)['issuedAbove']);
        $this->document($order, 4, '910001');
        static::assertSame(1, $ranges->check('doc_3', 0, 900000)['issuedAbove']);
    }

    public function testOrdersAndCustomersNeedAConfirmation(): void
    {
        $this->signIn();
        $this->confirmPassword();
        foreach (['invoice' => ['s_order', 'ordernumber'], 'user' => ['s_order_billingaddress', 'customernumber']] as $name => [$table, $column]) {
            $range = $this->range($name);
            $path = '/v1/number-ranges/' . $range['id'] . '/number';
            $this->connection()->update('s_order_number', ['number' => 900000], ['id' => $range['id']]);
            $this->connection()->executeStatement(sprintf('UPDATE %s SET %s = ? ORDER BY id DESC LIMIT 1', $table, $column), ['900000']);
            $body = ['number' => 899000, 'expected' => 900000];
            static::assertSame('confirm_lower', $this->requestJson(409, 'PUT', $path, $body)['code'], $name);
            static::assertSame(899000, $this->requestJson(200, 'PUT', $path, $body + ['confirmed' => true])['number'], $name);
        }
        $log = $this->connection()->fetchAllAssociative('SELECT text, user, type FROM s_core_log WHERE `key` = ? ORDER BY id DESC LIMIT 2', [NumberRangeLog::KEY]);
        static::assertCount(2, $log);
        static::assertStringContainsString('user from 900000 to 899000', (string) $log[0]['text']);
        static::assertNotSame('', $log[0]['user']);
    }

    public function testArticlesLeaveOutNumbersInUse(): void
    {
        $this->signIn();
        $this->connection()->executeStatement('UPDATE s_articles_details SET ordernumber = ? ORDER BY id LIMIT 1', [$this->getContainer()->get('config')->get('backendAutoOrderNumberPrefix') . '2000000000']);
        $check = $this->requestJson(200, 'GET', '/v1/number-ranges/' . $this->range('articleordernumber')['id'] . '/check?number=10');
        static::assertSame([2000000000, 'allowed'], [$check['highest'], $check['decision']]);
        static::assertStringEndsWith('11', $check['nextLabel']);
    }

    public function testANumberGivenMeanwhileIsNotOverwritten(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $range = $this->range('user');
        $path = '/v1/number-ranges/' . $range['id'] . '/number';
        $given = (int) $this->getContainer()->get('shopware.number_range_incrementer')->increment('user');
        static::assertInstanceOf(NumberRangeIncrementerInterface::class, $this->getContainer()->get('shopware.number_range_incrementer'));
        $answer = $this->requestJson(409, 'PUT', $path, ['number' => 5000000, 'expected' => $range['number'], 'confirmed' => true]);
        static::assertSame(['number_changed', $given], [$answer['code'], $answer['number']]);
        $this->requestJson(200, 'PUT', $path, ['number' => 5000000, 'expected' => $given]);
        static::assertSame(5000001, (int) $this->getContainer()->get('shopware.number_range_incrementer')->increment('user'));
        $errors = $this->requestJson(422, 'PUT', $path, ['number' => -1])['errors'];
        static::assertSame(['number' => 'min', 'expected' => 'required'], array_column($errors, 'code', 'field'));
    }

    public function testOwnRangesAreCreatedAndDeleted(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $codes = fn (array $body): array => array_column($this->requestJson(422, 'POST', '/v1/number-ranges', $body)['errors'], 'code', 'field');
        static::assertSame(['name' => 'format'], $codes(['name' => '1 x', 'description' => 'x', 'number' => 0]));
        static::assertSame(['name' => 'taken'], $codes(['name' => 'user', 'description' => 'x', 'number' => 0]));
        $range = $this->requestJson(201, 'POST', '/v1/number-ranges', ['name' => 'n5_range', 'description' => 'n5', 'number' => 100]);
        static::assertSame(['unknown', true, 100], [$range['kind'], $range['deletable'], $range['number']]);

        // A document type takes its numbers from it
        $this->connection()->update('s_core_documents', ['numbers' => 'n5_range'], ['id' => 2]);
        static::assertSame('range_in_use', $this->requestJson(409, 'DELETE', '/v1/number-ranges/' . $range['id'])['code']);
        static::assertSame('range_in_use', $this->requestJson(409, 'DELETE', '/v1/number-ranges/' . $this->range('user')['id'])['code']);
        $this->connection()->update('s_core_documents', ['numbers' => 'n5_missing'], ['id' => 2]);
        $missing = array_column($this->requestJson(200, 'GET', '/v1/number-ranges/missing')['data'], null, 'name');
        static::assertSame([2], array_column($missing['n5_missing']['documentTypes'], 'id'));
        $this->requestJson(204, 'DELETE', '/v1/number-ranges/' . $range['id']);

        // A missing range starts above the documents that exist already
        $order = (int) $this->connection()->fetchOne('SELECT id FROM s_order WHERE status <> -1 LIMIT 1');
        $this->document($order, 2, '900000');
        $body = ['name' => 'n5_missing', 'description' => 'n5'];
        static::assertSame(['number' => 'issued'], $codes($body + ['number' => 100]));
        $this->requestJson(201, 'POST', '/v1/number-ranges', $body + ['number' => 900000]);
    }

    /**
     * @return array{id: int, number: int}
     */
    private function range(string $name): array
    {
        $row = $this->connection()->fetchAssociative('SELECT id, number FROM s_order_number WHERE name = ?', [$name]);
        static::assertIsArray($row, $name);

        return ['id' => (int) $row['id'], 'number' => (int) $row['number']];
    }

    private function order(): int
    {
        return (int) $this->connection()->fetchOne('SELECT id FROM s_order WHERE status <> -1 LIMIT 1');
    }

    private function document(int $orderId, int $type, string $number): void
    {
        $this->connection()->insert('s_order_documents', ['date' => '2026-01-01', 'type' => $type, 'userID' => 1, 'orderID' => $orderId, 'amount' => 1, 'docID' => $number, 'hash' => bin2hex(random_bytes(16))]);
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
