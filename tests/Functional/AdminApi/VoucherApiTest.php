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
use Nuevo5\AdminApi\Voucher\VoucherCodeRuns;
use PHPUnit\Framework\TestCase;
use Shopware\Models\Newsletter\Container;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Vouchers in the Admin API (docs/backend/vouchers.md).
 */
class VoucherApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const DESCRIPTION = 'N5 Testgutschein';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('vouchers');
    }

    public function testCreatesReadsAndChangesAVoucher(): void
    {
        $this->signIn();
        $number = (string) $this->connection->fetchOne("SELECT ordernumber FROM s_articles_details WHERE ordernumber <> '' LIMIT 1");
        $stream = $this->insertStream();
        $created = $this->create([
            'value' => 10, 'shippingFree' => true, 'validFrom' => '2026-01-01', 'validTo' => '2099-12-31', 'articleNumbers' => [$number], 'customerStreamIds' => [$stream], 'strict' => true, 'shopId' => 1,
        ]);
        $id = (int) $created['id'];

        static::assertSame(['general', 'N5CODE', 'N5-GS', 5, 1], [$created['mode'], $created['voucherCode'], $created['orderCode'], $created['numberOfUnits'], $created['perCustomer']]);
        static::assertEquals([10, 10, 'default', 'active', 0], [$created['value'], $created['minimumCharge'], $created['tax'], $created['status'], $created['redeemed']]);
        static::assertSame([[$number], [$stream], 1, null], [$created['articleNumbers'], $created['customerStreamIds'], $created['shopId'], $created['codes']]);
        // As the shop and the Ext JS backend read them
        $row = $this->connection->fetchAssociative('SELECT restrictarticles, customer_stream_ids, taxconfig, modus, valid_to FROM s_emarketing_vouchers WHERE id = ?', [$id]);
        static::assertIsArray($row);
        static::assertSame([';' . $number . ';', '|' . $stream . '|', 'default', 0, '2099-12-31'], [$row['restrictarticles'], $row['customer_stream_ids'], $row['taxconfig'], (int) $row['modus'], $row['valid_to']]);

        $this->getContainer()->get('models')->clear();
        $changed = $this->requestJson(200, 'PUT', '/v1/vouchers/' . $id, ['changed' => $created['changed'], 'percental' => true, 'value' => 15.5, 'minimumCharge' => 0, 'validTo' => null, 'articleNumbers' => [], 'customerStreamIds' => []]);
        static::assertEquals([15.5, null, [], []], [$changed['value'], $changed['validTo'], $changed['articleNumbers'], $changed['customerStreamIds']]);
        static::assertSame('N5CODE', $changed['voucherCode']);
        static::assertNotSame($created['changed'], $changed['changed']);
        static::assertSame('', $this->connection->fetchOne('SELECT restrictarticles FROM s_emarketing_vouchers WHERE id = ?', [$id]));

        $conflict = $this->requestJson(409, 'PUT', '/v1/vouchers/' . $id, ['changed' => $created['changed'], 'description' => 'Other']);
        static::assertSame('changed', $conflict['code']);
        $this->requestJson(200, 'PUT', '/v1/vouchers/' . $id, ['changed' => null, 'force' => true, 'description' => 'N5 Umbenannt']);
        $this->requestJson(404, 'PUT', '/v1/vouchers/987654321', ['changed' => null]);
        $this->requestJson(404, 'GET', '/v1/vouchers/987654321');
    }

    /**
     * New entries are discount promotions, stored ones without a type are not changed.
     */
    public function testType(): void
    {
        $this->signIn();
        $created = $this->create(['value' => 10]);
        $id = (int) $created['id'];
        static::assertSame('discount', $created['type']);
        static::assertEquals(10, $created['minimumCharge']);
        $this->connection->insert('s_emarketing_vouchers', ['vouchercode' => 'N5PLAIN', 'ordercode' => 'N5-PLAIN', 'description' => 'N5', 'numberofunits' => 1, 'modus' => 0, 'percental' => 0, 'numorder' => 1, 'restrictarticles' => '', 'strict' => 0, 'taxconfig' => 'default']);
        $plain = (int) $this->connection->lastInsertId();
        static::assertSame('none', $this->requestJson(200, 'GET', '/v1/vouchers/' . $plain)['type']);
        $this->requestJson(200, 'PUT', '/v1/vouchers/' . $plain, ['changed' => null, 'force' => true, 'description' => 'N5 Alt']);
        static::assertNull($this->connection->fetchOne('SELECT voucher_type FROM s_emarketing_vouchers WHERE id = ?', [$plain]));
        foreach (['discount' => $id, 'none' => $plain] as $type => $expected) {
            static::assertSame([$expected], array_column($this->requestJson(200, 'GET', '/v1/vouchers?filter[orderCode][in]=N5-GS,N5-PLAIN&filter[type]=' . $type)['data'], 'id'));
        }

        // The minimum order value may be smaller only if the voucher is reduced then
        $this->getContainer()->get('models')->clear();
        $changed = $this->requestJson(200, 'PUT', '/v1/vouchers/' . $id, ['changed' => $created['changed'], 'minimumCharge' => 0]);
        $problem = $this->requestJson(422, 'PUT', '/v1/vouchers/' . $id, ['changed' => $changed['changed'], 'type' => 'none']);
        static::assertSame(['minimumCharge' => 'below_value'], array_column($problem['errors'], 'code', 'field'));
        $this->getContainer()->get('models')->clear();
        static::assertSame('none', $this->requestJson(200, 'PUT', '/v1/vouchers/' . $id, ['changed' => $changed['changed'], 'type' => 'none', 'minimumCharge' => 10])['type']);
    }

    public function testListKnowsStatusAndRedemptions(): void
    {
        $this->signIn();
        $active = (int) $this->create()['id'];
        $expired = (int) $this->create(['voucherCode' => 'N5OLD', 'orderCode' => 'N5-OLD', 'validTo' => '2020-01-01'])['id'];
        $planned = (int) $this->create(['voucherCode' => 'N5NEW', 'orderCode' => 'N5-NEW', 'validFrom' => '2099-01-01'])['id'];
        $used = (int) $this->create(['voucherCode' => 'N5USED', 'orderCode' => 'N5-USED', 'numberOfUnits' => 1])['id'];
        $order = $this->connection->fetchAssociative('SELECT id, ordernumber FROM s_order WHERE ordernumber > 0 LIMIT 1');
        static::assertIsArray($order);
        $this->insertPosition((int) $order['id'], (string) $order['ordernumber']);
        // A cart that was not ordered does not count
        $this->insertPosition((int) $order['id'], '0');
        $codes = $this->createIndividual();
        static::assertSame('no_codes', $this->requestJson(200, 'GET', '/v1/vouchers/' . $codes)['status']);
        $this->requestJson(201, 'POST', '/v1/vouchers/' . $codes . '/codes/runs', ['mode' => 'append', 'count' => 2, 'pattern' => 'N5FIND-%d%d%d%d%d%d']);

        $list = $this->requestJson(200, 'GET', '/v1/vouchers?q=' . urlencode(self::DESCRIPTION) . '&limit=100');
        $status = array_column($list['data'], 'status', 'id');
        ksort($status);
        static::assertSame([$active => 'active', $expired => 'expired', $planned => 'planned', $used => 'exhausted', $codes => 'active'], $status);
        static::assertSame(1, array_column($list['data'], 'redeemed', 'id')[$used]);
        static::assertSame([$codes], array_column($this->requestJson(200, 'GET', '/v1/vouchers?q=n5find')['data'], 'id'));
        static::assertSame([$expired], array_column($this->requestJson(200, 'GET', '/v1/vouchers?filter[status]=expired&filter[orderCode]=N5-OLD&sort=status,redeemed')['data'], 'id'));
        static::assertContains('individualCode', array_column($this->requestJson(200, 'GET', '/v1/vouchers/schema')['columns'], 'name'));
        static::assertNotSame([], $this->requestJson(200, 'GET', '/v1/vouchers/form-options')['taxes']);
    }

    public function testInvalidFieldsAreNamed(): void
    {
        $this->signIn();
        $voucher = $this->create(['type' => 'none']);
        $id = (int) $voucher['id'];
        $number = (string) $this->connection->fetchOne("SELECT ordernumber FROM s_articles_details WHERE ordernumber <> '' LIMIT 1");
        $individual = $this->createIndividual();
        $this->connection->insert('s_emarketing_voucher_codes', ['voucherID' => $individual, 'code' => 'N5TAKEN', 'cashed' => 0]);

        foreach ([
            [['type' => 'value'], ['type' => 'option']],
            [['type' => null], ['type' => 'required']],
            [['minimumCharge' => 4], ['minimumCharge' => 'below_value']],
            [['value' => 30], ['minimumCharge' => 'below_value']],
            [['percental' => true, 'value' => 101], ['value' => 'max']],
            [['percental' => true, 'value' => 0], ['value' => 'min']],
            [['validFrom' => '2026-02-02', 'validTo' => '2026-02-01'], ['validTo' => 'before_start']],
            [['tax' => '987654'], ['tax' => 'not_found']],
            [['articleNumbers' => ['N5-UNKNOWN'], 'customerStreamIds' => [987654], 'shopId' => 987654], ['shopId' => 'not_found', 'articleNumbers' => 'not_found', 'customerStreamIds' => 'not_found']],
            [['orderCode' => 'n5-codes'], ['orderCode' => 'taken']],
            [['orderCode' => $number], ['orderCode' => 'article']],
            [['voucherCode' => 'n5taken'], ['voucherCode' => 'taken']],
            [['voucherCode' => null], ['voucherCode' => 'required']],
            [['mode' => 'individual', 'voucherCode' => 'X'], ['voucherCode' => 'individual']],
            [['attributes' => ['n5_unknown' => 1]], ['attributes.n5_unknown' => 'unknown']],
        ] as [$body, $errors]) {
            $problem = $this->requestJson(422, 'PUT', '/v1/vouchers/' . $id, $body + ['changed' => null, 'force' => true]);
            static::assertSame($errors, array_column($problem['errors'], 'code', 'field'));
        }
        $problem = $this->requestJson(422, 'PUT', '/v1/vouchers/' . $individual, ['changed' => null, 'force' => true, 'mode' => 'general', 'voucherCode' => 'N5X', 'numberOfUnits' => 1]);
        static::assertSame(['mode' => 'has_codes'], array_column($problem['errors'], 'code', 'field'));
        $problem = $this->requestJson(422, 'POST', '/v1/vouchers', ['description' => 'x', 'mode' => 'general', 'orderCode' => 'N5-Y', 'value' => 1]);
        static::assertSame(['voucherCode' => 'required', 'numberOfUnits' => 'required'], array_column($problem['errors'], 'code', 'field'));
        static::assertSame($voucher['changed'], $this->requestJson(200, 'GET', '/v1/vouchers/' . $id)['changed']);

        // References to deleted records stay valid until they are changed
        $this->connection->update('s_emarketing_vouchers', ['restrictarticles' => ';N5-GONE;', 'taxconfig' => '987654'], ['id' => $id]);
        $answer = $this->requestJson(200, 'PUT', '/v1/vouchers/' . $id, ['changed' => null, 'force' => true, 'tax' => '987654', 'articleNumbers' => ['N5-GONE', $number]]);
        static::assertSame(['N5-GONE', $number], $answer['articleNumbers']);
    }

    public function testCreatesCodesWithAPattern(): void
    {
        $this->signIn();
        $id = $this->createIndividual();
        // General codes come first in the shop, so no individual code may be equal
        $this->create(['voucherCode' => 'n5p-11111', 'orderCode' => 'N5-P']);
        $path = '/v1/vouchers/' . $id . '/codes/runs';
        $run = $this->requestJson(201, 'POST', $path, ['mode' => 'append', 'count' => 10, 'pattern' => 'N5P-%d%d%d%d%d']);
        static::assertSame(['done', true, 10, 0, false], [$run['status'], $run['finished'], $run['created'], $run['removed'], $run['background']]);

        $list = $this->requestJson(200, 'GET', '/v1/vouchers/' . $id . '/codes?limit=100');
        static::assertSame(10, $list['meta']['total']);
        foreach ($list['data'] as $code) {
            static::assertMatchesRegularExpression('/^N5P-\d{5}$/', $code['code']);
            static::assertNotSame('N5P-11111', $code['code']);
            static::assertSame('free', $code['state']);
        }
        $voucher = $this->requestJson(200, 'GET', '/v1/vouchers/' . $id);
        static::assertSame(['total' => 10, 'free' => 10, 'reserved' => 0, 'redeemed' => 0, 'inCart' => 0], $voucher['codes']);
        static::assertSame([10, null], [$voucher['numberOfUnits'], $voucher['run']]);

        foreach ([
            [['mode' => 'append', 'count' => 1, 'pattern' => 'N5P-%d%d%d%d%d'], ['pattern' => 'too_simple']],
            [['mode' => 'append', 'count' => 1, 'pattern' => 'N5P'], ['pattern' => 'invalid']],
            [['mode' => 'x', 'count' => 0, 'more' => 1], ['more' => 'unknown', 'mode' => 'option', 'count' => 'min']],
            [['mode' => 'append', 'count' => 1000001], ['count' => 'max']],
        ] as [$body, $errors]) {
            static::assertSame($errors, array_column($this->requestJson(422, 'POST', $path, $body)['errors'], 'code', 'field'));
        }
        $general = (int) $this->create()['id'];
        static::assertSame('not_individual', $this->requestJson(409, 'POST', '/v1/vouchers/' . $general . '/codes/runs', ['mode' => 'append', 'count' => 1])['code']);
        $this->requestJson(404, 'POST', '/v1/vouchers/987654321/codes/runs', ['mode' => 'append', 'count' => 1]);
        $this->requestJson(404, 'GET', '/v1/vouchers/987654321/codes');
    }

    public function testReplacingKeepsRedeemedAndReservedCodes(): void
    {
        $this->signIn();
        $id = $this->createIndividual();
        $kept = $this->insertCodes($id);

        $run = $this->requestJson(201, 'POST', '/v1/vouchers/' . $id . '/codes/runs', ['mode' => 'replace', 'count' => 3]);
        static::assertSame(['done', 3, 2, 2], [$run['status'], $run['created'], $run['removeTotal'], $run['removed']]);
        $codes = $this->connection->fetchFirstColumn('SELECT code FROM s_emarketing_voucher_codes WHERE voucherID = ? ORDER BY id', [$id]);
        static::assertSame($kept, \array_slice($codes, 0, 4));
        static::assertCount(7, $codes);
        static::assertSame(['total' => 7, 'free' => 4, 'reserved' => 2, 'redeemed' => 1, 'inCart' => 1], $this->requestJson(200, 'GET', '/v1/vouchers/' . $id)['codes']);
    }

    public function testCodesInCartsStayWhenTheOrderNumberChanges(): void
    {
        $this->signIn();
        $id = $this->createIndividual();
        $kept = $this->insertCodes($id);
        $refused = $this->requestJson(422, 'PUT', '/v1/vouchers/' . $id, ['changed' => null, 'force' => true, 'orderCode' => 'N5-MOVED']);
        static::assertSame([['field' => 'orderCode', 'code' => 'in_cart']], $refused['errors']);
        // The classic module can still change it
        $this->connection->update('s_emarketing_vouchers', ['ordercode' => 'N5-MOVED'], ['id' => $id]);
        // The cart has a general code, whose voucher happens to have the id of a free code
        $this->connection->insert('s_emarketing_vouchers', ['id' => 900000001] + self::row('N5SAMEID', 'N5-SAMEID'));
        $this->connection->insert('s_emarketing_voucher_codes', ['id' => 900000001, 'voucherID' => $id, 'code' => 'N5FREE3', 'cashed' => 0]);
        $this->insertCart(900000001, 'N5-SAMEID');

        static::assertSame(1, $this->requestJson(200, 'GET', '/v1/vouchers/' . $id)['codes']['inCart']);
        $inCart = array_column($this->requestJson(200, 'GET', '/v1/vouchers/' . $id . '/codes')['data'], 'inCart', 'code');
        static::assertSame([true, false], [$inCart['N5CART'], $inCart['N5FREE3']]);
        static::assertSame(['voucher-code-redeemed' => 1, 'voucher-code-reserved' => 3, 'voucher-code-free' => 3], array_column($this->requestJson(409, 'DELETE', '/v1/vouchers/' . $id)['usages'], 'count', 'type'));
        $run = $this->requestJson(201, 'POST', '/v1/vouchers/' . $id . '/codes/runs', ['mode' => 'replace', 'count' => 1]);
        static::assertSame(['done', 3], [$run['status'], $run['removed']]);
        static::assertSame($kept, \array_slice($this->connection->fetchFirstColumn('SELECT code FROM s_emarketing_voucher_codes WHERE voucherID = ? ORDER BY id', [$id]), 0, 4));
    }

    public function testARunWithoutFreeCodesStaysVisible(): void
    {
        $this->signIn();
        $id = $this->createIndividual();
        // General codes for all possibilities. "Ö" is another character, but the same to the database, and so to the shop
        $rows = array_map(static fn (int $number): array => array_values(self::row(sprintf('N5Ö%04d', $number), 'N5-G' . $number)), range(0, 9999));
        $columns = implode(', ', array_keys(self::row('', '')));
        foreach (array_chunk($rows, 1000) as $chunk) {
            $this->connection->executeStatement(
                'INSERT INTO s_emarketing_vouchers (' . $columns . ') VALUES ' . implode(', ', array_fill(0, \count($chunk), '(' . implode(', ', array_fill(0, \count($chunk[0]), '?')) . ')')),
                array_merge(...$chunk)
            );
        }

        $path = '/v1/vouchers/' . $id . '/codes/runs';
        $run = $this->requestJson(201, 'POST', $path, ['mode' => 'append', 'count' => 1, 'pattern' => 'N5O%d%d%d%d']);
        static::assertSame(['creating', false, 'codes_exhausted'], [$run['status'], $run['background'], $run['backgroundError']]);
        static::assertSame(0, $this->countCodes($id));
        static::assertSame($run['id'], $this->requestJson(200, 'GET', '/v1/vouchers/' . $id)['run']['id']);
        static::assertSame('cancelled', $this->requestJson(200, 'POST', $path . '/' . $run['id'] . '/cancel')['status']);
    }

    public function testLargeRunsGoOnInTheBackground(): void
    {
        $this->signIn();
        $id = $this->createIndividual();
        $this->insertCodes($id);
        $path = '/v1/vouchers/' . $id . '/codes/runs';
        $run = $this->requestJson(201, 'POST', $path, ['mode' => 'replace', 'count' => 6000]);
        static::assertSame(['creating', true, 0], [$run['status'], $run['background'], $run['created']]);
        static::assertSame('run_active', $this->requestJson(409, 'POST', $path, ['mode' => 'append', 'count' => 1])['code']);
        static::assertSame($run['id'], $this->requestJson(200, 'GET', '/v1/vouchers/' . $id)['run']['id']);

        $runs = $this->getContainer()->get(VoucherCodeRuns::class);
        static::assertContains(['id' => $run['id'], 'status' => 'creating'], $runs->pendingRuns(100));
        static::assertSame(5000, $runs->workStep($run['id'], 'creating'));
        $progress = $this->requestJson(200, 'GET', '/v1/background-runs/voucher_codes/' . $run['id']);
        static::assertSame([5000, 6002, false], [$progress['done'], $progress['total'], $progress['finished']]);

        $runs->stopRun($run['id'], 'error');
        static::assertSame('error', $this->requestJson(200, 'GET', '/v1/vouchers/' . $id)['run']['backgroundError']);
        $resumed = $this->requestJson(200, 'POST', $path . '/' . $run['id'] . '/resume');
        static::assertSame([true, null], [$resumed['background'], $resumed['backgroundError']]);
        static::assertSame(1000, $runs->workStep($run['id'], 'creating'));
        static::assertSame('removing', $runs->runStatus($run['id']));
        static::assertSame(2, $runs->workStep($run['id'], 'removing'));
        $progress = $this->requestJson(200, 'GET', '/v1/background-runs/voucher_codes/' . $run['id']);
        static::assertSame([true, 'done', ['created' => 6000, 'removed' => 2]], [$progress['finished'], $progress['status'], $progress['result']]);
        static::assertSame(6004, $this->requestJson(200, 'GET', '/v1/vouchers/' . $id)['numberOfUnits']);
        static::assertSame('closed', $this->requestJson(409, 'POST', $path . '/' . $run['id'] . '/cancel')['code']);
    }

    public function testACancelledRunKeepsItsCodes(): void
    {
        $this->signIn();
        $id = $this->createIndividual();
        $path = '/v1/vouchers/' . $id . '/codes/runs';
        $run = $this->requestJson(201, 'POST', $path, ['mode' => 'append', 'count' => 5001]);
        $this->getContainer()->get(VoucherCodeRuns::class)->workStep($run['id'], 'creating');
        static::assertSame('in_use', $this->requestJson(409, 'DELETE', '/v1/vouchers/' . $id . '?force=1')['code']);

        $other = $this->createIndividual('N5-OTHER');
        $this->requestJson(404, 'POST', '/v1/vouchers/' . $other . '/codes/runs/' . $run['id'] . '/cancel');
        static::assertSame('cancelled', $this->requestJson(200, 'POST', $path . '/' . $run['id'] . '/cancel')['status']);
        $voucher = $this->requestJson(200, 'GET', '/v1/vouchers/' . $id);
        static::assertSame([5000, null], [$voucher['numberOfUnits'], $voucher['run']]);
    }

    public function testStateOfACode(): void
    {
        $this->signIn();
        $id = $this->createIndividual();
        $customer = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $this->insertCodes($id, $customer);
        $list = array_column($this->requestJson(200, 'GET', '/v1/vouchers/' . $id . '/codes?sort=code')['data'], null, 'code');
        static::assertSame(['free', 'free', 'free', 'reserved', 'redeemed', 'reserved'], array_column($list, 'state'));
        static::assertSame([true, $customer], [$list['N5CART']['inCart'], $list['N5HELD']['customerId']]);
        static::assertCount(2, $this->requestJson(200, 'GET', '/v1/vouchers/' . $id . '/codes?filter[state]=reserved')['data']);

        $path = '/v1/vouchers/' . $id . '/codes/';
        $this->requestJson(200, 'PUT', $path . $list['N5HELD']['id'], ['redeemed' => true]);
        $answer = $this->requestJson(200, 'PUT', $path . $list['N5HELD']['id'], ['redeemed' => false]);
        static::assertSame(['reserved', $customer], [$answer['state'], $answer['customerId']]);
        // Nobody known: counts as handed out, so that the shop does not give it to somebody else
        static::assertSame('reserved', $this->requestJson(200, 'PUT', $path . $list['N5REDEEMED']['id'], ['redeemed' => false])['state']);
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT cashed FROM s_emarketing_voucher_codes WHERE id = ?', [$list['N5REDEEMED']['id']]));
        // No change, no new state
        static::assertSame('free', $this->requestJson(200, 'PUT', $path . $list['N5FREE1']['id'], ['redeemed' => false])['state']);
        $this->requestJson(422, 'PUT', $path . $list['N5FREE1']['id'], ['redeemed' => 1]);
        $other = $this->createIndividual('N5-OTHER');
        $this->requestJson(404, 'PUT', '/v1/vouchers/' . $other . '/codes/' . $list['N5FREE1']['id'], ['redeemed' => true]);
        // The search for customers stays within the voucher
        $this->connection->insert('s_emarketing_voucher_codes', ['voucherID' => $other, 'code' => 'N5FOREIGN', 'userID' => $customer, 'cashed' => 0]);
        $number = (string) $this->connection->fetchOne('SELECT customernumber FROM s_user WHERE id = ?', [$customer]);
        static::assertSame(['N5HELD'], array_column($this->requestJson(200, 'GET', '/v1/vouchers/' . $id . '/codes?q=' . urlencode($number))['data'], 'code'));
    }

    public function testVouchersInUseAreNotDeleted(): void
    {
        $this->signIn();
        $used = $this->createIndividual();
        $this->insertCodes($used);
        $problem = $this->requestJson(409, 'DELETE', '/v1/vouchers/' . $used . '?force=1');
        static::assertSame(['in_use', false, 'deactivate'], [$problem['code'], $problem['forceable'], $problem['suggestion']]);
        static::assertSame(['voucher-code-redeemed' => 1, 'voucher-code-reserved' => 3, 'voucher-code-free' => 2], array_column($problem['usages'], 'count', 'type'));
        static::assertSame(6, $this->countCodes($used));

        $free = $this->createIndividual('N5-FREE');
        $this->requestJson(201, 'POST', '/v1/vouchers/' . $free . '/codes/runs', ['mode' => 'append', 'count' => 5]);
        static::assertTrue($this->requestJson(409, 'DELETE', '/v1/vouchers/' . $free)['forceable']);
        $this->requestJson(204, 'DELETE', '/v1/vouchers/' . $free . '?force=1');
        static::assertSame(0, $this->countCodes($free));
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_emarketing_vouchers WHERE id = ?', [$free]));

        $mailed = (int) $this->create()['id'];
        $this->connection->insert('s_campaigns_mailings', [
            '`groups`' => '', 'subject' => 'N5', 'sendermail' => '', 'sendername' => '', 'plaintext' => 0, 'languageID' => 1, 'status' => 0, 'recipients' => 0, 'customergroup' => 'EK', 'publish' => 1,
        ]);
        $mailing = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_campaigns_containers', ['promotionID' => $mailing, 'value' => (string) $mailed, 'type' => Container::TYPE_VOUCHER, 'description' => 'N5']);
        $result = $this->requestJson(200, 'POST', '/v1/vouchers/delete', ['ids' => [$mailed, $used, 987654321], 'force' => true]);
        static::assertSame([[], [987654321], [$mailed, $used]], [$result['deleted'], $result['notFound'], array_column($result['inUse'], 'id')]);

        $this->connection->update('s_campaigns_mailings', ['status' => 2], ['id' => $mailing]);
        static::assertSame([$mailed], $this->requestJson(200, 'POST', '/v1/vouchers/delete', ['ids' => [$mailed]])['deleted']);
        $this->requestJson(404, 'DELETE', '/v1/vouchers/' . $mailed);
    }

    public function testDeletingNamesTheBirthdayMail(): void
    {
        $this->signIn();
        $order = (string) $this->getContainer()->get('config')->get('birthdayVoucher', 'birthday');
        $id = $this->createIndividual($order);
        $this->connection->update('s_crontab', ['active' => 0], ['action' => 'birthday']);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/usages/voucher?ids[]=' . $id)['data'][0]['usages']);
        $this->connection->update('s_crontab', ['active' => 1], ['action' => 'birthday']);
        $problem = $this->requestJson(409, 'DELETE', '/v1/vouchers/' . $id);
        static::assertSame([['voucher-birthday-mail'], true], [array_column($problem['usages'], 'type'), $problem['forceable']]);
        $this->requestJson(204, 'DELETE', '/v1/vouchers/' . $id . '?force=1');
    }

    public function testExportNeedsItsPrivilege(): void
    {
        $this->signIn();
        $id = $this->createIndividual();
        $this->insertCodes($id);
        $body = ['list' => '/vouchers/' . $id . '/codes', 'format' => 'csv', 'columns' => [['name' => 'code', 'title' => 'Code']], 'query' => ''];
        $this->signInWithPrivileges(['voucher' => ['read']]);
        $this->requestJson(403, 'POST', '/v1/list-exports', $body);
        $this->signInWithPrivileges(['voucher' => ['read', 'export']]);
        static::assertSame(6, $this->requestJson(201, 'POST', '/v1/list-exports', $body)['total']);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function create(array $fields = []): array
    {
        return $this->requestJson(201, 'POST', '/v1/vouchers', $fields + ['description' => self::DESCRIPTION, 'mode' => 'general', 'voucherCode' => 'N5CODE', 'orderCode' => 'N5-GS', 'numberOfUnits' => 5, 'value' => 5]);
    }

    private function createIndividual(string $orderCode = 'N5-CODES'): int
    {
        return (int) $this->requestJson(201, 'POST', '/v1/vouchers', ['description' => self::DESCRIPTION, 'mode' => 'individual', 'orderCode' => $orderCode, 'value' => 5])['id'];
    }

    /**
     * One code in each state, two free ones.
     *
     * @return list<string> codes that must stay
     */
    private function insertCodes(int $voucherId, int $customer = 1): array
    {
        foreach (['N5REDEEMED' => [null, 1], 'N5HELD' => [$customer, 0], 'N5SENT' => [null, 2], 'N5CART' => [null, 0], 'N5FREE1' => [null, 0], 'N5FREE2' => [null, 0]] as $code => [$user, $cashed]) {
            $this->connection->insert('s_emarketing_voucher_codes', ['voucherID' => $voucherId, 'code' => $code, 'userID' => $user, 'cashed' => $cashed]);
            if ($code === 'N5CART') {
                $this->insertCart((int) $this->connection->lastInsertId(), 'N5-CODES');
            }
        }

        return ['N5REDEEMED', 'N5HELD', 'N5SENT', 'N5CART'];
    }

    private function insertCart(int $articleId, string $orderCode): void
    {
        $this->connection->insert('s_order_basket', [
            'sessionID' => 'n5test', 'articlename' => 'N5', 'articleID' => $articleId, 'ordernumber' => $orderCode, 'quantity' => 1, 'price' => -5, 'netprice' => -5,
            'tax_rate' => 0, 'datum' => '2026-01-01 00:00:00', 'modus' => 2, 'esdarticle' => 0, 'partnerID' => '', 'lastviewport' => '', 'useragent' => '', 'config' => '', 'currencyFactor' => 1,
        ]);
    }

    /**
     * Voucher with a general code as it is stored.
     *
     * @return array<string, int|string>
     */
    private static function row(string $code, string $orderCode): array
    {
        return [
            'description' => 'N5', 'vouchercode' => $code, 'ordercode' => $orderCode, 'numberofunits' => 1, 'modus' => 0, 'percental' => 0, 'numorder' => 1,
            'restrictarticles' => '', 'strict' => 0, 'taxconfig' => 'default',
        ];
    }

    private function insertPosition(int $orderId, string $number): void
    {
        $this->connection->insert('s_order_details', [
            'orderID' => $orderId, 'ordernumber' => $number, 'articleID' => 0, 'articleordernumber' => 'N5-USED', 'price' => -5, 'quantity' => 1, 'name' => 'N5', 'status' => 0,
            'shipped' => 0, 'shippedgroup' => 0, 'modus' => 2, 'esdarticle' => 0, 'taxID' => 0, 'tax_rate' => 0, 'config' => '',
        ]);
    }

    private function insertStream(): int
    {
        $this->connection->insert('s_customer_streams', ['name' => 'N5', 'conditions' => '[]']);

        return (int) $this->connection->lastInsertId();
    }

    private function countCodes(int $voucherId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emarketing_voucher_codes WHERE voucherID = ?', [$voucherId]);
    }
}
