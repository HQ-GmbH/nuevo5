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

namespace Shopware\Tests\Functional\Plugins\HQGmbHEnterpriseSearch;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\Models\Statistics;
use HQGmbHEnterpriseSearch\Models\SynonymGroups;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch\PluginAutoloader;

/**
 * The database only accepts a foreign key if both columns have the same type, otherwise the plugin cannot be installed.
 */
class SchemaTest extends TestCase
{
    use ContainerTrait;

    /**
     * @param class-string $class
     */
    #[DataProvider('modelProvider')]
    public function testForeignKeysFitTheTablesOfTheShop(string $class): void
    {
        PluginAutoloader::register();
        $connection = $this->getContainer()->get(Connection::class);
        $metadata = $this->getContainer()->get('models')->getClassMetadata($class);

        $checked = 0;
        foreach ($metadata->getAssociationNames() as $association) {
            if (!$metadata->isAssociationWithSingleJoinColumn($association)) {
                continue;
            }
            $column = $metadata->getSingleAssociationJoinColumnName($association);
            $field = $metadata->getFieldMapping($metadata->getFieldForColumn($column));
            $target = $this->getContainer()->get('models')->getClassMetadata($metadata->getAssociationTargetClass($association));
            $type = $connection->fetchOne(
                'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column',
                ['table' => $target->getTableName(), 'column' => $metadata->getSingleAssociationReferencedJoinColumnName($association)]
            );

            static::assertIsString($type, $association);
            static::assertSame(str_contains($type, 'unsigned'), $field->options['unsigned'] ?? false, $association);
            ++$checked;
        }
        static::assertGreaterThan(0, $checked);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function modelProvider(): iterable
    {
        yield 'statistics' => [Statistics::class];
        yield 'synonym groups' => [SynonymGroups::class];
    }
}
