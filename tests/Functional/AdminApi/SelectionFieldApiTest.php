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

use Nuevo5\AdminApi\Form\AttributeForm;
use PHPUnit\Framework\TestCase;

/**
 * Free text fields that select media and records, stored as the Ext JS backend stores them (docs/admin-api/attributes.md).
 */
class SelectionFieldApiTest extends TestCase
{
    use AdminApiRequestTrait;

    private const TABLE = 's_articles_attributes';

    public function testSelectionsOfAnArticle(): void
    {
        $this->configure('attr18', 'multi_selection', 'Shopware\Models\Article\Article');
        $this->configure('attr19', 'single_selection', 'Shopware\Models\Media\Media');
        $this->configure('attr20', 'single_selection', 'Shopware\Models\Customer\Customer');
        $this->loginAsAdministrator();
        $id = (int) $this->connection->fetchOne("SELECT articleID FROM s_articles_details WHERE ordernumber = 'SW10178'");
        $variantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);
        $media = (int) $this->connection->fetchOne("SELECT MIN(id) FROM s_media WHERE type = 'IMAGE'");

        $saved = $this->save($id, 200, ['attr18' => ['SW10181', 'SW10170'], 'attr19' => $media]);
        static::assertSame([['SW10181', 'SW10170'], $media, null], [$saved['attributes']['attr18'], $saved['attributes']['attr19'], $saved['attributes']['attr20']]);
        static::assertSame(['|SW10181|SW10170|', (string) $media, ''], $this->stored($variantId));

        static::assertSame('not_found', $this->save($id, 422, ['attr18' => ['SW10181', 'NIX-1']])['errors'][0]['code']);
        static::assertSame('duplicate', $this->save($id, 422, ['attr18' => ['SW10181', 'SW10181']])['errors'][0]['code']);
        static::assertSame('type', $this->save($id, 422, ['attr18' => 'SW10181'])['errors'][0]['code']);
        static::assertSame('not_found', $this->save($id, 422, ['attr19' => 98765432])['errors'][0]['code']);

        // A record that is gone does not block the form as long as the value stays
        $this->connection->update(self::TABLE, ['attr18' => '|WEG-1|SW10170|', 'attr19' => '98765432'], ['articledetailsID' => $variantId]);
        $this->save($id, 200, ['attr18' => ['WEG-1', 'SW10170', 'SW10181'], 'attr19' => 98765432]);
        static::assertSame('|WEG-1|SW10170|SW10181|', $this->stored($variantId)[0]);
        $empty = $this->save($id, 200, ['attr18' => [], 'attr19' => null]);
        static::assertSame([[], null], [$empty['attributes']['attr18'], $empty['attributes']['attr19']]);
        static::assertSame([null, null, ''], $this->stored($variantId));
    }

    public function testRecordsTheUserMayNotRead(): void
    {
        $this->configure('attr20', 'single_selection', 'Shopware\Models\Customer\Customer');
        $id = (int) $this->connection->fetchOne("SELECT articleID FROM s_articles_details WHERE ordernumber = 'SW10178'");
        $customer = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_user');
        $this->loginWith([['article', 'read'], ['article', 'save']]);
        static::assertSame('forbidden', $this->save($id, 422, ['attr20' => $customer])['errors'][0]['code']);
        $this->loginWith([['article', 'read'], ['article', 'save'], ['customer', 'read']]);
        static::assertSame($customer, $this->save($id, 200, ['attr20' => $customer])['attributes']['attr20']);
    }

    public function testAttributesOfAnAddressTheOrderDoesNotHave(): void
    {
        $this->connection->insert('s_attribute_configuration', ['table_name' => 's_order_shippingaddress_attributes', 'column_name' => 'text1', 'column_type' => 'single_selection', 'entity' => 'Shopware\\Models\\Media\\Media', 'position' => 1, 'translatable' => 0, 'display_in_backend' => 1, 'custom' => 0, 'label' => 'text1']);
        $order = (int) $this->connection->fetchOne("SELECT MAX(id) FROM s_order WHERE ordernumber IS NOT NULL AND ordernumber <> '0' AND status <> -1");
        $this->connection->delete('s_order_shippingaddress', ['orderID' => $order]);
        $media = (int) $this->connection->fetchOne("SELECT MIN(id) FROM s_media WHERE type = 'IMAGE'");
        $country = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_core_countries WHERE force_state_in_registration = 0');
        $address = ['salutation' => 'mr', 'firstname' => 'Max', 'lastname' => 'Muster', 'street' => 'Weg 3', 'zipcode' => '04109', 'city' => 'Leipzig', 'countryId' => $country];
        $this->loginAsAdministrator();
        $changed = $this->call(200, 'GET', '/v1/orders/' . $order)['changed'];
        $errors = $this->call(422, 'PUT', '/v1/orders/' . $order, ['changed' => $changed, 'shippingAddress' => $address + ['attributes' => ['text1' => $media]]])['errors'];
        static::assertSame([['field' => 'shippingAddress', 'code' => 'missing']], $errors);
    }

    public function testPersistOfAnEmptyListIsNull(): void
    {
        static::assertNull(AttributeForm::toDatabase([]));
        static::assertSame('|17|21|', AttributeForm::toDatabase([17, 21]));
        static::assertSame(1, AttributeForm::toDatabase(true));
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    private function save(int $id, int $status, array $attributes): array
    {
        $changed = $this->call(200, 'GET', '/v1/articles/' . $id)['changed'];

        return $this->call($status, 'PUT', '/v1/articles/' . $id, ['changed' => $changed, 'attributes' => $attributes]);
    }

    /**
     * @return list<mixed>
     */
    private function stored(int $variantId): array
    {
        $row = $this->connection->fetchNumeric('SELECT attr18, attr19, attr20 FROM ' . self::TABLE . ' WHERE articledetailsID = ?', [$variantId]);
        static::assertIsArray($row);

        return array_values($row);
    }

    private function configure(string $column, string $type, string $entity): void
    {
        $this->connection->delete('s_attribute_configuration', ['table_name' => self::TABLE, 'column_name' => $column]);
        $this->connection->insert('s_attribute_configuration', ['table_name' => self::TABLE, 'column_name' => $column, 'column_type' => $type, 'entity' => $entity, 'position' => 1, 'translatable' => 0, 'display_in_backend' => 1, 'custom' => 0, 'label' => $column]);
    }
}
