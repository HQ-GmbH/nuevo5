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

namespace Shopware\Tests\Unit\Bundle\ContentTypeBundle\Services;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Shopware\Bundle\ContentTypeBundle\Services\Repository;
use Shopware\Bundle\ContentTypeBundle\Services\TypeFieldResolverInterface;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware_Components_Translation;

/**
 * Types stored by older versions can have a name that is no plain table name, so it is always quoted.
 */
class RepositoryTest extends TestCase
{
    public function testTheTableIsQuoted(): void
    {
        $tables = [];
        $remember = static function (string $table) use (&$tables): int {
            $tables[] = $table;

            return 1;
        };
        $platform = new MySQLPlatform();
        $connection = static::createStub(Connection::class);
        $connection->method('quoteSingleIdentifier')->willReturnCallback($platform->quoteSingleIdentifier(...));
        $connection->method('insert')->willReturnCallback($remember);
        $connection->method('update')->willReturnCallback($remember);
        $connection->method('delete')->willReturnCallback($remember);
        $connection->method('lastInsertId')->willReturn('5');
        $connection->method('createQueryBuilder')->willReturn(new QueryBuilder(DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => '8.0.0'])));
        $type = (new Type())->setInternalName('n5 old-name');
        $type->setFields([]);
        $repository = new Repository(
            $connection,
            $type,
            static::createStub(Shopware_Components_Translation::class),
            static::createStub(ContextServiceInterface::class),
            static::createStub(TypeFieldResolverInterface::class)
        );

        static::assertSame(5, $repository->save([]));
        $repository->save([], 5);
        $repository->delete(5);
        static::assertSame(array_fill(0, 3, '`s_custom_n5 old-name`'), $tables);

        $query = (new ReflectionMethod($repository, 'getQuery'))->invoke($repository);
        static::assertStringContainsString('FROM `s_custom_n5 old-name` entity', $query->getSQL());
    }
}
