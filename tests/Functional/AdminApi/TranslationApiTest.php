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

use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Translation;

/**
 * Translations of all kinds of records (docs/admin-api/shared-records.md).
 */
class TranslationApiTest extends TestCase
{
    use AdminApiRequestTrait;

    private const SHOP = 2;

    /**
     * Writing SEO URLs leaves the last shop registered; other tests expect the default shop.
     */
    protected function tearDown(): void
    {
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
    }

    public function testEveryTypeCanBeReadAndWritten(): void
    {
        foreach (['property', 'productstream'] as $resource) {
            $this->createResource($resource);
        }
        $this->loginAsAdministrator();
        $types = $this->getContainer()->get(TranslationTypeRegistry::class)->all();
        static::assertGreaterThanOrEqual(20, \count($types));
        foreach ($types as $name => $type) {
            $id = $this->anyRecord($name);
            if ($id === null) {
                continue;
            }
            $path = '/v1/translations/' . $name . '/' . $id;
            $overview = $this->call(200, 'GET', $path);
            static::assertSame(['type', 'id', 'label', 'canSave', 'fields', 'attributes', 'shops'], array_keys($overview), $name);
            static::assertNotSame('', $overview['label']);
            static::assertNotContains(1, array_column($overview['shops'], 'id'), 'the default shop has the original');

            $detail = $this->call(200, 'GET', $path . '/' . self::SHOP);
            static::assertSame(array_column($overview['fields'], 'name'), array_keys($detail['values']), $name);
            $field = null;
            foreach ($overview['fields'] as $candidate) {
                if (\in_array($candidate['type'], ['text', 'textarea', 'html'], true)) {
                    $field = $candidate['name'];
                    break;
                }
            }
            static::assertNotNull($field, $name);
            $saved = $this->call(200, 'PUT', $path . '/' . self::SHOP, ['changed' => $detail['changed'], 'values' => [$field => 'Übersetzt "ß"']]);
            static::assertSame('Übersetzt "ß"', $saved['values'][$field]['value'], $name);
            static::assertNotSame($detail['changed'], $saved['changed'], $name);
            static::assertSame($detail['values'][$field]['original'], $saved['values'][$field]['original'], $name);
            static::assertContains(self::SHOP, array_column(array_filter($this->call(200, 'GET', $path)['shops'], static fn (array $shop): bool => $shop['translated']), 'id'));
            $this->call(404, 'GET', $path . '/1');
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: array<string, mixed>, 3: array<string, mixed>}>
     */
    public static function collectiveTypes(): iterable
    {
        yield 'payment' => ['payment-method', 'config_payment', ['additionalDescription' => 'By invoice'], ['additionalDescription' => 'By invoice']];
        yield 'shipping' => ['shipping-method', 'config_dispatch', ['name' => 'Express', 'statusLink' => 'https://example.com'], ['dispatch_name' => 'Express', 'dispatch_status_link' => 'https://example.com']];
        yield 'country' => ['country', 'config_countries', ['name' => 'Germany', 'description' => 'Note', 'allowShipping' => true], ['countryname' => 'Germany', 'notice' => 'Note', 'allow_shipping' => true]];
        yield 'unit' => ['unit', 'config_units', ['name' => 'Litre'], ['description' => 'Litre']];
        yield 'document type' => ['document-type', 'documents', ['name' => 'Invoice', 'Footer_Value' => '<p>Footer</p>'], ['name' => 'Invoice', 'Footer_Value' => '<p>Footer</p>']];
    }

    /**
     * One row holds the translations of all records: changing one must not touch the others or unknown keys.
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed> $stored
     */
    #[DataProvider('collectiveTypes')]
    public function testCollectiveRowsKeepOtherRecordsAndUnknownKeys(string $type, string $objectType, array $values, array $stored): void
    {
        $this->loginAsAdministrator();
        $id = (int) $this->anyRecord($type);
        $other = [987654 => ['name' => 'Anderer Datensatz', 'pluginKey' => 'x'], $id => ['pluginKey' => ['a' => 1]]];
        $this->store($objectType, 1, $other);

        $path = '/v1/translations/' . $type . '/' . $id . '/' . self::SHOP;
        $detail = $this->call(200, 'GET', $path);
        $saved = $this->call(200, 'PUT', $path, ['changed' => $detail['changed'], 'values' => $values]);
        foreach ($values as $name => $value) {
            static::assertSame($value, $saved['values'][$name]['value']);
        }
        static::assertEquals([987654 => $other[987654], $id => ['pluginKey' => ['a' => 1]] + $stored], $this->stored($objectType, 1));

        // The shop reads the same keys through the component of the core
        $read = $this->getContainer()->get(Shopware_Components_Translation::class)->read(self::SHOP, $objectType, $id, true);
        static::assertSame(['a' => 1], $read['pluginKey']);

        // The other record is not part of the fingerprint
        $other[987654]['name'] = 'Inzwischen geändert';
        $this->store($objectType, 1, [987654 => $other[987654]] + $this->stored($objectType, 1));
        $removed = $this->call(200, 'PUT', $path, ['changed' => $saved['changed'], 'values' => array_fill_keys(array_keys($values), null)]);
        static::assertSame([null], array_values(array_unique(array_column($removed['values'], 'value'))));
        static::assertEquals([987654 => $other[987654], $id => ['pluginKey' => ['a' => 1]]], $this->stored($objectType, 1));
    }

    public function testNothingLeftRemovesTheRow(): void
    {
        $this->loginAsAdministrator();
        $this->connection->delete('s_core_translations', ['objecttype' => 'config_units']);
        $unit = (int) $this->anyRecord('unit');
        $supplier = (int) $this->anyRecord('manufacturer');
        foreach (['unit/' . $unit => ['config_units', 1], 'manufacturer/' . $supplier => ['supplier', $supplier]] as $path => [$objectType, $key]) {
            $path = '/v1/translations/' . $path . '/' . self::SHOP;
            $field = $objectType === 'supplier' ? 'metaTitle' : 'name';
            $saved = $this->call(200, 'PUT', $path, ['changed' => null, 'values' => [$field => 'Text']]);
            static::assertNotNull($this->stored($objectType, $key));
            $empty = $this->call(200, 'PUT', $path, ['changed' => $saved['changed'], 'values' => [$field => '  ']]);
            static::assertNull($empty['changed']);
            static::assertNull($this->stored($objectType, $key), 'no row with empty texts');
        }
    }

    public function testUnreadableRowIsNotOverwritten(): void
    {
        $this->loginAsAdministrator();
        $id = (int) $this->anyRecord('payment-method');
        $this->connection->delete('s_core_translations', ['objecttype' => 'config_payment', 'objectlanguage' => (string) self::SHOP]);
        $this->connection->insert('s_core_translations', ['objecttype' => 'config_payment', 'objectkey' => 1, 'objectlanguage' => (string) self::SHOP, 'objectdata' => 'a:2:{i:4;a:1:{s:11:"descr']);
        $path = '/v1/translations/payment-method/' . $id . '/' . self::SHOP;
        static::assertNull($this->call(200, 'GET', $path)['changed']);
        static::assertSame('unreadable', $this->call(409, 'PUT', $path, ['changed' => null, 'values' => ['description' => 'x'], 'force' => true])['code']);
        static::assertSame('a:2:{i:4;a:1:{s:11:"descr', $this->connection->fetchOne("SELECT objectdata FROM s_core_translations WHERE objecttype = 'config_payment' AND objectlanguage = '2'"));
    }

    public function testConflictFallbackAndAttributes(): void
    {
        $id = (int) $this->anyRecord('category');
        $this->connection->insert('s_attribute_configuration', ['table_name' => 's_categories_attributes', 'column_name' => 'attribute1', 'column_type' => 'string', 'position' => 1, 'translatable' => 1, 'display_in_backend' => 1, 'custom' => 0, 'label' => 'Zusatztext']);
        $this->connection->insert('s_attribute_configuration', ['table_name' => 's_categories_attributes', 'column_name' => 'attribute2', 'column_type' => 'string', 'position' => 2, 'translatable' => 0, 'display_in_backend' => 1, 'custom' => 0, 'label' => 'Nicht übersetzbar']);
        $fallback = $this->createShop(self::SHOP);
        $this->loginAsAdministrator();

        $overview = $this->call(200, 'GET', '/v1/translations/category/' . $id);
        static::assertSame(['attribute1'], array_column($overview['attributes'], 'name'));
        $path = '/v1/translations/category/' . $id . '/';
        $first = $this->call(200, 'PUT', $path . self::SHOP, ['changed' => null, 'values' => ['metaTitle' => 'English'], 'attributes' => ['attribute1' => 'Note']]);
        static::assertSame('Note', $first['attributes']['attribute1']['value']);
        static::assertSame(['__attribute_attribute1' => 'Note'], $this->stored('s_categories_attributes', $id));

        $child = $this->call(200, 'GET', $path . $fallback);
        static::assertSame(['English', null], [$child['values']['metaTitle']['fallback'], $child['values']['metaTitle']['value']]);
        static::assertSame('Note', $child['attributes']['attribute1']['fallback']);
        static::assertNull($child['changed']);

        // Another user started from the state without a translation
        $conflict = $this->call(409, 'PUT', $path . self::SHOP, ['changed' => null, 'values' => ['metaTitle' => 'Other']]);
        static::assertSame(['changed', $first['changed']], [$conflict['code'], $conflict['changed']]);
        $forced = $this->call(200, 'PUT', $path . self::SHOP, ['changed' => null, 'force' => true, 'values' => ['metaTitle' => 'Other']]);
        static::assertSame(['Other', 'Note'], [$forced['values']['metaTitle']['value'], $forced['attributes']['attribute1']['value']]);
        $this->call(400, 'PUT', $path . self::SHOP, ['values' => ['metaTitle' => 'Other']]);
    }

    /**
     * The character set of the table cannot store emojis; the shortened row could not be read any more.
     */
    public function testEmojisAreRejected(): void
    {
        $this->loginAsAdministrator();
        $path = '/v1/translations/category/' . (int) $this->anyRecord('category') . '/' . self::SHOP;
        $before = $this->call(200, 'GET', $path);
        $errors = $this->call(422, 'PUT', $path, ['changed' => $before['changed'], 'values' => ['name' => "Sale \u{1F525}", 'metaTitle' => 'Größe €']])['errors'];
        static::assertSame(['values.name' => 'characters'], array_column($errors, 'code', 'field'));
        static::assertSame($before, $this->call(200, 'GET', $path));
    }

    public function testInvalidValues(): void
    {
        $this->loginAsAdministrator();
        $id = (int) $this->anyRecord('category');
        $path = '/v1/translations/category/' . $id . '/' . self::SHOP;
        $changed = $this->call(200, 'GET', $path)['changed'];
        $errors = $this->call(422, 'PUT', $path, ['changed' => $changed, 'more' => 1, 'values' => [
            'name' => str_repeat('ä', 256),
            'cmsHeadline' => 5,
            'externalTarget' => '_top',
            'streamId' => 987654,
            'imagePath' => 987654,
            'description' => 'x',
        ], 'attributes' => ['nix' => 'x']])['errors'];
        static::assertSame([
            'more' => 'unknown',
            'values.name' => 'too_long',
            'values.cmsHeadline' => 'type',
            'values.externalTarget' => 'option',
            'values.streamId' => 'not_found',
            'values.imagePath' => 'not_found',
            'values.description' => 'unknown',
            'attributes.nix' => 'unknown',
        ], array_column($errors, 'code', 'field'));
        static::assertSame(422, $this->send('PUT', $path, ['changed' => $changed, 'values' => ['a']])->getStatusCode());
        $this->call(404, 'GET', '/v1/translations/category/987654');
        $this->call(404, 'GET', '/v1/translations/nix/1');
        $this->call(404, 'GET', '/v1/translations/article/1');
        $this->call(404, 'GET', '/v1/translations/category/' . $id . '/987654');
        static::assertSame(401, $this->send('GET', $path, null, [], [], false)->getStatusCode());
    }

    public function testRightsBelongToTheType(): void
    {
        $supplier = '/v1/translations/manufacturer/' . $this->anyRecord('manufacturer') . '/' . self::SHOP;
        $payment = '/v1/translations/payment-method/' . $this->anyRecord('payment-method') . '/' . self::SHOP;
        $this->loginWith([['supplier', 'read']]);
        static::assertFalse($this->call(200, 'GET', $supplier)['canSave']);
        $this->call(403, 'PUT', $supplier, ['changed' => null, 'values' => []]);
        $this->call(403, 'GET', $payment);
        $this->loginWith([['supplier', 'read'], ['supplier', 'update']]);
        static::assertTrue($this->call(200, 'GET', $supplier)['canSave']);
        $this->call(200, 'PUT', $supplier, ['changed' => null, 'values' => []]);
        $this->call(403, 'PUT', $payment, ['changed' => null, 'values' => []]);
    }

    private function createResource(string $name): void
    {
        if ($this->connection->fetchOne('SELECT 1 FROM s_core_acl_resources WHERE name = ?', [$name]) !== false) {
            return;
        }
        $this->connection->insert('s_core_acl_resources', ['name' => $name]);
        $resourceId = (int) $this->connection->lastInsertId();
        foreach (['read', 'update'] as $privilege) {
            $this->connection->insert('s_core_acl_privileges', ['resourceID' => $resourceId, 'name' => $privilege]);
        }
    }

    private function createShop(int $fallbackId): int
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_core_shops WHERE id = ?', [self::SHOP]);
        static::assertIsArray($row);
        unset($row['id']);
        $row = ['name' => 'Untershop', 'fallback_id' => $fallbackId, 'base_path' => '/f3', 'base_url' => '/f3', 'active' => 0] + $row;
        // The other columns as in the copied shop
        $this->connection->executeStatement(
            sprintf('INSERT INTO s_core_shops (`%s`) VALUES (%s)', implode('`, `', array_keys($row)), implode(', ', array_fill(0, \count($row), '?'))),
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }

    private function anyRecord(string $type): ?int
    {
        $table = [
            'manufacturer' => 's_articles_supplier', 'category' => 's_categories WHERE parent > 1', 'property-set' => 's_filter', 'property-group' => 's_filter_options',
            'property-value' => 's_filter_values', 'blog-article' => 's_blog', 'shop-page' => 's_cms_static', 'form' => 's_cms_support', 'form-field' => 's_cms_support_fields',
            'product-stream' => 's_product_streams', 'emotion' => 's_emotion', 'mail-template' => 's_core_config_mails', 'payment-method' => 's_core_paymentmeans',
            'shipping-method' => 's_premium_dispatch', 'country' => 's_core_countries', 'country-state' => 's_core_countries_states', 'unit' => 's_core_units',
            'document-type' => 's_core_documents', 'facet' => 's_search_custom_facet', 'sorting' => 's_search_custom_sorting',
        ][$type] ?? null;
        $id = $table !== null ? $this->connection->fetchOne('SELECT MIN(id) FROM ' . $table) : null;

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function store(string $objectType, int $key, array $data): void
    {
        $this->connection->delete('s_core_translations', ['objecttype' => $objectType, 'objectkey' => $key, 'objectlanguage' => (string) self::SHOP]);
        $this->connection->insert('s_core_translations', ['objecttype' => $objectType, 'objectkey' => $key, 'objectlanguage' => (string) self::SHOP, 'objectdata' => serialize($data)]);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function stored(string $objectType, int $key): ?array
    {
        $data = $this->connection->fetchOne('SELECT objectdata FROM s_core_translations WHERE objecttype = ? AND objectkey = ? AND objectlanguage = ?', [$objectType, $key, (string) self::SHOP]);
        if ($data === false) {
            return null;
        }
        $row = unserialize((string) $data, ['allowed_classes' => false]);
        static::assertIsArray($row);

        return $row;
    }
}
