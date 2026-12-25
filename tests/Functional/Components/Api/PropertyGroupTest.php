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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components\Api;

use PHPUnit\Framework\Attributes\Depends;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ParameterMissingException;
use Shopware\Components\Api\Resource\PropertyGroup;
use Shopware\Components\Api\Resource\Resource;
use Shopware\Models\Property\Group;

class PropertyGroupTest extends TestCase
{
    /**
     * @var PropertyGroup
     */
    protected $resource;

    /**
     * @return PropertyGroup
     */
    public function createResource()
    {
        return new PropertyGroup();
    }

    public function testCreateShouldThrowCustomValidationException()
    {
        $this->expectException('Shopware\Components\Api\Exception\CustomValidationException');
        $testData = [
            'position' => 1,
            'comparable' => 1,
            'sortmode' => 2,
        ];

        $this->resource->create($testData);
    }

    public function testCreateShouldBeSuccessful()
    {
        $testData = [
            'name' => 'Eigenschaft1',
            'position' => 1,
            'comparable' => 1,
            'sortmode' => 0,
        ];

        $group = $this->resource->create($testData);

        static::assertInstanceOf('\Shopware\Models\Property\Group', $group);
        static::assertGreaterThan(0, $group->getId());

        static::assertEquals($group->getPosition(), $testData['position']);
        static::assertEquals($group->getComparable(), $testData['comparable']);
        static::assertEquals($group->getSortMode(), $testData['sortmode']);

        return $group->getId();
    }

    public function testCreateKeepsTheSortingInAnySpelling(): void
    {
        foreach (['sortmode', 'sortMode', 'SortMode'] as $field) {
            $group = $this->resource->create(['name' => 'n5 ' . $field, $field => 1]);
            static::assertSame(1, (int) $group->getSortMode(), $field);
            $this->resource->delete($group->getId());
        }
    }

    #[Depends('testCreateShouldBeSuccessful')]
    public function testGetOneShouldBeSuccessful($id)
    {
        $group = $this->resource->getOne($id);
        static::assertGreaterThan(0, $group['id']);
    }

    #[Depends('testCreateShouldBeSuccessful')]
    public function testGetOneShouldBeAbleToReturnObject($id)
    {
        $this->resource->setResultMode(1);
        $group = $this->resource->getOne($id);

        static::assertInstanceOf('\Shopware\Models\Property\Group', $group);
        static::assertGreaterThan(0, $group->getId());
    }

    #[Depends('testCreateShouldBeSuccessful')]
    public function testGetListShouldBeSuccessful()
    {
        $result = $this->resource->getList();

        static::assertArrayHasKey('data', $result);
        static::assertArrayHasKey('total', $result);

        static::assertGreaterThanOrEqual(1, $result['total']);
        static::assertGreaterThanOrEqual(1, $result['data']);
    }

    #[Depends('testCreateShouldBeSuccessful')]
    public function testGetListShouldBeAbleToReturnObjects()
    {
        $this->resource->setResultMode(Resource::HYDRATE_OBJECT);
        $result = $this->resource->getList();

        static::assertArrayHasKey('data', $result);
        static::assertArrayHasKey('total', $result);

        static::assertGreaterThanOrEqual(1, $result['total']);
        static::assertGreaterThanOrEqual(1, $result['data']);

        static::assertInstanceOf('\Shopware\Models\Property\Group', $result['data'][0]);
    }

    #[Depends('testCreateShouldBeSuccessful')]
    public function testUpdateShouldBeSuccessful($id)
    {
        $testData = [
            'name' => uniqid((string) rand()) . 'testProperty',
            'sortmode' => 99,
        ];

        $group = $this->resource->update($id, $testData);

        static::assertInstanceOf('\Shopware\Models\Property\Group', $group);
        static::assertEquals($id, $group->getId());

        static::assertEquals($group->getName(), $testData['name']);
        static::assertEquals($group->getSortMode(), $testData['sortmode']);

        return $id;
    }

    public function testUpdateWithInvalidIdShouldThrowNotFoundException()
    {
        $this->expectException('Shopware\Components\Api\Exception\NotFoundException');
        $this->resource->update(9999999, []);
    }

    public function testUpdateWithMissingIdShouldThrowParameterMissingException()
    {
        $this->expectException('Shopware\Components\Api\Exception\ParameterMissingException');
        $this->resource->update('', []);
    }

    #[Depends('testUpdateShouldBeSuccessful')]
    public function testDeleteShouldBeSuccessful($id): void
    {
        $group = $this->resource->delete($id);

        static::assertInstanceOf(Group::class, $group);
        static::assertSame(0, (int) $group->getId());
    }

    public function testDeleteWithInvalidIdShouldThrowNotFoundException(): void
    {
        $this->expectException(NotFoundException::class);
        $this->resource->delete(9999999);
    }

    public function testDeleteWithMissingIdShouldThrowParameterMissingException(): void
    {
        $this->expectException(ParameterMissingException::class);
        $this->resource->delete('');
    }
}
