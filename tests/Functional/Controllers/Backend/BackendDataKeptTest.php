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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Shopware\Components\Api\Resource\CustomerGroup;
use Shopware\Models\Mail\Log;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Controllers_Backend_Performance;

/**
 * Saving or deleting in the classic backend keeps the data that is not part of the change.
 */
class BackendDataKeptTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->getContainer()->get(Connection::class);
        $auth = $this->getContainer()->get('plugins')->Backend()->Auth();
        $auth->setNoAuth();
        $auth->setNoAcl();
    }

    public function testDeletingAPageGroupKeepsTheOtherGroups(): void
    {
        $this->connection->insert('s_cms_static_groups', ['name' => 'n5 group', '`key`' => 'n5Group', 'active' => 1]);
        $several = $this->insertPage('gLeft|n5Group|gBottom');
        $only = $this->insertPage('n5Group');
        $similar = $this->insertPage('n5Group2|gLeft');

        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['templateVar' => 'n5Group']);
        $this->dispatch('backend/Site/deleteGroup');

        static::assertTrue($this->View()->getAssign('success'));
        static::assertSame('gLeft|gBottom', $this->groupsOfPage($several));
        static::assertSame('disabled', $this->groupsOfPage($only));
        static::assertSame('n5Group2|gLeft', $this->groupsOfPage($similar));
    }

    public function testLanguageShopsFollowToTheChosenMainShop(): void
    {
        $target = $this->insertShop('target', null);
        $shop = $this->insertShop('shop', null);
        $child = $this->insertShop('child', $shop);

        $this->Request()->setMethod('POST');
        $this->Request()->setPost([
            'id' => $shop, 'mainId' => $target, 'name' => 'n5 shop', 'position' => 0, 'active' => 0, 'hosts' => '',
            'localeId' => 1, 'currencyId' => 1, 'categoryId' => 3, 'customerGroupId' => 1,
        ]);
        $this->dispatch('backend/Config/saveValues?_repositoryClass=shop');

        static::assertTrue($this->View()->getAssign('success'));
        static::assertSame([$target, $target], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT main_id FROM s_core_shops WHERE id IN (?, ?) ORDER BY id', [$shop, $child])));
    }

    public function testShopsInUseAreNotDeleted(): void
    {
        $shop = $this->insertShop('used', null);
        $child = $this->insertShop('child', $shop);
        $this->connection->insert('s_core_translations', ['objecttype' => 'article', 'objectdata' => 'a:0:{}', 'objectkey' => 1, 'objectlanguage' => (string) $child]);

        static::assertSame($this->message('shop_in_use'), $this->deleteShop($shop), 'a language shop uses it');
        static::assertSame($this->message('shop_default'), $this->deleteShop(1));
        $this->connection->insert('s_order', [
            'ordernumber' => 'n5-46', 'userID' => 1, 'language' => (string) $child, 'subshopID' => $child, 'invoice_amount_net' => 0, 'invoice_shipping_net' => 0,
            'transactionID' => '', 'comment' => '', 'customercomment' => '', 'internalcomment' => '', 'net' => 0, 'taxfree' => 0, 'temporaryID' => '', 'referer' => '',
            'trackingcode' => '', 'dispatchID' => 9, 'currency' => 'EUR', 'currencyFactor' => 1,
        ]);
        static::assertSame($this->message('shop_in_use'), $this->deleteShop($child), 'an order uses it');
        static::assertSame(3, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_shops WHERE id IN (1, ?, ?)', [$shop, $child]));

        $this->connection->delete('s_order', ['ordernumber' => 'n5-46']);
        static::assertSame('', $this->deleteShop($child));
        static::assertSame('', $this->deleteShop($shop));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_shops WHERE id IN (?, ?)', [$shop, $child]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_translations WHERE objectlanguage = ?', [(string) $child]));
    }

    public function testTaxesInUseAreNotDeleted(): void
    {
        $this->connection->insert('s_core_tax', ['tax' => '3', 'description' => 'n5 tax']);
        $tax = (int) $this->connection->lastInsertId();
        $article = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_articles');
        $before = (int) $this->connection->fetchOne('SELECT taxID FROM s_articles WHERE id = ?', [$article]);

        $this->connection->update('s_articles', ['taxID' => $tax], ['id' => $article]);
        static::assertSame($this->message('tax_in_use'), $this->deleteValue('tax', $tax));
        static::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM s_core_tax WHERE id = ?', [$tax]));

        $this->connection->update('s_articles', ['taxID' => $before], ['id' => $article]);
        static::assertSame('', $this->deleteValue('tax', $tax));
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_core_tax WHERE id = ?', [$tax]));
    }

    public function testCustomerGroupsInUseAreNotDeleted(): void
    {
        $this->connection->insert('s_core_customergroups', ['groupkey' => 'N5G', 'description' => 'n5 group', 'tax' => 1, 'taxinput' => 1, 'mode' => 0, 'discount' => 0, 'minimumorder' => 0, 'minimumordersurcharge' => 0]);
        $group = (int) $this->connection->lastInsertId();
        $customer = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_user');
        $before = (string) $this->connection->fetchOne('SELECT customergroup FROM s_user WHERE id = ?', [$customer]);

        static::assertSame($this->message('customer_group_default'), $this->deleteValue('customerGroup', 1));
        $this->connection->update('s_user', ['customergroup' => 'N5G'], ['id' => $customer]);
        static::assertSame($this->message('customer_group_in_use'), $this->deleteValue('customerGroup', $group));
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_customergroups WHERE id IN (1, ?)', [$group]));

        $this->connection->update('s_user', ['customergroup' => $before], ['id' => $customer]);
        static::assertSame('', $this->deleteValue('customerGroup', $group));
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_core_customergroups WHERE id = ?', [$group]));
    }

    public function testSavingATaxKeepsTheIdsOfItsRules(): void
    {
        $taxId = (int) $this->connection->fetchOne('SELECT id FROM s_core_tax ORDER BY id LIMIT 1');
        $customerGroupId = (int) $this->connection->fetchOne("SELECT id FROM s_core_customergroups WHERE groupkey = 'EK'");
        $ids = [];
        foreach (['n5 kept', 'n5 removed'] as $name) {
            $this->connection->insert('s_core_tax_rules', [
                'groupID' => $taxId,
                'customer_groupID' => $customerGroupId,
                'tax' => '5',
                'name' => $name,
                'active' => 1,
            ]);
            $ids[$name] = (int) $this->connection->lastInsertId();
        }

        $this->Request()->setMethod('POST');
        $this->Request()->setPost([
            'id' => $taxId,
            'name' => 'n5 tax',
            'tax' => '19',
            'rules' => [
                ['id' => $ids['n5 kept'], 'name' => 'n5 changed', 'tax' => 6, 'active' => true, 'customerGroupId' => $customerGroupId, 'groupId' => $taxId],
                ['id' => 0, 'name' => 'n5 new', 'tax' => 7, 'active' => true, 'customerGroupId' => $customerGroupId, 'groupId' => $taxId],
            ],
        ]);
        $this->dispatch('backend/Config/saveValues?_repositoryClass=tax');

        static::assertTrue($this->View()->getAssign('success'));
        $rules = $this->connection->fetchAllKeyValue("SELECT name, id FROM s_core_tax_rules WHERE groupID = ? AND name LIKE 'n5 %'", [$taxId]);
        ksort($rules);
        static::assertSame(['n5 changed', 'n5 new'], array_keys($rules));
        static::assertSame($ids['n5 kept'], (int) $rules['n5 changed']);
        static::assertSame('n5 tax', $this->connection->fetchOne('SELECT description FROM s_core_tax WHERE id = ?', [$taxId]));
    }

    public function testDeletingALoggedMailKeepsTheRecipientOfOtherMails(): void
    {
        $this->connection->insert('s_mail_log_contact', ['mail_address' => 'n5-recipient@example.org']);
        $contactId = (int) $this->connection->lastInsertId();
        $logIds = [];
        foreach ([1, 2] as $number) {
            $this->connection->insert('s_mail_log', ['subject' => 'n5 ' . $number, 'sender' => 'shop@example.org', 'sent_at' => '2026-01-01 00:00:00']);
            $logIds[$number] = (int) $this->connection->lastInsertId();
            $this->connection->insert('s_mail_log_recipient', ['log_id' => $logIds[$number], 'contact_id' => $contactId]);
        }

        $models = $this->getContainer()->get('models');
        $log = $models->find(Log::class, $logIds[1]);
        static::assertInstanceOf(Log::class, $log);
        $models->remove($log);
        $models->flush();

        static::assertSame(
            [$logIds[2]],
            array_map('\intval', $this->connection->fetchFirstColumn('SELECT log_id FROM s_mail_log_recipient WHERE contact_id = ?', [$contactId]))
        );
    }

    public function testCustomerGroupKeepsItsDiscountsWithoutTheField(): void
    {
        $groupId = (int) $this->connection->fetchOne("SELECT id FROM s_core_customergroups WHERE groupkey = 'EK'");
        $this->connection->insert('s_core_customergroups_discounts', ['groupID' => $groupId, 'basketdiscount' => 5, 'basketdiscountstart' => 100]);

        $resource = $this->getContainer()->get(CustomerGroup::class);
        $resource->setManager($this->getContainer()->get('models'));
        $resource->update($groupId, ['name' => 'n5 name']);
        static::assertSame(1, $this->countDiscounts($groupId));

        $resource->update($groupId, ['discounts' => []]);
        static::assertSame(0, $this->countDiscounts($groupId));
    }

    public function testPerformanceSettingsKeepTheValuesOfOtherShops(): void
    {
        $elementId = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'chartinterval'");
        $defaultShopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $otherShopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 0 LIMIT 1');
        static::assertGreaterThan(0, $otherShopId);
        $this->connection->delete('s_core_config_values', ['element_id' => $elementId]);
        $this->connection->insert('s_core_config_values', ['element_id' => $elementId, 'shop_id' => $otherShopId, 'value' => serialize('33')]);

        $controller = new Shopware_Controllers_Backend_Performance();
        $controller->setContainer($this->getContainer());

        foreach (['17', '18'] as $value) {
            $controller->saveConfigData(['topSeller' => ['chartinterval' => $value]]);
            static::assertEquals([$defaultShopId => $value, $otherShopId => '33'], $this->configValues($elementId));
        }

        // the default value is not stored
        $default = unserialize((string) $this->connection->fetchOne('SELECT value FROM s_core_config_elements WHERE id = ?', [$elementId]), ['allowed_classes' => false]);
        $controller->saveConfigData(['topSeller' => ['chartinterval' => $default]]);
        static::assertEquals([$otherShopId => '33'], $this->configValues($elementId));
    }

    private function message(string $name): string
    {
        $message = (string) $this->getContainer()->get('snippets')->getNamespace('backend/config/controller/main')->get('form/message/' . $name);
        static::assertNotSame('', $message);

        return $message;
    }

    /**
     * @return string message, empty if the shop is deleted
     */
    private function deleteShop(int $id): string
    {
        return $this->deleteValue('shop', $id);
    }

    /**
     * @return string message, empty if the record is deleted
     */
    private function deleteValue(string $repository, int $id): string
    {
        $this->resetRequest()->resetResponse();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $id]);
        $this->dispatch('backend/Config/deleteValues?_repositoryClass=' . $repository);
        static::assertSame($this->View()->getAssign('message') === null, $this->View()->getAssign('success'));

        return (string) $this->View()->getAssign('message');
    }

    private function insertShop(string $name, ?int $mainId): int
    {
        $this->connection->insert('s_core_shops', [
            'name' => 'n5 ' . $name, 'main_id' => $mainId, 'host' => $mainId === null ? 'n5-' . $name . '.test' : null, 'hosts' => '', 'active' => 0,
            'locale_id' => 1, 'currency_id' => 1, 'category_id' => 3, 'customer_group_id' => 1,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return array<int, mixed> value by id of the shop
     */
    private function configValues(int $elementId): array
    {
        $values = [];
        $rows = $this->connection->fetchAllAssociative('SELECT shop_id, value FROM s_core_config_values WHERE element_id = ? ORDER BY shop_id', [$elementId]);
        foreach ($rows as $row) {
            $values[(int) $row['shop_id']] = unserialize((string) $row['value'], ['allowed_classes' => false]);
        }

        return $values;
    }

    private function countDiscounts(int $groupId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_customergroups_discounts WHERE groupID = ?', [$groupId]);
    }

    private function insertPage(string $grouping): int
    {
        $this->connection->insert('s_cms_static', [
            'tpl1variable' => '',
            'tpl1path' => '',
            'tpl2variable' => '',
            'tpl2path' => '',
            'tpl3variable' => '',
            'tpl3path' => '',
            'description' => 'n5 page',
            'html' => '',
            '`grouping`' => $grouping,
            'position' => 0,
            'link' => '',
            'target' => '',
            'parentID' => 0,
            'page_title' => '',
            'meta_keywords' => '',
            'meta_description' => '',
            'changed' => '2026-01-01 00:00:00',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function groupsOfPage(int $id): string
    {
        return (string) $this->connection->fetchOne('SELECT `grouping` FROM s_cms_static WHERE id = ?', [$id]);
    }
}
