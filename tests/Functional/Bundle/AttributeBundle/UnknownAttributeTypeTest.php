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

namespace Shopware\Tests\Functional\Bundle\AttributeBundle;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * Plugins that used the unknown type 'int' have text columns with values like payment IDs. The type written by the
 * plugin migration tool has to keep them.
 */
final class UnknownAttributeTypeTest extends TestCase
{
    use ContainerTrait;

    private const TABLE = 's_order_basket_attributes';

    // Not a constant: the static analysis checks constant queries against a database without this column
    private string $column;

    protected function setUp(): void
    {
        $this->column = 'n5_unknown_type_' . getmypid();
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get(CrudServiceInterface::class)->delete(self::TABLE, $this->column);
    }

    public function testValuesStayAfterTheRewriteToString(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $crud = $this->getContainer()->get(CrudServiceInterface::class);

        @$crud->update(self::TABLE, $this->column, 'int');
        static::assertStringContainsString('text', $this->columnType($connection));

        $connection->insert(self::TABLE, ['basketID' => null]);
        $id = (int) $connection->lastInsertId();
        try {
            $connection->executeStatement('UPDATE ' . self::TABLE . ' SET ' . $this->column . ' = ? WHERE id = ?', ['tr_7UhSN1zuXS', $id]);
            $crud->update(self::TABLE, $this->column, 'string');

            static::assertStringContainsString('text', $this->columnType($connection));
            static::assertSame('tr_7UhSN1zuXS', $connection->fetchOne('SELECT ' . $this->column . ' FROM ' . self::TABLE . ' WHERE id = ?', [$id]));
        } finally {
            $connection->delete(self::TABLE, ['id' => $id]);
        }
    }

    private function columnType(Connection $connection): string
    {
        return strtolower((string) $connection->fetchOne(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [self::TABLE, $this->column]
        ));
    }
}
