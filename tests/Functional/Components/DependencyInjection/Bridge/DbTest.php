<?php

declare(strict_types=1);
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

namespace Shopware\Tests\Functional\Components\DependencyInjection\Bridge;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Tax\Tax;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class DbTest extends TestCase
{
    use ContainerTrait;

    public function testIntsAreReturnedAsStringsFromTheDB(): void
    {
        $database = $this->getContainer()->get('db');

        $result = $database->fetchOne('Select 1');

        static::assertIsString($result);
    }

    public function testIntsAreReturnedAsStringsFromTheConnectionTest(): void
    {
        $database = $this->getContainer()->get('dbal_connection');

        $result = $database->fetchOne('Select 1');

        static::assertIsString($result);
    }

    /**
     * Doctrine DBAL 4 only knows the table option "collation"; the configuration of the shop uses "collate".
     */
    public function testNewTablesGetTheConfiguredCollation(): void
    {
        $entityManager = $this->getContainer()->get('models');
        static::assertInstanceOf(ModelManager::class, $entityManager);

        $sql = (new SchemaTool($entityManager))->getCreateSchemaSql([$entityManager->getClassMetadata(Tax::class)]);
        static::assertStringContainsString('utf8_unicode_ci', implode("\n", $sql));
    }

    /**
     * @param array<string, string> $configured
     * @param array<string, string> $expected
     */
    #[DataProvider('tableOptionProvider')]
    public function testTableOptionsForDoctrine(array $configured, array $expected): void
    {
        $options = ['adapter' => 'pdo_mysql', 'username' => 'fixture', 'defaultTableOptions' => $configured];
        $connection = Db::createDbalConnection($options, new Configuration(), new EventManager(), $this->getContainer()->get('db_connection'));

        static::assertSame($expected, $connection->createSchemaManager()->createSchemaConfig()->getDefaultTableOptions());
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>}>
     */
    public static function tableOptionProvider(): iterable
    {
        yield 'old key' => [['charset' => 'utf8', 'collate' => 'utf8_unicode_ci'], ['charset' => 'utf8', 'collation' => 'utf8_unicode_ci']];
        yield 'new key wins' => [['charset' => 'utf8mb4', 'collate' => 'utf8_unicode_ci', 'collation' => 'utf8mb4_unicode_ci'], ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci']];
        yield 'two names of a character set' => [['charset' => 'utf8mb3', 'collate' => 'utf8_unicode_ci'], ['charset' => 'utf8mb3', 'collation' => 'utf8_unicode_ci']];
        yield 'only the character set changed' => [['charset' => 'utf8mb4', 'collate' => 'utf8_unicode_ci'], ['charset' => 'utf8mb4']];
    }

    /**
     * Doctrine ORM 3 ignores the second argument of updateSchema($classes, true); without protection the call would
     * drop all tables that do not belong to the given classes. Nothing is executed here.
     */
    public function testSchemaToolKeepsTheTablesOfTheShop(): void
    {
        $entityManager = $this->getContainer()->get('models');
        static::assertInstanceOf(ModelManager::class, $entityManager);

        $sql = (new SchemaTool($entityManager))->getUpdateSchemaSql([$entityManager->getClassMetadata(Tax::class)]);
        static::assertStringNotContainsStringIgnoringCase('DROP TABLE', implode("\n", $sql));
        static::assertStringNotContainsStringIgnoringCase('DROP FOREIGN KEY', implode("\n", $sql));

        $schemaManager = $entityManager->getConnection()->createSchemaManager();
        static::assertTrue($schemaManager->tablesExist(['s_articles', 's_core_tax']));
        static::assertGreaterThan(100, \count($schemaManager->listTableNames()));
    }

    /**
     * A plugin may put its own filter around the one of the core.
     */
    public function testSchemaToolKeepsTheTablesWithAWrappedFilter(): void
    {
        $entityManager = $this->getContainer()->get('models');
        static::assertInstanceOf(ModelManager::class, $entityManager);
        $configuration = $entityManager->getConnection()->getConfiguration();
        $filter = $configuration->getSchemaAssetsFilter();
        $configuration->setSchemaAssetsFilter(static fn ($asset): bool => $filter($asset));

        try {
            $sql = (new SchemaTool($entityManager))->getUpdateSchemaSql([$entityManager->getClassMetadata(Tax::class)]);
        } finally {
            $configuration->setSchemaAssetsFilter($filter);
        }
        static::assertStringNotContainsStringIgnoringCase('DROP TABLE', implode("\n", $sql));
    }
}
