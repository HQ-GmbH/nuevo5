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
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Countries, states, zones, currencies, locales and units through the Admin API: references by code and name, checks and
 * deleting.
 */
class CountryApiTest extends TestCase
{
    use AdminApiBehaviour;

    private int $clearedCaches = 0;

    private ?Enlight_Event_Handler_Default $cacheListener = null;

    protected function tearDown(): void
    {
        if ($this->cacheListener !== null) {
            $this->getContainer()->get('events')->removeListener($this->cacheListener);
        }
        parent::tearDown();
    }

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('countries-currencies');
    }

    public function testCountryIsCreatedChangedAndDeleted(): void
    {
        $this->countCacheClears();
        $this->signInWithPrivileges(['config' => ['read', 'create', 'update', 'delete']]);
        $codes = fn (array $body): array => array_column($this->requestJson(422, 'POST', '/v1/countries', $body)['errors'], 'code', 'field');
        static::assertSame(['foo' => 'unknown', 'name' => 'required', 'areaId' => 'required', 'iso' => 'format', 'iso3' => 'required'], $codes(['foo' => 1, 'iso' => 'xx']));
        $base = ['name' => 'n5 country', 'iso' => 'QX', 'iso3' => 'QXX', 'areaId' => 2];
        static::assertSame(['iso' => 'taken', 'iso3' => 'taken'], $codes(['iso' => 'DE', 'iso3' => 'DEU'] + $base));
        static::assertSame(['areaId' => 'option'], $codes(['areaId' => 999999] + $base));
        static::assertSame(['forceStateInRegistration' => 'no_states'], $codes(['displayStateInRegistration' => true, 'forceStateInRegistration' => true] + $base));
        static::assertSame(0, $this->clearedCaches);

        $country = $this->requestJson(201, 'POST', '/v1/countries', $base);
        static::assertSame(1, $this->clearedCaches);
        static::assertSame([true, true, false], [$country['active'], $country['allowShipping'], $country['euMember']]);
        static::assertSame(['shippingMethods' => 0, 'taxRules' => 0], array_diff_key($country['usage'], ['paymentMethods' => 0]));
        static::assertSame([2, 0], array_map(intval(...), array_values($this->row('SELECT areaID, taxfree_ustid_checked FROM s_core_countries WHERE id = ?', [$country['id']]))));

        $path = '/v1/countries/' . $country['id'];
        $changed = $this->requestJson(200, 'PUT', $path, ['name' => 'n5 other', 'description' => 'Note', 'changed' => $country['changed']]);
        static::assertSame(['n5 other', 'QX', 2, 'Note'], [$changed['name'], $changed['iso'], $changed['areaId'], $changed['description']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['name' => 'x', 'changed' => $country['changed']])['code']);
        $list = $this->requestJson(200, 'GET', '/v1/countries?q=n5%20other&filter[active]=true');
        static::assertSame([$country['id']], array_column($list['data'], 'id'));
        $this->requestJson(200, 'GET', '/v1/countries/schema');

        $this->requestJson(204, 'DELETE', $path);
        static::assertSame(3, $this->clearedCaches);
        $this->requestJson(404, 'GET', $path);
        $this->requestJson(404, 'DELETE', $path);
    }

    public function testOldCountryWithoutCodesStaysSavable(): void
    {
        $this->signIn();
        $this->connection()->insert('s_core_countries', ['countryname' => 'n5 old', 'active' => 1, 'display_state_in_registration' => 0, 'force_state_in_registration' => 0]);
        $path = '/v1/countries/' . (int) $this->connection()->lastInsertId();
        $country = $this->requestJson(200, 'GET', $path);
        static::assertNull($country['areaId']);
        $country = $this->requestJson(200, 'PUT', $path, ['position' => 7, 'changed' => $country['changed']]);
        static::assertSame([7, null, ''], [$country['position'], $country['areaId'], $country['iso']]);
        $errors = $this->requestJson(422, 'PUT', $path, ['iso' => 'q', 'changed' => $country['changed']])['errors'];
        static::assertSame(['iso' => 'format'], array_column($errors, 'code', 'field'));
    }

    public function testStatesKeepTheirIds(): void
    {
        $this->signIn();
        $country = $this->createCountry();
        $path = '/v1/countries/' . $country['id'];
        $errors = $this->requestJson(422, 'POST', $path . '/states', [])['errors'];
        static::assertSame(['name' => 'required', 'shortCode' => 'required'], array_column($errors, 'code', 'field'));
        $state = $this->requestJson(201, 'POST', $path . '/states', ['name' => 'North', 'shortCode' => 'NO']);
        static::assertSame($country['id'], (int) $this->connection()->fetchOne('SELECT countryID FROM s_core_countries_states WHERE id = ?', [$state['id']]));
        $errors = $this->requestJson(422, 'POST', $path . '/states', ['name' => 'Other', 'shortCode' => 'NO'])['errors'];
        static::assertSame(['shortCode' => 'taken'], array_column($errors, 'code', 'field'));

        $errors = $this->requestJson(422, 'PUT', $path, ['forceStateInRegistration' => true, 'changed' => $country['changed']])['errors'];
        static::assertSame(['forceStateInRegistration' => 'needs_display'], array_column($errors, 'code', 'field'));
        $country = $this->requestJson(200, 'PUT', $path, ['displayStateInRegistration' => true, 'forceStateInRegistration' => true, 'changed' => $country['changed']]);
        static::assertSame([$state['id']], array_column($country['states'], 'id'));

        // The last active state of a country that requires one
        $statePath = $path . '/states/' . $state['id'];
        static::assertSame('last_state', $this->requestJson(409, 'PUT', $statePath, ['active' => false, 'changed' => $state['changed']])['code']);
        static::assertSame('last_state', $this->requestJson(409, 'DELETE', $statePath)['code']);
        $this->requestJson(201, 'POST', $path . '/states', ['name' => 'South', 'shortCode' => 'SO', 'position' => 2]);
        $changed = $this->requestJson(200, 'PUT', $statePath, ['name' => 'Far north', 'changed' => $state['changed']]);
        static::assertSame([$state['id'], 'Far north', 'NO'], [$changed['id'], $changed['name'], $changed['shortCode']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $statePath, ['name' => 'x', 'changed' => $state['changed']])['code']);

        // Tax rules of the state need a confirmation, customers block
        $this->taxRule(['areaID' => 2, 'countryID' => $country['id'], 'stateID' => $state['id']]);
        $answer = $this->requestJson(409, 'DELETE', $statePath);
        static::assertSame([true, ['tax-rule' => 1]], [$answer['forceable'], array_column($answer['usages'], 'count', 'type')]);
        $this->requestJson(404, 'DELETE', '/v1/countries/2/states/' . $state['id']);
        $this->requestJson(204, 'DELETE', $statePath . '?force=1');
        static::assertSame(0, $this->countRows('s_core_tax_rules', 'stateID', $state['id']));
        $this->requestJson(404, 'DELETE', $statePath);
    }

    public function testNewIsoCodeIsCarriedAlongAfterAConfirmation(): void
    {
        $this->signIn();
        $country = $this->createCountry();
        $payment = (int) $this->connection()->fetchOne('SELECT MIN(id) FROM s_core_paymentmeans');
        $this->connection()->update('s_core_paymentmeans', ['surchargestring' => 'DE:3;QX:5,5'], ['id' => $payment]);
        $named = $this->riskRule($payment, 'LANDIS', 'DE|QX', 'ZONEIS', 'QX');
        $pattern = $this->riskRule($payment, 'BILLINGLANDISNOT', 'Q.');
        $rule = $this->taxRule(['areaID' => 2, 'countryID' => $country['id']]);
        // Suggestions of the installation without a rule could already use the ID of the new rule
        $this->connection()->executeStatement('DELETE FROM ' . OssTaxRules::TABLE);
        $this->connection()->executeStatement(
            'INSERT INTO ' . OssTaxRules::TABLE . " (rule_id, country, country_id, group_id, customer_group_id, kind, created_at) VALUES (?, 'QX', ?, 1, 1, 'standard', NOW())",
            [$rule, $country['id']]
        );
        $this->connection()->executeStatement('UPDATE s_export SET active = 1, body = ? ORDER BY id LIMIT 1', ['{$sArticle|@shippingcost:"prepayment":"qx"}']);
        $path = '/v1/countries/' . $country['id'];
        $body = ['iso' => 'QY', 'changed' => $country['changed']];
        $answer = $this->requestJson(409, 'PUT', $path, $body);
        static::assertSame('confirm_changes', $answer['code']);
        static::assertSame(
            ['risk_rules' => 'adjusted', 'risk_rules_check' => 'check', 'payment_surcharges' => 'adjusted', 'oss_rules' => 'check', 'product_exports' => 'check'],
            array_column($answer['consequences'], 'effect', 'type')
        );
        static::assertSame('QX', $this->requestJson(200, 'GET', $path)['iso']);
        static::assertSame('confirm_changes', $this->requestJson(409, 'PUT', $path, $body + ['force' => true])['code'], '"force" does not confirm the consequences');

        static::assertSame('QY', $this->requestJson(200, 'PUT', $path, $body + ['confirmed' => true])['iso']);
        static::assertSame(['DE|QY', 'QX'], array_values($this->row('SELECT value1, value2 FROM s_core_rulesets WHERE id = ?', [$named])), 'Only rules for countries hold the code');
        static::assertSame('Q.', $this->connection()->fetchOne('SELECT value1 FROM s_core_rulesets WHERE id = ?', [$pattern]));
        static::assertSame('DE:3;QY:5,5', $this->connection()->fetchOne('SELECT surchargestring FROM s_core_paymentmeans WHERE id = ?', [$payment]));
        static::assertSame('QY', $this->connection()->fetchOne('SELECT country FROM ' . OssTaxRules::TABLE . ' WHERE rule_id = ?', [$rule]));
    }

    public function testConsequencesForTheEuropeanUnionAndTheSeller(): void
    {
        $this->signIn();
        $germany = $this->requestJson(200, 'GET', '/v1/countries/2');
        static::assertTrue($germany['euMember']);
        $answer = $this->requestJson(409, 'PUT', '/v1/countries/2', ['iso' => 'QX', 'changed' => $germany['changed']]);
        $effects = array_column($answer['consequences'], 'effect', 'type');
        static::assertSame(['check', 'check', 'info'], [$effects['seller_country'] ?? null, $effects['leaves_eu'] ?? null, $effects['orders'] ?? null]);
    }

    public function testNewZoneOfACountryMovesItsTaxRules(): void
    {
        $this->signIn();
        $country = $this->createCountry();
        $rule = $this->taxRule(['areaID' => 2, 'countryID' => $country['id']]);
        $everywhere = $this->taxRule(['areaID' => null, 'countryID' => $country['id']]);
        $path = '/v1/countries/' . $country['id'];
        $answer = $this->requestJson(409, 'PUT', $path, ['areaId' => 3, 'changed' => $country['changed']]);
        static::assertSame(1, array_column($answer['consequences'], 'count', 'type')['tax_rules'] ?? null);
        $this->requestJson(200, 'PUT', $path, ['areaId' => 3, 'changed' => $country['changed'], 'confirmed' => true]);
        static::assertSame(3, (int) $this->connection()->fetchOne('SELECT areaID FROM s_core_tax_rules WHERE id = ?', [$rule]));
        static::assertNull($this->connection()->fetchOne('SELECT areaID FROM s_core_tax_rules WHERE id = ?', [$everywhere]));

        // Several countries at once
        $other = $this->createCountry('QZ');
        $body = ['ids' => [$country['id'], $other['id']], 'set' => ['areaId' => 2, 'active' => false]];
        static::assertSame('confirm_changes', $this->requestJson(409, 'POST', '/v1/countries/batch', $body)['code']);
        static::assertSame(['updated' => 2], $this->requestJson(200, 'POST', '/v1/countries/batch', $body + ['confirmed' => true]));
        static::assertSame(2, (int) $this->connection()->fetchOne('SELECT areaID FROM s_core_tax_rules WHERE id = ?', [$rule]));
        static::assertFalse($this->requestJson(200, 'GET', $path)['active']);
        static::assertSame(['updated' => 0], $this->requestJson(200, 'POST', '/v1/countries/batch', $body));
        $codes = fn (array $body): array => array_column($this->requestJson(422, 'POST', '/v1/countries/batch', $body)['errors'], 'code', 'field');
        static::assertSame(['ids' => 'required', 'set' => 'required'], $codes([]));
        static::assertSame(['set.name' => 'unknown', 'set.active' => 'type'], $codes(['ids' => [2], 'set' => ['name' => 'x', 'active' => 1]]));
        $this->requestJson(404, 'POST', '/v1/countries/batch', ['ids' => [999999], 'set' => ['active' => true]]);
    }

    public function testLastActiveCountryStays(): void
    {
        $this->signIn();
        $this->connection()->executeStatement('UPDATE s_core_countries SET active = (id = 2)');
        $germany = $this->requestJson(200, 'GET', '/v1/countries/2');
        $errors = $this->requestJson(422, 'PUT', '/v1/countries/2', ['active' => false, 'changed' => $germany['changed']])['errors'];
        static::assertSame(['active' => 'last_active'], array_column($errors, 'code', 'field'));
        $errors = $this->requestJson(422, 'POST', '/v1/countries/batch', ['ids' => [2], 'set' => ['active' => false]])['errors'];
        static::assertSame(['set.active' => 'last_active'], array_column($errors, 'code', 'field'));
        static::assertSame('last_active', $this->requestJson(409, 'DELETE', '/v1/countries/2?force=1')['code']);
    }

    public function testDeletingACountryLeavesNothingBehind(): void
    {
        $this->signIn();
        $used = (int) $this->connection()->fetchOne('SELECT country_id FROM s_user_addresses LIMIT 1');
        $answer = $this->requestJson(409, 'DELETE', '/v1/countries/' . $used . '?force=1');
        static::assertSame([false, 'deactivate'], [$answer['forceable'], $answer['suggestion']]);

        $country = $this->createCountry();
        $id = $country['id'];
        $payment = (int) $this->connection()->fetchOne('SELECT MIN(id) FROM s_core_paymentmeans');
        $rule = $this->riskRule($payment, 'LANDIS', 'QX');
        static::assertSame(['risk-rule' => 1], array_column($this->requestJson(409, 'DELETE', '/v1/countries/' . $id . '?force=1')['usages'], 'count', 'type'));
        $this->connection()->delete('s_core_rulesets', ['id' => $rule]);

        $this->connection()->insert('s_customer_streams', ['name' => 'n5', 'description' => '', 'conditions' => (string) json_encode(['Shopware\\Bundle\\CustomerSearchBundle\\Condition\\HasAddressWithCountryCondition' => ['countryIds' => [$id]]])]);
        $stream = (int) $this->connection()->lastInsertId();
        static::assertSame(['customer-stream' => 1], array_column($this->requestJson(409, 'DELETE', '/v1/countries/' . $id . '?force=1')['usages'], 'count', 'type'));
        $this->connection()->delete('s_customer_streams', ['id' => $stream]);

        // Without its only country, the payment method would be offered in all of them
        $this->connection()->delete('s_core_paymentmeans_countries', ['paymentID' => $payment]);
        $this->connection()->insert('s_core_paymentmeans_countries', ['paymentID' => $payment, 'countryID' => (int) $id]);
        $answer = $this->requestJson(409, 'DELETE', '/v1/countries/' . $id . '?force=1');
        static::assertSame([false, 'reassign', ['payment-method' => 'blocks']], [$answer['forceable'], $answer['suggestion'], array_column($answer['usages'], 'effect', 'type')]);
        static::assertSame(1, $this->countRows('s_core_paymentmeans_countries', 'paymentID', $payment));
        $this->connection()->insert('s_core_paymentmeans_countries', ['paymentID' => $payment, 'countryID' => 2]);

        $this->requestJson(201, 'POST', '/v1/countries/' . $id . '/states', ['name' => 'North', 'shortCode' => 'NO']);
        $this->connection()->insert('s_premium_dispatch_countries', ['dispatchID' => 1, 'countryID' => (int) $id]);
        $this->connection()->update('s_core_paymentmeans', ['surchargestring' => 'QX:5;DE:1'], ['id' => $payment]);
        $this->taxRule(['areaID' => 2, 'countryID' => $id]);
        $answer = $this->requestJson(409, 'DELETE', '/v1/countries/' . $id);
        static::assertTrue($answer['forceable']);
        static::assertEqualsCanonicalizing(['country-state', 'shipping-method', 'payment-method', 'tax-rule'], array_column($answer['usages'], 'type'));
        $this->requestJson(204, 'DELETE', '/v1/countries/' . $id . '?force=1');
        foreach (['s_core_countries_states', 's_premium_dispatch_countries', 's_core_tax_rules'] as $table) {
            static::assertSame(0, $this->countRows($table, 'countryID', $id), $table);
        }
        static::assertSame(['2'], array_map(strval(...), $this->connection()->fetchFirstColumn('SELECT countryID FROM s_core_paymentmeans_countries WHERE paymentID = ?', [$payment])));
        static::assertSame('DE:1', $this->connection()->fetchOne('SELECT surchargestring FROM s_core_paymentmeans WHERE id = ?', [$payment]));
    }

    public function testZones(): void
    {
        $this->signIn();
        static::assertSame(['name' => 'taken'], array_column($this->requestJson(422, 'POST', '/v1/country-areas', ['name' => 'europa'])['errors'], 'code', 'field'));
        $zone = $this->requestJson(201, 'POST', '/v1/country-areas', ['name' => 'n5zone']);
        $path = '/v1/country-areas/' . $zone['id'];
        $payment = (int) $this->connection()->fetchOne('SELECT MIN(id) FROM s_core_paymentmeans');
        $rule = $this->riskRule($payment, 'ZONEISNOT', 'n5zone', 'LANDIS', 'n5zone');

        $answer = $this->requestJson(409, 'PUT', $path, ['name' => 'n5 new', 'active' => false, 'changed' => $zone['changed']]);
        static::assertSame(['risk_rules' => 'adjusted', 'zone_inactive' => 'check'], array_column($answer['consequences'], 'effect', 'type'));
        $zone = $this->requestJson(200, 'PUT', $path, ['name' => 'n5 new', 'changed' => $zone['changed'], 'confirmed' => true]);
        static::assertSame(['n5 new', 'n5zone'], array_values($this->row('SELECT value1, value2 FROM s_core_rulesets WHERE id = ?', [$rule])));

        static::assertSame(['risk-rule' => 1], array_column($this->requestJson(409, 'DELETE', $path . '?force=1')['usages'], 'count', 'type'));
        $this->connection()->delete('s_core_rulesets', ['id' => $rule]);
        $country = $this->createCountry();
        $this->requestJson(200, 'POST', '/v1/countries/batch', ['ids' => [$country['id']], 'set' => ['areaId' => $zone['id']], 'confirmed' => true]);
        static::assertSame([$country['id']], array_column($this->requestJson(200, 'GET', $path)['countries'], 'id'));
        static::assertSame(['country' => 1], array_column($this->requestJson(409, 'DELETE', $path . '?force=1')['usages'], 'count', 'type'));
        $this->requestJson(200, 'POST', '/v1/countries/batch', ['ids' => [$country['id']], 'set' => ['areaId' => 2], 'confirmed' => true]);

        // A rule for the zone goes with it, a rule for a country that still has the old zone gets the right one
        $zoneRule = $this->taxRule(['areaID' => $zone['id'], 'countryID' => null]);
        $countryRule = $this->taxRule(['areaID' => $zone['id'], 'countryID' => $country['id']]);
        static::assertSame([true, ['tax-rule' => 1]], [($answer = $this->requestJson(409, 'DELETE', $path))['forceable'], array_column($answer['usages'], 'count', 'type')]);
        $this->requestJson(204, 'DELETE', $path . '?force=1');
        static::assertSame(0, $this->countRows('s_core_tax_rules', 'id', $zoneRule));
        static::assertSame(2, (int) $this->connection()->fetchOne('SELECT areaID FROM s_core_tax_rules WHERE id = ?', [$countryRule]));
        static::assertSame(1, $this->countRows('s_core_countries', 'id', $country['id']), 'The model would delete the countries of the zone');
        $this->requestJson(200, 'GET', '/v1/country-areas/schema');
        static::assertContains('europa', array_column($this->requestJson(200, 'GET', '/v1/country-areas')['data'], 'name'));
    }

    public function testCurrencies(): void
    {
        $this->signIn();
        $codes = fn (string $method, string $path, array $body): array => array_column($this->requestJson(422, $method, $path, $body)['errors'], 'code', 'field');
        static::assertSame(['name' => 'required', 'code' => 'required', 'symbol' => 'required', 'factor' => 'required'], $codes('POST', '/v1/currencies', []));
        $base = ['name' => 'n5 currency', 'code' => 'QXA', 'symbol' => '&pound;', 'factor' => 1.2345678901];
        static::assertSame(['factor' => 'min', 'code' => 'format', 'symbol' => 'format', 'symbolPosition' => 'option'], $codes('POST', '/v1/currencies', ['code' => 'q', 'symbol' => '<b>', 'factor' => 0, 'symbolPosition' => 5] + $base));
        static::assertSame(['symbol' => 'format'], $codes('POST', '/v1/currencies', ['symbol' => '&lt;b&gt;'] + $base));
        static::assertSame(['code' => 'taken'], $codes('POST', '/v1/currencies', ['code' => 'EUR'] + $base));

        $currency = $this->requestJson(201, 'POST', '/v1/currencies', $base);
        static::assertSame([false, false, 1.2345678901], [$currency['standard'], $currency['codeLocked'], $currency['factor']]);
        $path = '/v1/currencies/' . $currency['id'];
        $payment = (int) $this->connection()->fetchOne('SELECT MIN(id) FROM s_core_paymentmeans');
        $rule = $this->riskRule($payment, 'CURRENCIESISOIS', 'qxa');
        static::assertSame('confirm_changes', $this->requestJson(409, 'PUT', $path, ['code' => 'QXB', 'changed' => $currency['changed']])['code']);
        $currency = $this->requestJson(200, 'PUT', $path, ['code' => 'QXB', 'changed' => $currency['changed'], 'confirmed' => true]);
        static::assertSame('QXB', $this->connection()->fetchOne('SELECT value1 FROM s_core_rulesets WHERE id = ?', [$rule]));
        static::assertSame(['risk-rule' => 1], array_column($this->requestJson(409, 'DELETE', $path)['usages'], 'count', 'type'));
        $this->connection()->delete('s_core_rulesets', ['id' => $rule]);

        // An order fixes the code
        $order = (int) $this->connection()->fetchOne('SELECT id FROM s_order WHERE status <> -1 LIMIT 1');
        $before = (string) $this->connection()->fetchOne('SELECT currency FROM s_order WHERE id = ?', [$order]);
        $this->connection()->update('s_order', ['currency' => 'QXB'], ['id' => $order]);
        static::assertSame(['code' => 'code_in_use'], $codes('PUT', $path, ['code' => 'QXC', 'changed' => $currency['changed']]));
        $this->connection()->update('s_order', ['currency' => $before], ['id' => $order]);
        $this->requestJson(204, 'DELETE', $path);

        $standard = (int) $this->connection()->fetchOne('SELECT id FROM s_core_currencies WHERE standard = 1');
        $euro = $this->requestJson(200, 'GET', '/v1/currencies/' . $standard);
        static::assertSame(['factor' => 'default_factor'], $codes('PUT', '/v1/currencies/' . $standard, ['factor' => 2, 'changed' => $euro['changed']]));
        static::assertSame('default_currency', $this->requestJson(409, 'DELETE', '/v1/currencies/' . $standard . '?force=1')['code']);
        static::assertContains($standard, array_column($this->requestJson(200, 'GET', '/v1/currencies')['data'], 'id'));
        $this->requestJson(200, 'GET', '/v1/currencies/schema');
    }

    public function testLocales(): void
    {
        $this->signIn();
        $codes = fn (string $method, string $path, array $body): array => array_column($this->requestJson(422, $method, $path, $body)['errors'], 'code', 'field');
        static::assertSame(['territory' => 'required', 'code' => 'format'], $codes('POST', '/v1/locales', ['code' => 'de-DE', 'language' => 'x']));
        static::assertSame(['code' => 'taken'], $codes('POST', '/v1/locales', ['code' => 'de_DE', 'language' => 'x', 'territory' => 'y']));
        $locale = $this->requestJson(201, 'POST', '/v1/locales', ['code' => 'qx_QX', 'language' => 'n5 language', 'territory' => 'n5 territory']);
        $path = '/v1/locales/' . $locale['id'];
        static::assertSame([false, false], [$locale['base'], $locale['codeLocked']]);
        $locale = $this->requestJson(200, 'PUT', $path, ['code' => 'qxx_QX', 'changed' => $locale['changed']]);

        $this->connection()->insert('s_core_snippets', ['namespace' => 'n5', 'shopID' => 1, 'localeID' => (int) $locale['id'], 'name' => 'n5', 'value' => 'x']);
        static::assertSame(['code' => 'code_in_use'], $codes('PUT', $path, ['code' => 'qx_QX', 'changed' => $locale['changed']]));
        static::assertSame([$locale['id']], array_column($this->requestJson(200, 'GET', '/v1/locales?q=n5%20lang&filter[used]=false')['data'], 'id'));
        static::assertTrue($this->requestJson(409, 'DELETE', $path)['forceable']);
        $this->requestJson(204, 'DELETE', $path . '?force=1');
        static::assertSame(0, $this->countRows('s_core_snippets', 'localeID', $locale['id']));

        static::assertSame('base_locale', $this->requestJson(409, 'DELETE', '/v1/locales/2?force=1')['code']);
        static::assertSame(['setting'], array_values(array_intersect(array_column($this->requestJson(200, 'GET', '/v1/usages/locale?ids[]=2')['data'][0]['usages'], 'type'), ['setting'])));
        $this->requestJson(200, 'GET', '/v1/locales/schema');
    }

    public function testUnits(): void
    {
        $this->signIn();
        $unit = $this->requestJson(201, 'POST', '/v1/units', ['name' => 'n5 unit', 'unit' => 'n5']);
        $path = '/v1/units/' . $unit['id'];
        static::assertSame(['name' => 'taken'], array_column($this->requestJson(422, 'POST', '/v1/units', ['name' => 'n5 unit', 'unit' => 'n5'])['errors'], 'code', 'field'));
        $unit = $this->requestJson(200, 'PUT', $path, ['unit' => 'n5b', 'changed' => $unit['changed']]);
        static::assertSame(['n5 unit', 'n5b', 0], [$unit['name'], $unit['unit'], $unit['articleCount']]);
        static::assertSame([$unit['id']], array_column($this->requestJson(200, 'GET', '/v1/units?q=n5b')['data'], 'id'));

        $this->connection()->executeStatement('UPDATE s_articles_details SET unitID = ? ORDER BY id LIMIT 1', [$unit['id']]);
        static::assertSame([false, 'reassign'], array_values(array_intersect_key($this->requestJson(409, 'DELETE', $path . '?force=1'), ['forceable' => 1, 'suggestion' => 1])));
        $this->connection()->executeStatement('UPDATE s_articles_details SET unitID = NULL WHERE unitID = ?', [$unit['id']]);
        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(200, 'GET', '/v1/units/schema');
    }

    /**
     * @return array<string, mixed>
     */
    private function createCountry(string $iso = 'QX'): array
    {
        return $this->requestJson(201, 'POST', '/v1/countries', ['name' => 'n5 ' . $iso, 'iso' => $iso, 'iso3' => $iso . 'X', 'areaId' => 2]);
    }

    private function riskRule(int $paymentId, string $rule1, string $value1, string $rule2 = '', string $value2 = ''): int
    {
        $this->connection()->insert('s_core_rulesets', ['paymentID' => $paymentId, 'rule1' => $rule1, 'value1' => $value1, 'rule2' => $rule2, 'value2' => $value2]);

        return (int) $this->connection()->lastInsertId();
    }

    /**
     * @param array<string, int|null> $place
     */
    private function taxRule(array $place): int
    {
        $this->connection()->insert('s_core_tax_rules', [
            'areaID' => $place['areaID'] ?? null, 'countryID' => $place['countryID'] ?? null, 'stateID' => $place['stateID'] ?? null,
            'groupID' => 1, 'customer_groupID' => 1, 'tax' => '5', 'name' => 'n5', 'active' => 1,
        ]);

        return (int) $this->connection()->lastInsertId();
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
        return (int) $this->connection()->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $table, $column), [$id]);
    }

    private function countCacheClears(): void
    {
        $this->cacheListener = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_ClearCache', function (): void {
            ++$this->clearedCaches;
        });
        $this->getContainer()->get('events')->registerListener($this->cacheListener);
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
