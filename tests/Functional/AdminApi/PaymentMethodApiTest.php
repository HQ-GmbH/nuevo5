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
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Payment methods and their risk rules through the Admin API.
 */
class PaymentMethodApiTest extends TestCase
{
    use AdminApiBehaviour;

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('payment-methods');
    }

    public function testCreatesChangesAndDeletes(): void
    {
        $this->signIn();
        static::assertSame(['name' => 'taken'], $this->codes('POST', '/v1/payment-methods', ['name' => 'invoice', 'description' => 'x']));
        $payment = $this->create();
        $path = '/v1/payment-methods/' . $payment['id'];
        static::assertSame(['own', null, [], true, false, [], []], [$payment['owner'], $payment['plugin'], $payment['lockedFields'], $payment['deletable'], $payment['active'], $payment['countryIds'], $payment['shopIds']]);
        static::assertSame('1', (string) $this->connection()->fetchOne('SELECT source FROM s_core_paymentmeans WHERE id = ?', [$payment['id']]));

        $changes = [
            'active' => true, 'additionalDescription' => '<p>n5</p>', 'surcharge' => 1.5, 'debitPercent' => -2, 'countryIds' => [2, 3], 'shopIds' => [1],
            'countrySurcharges' => [['iso' => 'DE', 'amount' => 5]], 'table' => 's_n5', 'attributes' => ['nuevo5_e_invoice_payment_means' => '58'],
        ];
        $changed = $this->requestJson(200, 'PUT', $path, $changes + ['changed' => $payment['changed']]);
        static::assertSame([true, '<p>n5</p>', [2, 3], [1], 's_n5', '58'], [$changed['active'], $changed['additionalDescription'], $changed['countryIds'], $changed['shopIds'], $changed['table'], $changed['attributes']['nuevo5_e_invoice_payment_means']]);
        static::assertSame('DE:5', $this->connection()->fetchOne('SELECT surchargestring FROM s_core_paymentmeans WHERE id = ?', [$payment['id']]));
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['active' => false, 'changed' => $payment['changed']])['code']);
        static::assertSame(
            ['countryIds' => 'not_found', 'shopIds' => 'not_found', 'countrySurcharges.0.iso' => 'not_found'],
            $this->codes('PUT', $path, ['countryIds' => [2, 99999], 'shopIds' => [99999], 'countrySurcharges' => [['iso' => 'XX', 'amount' => 1]], 'changed' => $changed['changed']])
        );

        // Without a country it would be offered in all of them
        $body = ['countryIds' => [], 'changed' => $changed['changed']];
        $problem = $this->requestJson(409, 'PUT', $path, $body);
        static::assertSame(['confirm_changes', ['all_countries' => 2]], [$problem['code'], array_column($problem['consequences'], 'count', 'type')]);
        static::assertSame(2, $this->countRows('s_core_paymentmeans_countries', 'paymentID', $payment['id']));
        static::assertSame([], $this->requestJson(200, 'PUT', $path, $body + ['confirmed' => true])['countryIds']);

        $this->connection()->insert('s_core_rulesets', ['paymentID' => (int) $payment['id'], 'rule1' => 'DIFFER', 'value1' => '', 'rule2' => '', 'value2' => '']);
        $this->connection()->insert('s_premium_dispatch_paymentmeans', ['dispatchID' => 9, 'paymentID' => (int) $payment['id']]);
        static::assertTrue($this->requestJson(409, 'DELETE', $path)['forceable']);
        $this->requestJson(204, 'DELETE', $path . '?force=1');
        foreach (['s_core_paymentmeans' => 'id', 's_core_paymentmeans_subshops' => 'paymentID', 's_core_rulesets' => 'paymentID', 's_premium_dispatch_paymentmeans' => 'paymentID', 's_core_paymentmeans_attributes' => 'paymentmeanID'] as $table => $column) {
            static::assertSame(0, $this->countRows($table, $column, $payment['id']), $table);
        }
        $this->requestJson(404, 'GET', $path);
        $this->requestJson(404, 'DELETE', $path);
    }

    public function testUnknownAndInvalidIds(): void
    {
        $this->signIn();
        foreach (['999999', '9999999999', '0', '-1', 'abc'] as $id) {
            foreach (['GET', 'PUT', 'DELETE'] as $method) {
                $this->requestJson(404, $method, '/v1/payment-methods/' . $id, $method === 'PUT' ? ['description' => 'x', 'changed' => ''] : null);
            }
        }

        $payment = $this->create();
        $path = '/v1/payment-methods/' . $payment['id'];
        foreach (['countryIds', 'shopIds'] as $field) {
            foreach ([[[999999], 'not_found'], [[0], 'type'], [[-1], 'type'], [['2'], 'type'], [[[2]], 'type'], ['abc', 'type'], [null, 'required']] as [$value, $code]) {
                static::assertSame([$field => $code], $this->codes('PUT', $path, [$field => $value, 'changed' => $payment['changed']]));
                static::assertSame([$field => $code], $this->codes('POST', '/v1/payment-methods', ['name' => 'n5_other', 'description' => 'x', $field => $value]));
            }
        }
        static::assertSame(['description' => 'required', 'name' => 'required'], $this->codes('POST', '/v1/payment-methods', []));
        foreach ([[null, 'required'], ['abc', 'type'], [[0], 'type'], [['abc'], 'type']] as [$ids, $code]) {
            static::assertSame(['ids' => $code], $this->codes('PUT', '/v1/payment-methods/order', ['ids' => $ids]));
        }
        static::assertSame($payment, $this->requestJson(200, 'GET', $path));
    }

    public function testPaymentMethodsOfPluginsAndOfTheShop(): void
    {
        $this->signIn();
        $payment = $this->create();
        $path = '/v1/payment-methods/' . $payment['id'];
        $plugin = $this->connection()->fetchAssociative('SELECT id, label FROM s_core_plugins ORDER BY id LIMIT 1');
        static::assertIsArray($plugin);
        $this->connection()->update('s_core_paymentmeans', ['pluginID' => (int) $plugin['id'], 'source' => null, 'surchargestring' => 'DE:5,50;zz:1'], ['id' => (int) $payment['id']]);
        $payment = $this->requestJson(200, 'GET', $path);
        static::assertSame(['plugin', $plugin['label'], false], [$payment['owner'], $payment['plugin'], $payment['deletable']]);
        static::assertSame(['name' => 'from_plugin', 'class' => 'from_plugin'], $this->codes('PUT', $path, ['name' => 'n5_other', 'class' => 'other', 'changed' => $payment['changed']]));
        // The whole record as the page sends it; unchanged surcharges keep their form
        $this->requestJson(200, 'PUT', $path, ['description' => 'n5 new', 'name' => $payment['name'], 'class' => $payment['class'], 'countrySurcharges' => $payment['countrySurcharges'], 'changed' => $payment['changed']]);
        static::assertSame('DE:5,50;zz:1', $this->connection()->fetchOne('SELECT surchargestring FROM s_core_paymentmeans WHERE id = ?', [$payment['id']]));
        static::assertSame('protected', $this->requestJson(409, 'DELETE', $path . '?force=1')['code']);
        static::assertSame('protected', $this->requestJson(409, 'DELETE', '/v1/payment-methods/' . $this->connection()->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'invoice'") . '?force=1')['code']);

        // New shops have "sepa" with the mark of payment methods of administrators
        $this->connection()->update('s_core_paymentmeans', ['source' => 1], ['name' => 'sepa']);
        $sepa = $this->requestJson(200, 'GET', '/v1/payment-methods?q=sepa&filter[owner]=core')['data'][0];
        $sepa = $this->requestJson(200, 'GET', '/v1/payment-methods/' . $sepa['id']);
        static::assertSame(['sepa', 'core', false], [$sepa['name'], $sepa['owner'], $sepa['deletable']]);
        static::assertSame('protected', $this->requestJson(409, 'DELETE', '/v1/payment-methods/' . $sepa['id'] . '?force=1')['code']);
    }

    public function testUsagesAndList(): void
    {
        $this->signIn();
        $payment = $this->create();
        $path = '/v1/payment-methods/' . $payment['id'];
        $this->connection()->executeStatement(
            "REPLACE INTO s_core_config_values (element_id, shop_id, value) SELECT id, 1, ? FROM s_core_config_elements WHERE name = 'paymentdefault'",
            [serialize((string) $payment['id'])]
        );
        $this->connection()->executeStatement('UPDATE s_export SET active = 1, body = ? ORDER BY id LIMIT 1', ['{$sArticle|@shippingcost:"' . $payment['name'] . '":"de"}']);
        $this->connection()->insert('s_customer_streams', ['name' => 'n5', 'description' => '', 'conditions' => '{"Shopware\\\\Bundle\\\\CustomerSearchBundle\\\\Condition\\\\OrderedWithPaymentCondition":{"paymentIds":[' . $payment['id'] . ']}}', 'static' => 0]);
        $problem = $this->requestJson(409, 'DELETE', $path . '?force=1');
        static::assertEqualsCanonicalizing(['payment-fallback', 'product-export', 'customer-stream'], array_column($problem['usages'], 'type'));
        $changed = $this->requestJson(200, 'GET', $path);
        static::assertNotSame([], $changed['fallbackShops']);
        $problem = $this->requestJson(409, 'PUT', $path, ['name' => 'n5_other', 'changed' => $changed['changed']]);
        static::assertSame(['product_exports'], array_column($problem['consequences'], 'type'));

        $this->requestJson(200, 'GET', '/v1/payment-methods/schema');
        $this->requestJson(200, 'PUT', $path, ['countryIds' => [2], 'changed' => $changed['changed']]);
        $ids = fn (string $query): array => array_column($this->requestJson(200, 'GET', '/v1/payment-methods?q=' . $payment['name'] . $query)['data'], 'fallback', 'id');
        static::assertSame([$payment['id'] => true], $ids('&filter[countryId]=2&filter[shopId]=1&filter[owner]=own'));
        static::assertSame([], $ids('&filter[countryId]=3'));

        $all = array_map(\intval(...), $this->connection()->fetchFirstColumn('SELECT id FROM s_core_paymentmeans ORDER BY id DESC'));
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/payment-methods/order', ['ids' => \array_slice($all, 1)])['code']);
        static::assertSame(['ids' => 'type'], $this->codes('PUT', '/v1/payment-methods/order', ['ids' => ['1']]));
        $this->requestJson(204, 'PUT', '/v1/payment-methods/order', ['ids' => $all]);
        static::assertSame($all, array_map(\intval(...), $this->connection()->fetchFirstColumn('SELECT id FROM s_core_paymentmeans ORDER BY position')));
    }

    public function testRiskRules(): void
    {
        $this->signIn();
        $payment = $this->create();
        $path = '/v1/risk-rules/' . $payment['id'];
        $catalog = $this->requestJson(200, 'GET', '/v1/risk-rules/catalog');
        static::assertContains('ORDERVALUEMORE', array_column($catalog['rules'], 'name'));
        static::assertContains('EK', array_column($catalog['options']['customerGroups'], 'value'));
        $this->requestJson(200, 'GET', '/v1/risk-rules/schema');
        $this->requestJson(404, 'GET', '/v1/risk-rules/999999');

        // A rule of a plugin nobody knows here, and one the shop ignores
        $this->connection()->insert('s_core_rulesets', ['paymentID' => (int) $payment['id'], 'rule1' => 'N5GONE', 'value1' => ' a|b ', 'rule2' => 'LANDISNOT', 'value2' => 'DE|AT']);
        $this->connection()->insert('s_core_rulesets', ['paymentID' => (int) $payment['id'], 'rule1' => '', 'value1' => '', 'rule2' => 'DIFFER', 'value2' => '']);
        $set = $this->requestJson(200, 'GET', $path);
        static::assertSame([[false, 'not_runnable'], [true, null]], [[$set['rules'][0]['first']['known'], $set['rules'][0]['first']['issue']], [$set['rules'][0]['second']['known'], $set['rules'][0]['second']['issue']]]);
        static::assertNull($set['rules'][1]['first']);

        $kept = array_map(static fn (array $rule): array => ['id' => $rule['id']] + array_map(
            static fn (?array $part): ?array => $part !== null ? ['rule' => $part['rule'], 'value' => $part['value']] : null,
            ['first' => $rule['first'], 'second' => $rule['second']]
        ), $set['rules']);
        $new = ['first' => ['rule' => 'ORDERVALUEMORE', 'value' => '500,00'], 'second' => ['rule' => 'NEWCUSTOMER', 'value' => '']];
        static::assertSame(
            ['rules.0.first.rule' => 'option', 'rules.1.first.value' => 'format', 'rules.2.first' => 'required', 'rules.3.id' => 'not_found'],
            $this->codes('PUT', $path, ['rules' => [['id' => $kept[0]['id'], 'first' => ['rule' => 'N5GONE', 'value' => 'other']], ['first' => ['rule' => 'ORDERVALUEMORE', 'value' => 'x']], ['first' => null], ['id' => 1] + $new], 'changed' => $set['changed']])
        );
        $saved = $this->requestJson(200, 'PUT', $path, ['rules' => [...$kept, $new], 'changed' => $set['changed']]);
        static::assertSame(['N5GONE', ' a|b ', 'LANDISNOT', 'DE|AT'], array_values($this->row('SELECT rule1, value1, rule2, value2 FROM s_core_rulesets WHERE id = ?', [$kept[0]['id']])));
        static::assertSame(['ORDERVALUEMORE', '500.00', 'NEWCUSTOMER', ''], array_values($this->row('SELECT rule1, value1, rule2, value2 FROM s_core_rulesets WHERE id = ?', [$saved['rules'][2]['id']])));
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['rules' => [], 'changed' => $set['changed']])['code']);

        $this->signInWithPrivileges(['riskmanagement' => ['read', 'save']]);
        static::assertSame([$payment['id'] => 2], array_column($this->requestJson(200, 'GET', '/v1/risk-rules?q=' . $payment['name'])['data'], 'ruleCount', 'id'));
        $body = ['rules' => [$kept[1]], 'changed' => $saved['changed']];
        $this->requestJson(403, 'PUT', $path, $body);
        static::assertSame(3, $this->countRows('s_core_rulesets', 'paymentID', $payment['id']));
        $this->signInWithPrivileges(['riskmanagement' => ['read', 'save', 'delete']]);
        static::assertCount(1, $this->requestJson(200, 'PUT', $path, $body)['rules']);
        static::assertSame(1, $this->countRows('s_core_rulesets', 'paymentID', $payment['id']));
    }

    /**
     * @return array<string, mixed>
     */
    private function create(): array
    {
        return $this->requestJson(201, 'POST', '/v1/payment-methods', ['name' => 'n5_' . bin2hex(random_bytes(4)), 'description' => 'n5 payment']);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, string> code by field
     */
    private function codes(string $method, string $path, array $body): array
    {
        return array_column($this->requestJson(422, $method, $path, $body)['errors'], 'code', 'field');
    }

    /**
     * @param list<mixed> $parameters
     *
     * @return array<string, mixed>
     */
    private function row(string $sql, array $parameters): array
    {
        $row = $this->connection()->fetchAssociative($sql, $parameters);
        static::assertIsArray($row);

        return $row;
    }

    private function countRows(string $table, string $column, int $id): int
    {
        return (int) $this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $table, $column), [$id]);
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
