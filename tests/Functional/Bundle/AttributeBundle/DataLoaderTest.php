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

namespace Shopware\Tests\Functional\Bundle\AttributeBundle;

use Doctrine\DBAL\Connection;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\AttributeBundle\Service\DataLoaderInterface;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;

class DataLoaderTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var DataLoaderInterface
     */
    private $attributeLoader;

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var DataPersisterInterface
     */
    private $attributePersister;

    protected function setUp(): void
    {
        $this->connection = Shopware()->Container()->get(\Doctrine\DBAL\Connection::class);
        $this->connection->beginTransaction();

        $this->attributePersister = Shopware()->Container()->get(\Shopware\Bundle\AttributeBundle\Service\DataPersister::class);
        $this->attributeLoader = Shopware()->Container()->get(\Shopware\Bundle\AttributeBundle\Service\DataLoader::class);

        parent::setUp();
    }

    public function tearDown(): void
    {
        $this->connection->rollBack();

        parent::tearDown();
    }

    public function testLoadReturnArrayWhenEmpty()
    {
        $result = $this->attributeLoader->load('s_user_addresses_attributes', 555);

        static::assertIsArray($result);
    }

    public function testLoadReturnArrayIfNotEmpty()
    {
        $this->attributePersister->persist(['text1' => 'foo'], 's_user_addresses_attributes', 2);
        $result = $this->attributeLoader->load('s_user_addresses_attributes', 2);

        static::assertIsArray($result);
        static::assertNotEmpty($result);
    }

    /**
     * @param string $input
     */
    #[DataProvider('getForeignKeyData')]
    public function testLoadForeignKeyValidation($input)
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('No foreign key provided');

        $this->attributeLoader->load('s_user_addresses_attributes', $input);
    }

    public static function getForeignKeyData()
    {
        return [
            [false],
            [null],
            [0],
            [''],
        ];
    }

    public function testLoadWithUnknownTable()
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Table table_does_not_exists is no attribute table');

        $this->attributeLoader->load('table_does_not_exists', 1);
    }

    public function testLoadTranslationsReturnArrayWhenEmpty(): void
    {
        $result = $this->attributeLoader->loadTranslations('s_user_addresses_attributes', 555);

        static::assertIsArray($result);
    }

    public function testLoadTranslationsReturnArrayIfNotEmpty(): void
    {
        $this->attributePersister->persist(['text1' => 'foo'], 's_user_addresses_attributes', 2);
        $result = $this->attributeLoader->loadTranslations('s_user_addresses_attributes', 2);

        static::assertIsArray($result);
    }

    #[DataProvider('getForeignKeyData')]
    public function testLoadTranslationsForeignKeyValidation($input): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('No foreign key provided');

        $this->attributeLoader->loadTranslations('s_user_addresses_attributes', $input);
    }

    public function testCopyingTranslationsTwiceKeepsOneRow(): void
    {
        $data = serialize(['__attribute_text1' => 'Übersetzt']);
        $this->connection->insert('s_core_translations', ['objecttype' => 's_user_addresses_attributes', 'objectdata' => $data, 'objectkey' => 987001, 'objectlanguage' => '2']);

        $this->attributePersister->cloneAttributeTranslations('s_user_addresses_attributes', 987001, 987002);
        $this->attributePersister->cloneAttributeTranslations('s_user_addresses_attributes', 987001, 987002);

        static::assertSame([$data], $this->connection->fetchFirstColumn("SELECT objectdata FROM s_core_translations WHERE objecttype = 's_user_addresses_attributes' AND objectkey = 987002"));
    }
}
