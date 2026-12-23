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

use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Shops and language shops through the Admin API: addresses, confirmation of consequences, deleting.
 */
class ShopApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PRIVILEGES = ['config' => ['read', 'create', 'update', 'delete']];

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('shops');
    }

    public function testMainShopIsCreatedReadAndListed(): void
    {
        $this->signInWithPrivileges(self::PRIVILEGES);
        $required = array_fill_keys(['name', 'host', 'templateId', 'documentTemplateId', 'categoryId', 'localeId', 'currencyId', 'customerGroupId'], 'required');
        static::assertEquals(['foo' => 'unknown'] + $required, $this->errors(['foo' => 1]));
        $base = $this->mainShop('n5 main', 'n5-main.test');
        static::assertSame(['host' => 'host_format'], $this->errors(['host' => 'https://n5-main.test'] + $base));
        static::assertSame(['basePath' => 'path_format', 'baseUrl' => 'path_format'], $this->errors(['basePath' => 'x', 'baseUrl' => '/en/'] + $base));
        static::assertSame(['baseUrl' => 'path_reserved'], $this->errors(['baseUrl' => '/backend'] + $base));
        static::assertSame(['baseUrl' => 'path_reserved'], $this->errors(['baseUrl' => '/checkout/x'] + $base));
        static::assertSame(['categoryId' => 'not_found'], $this->errors(['categoryId' => 999999] + $base));
        static::assertSame(['name' => 'characters'], $this->errors(['name' => "Shop \u{1F600}"] + $base));
        static::assertSame(['currencyIds' => 'default_missing'], $this->errors(['currencyIds' => [$this->otherCurrency()]] + $base));

        // Inactive: nobody can reach it, so there is nothing to confirm
        $created = $this->requestJson(201, 'POST', '/v1/shops', [
            'title' => 'Title', 'aliases' => ['WWW.n5-main.test', 'www.n5-main.test', 'n5-main.test'], 'currencyIds' => [$this->otherCurrency(), 1], 'pageGroupIds' => $this->pageGroups(),
        ] + $base);
        static::assertSame(['n5-main.test', ['www.n5-main.test'], false, null, 'https://n5-main.test/', false, []], [
            $created['host'], $created['aliases'], $created['active'], $created['mainId'], $created['url'], $created['protected'], $created['notices'],
        ]);
        static::assertEqualsCanonicalizing([1, $this->otherCurrency()], $created['currencyIds']);
        static::assertSame($this->pageGroups(), $created['pageGroupIds']);
        $row = $this->row($created['id']);
        static::assertSame([null, null, 'Title', '0'], [$row['base_path'], $row['base_url'], $row['title'], (string) $row['default']]);

        static::assertSame($created, $this->requestJson(200, 'GET', '/v1/shops/' . $created['id']));
        $list = $this->requestJson(200, 'GET', '/v1/shops/overview?q=n5-main&filter[active][eq]=false');
        static::assertSame([['n5 main', 'https://n5-main.test/', null]], array_map(static fn (array $shop): array => [$shop['name'], $shop['url'], $shop['mainName']], $list['data']));
        $this->requestJson(200, 'GET', '/v1/shops/overview/schema');
        $options = $this->requestJson(200, 'GET', '/v1/shops/form-options');
        static::assertSame(['host' => 'localhost', 'basePath' => '', 'secure' => false, 'adminPath' => 'admin'], $options['installation']);
        static::assertNotEmpty($options['templates']);
        static::assertSame([], array_filter($options['templates'], static fn (array $theme): bool => $theme['name'] === '' || str_starts_with($theme['name'], '__')), 'Readable names of the themes');
        $this->requestJson(404, 'GET', '/v1/shops/999999');
    }

    public function testAddressesAreUnique(): void
    {
        $this->signInWithPrivileges(self::PRIVILEGES);
        $first = $this->create($this->mainShop('n5 first', 'n5-first.test', ['active' => true, 'aliases' => ['n5-alias.test']]));

        $conflict = $this->requestJson(422, 'POST', '/v1/shops', $this->mainShop('n5 second', 'n5-first.test', ['active' => true, 'confirmed' => true]));
        static::assertSame([['field' => 'host', 'code' => 'address_taken']], $conflict['errors']);
        static::assertSame(['id' => $first['id'], 'name' => 'n5 first', 'value' => 'https://n5-first.test/'], $conflict['conflict']);
        static::assertSame(['host' => 'host_is_alias'], $this->errors($this->mainShop('n5 second', 'n5-alias.test', ['active' => true])));
        // As the Ext JS form stores it; the shop finds it all the same
        $this->getContainer()->get('dbal_connection')->update('s_core_shops', ['hosts' => 'N5-Alias.test'], ['id' => (int) $first['id']]);
        static::assertSame(['host' => 'host_is_alias'], $this->errors($this->mainShop('n5 second', 'n5-alias.test', ['active' => true])));
        static::assertSame(['aliases' => 'alias_taken'], $this->errors($this->mainShop('n5 second', 'n5-second.test', ['active' => true, 'aliases' => ['n5-first.test']])));

        // An inactive shop may prepare the same address, but cannot be activated with it
        $second = $this->create($this->mainShop('n5 second', 'n5-first.test'));
        static::assertSame('host', $this->requestJson(422, 'PUT', '/v1/shops/' . $second['id'], ['active' => true, 'confirmed' => true, 'changed' => $second['changed']])['errors'][0]['field']);

        $language = $this->languageShop('n5 language', $first['id'], ['active' => true, 'baseUrl' => '/xx']);
        $this->create($language);
        static::assertSame(['baseUrl' => 'address_taken'], $this->errors(['name' => 'n5 language 2'] + $language));
    }

    public function testCriticalChangesNeedConfirmationAndPassword(): void
    {
        $this->signInWithPrivileges(self::PRIVILEGES);
        $shop = $this->create($this->mainShop('n5 shop', 'localhost', ['basePath' => '/n5-unused', 'baseUrl' => '/n5-unused/de', 'aliases' => ['n5-old.test'], 'active' => true]));
        $language = $this->create($this->languageShop('n5 language', $shop['id'], ['active' => true, 'baseUrl' => '/n5-unused/xx']));
        $path = '/v1/shops/' . $shop['id'];

        // Neither address nor offer: saved at once
        $shop = $this->requestJson(200, 'PUT', $path, ['name' => 'n5 renamed', 'changed' => $shop['changed']]);
        static::assertSame([['id' => $language['id'], 'name' => 'n5 language', 'active' => true, 'url' => 'https://localhost/n5-unused/xx/']], $shop['languageShops']);

        $change = ['host' => 'n5-new.test', 'secure' => false, 'aliases' => [], 'changed' => $shop['changed']];
        $answer = $this->requestJson(409, 'PUT', $path, $change);
        static::assertSame('confirm_changes', $answer['code']);
        static::assertSame(['host', 'ssl_off', 'aliases_removed', 'language_shops', 'current_host'], array_column($answer['consequences'], 'type'));
        static::assertSame([true], array_values(array_unique(array_column($answer['consequences'], 'critical'))));
        static::assertSame(['localhost', 'n5-new.test'], [$answer['consequences'][0]['from'], $answer['consequences'][0]['to']]);
        static::assertSame([['n5-old.test'], ['n5 language']], [$answer['consequences'][2]['names'], $answer['consequences'][3]['names']]);
        static::assertSame('password_required', $this->requestJson(403, 'PUT', $path, $change + ['confirmed' => true])['code']);
        static::assertSame('localhost', $this->row($shop['id'])['host']);

        $this->confirmPassword();
        static::assertSame('confirm_changes', $this->requestJson(409, 'PUT', $path, $change)['code']);
        $saved = $this->requestJson(200, 'PUT', $path, $change + ['confirmed' => true]);
        static::assertSame(['http://n5-new.test/n5-unused/de/', []], [$saved['url'], $saved['aliases']]);
        static::assertContains('seo_urls', $saved['notices']);
        static::assertSame('http://n5-new.test/n5-unused/xx/', $saved['languageShops'][0]['url']);

        $deactivated = $this->requestJson(409, 'PUT', $path, ['active' => false, 'changed' => $saved['changed']]);
        static::assertSame([['deactivated', ['n5 language']]], array_map(static fn (array $entry): array => [$entry['type'], $entry['names']], $deactivated['consequences']));
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['name' => 'x', 'changed' => $shop['changed']])['code']);

        // An offer change is confirmed without a password
        $currency = ['currencyId' => $this->otherCurrency(), 'changed' => $saved['changed']];
        $answer = $this->requestJson(409, 'PUT', $path, $currency);
        static::assertSame([['currency', false]], array_map(static fn (array $entry): array => [$entry['type'], $entry['critical']], $answer['consequences']));
    }

    public function testMainShopBecomesLanguageShop(): void
    {
        $this->signInWithPrivileges(self::PRIVILEGES);
        $target = $this->create($this->mainShop('n5 target', 'n5-target.test'));
        $shop = $this->create($this->mainShop('n5 shop', 'n5-shop.test'));
        $child = $this->create($this->languageShop('n5 child', $shop['id']));
        static::assertSame(['mainId' => 'no_main_shop'], $this->errors($this->languageShop('n5 x', $child['id'])));
        static::assertSame(['host' => 'main_only'], $this->errors($this->languageShop('n5 x', $target['id'], ['host' => 'n5-x.test'])));

        $path = '/v1/shops/' . $shop['id'];
        $change = ['mainId' => $target['id'], 'baseUrl' => '/en', 'changed' => $shop['changed']];
        $answer = $this->requestJson(409, 'PUT', $path, $change);
        static::assertSame([['becomes_language_shop', 'n5 target', []], ['language_shops_moved', 'n5 target', ['n5 child']]], array_map(static fn (array $entry): array => [$entry['type'], $entry['to'], $entry['names']], $answer['consequences']));
        $this->confirmPassword();
        $saved = $this->requestJson(200, 'PUT', $path, $change + ['confirmed' => true]);
        static::assertSame([$target['id'], '', null, [], 'https://n5-target.test/en/'], [$saved['mainId'], $saved['host'], $saved['templateId'], $saved['languageShops'], $saved['url']]);
        // Not to the first shop of the installation
        static::assertSame($target['id'], (int) $this->row($child['id'])['main_id']);

        static::assertSame(['host' => 'required', 'templateId' => 'required', 'documentTemplateId' => 'required'], $this->errors(['mainId' => null, 'changed' => $saved['changed']], $path));
    }

    public function testMovedLanguageShopsKeepAnAddressOfTheirOwn(): void
    {
        $this->signInWithPrivileges(self::PRIVILEGES);
        $target = $this->create($this->mainShop('n5 target', 'n5-target.test', ['active' => true]));
        $taken = $this->create($this->languageShop('n5 taken', $target['id'], ['active' => true, 'baseUrl' => '/en']));
        $shop = $this->create($this->mainShop('n5 shop', 'n5-shop.test'));
        $this->create($this->languageShop('n5 child', $shop['id'], ['active' => true, 'baseUrl' => '/en']));

        $answer = $this->requestJson(422, 'PUT', '/v1/shops/' . $shop['id'], ['mainId' => $target['id'], 'baseUrl' => '/fr', 'confirmed' => true, 'changed' => $shop['changed']]);
        static::assertSame([['field' => 'mainId', 'code' => 'address_taken']], $answer['errors']);
        static::assertSame(['id' => $taken['id'], 'name' => 'n5 taken', 'value' => 'https://n5-target.test/en/'], $answer['conflict']);
    }

    public function testLanguageShop(): void
    {
        $this->signInWithPrivileges(self::PRIVILEGES);
        $connection = $this->getContainer()->get('dbal_connection');
        $main = $this->create($this->mainShop('n5 main', 'n5-main.test', ['active' => true, 'baseUrl' => '/de']));
        $language = $this->create($this->languageShop('n5 language', $main['id'], ['active' => true, 'baseUrl' => '/en']));
        $path = '/v1/shops/' . $language['id'];

        // The shop would look for the language shop under a host left over from earlier; itself as fallback is as good as none
        $connection->update('s_core_shops', ['host' => 'n5-old.test', 'fallback_id' => (int) $language['id']], ['id' => (int) $language['id']]);
        $read = $this->requestJson(200, 'GET', $path);
        static::assertNull($read['fallbackId']);
        $saved = $this->requestJson(200, 'PUT', $path, ['name' => 'n5 renamed', 'changed' => $read['changed']]);
        $row = $this->row($language['id']);
        static::assertSame([null, null, 'n5 renamed'], [$row['host'], $row['fallback_id'], $row['name']]);

        $answer = $this->requestJson(409, 'PUT', $path, ['active' => false, 'changed' => $saved['changed']]);
        static::assertSame([['deactivated', 'n5 main']], array_map(static fn (array $entry): array => [$entry['type'], $entry['to']], $answer['consequences']));

        // Below "/de" the pages of the main shop, so only its page "de/en/..." could be hidden by "/de/en"
        $connection->insert('s_core_rewrite_urls', ['org_path' => 'sViewport=x', 'path' => 'fr/page', 'main' => 1, 'subshopID' => (int) $main['id']]);
        $types = fn (string $baseUrl): array => array_column($this->requestJson(409, 'PUT', $path, ['baseUrl' => $baseUrl, 'changed' => $saved['changed']])['consequences'], 'names', 'type');
        static::assertSame(['base_url' => []], $types('/fr'));
        static::assertSame(['base_url' => [], 'hidden_pages' => ['fr/page']], $types('/de/fr'));

        // On its own: the address it leaves is the one of its main shop
        $own = array_diff_key($this->mainShop('', 'n5-own.test'), ['name' => 0]);
        $answer = $this->requestJson(409, 'PUT', $path, ['mainId' => null, 'changed' => $saved['changed']] + $own);
        static::assertSame([['becomes_main_shop', 'n5 main', null], ['host', 'n5-main.test', 'n5-own.test']], array_map(
            static fn (array $entry): array => [$entry['type'], $entry['from'], $entry['to']],
            \array_slice($answer['consequences'], 0, 2)
        ));
    }

    public function testShopWithItselfAsFallbackCanBeDeleted(): void
    {
        $this->signInWithPrivileges(self::PRIVILEGES);
        $shop = $this->create($this->languageShop('n5 language', 1));
        $this->getContainer()->get('dbal_connection')->update('s_core_shops', ['fallback_id' => (int) $shop['id']], ['id' => (int) $shop['id']]);
        $this->requestJson(204, 'DELETE', '/v1/shops/' . $shop['id'] . '?force=1');
    }

    public function testDefaultShopIsProtected(): void
    {
        $this->signInWithPrivileges(self::PRIVILEGES);
        $shop = $this->requestJson(200, 'GET', '/v1/shops/1');
        static::assertSame([true, true], [$shop['default'], $shop['protected']]);
        $other = $this->create($this->mainShop('n5 other', 'n5-other.test'));
        static::assertSame(['active' => 'default_active'], $this->errors(['active' => false, 'changed' => $shop['changed']], '/v1/shops/1'));
        static::assertSame(['fallbackId' => 'fallback_default'], $this->errors(['fallbackId' => $other['id'], 'changed' => $shop['changed']], '/v1/shops/1'));
        static::assertSame('default_main', $this->errors(['mainId' => $other['id'], 'changed' => $shop['changed']], '/v1/shops/1')['mainId']);
        static::assertSame(['default' => 'unknown'], $this->errors(['default' => true, 'changed' => $other['changed']], '/v1/shops/' . $other['id']));
        $this->confirmPassword();
        static::assertSame('default_shop', $this->requestJson(409, 'DELETE', '/v1/shops/1?force=1')['code']);
    }

    public function testDeletingLeavesNothingBehind(): void
    {
        $this->signInWithPrivileges(self::PRIVILEGES);
        $connection = $this->getContainer()->get('dbal_connection');
        $shop = $this->create($this->mainShop('n5 shop', 'n5-shop.test'));
        $id = (int) $shop['id'];
        $path = '/v1/shops/' . $id;
        // At most times the shop notes itself, they do not count
        static::assertSame([], array_values(array_diff(
            $connection->fetchFirstColumn('SELECT e.name FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE v.shop_id = ?', [$id]),
            ['routerlastupdate', 'fuzzysearchlastupdate', 'assetTimestamp']
        )));

        $customer = (int) $connection->fetchOne('SELECT MIN(id) FROM s_user');
        $before = (int) $connection->fetchOne('SELECT subshopID FROM s_user WHERE id = ?', [$customer]);
        $connection->update('s_user', ['subshopID' => $id], ['id' => $customer]);
        $answer = $this->requestJson(409, 'DELETE', $path . '?force=1');
        static::assertSame(['in_use', false, 'deactivate'], [$answer['code'], $answer['forceable'], $answer['suggestion']]);
        $connection->update('s_user', ['subshopID' => $before], ['id' => $customer]);

        // Content of this shop only would appear in all shops
        $connection->insert('s_cms_static', ['tpl1variable' => '', 'tpl1path' => '', 'tpl2variable' => '', 'tpl2path' => '', 'tpl3variable' => '', 'tpl3path' => '', 'description' => 'n5 page', 'html' => '', '`grouping`' => '', 'position' => 0, 'link' => '', 'target' => '', 'parentID' => 0, 'page_title' => '', 'meta_keywords' => '', 'meta_description' => '', 'shop_ids' => '|' . $id . '|', 'changed' => '2026-01-01 00:00:00']);
        $page = (int) $connection->lastInsertId();
        $payment = (int) $connection->fetchOne('SELECT MIN(id) FROM s_core_paymentmeans');
        $connection->delete('s_core_paymentmeans_subshops', ['paymentID' => $payment]);
        $connection->insert('s_core_paymentmeans_subshops', ['paymentID' => $payment, 'subshopID' => $id]);
        $connection->insert('s_core_rulesets', ['paymentID' => $payment, 'rule1' => 'SUBSHOP', 'value1' => (string) $id, 'rule2' => '', 'value2' => '']);
        $emotion = $this->emotion(false, $id);
        $this->emotion(true, $id);
        $answer = $this->requestJson(409, 'DELETE', $path . '?force=1');
        // The landing page is nowhere without a shop, so it does not block
        static::assertEqualsCanonicalizing(['shop-page', 'payment-method', 'risk-rule', 'emotion', 'emotion'], array_column($answer['usages'], 'type'));
        static::assertSame('reassign', $answer['suggestion']);

        $connection->delete('s_core_rulesets', ['rule1' => 'SUBSHOP', 'value1' => (string) $id]);
        $connection->insert('s_core_paymentmeans_subshops', ['paymentID' => $payment, 'subshopID' => 1]);
        static::assertEqualsCanonicalizing([['blocks', 1], ['removes', 1]], array_values(array_map(
            static fn (array $usage): array => [$usage['effect'], $usage['count']],
            array_filter($answer['usages'], static fn (array $usage): bool => $usage['type'] === 'emotion')
        )));
        $connection->insert('s_emotion_shops', ['emotion_id' => $emotion, 'shop_id' => 1]);
        $connection->update('s_cms_static', ['shop_ids' => '|1|' . $id . '|'], ['id' => $page]);
        $connection->insert('s_articles_translations', array_fill_keys(['name', 'keywords', 'description', 'description_long', 'description_clear', 'shippingtime', 'attr1', 'attr2', 'attr3', 'attr4', 'attr5'], '') + ['articleID' => 1, 'languageID' => $id]);
        $connection->insert('s_articles_notification', ['ordernumber' => 'n5', 'date' => '2026-01-01 00:00:00', 'mail' => 'n5@example.org', 'send' => 0, 'language' => (string) $id, 'shopLink' => '']);
        $connection->insert('s_core_config_values', ['element_id' => (int) $connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'shopName'"), 'shop_id' => $id, 'value' => 'i:1;']);
        $connection->insert('s_core_translations', ['objecttype' => 'article', 'objectdata' => 'a:0:{}', 'objectkey' => 1, 'objectlanguage' => (string) $id, 'dirty' => 0]);
        $connection->insert('s_sitemap_exclude', ['resource' => 'product', 'identifier' => '1', 'shop_id' => $id]);
        $answer = $this->requestJson(409, 'DELETE', $path);
        static::assertTrue($answer['forceable']);
        static::assertEqualsCanonicalizing(['payment-method', 'setting', 'translation', 'emotion', 'article-notification'], array_column($answer['usages'], 'type'));

        $this->requestJson(204, 'DELETE', $path . '?force=1');
        $this->requestJson(404, 'GET', $path);
        static::assertSame('|1|', $connection->fetchOne('SELECT shop_ids FROM s_cms_static WHERE id = ?', [$page]));
        foreach ([
            'SELECT COUNT(*) FROM s_core_config_values WHERE shop_id = ?',
            'SELECT COUNT(*) FROM s_core_translations WHERE objectlanguage = ?',
            'SELECT COUNT(*) FROM s_articles_translations WHERE languageID = ?',
            'SELECT COUNT(*) FROM s_articles_notification WHERE language = ?',
            'SELECT COUNT(*) FROM s_emotion_shops WHERE shop_id = ?',
            'SELECT COUNT(*) FROM s_core_paymentmeans_subshops WHERE subshopID = ?',
            'SELECT COUNT(*) FROM s_core_shop_pages WHERE shop_id = ?',
            'SELECT COUNT(*) FROM s_sitemap_exclude WHERE shop_id = ?',
        ] as $sql) {
            static::assertSame(0, (int) $connection->fetchOne($sql, [(string) $id]), $sql);
        }

        $active = $this->create($this->mainShop('n5 active', 'n5-active.test', ['active' => true]));
        static::assertSame('password_required', $this->requestJson(403, 'DELETE', '/v1/shops/' . $active['id'])['code']);
        $this->confirmPassword();
        $this->requestJson(204, 'DELETE', '/v1/shops/' . $active['id']);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function create(array $body): array
    {
        return $this->requestJson(201, 'POST', '/v1/shops', $body + ['confirmed' => true]);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, string> code by field
     */
    private function errors(array $body, ?string $path = null): array
    {
        return array_column($this->requestJson(422, $path === null ? 'POST' : 'PUT', $path ?? '/v1/shops', $body)['errors'], 'code', 'field');
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function mainShop(string $name, string $host, array $values = []): array
    {
        $shop = $this->row(1);

        return $values + [
            'name' => $name, 'host' => $host, 'templateId' => (int) $shop['template_id'], 'documentTemplateId' => (int) $shop['document_template_id'],
            'categoryId' => (int) $shop['category_id'], 'localeId' => (int) $shop['locale_id'], 'currencyId' => 1, 'customerGroupId' => (int) $shop['customer_group_id'],
        ];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function languageShop(string $name, int $mainId, array $values = []): array
    {
        $shop = $this->mainShop($name, '', $values);
        unset($shop['templateId'], $shop['documentTemplateId']);

        return ['mainId' => $mainId] + $shop;
    }

    private function emotion(bool $landingPage, int $shopId): int
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $connection->insert('s_emotion', ['active' => 0, 'name' => 'n5 emotion', 'cell_spacing' => 0, 'cell_height' => 0, 'article_height' => 0, '`rows`' => 1, 'show_listing' => 0, 'is_landingpage' => (int) $landingPage, 'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '']);
        $id = (int) $connection->lastInsertId();
        $connection->insert('s_emotion_shops', ['emotion_id' => $id, 'shop_id' => $shopId]);

        return $id;
    }

    private function otherCurrency(): int
    {
        return (int) $this->getContainer()->get('dbal_connection')->fetchOne('SELECT MIN(id) FROM s_core_currencies WHERE id <> 1');
    }

    /**
     * @return list<int>
     */
    private function pageGroups(): array
    {
        return array_map(intval(...), $this->getContainer()->get('dbal_connection')->fetchFirstColumn('SELECT id FROM s_cms_static_groups ORDER BY id LIMIT 2'));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $row = $this->getContainer()->get('dbal_connection')->fetchAssociative('SELECT * FROM s_core_shops WHERE id = ?', [$id]);
        static::assertIsArray($row);

        return $row;
    }
}
