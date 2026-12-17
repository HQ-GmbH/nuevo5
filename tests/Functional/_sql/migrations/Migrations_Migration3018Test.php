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

namespace Shopware\Tests\Functional\_sql\migrations;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3018Test extends TestCase
{
    use ContainerTrait;

    public function testTokenTableStoresOnlyHashes(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        $columns = array_map('strtolower', array_keys($connection->createSchemaManager()->listTableColumns('s_nuevo5_admin_api_token')));
        sort($columns);
        static::assertSame(
            ['created_at', 'created_by', 'expires_at', 'id', 'last_used_at', 'name', 'revoked_at', 'role_id', 'token_hash', 'token_prefix'],
            $columns
        );

        $indexes = $connection->createSchemaManager()->listTableIndexes('s_nuevo5_admin_api_token');
        static::assertArrayHasKey('token_hash', $indexes);
        static::assertTrue($indexes['token_hash']->isUnique());
    }
}
