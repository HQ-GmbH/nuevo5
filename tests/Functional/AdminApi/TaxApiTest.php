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
use Enlight_Event_Handler_Default;
use Nuevo5\Components\Datev\OssTaxRules;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StoreFrontBundle\Gateway\TaxGatewayInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Country;
use Shopware\Bundle\StoreFrontBundle\Struct\Country\Area;
use Shopware\Bundle\StoreFrontBundle\Struct\Country\State;
use Shopware\Bundle\StoreFrontBundle\Struct\Customer\Group;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Taxes with their rules through the Admin API: IDs of the rules, conditions, mistakes, the check which rule applies
 * (compared with the shop itself) and deleting.
 */
class TaxApiTest extends TestCase
{
    use AdminApiBehaviour;

    private int $clearedCaches = 0;

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('taxes-customer-groups');
    }

    public function testTaxIsCreatedChangedAndDeleted(): void
    {
        $this->signInWithPrivileges(['config' => ['read', 'create', 'update', 'delete']]);
        $errors = $this->requestJson(422, 'POST', '/v1/taxes', ['name' => str_repeat('x', 31), 'rate' => 101, 'foo' => 1])['errors'];
        static::assertSame(['foo' => 'unknown', 'name' => 'length', 'rate' => 'max'], array_column($errors, 'code', 'field'));

        $tax = $this->requestJson(201, 'POST', '/v1/taxes', ['name' => 'n5 tax', 'rate' => 0]);
        static::assertSame(0, $tax['articleCount']);
        static::assertEquals(0, $tax['rate']);
        $path = '/v1/taxes/' . $tax['id'];

        $changed = $this->requestJson(200, 'PUT', $path, ['rate' => 12.5, 'changed' => $tax['changed']]);
        static::assertSame('n5 tax', $changed['name']);
        static::assertEquals(12.5, $changed['rate']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['name' => 'x', 'changed' => $tax['changed']])['code']);
        $this->requestJson(200, 'PUT', $path, ['name' => 'n5 forced', 'changed' => $tax['changed'], 'force' => true]);

        $list = $this->requestJson(200, 'GET', '/v1/taxes?q=n5');
        static::assertSame([$tax['id']], array_column($list['data'], 'id'));
        $this->requestJson(200, 'GET', '/v1/taxes/schema');

        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(404, 'GET', $path);
        $this->requestJson(404, 'DELETE', $path);
    }

    public function testTaxInUseStaysAndRulesNeedAConfirmation(): void
    {
        $this->signIn();
        $used = (int) $this->connection()->fetchOne('SELECT taxID FROM s_articles LIMIT 1');
        $answer = $this->requestJson(409, 'DELETE', '/v1/taxes/' . $used . '?force=1');
        static::assertSame('in_use', $answer['code']);
        static::assertFalse($answer['forceable']);

        $id = $this->createTax();
        $rule = $this->createRule($id, ['areaId' => null]);
        // Suggestions of the installation without a rule could already use the ID of the new rule
        $this->connection()->executeStatement('DELETE FROM ' . OssTaxRules::TABLE);
        $this->connection()->executeStatement(
            'INSERT INTO ' . OssTaxRules::TABLE . " (rule_id, country, country_id, group_id, customer_group_id, kind, created_at) VALUES (?, 'AT', 1, ?, 1, 'standard', NOW())",
            [$rule['id'], $id]
        );
        $answer = $this->requestJson(409, 'DELETE', '/v1/taxes/' . $id);
        static::assertTrue($answer['forceable']);
        static::assertSame(['tax-rule' => 1], array_column($answer['usages'], 'count', 'type'));
        $this->requestJson(204, 'DELETE', '/v1/taxes/' . $id . '?force=1');
        static::assertSame(0, $this->countRows('s_core_tax_rules', 'groupID', $id));
        static::assertSame(0, $this->countRows(OssTaxRules::TABLE, 'group_id', $id));
    }

    public function testRulesKeepTheirIds(): void
    {
        $this->signIn();
        $id = $this->createTax();
        [$countryId, $areaId] = $this->country('AT');
        $rule = $this->createRule($id, ['countryId' => $countryId, 'rate' => 20]);
        static::assertSame($areaId, $rule['areaId'], 'The zone follows from the country');
        static::assertSame($countryId, (int) $this->connection()->fetchOne('SELECT countryID FROM s_core_tax_rules WHERE id = ?', [$rule['id']]));
        static::assertTrue($rule['active']);
        static::assertFalse($rule['ossSuggestion']);

        $path = '/v1/taxes/' . $id . '/rules/' . $rule['id'];
        $changed = $this->requestJson(200, 'PUT', $path, ['rate' => 0, 'active' => false, 'changed' => $rule['changed']]);
        static::assertSame($rule['id'], $changed['id']);
        static::assertEquals(0, $changed['rate']);
        static::assertSame($countryId, $changed['countryId']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['rate' => 1, 'changed' => $rule['changed']])['code']);

        // Saving the tax does not touch the rules
        $tax = $this->requestJson(200, 'GET', '/v1/taxes/' . $id);
        $tax = $this->requestJson(200, 'PUT', '/v1/taxes/' . $id, ['name' => 'n5 other', 'changed' => $tax['changed']]);
        static::assertSame([$rule['id']], array_column($tax['rules'], 'id'));

        // Back to a rule for everywhere: the conditions are emptied
        $changed = $this->requestJson(200, 'PUT', $path, ['countryId' => null, 'areaId' => null, 'changed' => $changed['changed']]);
        static::assertNull($changed['countryId']);
        static::assertNull($this->connection()->fetchOne('SELECT countryID FROM s_core_tax_rules WHERE id = ?', [$rule['id']]));

        $this->requestJson(404, 'DELETE', '/v1/taxes/' . $this->createTax() . '/rules/' . $rule['id']);
        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(404, 'DELETE', $path);
    }

    public function testConditionsOfRulesAreChecked(): void
    {
        $this->signIn();
        $id = $this->createTax();
        $path = '/v1/taxes/' . $id . '/rules';
        [$germany, $areaId] = $this->country('DE');
        [$austria] = $this->country('AT');
        $stateId = (int) $this->connection()->fetchOne('SELECT id FROM s_core_countries_states WHERE countryID = ? ORDER BY id LIMIT 1', [$germany]);
        static::assertGreaterThan(0, $stateId);

        $code = fn (array $body): array => array_column($this->requestJson(422, 'POST', $path, $body)['errors'], 'code', 'field');
        static::assertSame(['name' => 'required', 'rate' => 'required', 'customerGroupId' => 'required'], $code([]));
        $base = ['name' => 'n5', 'rate' => 5, 'customerGroupId' => 1];
        static::assertSame(['customerGroupId' => 'option'], $code(['customerGroupId' => 999999] + $base));
        static::assertSame(['countryId' => 'option'], $code($base + ['countryId' => 999999]));
        static::assertSame(['areaId' => 'option'], $code($base + ['areaId' => 999999]));
        static::assertSame(['stateId' => 'option'], $code($base + ['countryId' => $austria, 'stateId' => $stateId]));

        $rule = $this->requestJson(201, 'POST', $path, $base + ['stateId' => $stateId]);
        static::assertSame([$areaId, $germany, $stateId], [$rule['areaId'], $rule['countryId'], $rule['stateId']]);

        // The same conditions twice: refused while active, also when switched on later
        static::assertSame(['countryId' => 'duplicate_rule'], $code($base + ['stateId' => $stateId]));
        $second = $this->requestJson(201, 'POST', $path, $base + ['stateId' => $stateId, 'active' => false]);
        $answer = $this->requestJson(422, 'PUT', $path . '/' . $second['id'], ['active' => true, 'changed' => $second['changed']]);
        static::assertSame('duplicate_rule', $answer['errors'][0]['code']);

        // Mistakes made elsewhere are shown
        $this->connection()->executeStatement('UPDATE s_core_tax_rules SET active = 1 WHERE id = ?', [$second['id']]);
        $rules = $this->requestJson(200, 'GET', '/v1/taxes/' . $id)['rules'];
        static::assertSame(['duplicate', 'duplicate'], array_column($rules, 'issue'));
        $this->connection()->executeStatement('UPDATE s_core_tax_rules SET areaID = 9999 WHERE id = ?', [$second['id']]);
        $rules = $this->requestJson(200, 'GET', '/v1/taxes/' . $id)['rules'];
        static::assertEquals([$rule['id'] => null, $second['id'] => 'never'], array_column($rules, 'issue', 'id'));
    }

    public function testResolvedRateIsTheOneOfTheShop(): void
    {
        $this->signIn();
        $id = $this->createTax(19);
        [$germany, $areaId] = $this->country('DE');
        [$austria, $europe] = $this->country('AT');
        $stateId = (int) $this->connection()->fetchOne('SELECT id FROM s_core_countries_states WHERE countryID = ? ORDER BY id LIMIT 1', [$germany]);
        $this->createRule($id, ['rate' => 1]);
        $zone = $this->createRule($id, ['rate' => 2, 'areaId' => $europe]);
        $country = $this->createRule($id, ['rate' => 3, 'countryId' => $austria]);
        $this->createRule($id, ['rate' => 4, 'stateId' => $stateId]);
        $this->createRule($id, ['rate' => 99, 'countryId' => $germany, 'active' => false]);
        // As old rules can be: a country without its zone
        $this->connection()->insert('s_core_tax_rules', ['countryID' => $germany, 'groupID' => $id, 'customer_groupID' => 1, 'tax' => '7.00', 'name' => 'n5 old', 'active' => 1]);

        $gateway = $this->getContainer()->get(TaxGatewayInterface::class);
        foreach ([[1, null, null, null], [1, $areaId, $germany, null], [1, $areaId, $germany, $stateId], [1, $europe, $austria, null], [2, $europe, $austria, null]] as [$groupId, $area, $countryId, $state]) {
            $rules = $gateway->getRules(self::struct(new Group(), $groupId), $area ? self::struct(new Area(), $area) : null, $countryId ? self::struct(new Country(), $countryId) : null, $state ? self::struct(new State(), $state) : null);
            $answer = $this->requestJson(200, 'GET', '/v1/taxes/' . $id . '/resolve?' . http_build_query(array_filter(['customerGroupId' => $groupId, 'countryId' => $countryId, 'stateId' => $state])));
            static::assertEquals((float) $rules['tax_' . $id]->getTax(), $answer['rate'], json_encode([$groupId, $countryId, $state], JSON_THROW_ON_ERROR));
        }

        $answer = $this->requestJson(200, 'GET', '/v1/taxes/' . $id . '/resolve?customerGroupId=1&countryId=' . $austria);
        static::assertSame($country['id'], $answer['ruleId']);
        static::assertSame([$country['id'], $zone['id']], \array_slice($answer['matchingRuleIds'], 0, 2));
        static::assertFalse($answer['ambiguous']);
        $answer = $this->requestJson(200, 'GET', '/v1/taxes/' . $id . '/resolve?customerGroupId=2');
        static::assertNull($answer['ruleId']);
        static::assertEquals(19, $answer['rate']);

        $answer = $this->requestJson(422, 'GET', '/v1/taxes/' . $id . '/resolve?stateId=' . $stateId);
        static::assertSame(['customerGroupId' => 'required', 'stateId' => 'option'], array_column($answer['errors'], 'code', 'field'));
    }

    public function testEveryChangeClearsThePageCache(): void
    {
        $handler = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_ClearCache', function (): void {
            ++$this->clearedCaches;
        });
        $events = $this->getContainer()->get('events');
        $events->registerListener($handler);
        $counts = [];
        $send = function (int $status, string $method, string $path, ?array $body = null) use (&$counts): array {
            $before = $this->clearedCaches;
            $answer = $this->requestJson($status, $method, $path, $body);
            $counts[$method . ' ' . preg_replace('/\d+/', '#', $path)] = $this->clearedCaches - $before;

            return $answer;
        };

        try {
            $this->signIn();
            $tax = $send(201, 'POST', '/v1/taxes', ['name' => 'n5 tax', 'rate' => 5]);
            $path = '/v1/taxes/' . $tax['id'];
            $send(200, 'PUT', $path, ['rate' => 6, 'changed' => $tax['changed']]);
            $rule = $send(201, 'POST', $path . '/rules', ['name' => 'n5 rule', 'rate' => 5, 'customerGroupId' => 1]);
            $send(200, 'PUT', $path . '/rules/' . $rule['id'], ['rate' => 6, 'changed' => $rule['changed']]);
            $send(204, 'DELETE', $path . '/rules/' . $rule['id']);
            $send(204, 'DELETE', $path);
            $group = $send(201, 'POST', '/v1/customer-groups', ['key' => 'N5A', 'name' => 'n5']);
            $send(200, 'PUT', '/v1/customer-groups/' . $group['id'], ['discountActive' => true, 'changed' => $group['changed']]);
            $send(204, 'DELETE', '/v1/customer-groups/' . $group['id'] . '?force=1');
            $prices = $send(201, 'POST', '/v1/price-groups', ['name' => 'n5']);
            $send(200, 'PUT', '/v1/price-groups/' . $prices['id'], ['name' => 'n5 b', 'changed' => $prices['changed']]);
            $send(204, 'DELETE', '/v1/price-groups/' . $prices['id']);
            // The panel of the DATEV module on the page "Steuern" changes tax rules as well
            $send(200, 'POST', '/v1/datev/oss/rules/apply', ['allStandard' => true]);
            $send(200, 'PUT', '/v1/datev/oss/rules/applied', ['applied' => true]);
        } finally {
            $events->removeListener($handler);
        }

        static::assertCount(14, $counts);
        static::assertSame([], array_keys(array_filter($counts, static fn (int $count): bool => $count === 0)));
    }

    /**
     * @template T of Area|Country|State|Group
     *
     * @param T $struct
     *
     * @return T
     */
    private static function struct(object $struct, int $id): object
    {
        $struct->setId($id);

        return $struct;
    }

    private function createTax(float $rate = 33): int
    {
        return $this->requestJson(201, 'POST', '/v1/taxes', ['name' => 'n5 tax', 'rate' => $rate])['id'];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function createRule(int $taxId, array $values): array
    {
        return $this->requestJson(201, 'POST', '/v1/taxes/' . $taxId . '/rules', $values + ['name' => 'n5 rule', 'rate' => 5, 'customerGroupId' => 1]);
    }

    /**
     * @return array{0: int, 1: int} country and zone
     */
    private function country(string $iso): array
    {
        $row = $this->connection()->fetchAssociative('SELECT id, areaID FROM s_core_countries WHERE countryiso = ? ORDER BY id LIMIT 1', [$iso]);
        static::assertIsArray($row);

        return [(int) $row['id'], (int) $row['areaID']];
    }

    private function countRows(string $table, string $column, int $id): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . ' = ?', [$id]);
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
