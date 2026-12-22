<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components\Api;

use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Resource\Shop;
use Shopware\Models\Shop\Shop as ShopModel;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class ShopTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    /**
     * @return Shop
     */
    public function createResource()
    {
        return new Shop();
    }

    public function testPagesAndFallback(): void
    {
        $resource = new Shop();
        $resource->setManager(Shopware()->Models());
        $connection = Shopware()->Container()->get('dbal_connection');
        $groups = $connection->fetchAllAssociative('SELECT id, `key` FROM s_cms_static_groups ORDER BY id LIMIT 2');
        $ids = array_map(intval(...), array_column($groups, 'id'));
        $params = ['name' => 'n5 REST', 'host' => 'n5-rest.test', 'localeId' => 1, 'currencyId' => 1, 'customerGroupId' => 1, 'categoryId' => 3];

        // As before: neither of the two is needed
        $shop = $resource->create($params + ['active' => false]);
        static::assertInstanceOf(ShopModel::class, $shop);
        $id = $shop->getId();
        $stored = $resource->getOne($id);
        static::assertIsArray($stored);
        static::assertSame([null, []], [$stored['fallbackId'], $stored['pages']]);
        static::assertSame('EUR', $stored['currency']['currency']);

        $resource->update($id, ['fallbackId' => 1, 'pages' => [$ids[0], ['key' => $groups[1]['key']]]]);
        $stored = $resource->getOne($id);
        static::assertIsArray($stored);
        static::assertSame([1, $ids], [$stored['fallbackId'], array_column($stored['pages'], 'id')]);

        // Other changes keep both, null and an empty list remove them
        $resource->update($id, ['name' => 'n5 REST 2']);
        $stored = $resource->getOne($id);
        static::assertIsArray($stored);
        static::assertSame([1, $ids], [$stored['fallbackId'], array_column($stored['pages'], 'id')]);
        $resource->update($id, ['fallbackId' => null, 'pages' => []]);
        $stored = $resource->getOne($id);
        static::assertIsArray($stored);
        static::assertSame([null, []], [$stored['fallbackId'], $stored['pages']]);

        // A shop with itself as fallback, as in the demo data, can be sent back as it was read
        $connection->update('s_core_shops', ['fallback_id' => $id], ['id' => $id]);
        Shopware()->Models()->clear();
        $stored = $resource->getOne($id);
        static::assertIsArray($stored);
        $resource->update($id, ['fallbackId' => $stored['fallbackId'], 'name' => 'n5 REST 3']);
        $stored = $resource->getOne($id);
        static::assertIsArray($stored);
        static::assertSame(['n5 REST 3', $id], [$stored['name'], $stored['fallbackId']]);

        $this->expectException(CustomValidationException::class);
        $resource->update($id, ['pages' => [['id' => 999999]]]);
    }
}
