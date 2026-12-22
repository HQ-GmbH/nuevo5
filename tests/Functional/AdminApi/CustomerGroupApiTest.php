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
use Nuevo5\Components\Datev\OssTaxRules;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\CustomerSearchBundle\Condition\IsInCustomerGroupCondition;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Customer groups and price groups through the Admin API: discounts, key, usages, moving customers, deleting.
 */
class CustomerGroupApiTest extends TestCase
{
    use AdminApiBehaviour;

    public function testGroupIsCreatedChangedAndDeleted(): void
    {
        $this->signInWithPrivileges(['config' => ['read', 'create', 'update', 'delete']]);
        $group = $this->createGroup([
            'showGross' => false, 'minimumOrder' => 50, 'minimumOrderSurcharge' => 4.9,
            'basketDiscounts' => [['from' => 500, 'discount' => 5], ['from' => 100, 'discount' => 2.5]],
        ]);
        static::assertFalse($group['showGross']);
        static::assertTrue($group['enterGross']);
        static::assertFalse($group['default']);
        static::assertFalse($group['keyLocked']);
        static::assertEquals([['from' => 100, 'discount' => 2.5], ['from' => 500, 'discount' => 5]], $group['basketDiscounts']);
        $path = '/v1/customer-groups/' . $group['id'];

        // Without the field the discounts stay
        $changed = $this->requestJson(200, 'PUT', $path, ['name' => 'n5 renamed', 'key' => 'N5B', 'discountActive' => true, 'discount' => 10, 'changed' => $group['changed']]);
        static::assertCount(2, $changed['basketDiscounts']);
        static::assertSame('N5B', $changed['key']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['name' => 'x', 'changed' => $group['changed']])['code']);

        $changed = $this->requestJson(200, 'PUT', $path, ['basketDiscounts' => [['from' => 100, 'discount' => 3]], 'changed' => $changed['changed']]);
        static::assertEquals([['from' => 100, 'discount' => 3]], $changed['basketDiscounts']);
        static::assertTrue($changed['discountActive']);

        $list = $this->requestJson(200, 'GET', '/v1/customer-groups?q=N5B');
        static::assertEquals([10], array_column($list['data'], 'discount'));
        $this->requestJson(200, 'GET', '/v1/customer-groups/schema');

        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(404, 'GET', $path);
        static::assertSame(0, $this->countRows('s_core_customergroups_discounts', 'groupID', $group['id']));
        static::assertSame(0, $this->countRows('s_core_customergroups_attributes', 'customerGroupID', $group['id']));
    }

    public function testInputIsChecked(): void
    {
        $this->signIn();
        $code = fn (array $body): array => array_column($this->requestJson(422, 'POST', '/v1/customer-groups', $body)['errors'], 'code', 'field');
        static::assertSame(['key' => 'required', 'name' => 'required'], $code([]));
        static::assertSame(['key' => 'taken'], $code(['key' => 'ek', 'name' => 'n5']));
        static::assertSame(['key' => 'key_format'], $code(['key' => '1 a', 'name' => 'n5']));
        static::assertSame(
            ['basketDiscounts.1.from' => 'duplicate', 'basketDiscounts.2.discount' => 'max', 'attributes.foo' => 'unknown'],
            $code(['key' => 'N5A', 'name' => 'n5', 'attributes' => ['foo' => 1], 'basketDiscounts' => [['from' => 1, 'discount' => 1], ['from' => 1, 'discount' => 2], ['from' => 2, 'discount' => 200]]])
        );
    }

    public function testUsedKeyIsLocked(): void
    {
        $this->signIn();
        $default = $this->requestJson(200, 'GET', '/v1/customer-groups/1');
        static::assertTrue($default['default']);
        static::assertTrue($default['keyLocked']);
        static::assertSame('default_group', $this->requestJson(409, 'DELETE', '/v1/customer-groups/1?force=1')['code']);

        $group = $this->createGroup();
        $this->connection()->insert('s_core_rulesets', ['paymentID' => 0, 'rule1' => 'CUSTOMERGROUPISNOT', 'value1' => 'N5A', 'rule2' => '', 'value2' => '']);
        $answer = $this->requestJson(422, 'PUT', '/v1/customer-groups/' . $group['id'], ['key' => 'N5B', 'changed' => $group['changed']]);
        static::assertSame([['field' => 'key', 'code' => 'key_in_use']], $answer['errors']);
        // The rest can be changed
        $changed = $this->requestJson(200, 'PUT', '/v1/customer-groups/' . $group['id'], ['key' => 'N5A', 'name' => 'n5 other', 'changed' => $group['changed']]);
        static::assertSame([['type' => 'riskRule', 'count' => 1]], $changed['keyUsages']);
    }

    public function testUsagesBlockDeleting(): void
    {
        $this->signIn();
        $group = $this->createGroup();
        $connection = $this->connection();
        $connection->insert('s_core_rulesets', ['paymentID' => 0, 'rule1' => 'CUSTOMERGROUPIS', 'value1' => 'N5A', 'rule2' => '', 'value2' => '']);
        $connection->insert('s_customer_streams', ['name' => 'n5', 'conditions' => json_encode([IsInCustomerGroupCondition::class => ['ids' => [$group['id']]]], JSON_THROW_ON_ERROR)]);
        $newsletter = [
            'datum' => '2026-01-01', '`groups`' => serialize([['N5A' => ['5']], [], []]), 'subject' => 'n5', 'sendermail' => 'shop@example.org', 'sendername' => 'n5',
            'plaintext' => 0, 'templateID' => 0, 'languageID' => 1, 'status' => 0, 'recipients' => 0, 'customergroup' => 'EK',
        ];
        $connection->insert('s_campaigns_mailings', $newsletter);
        // Already sent
        $connection->insert('s_campaigns_mailings', ['status' => 2] + $newsletter);
        $connection->executeStatement("UPDATE s_user SET validation = 'N5A' ORDER BY id LIMIT 1");

        $answer = $this->requestJson(409, 'DELETE', '/v1/customer-groups/' . $group['id'] . '?force=1');
        static::assertFalse($answer['forceable']);
        $usages = array_column($answer['usages'], 'count', 'type');
        ksort($usages);
        static::assertSame(['customer' => 1, 'customer-stream' => 1, 'newsletter' => 1, 'risk-rule' => 1], $usages);
        static::assertSame(1, $this->requestJson(200, 'GET', '/v1/customer-groups/' . $group['id'])['pendingCustomerCount']);
    }

    public function testDeletingRemovesWhatBelongsToTheGroup(): void
    {
        $this->signIn();
        $group = $this->createGroup();
        $id = $group['id'];
        $connection = $this->connection();
        $article = $connection->fetchAssociative('SELECT articleID, articledetailsID FROM s_articles_prices LIMIT 1');
        static::assertIsArray($article);
        $connection->insert('s_articles_prices', ['pricegroup' => 'N5A', '`from`' => 1, '`to`' => 'beliebig', 'articleID' => (int) $article['articleID'], 'articledetailsID' => (int) $article['articledetailsID'], 'price' => 1]);
        $connection->insert('s_article_configurator_template_prices', ['customer_group_key' => 'N5A', '`from`' => 1, '`to`' => 'beliebig', 'price' => 1]);
        $connection->executeStatement('INSERT INTO s_core_tax_rules (groupID, customer_groupID, tax, name, active) VALUES (1, ?, 5, \'n5\', 1)', [$id]);
        $connection->executeStatement('INSERT IGNORE INTO s_articles_avoid_customergroups (articleID, customergroupID) VALUES (?, ?)', [$article['articleID'], $id]);
        $connection->executeStatement('INSERT INTO s_core_pricegroups_discounts (groupID, customergroupID, discount, discountstart) VALUES (1, ?, 5, 1)', [$id]);

        $answer = $this->requestJson(409, 'DELETE', '/v1/customer-groups/' . $id);
        static::assertTrue($answer['forceable']);
        $types = array_column($answer['usages'], 'type');
        sort($types);
        static::assertSame(['article', 'article-price', 'configurator-price', 'price-group', 'tax-rule'], $types, 'Everything that goes with the group is named');

        $this->requestJson(204, 'DELETE', '/v1/customer-groups/' . $id . '?force=1');
        foreach (['s_core_tax_rules' => 'customer_groupID', 's_articles_avoid_customergroups' => 'customergroupID', 's_core_pricegroups_discounts' => 'customergroupID', OssTaxRules::TABLE => 'customer_group_id'] as $table => $column) {
            static::assertSame(0, $this->countRows($table, $column, $id), $table);
        }
        static::assertSame(0, (int) $connection->fetchOne("SELECT COUNT(*) FROM s_articles_prices WHERE pricegroup = 'N5A'"));
        static::assertSame(0, (int) $connection->fetchOne("SELECT COUNT(*) FROM s_article_configurator_template_prices WHERE customer_group_key = 'N5A'"));
    }

    public function testCustomersAreMovedInSteps(): void
    {
        $this->signInWithPrivileges(['config' => ['read', 'create'], 'customer' => ['update']]);
        $group = $this->createGroup();
        $connection = $this->connection();
        $ids = array_map('\intval', $connection->fetchFirstColumn('SELECT id FROM s_user ORDER BY id LIMIT 2'));
        static::assertNotSame([], $ids);
        foreach ($ids as $id) {
            $connection->update('s_user', ['customergroup' => 'N5A'], ['id' => $id]);
        }
        $path = '/v1/customer-groups/' . $group['id'] . '/customers/move';
        static::assertSame([['field' => 'targetId', 'code' => 'option']], $this->requestJson(422, 'POST', $path, ['targetId' => $group['id']])['errors']);

        $answer = $this->requestJson(200, 'POST', $path, ['targetId' => 1]);
        static::assertTrue($answer['finished']);
        static::assertSame(\count($ids), $answer['moved'] + \count($answer['failed']));
        static::assertSame($ids[\count($ids) - 1], $answer['lastId']);
        static::assertGreaterThan(0, $answer['moved']);
        static::assertSame(\count($answer['failed']), (int) $connection->fetchOne("SELECT COUNT(*) FROM s_user WHERE customergroup = 'N5A'"));
    }

    public function testNewGroupGetsTheSuggestedOssRules(): void
    {
        $this->signIn();
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM ' . OssTaxRules::TABLE);
        static::assertSame(0, $this->countRows('s_core_tax_rules', 'customer_groupID', $this->createGroup(['key' => 'N5C'])['id']), 'Without suggestions nothing is created');

        $austria = (int) $connection->fetchOne("SELECT MIN(id) FROM s_core_countries WHERE countryiso = 'AT'");
        foreach ([1, 2] as $customerGroupId) {
            $connection->executeStatement('DELETE FROM s_core_tax_rules WHERE countryID = ? AND groupID = 1 AND customer_groupID = ?', [$austria, $customerGroupId]);
            $connection->insert('s_core_tax_rules', ['countryID' => $austria, 'groupID' => 1, 'customer_groupID' => $customerGroupId, 'tax' => '20.00', 'name' => 'n5 OSS', 'active' => 1]);
            $connection->insert(OssTaxRules::TABLE, ['rule_id' => (int) $connection->lastInsertId(), 'country' => 'AT', 'country_id' => $austria, 'group_id' => 1, 'customer_group_id' => $customerGroupId, 'kind' => 'standard', 'created_at' => '2026-01-01 00:00:00']);
        }
        $group = $this->createGroup();
        static::assertSame(1, $group['taxRules']['active'], 'Active like those of the other groups');
        $tax = $this->requestJson(200, 'GET', '/v1/taxes/1');
        $rules = array_values(array_filter($tax['rules'], static fn (array $rule): bool => $rule['customerGroupId'] === $group['id']));
        static::assertCount(1, $rules);
        static::assertTrue($rules[0]['ossSuggestion']);
        static::assertEquals(20, $rules[0]['rate']);
    }

    public function testPriceGroup(): void
    {
        $this->signInWithPrivileges(['config' => ['read', 'create', 'update', 'delete']]);
        $errors = $this->requestJson(422, 'POST', '/v1/price-groups', ['name' => '', 'discounts' => [
            ['customerGroupId' => 1, 'from' => 5, 'discount' => 5], ['customerGroupId' => 1, 'from' => 5, 'discount' => 6],
            ['customerGroupId' => 999999, 'from' => 1.5, 'discount' => 101],
        ]])['errors'];
        static::assertSame([
            'name' => 'required', 'discounts.1.from' => 'duplicate', 'discounts.2.from' => 'decimals',
            'discounts.2.discount' => 'max', 'discounts.2.customerGroupId' => 'option',
        ], array_column($errors, 'code', 'field'));

        $group = $this->requestJson(201, 'POST', '/v1/price-groups', ['name' => 'n5 prices', 'discounts' => [
            ['customerGroupId' => 1, 'from' => 5, 'discount' => 5], ['customerGroupId' => 1, 'from' => 10, 'discount' => 10],
        ]]);
        $path = '/v1/price-groups/' . $group['id'];
        $kept = (int) $this->connection()->fetchOne('SELECT id FROM s_core_pricegroups_discounts WHERE groupID = ? AND discountstart = 10', [$group['id']]);

        // 5 becomes 10 % and 10 becomes 7 %, one row goes, one is new
        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $group['changed'], 'discounts' => [
            ['customerGroupId' => 1, 'from' => 10, 'discount' => 7], ['customerGroupId' => 2, 'from' => 5, 'discount' => 3],
        ]]);
        static::assertEquals([
            ['customerGroupId' => 1, 'from' => 10, 'discount' => 7], ['customerGroupId' => 2, 'from' => 5, 'discount' => 3],
        ], $changed['discounts']);
        static::assertSame($kept, (int) $this->connection()->fetchOne('SELECT id FROM s_core_pricegroups_discounts WHERE groupID = ? AND discountstart = 10', [$group['id']]));
        $renamed = $this->requestJson(200, 'PUT', $path, ['changed' => $changed['changed'], 'name' => 'n5 renamed']);
        static::assertCount(2, $renamed['discounts'], 'Without the field the discounts stay');
        static::assertEquals([['id' => $group['id'], 'name' => 'n5 renamed', 'discountCount' => 2, 'highestDiscount' => 7, 'articleCount' => 0]], $this->requestJson(200, 'GET', '/v1/price-groups?q=n5')['data']);
        $this->requestJson(200, 'GET', '/v1/price-groups/schema');

        $articles = array_map('\intval', $this->connection()->fetchFirstColumn('SELECT id FROM s_articles ORDER BY id LIMIT 2'));
        $this->connection()->executeStatement('UPDATE s_articles SET pricegroupID = ?, pricegroupActive = 1 WHERE id = ?', [$group['id'], $articles[0]]);
        $this->connection()->executeStatement('UPDATE s_articles SET pricegroupID = ?, pricegroupActive = 0 WHERE id = ?', [$group['id'], $articles[1]]);
        $answer = $this->requestJson(409, 'DELETE', $path . '?force=1');
        static::assertSame(['article' => 1], array_column($answer['usages'], 'count', 'type'));
        static::assertSame(1, $this->requestJson(200, 'GET', $path)['articleCount']);

        $this->connection()->executeStatement('UPDATE s_articles SET pricegroupActive = 0 WHERE id = ?', [$articles[0]]);
        $this->requestJson(204, 'DELETE', $path);
        static::assertSame(0, $this->countRows('s_core_pricegroups_discounts', 'groupID', $group['id']));
        static::assertSame(0, $this->countRows('s_articles', 'pricegroupID', $group['id']));
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function createGroup(array $values = []): array
    {
        return $this->requestJson(201, 'POST', '/v1/customer-groups', $values + ['key' => 'N5A', 'name' => 'n5 group']);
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
