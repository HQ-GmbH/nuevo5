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

namespace Shopware\Tests\Functional\Components\Plugin;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Plugin\NamespaceRows;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class NamespaceRowsTest extends TestCase
{
    use ContainerTrait;

    private const NAMESPACES = ['Core', 'Frontend', 'Backend'];

    public function testEveryNamespaceGetsItsRowsOnce(): void
    {
        $this->compareWithSingleQueries($this->getContainer()->get(Connection::class));
    }

    /**
     * The database does not distinguish them, so neither may the split into namespaces.
     */
    public function testNamespaceInOtherSpellingIsFound(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->beginTransaction();
        try {
            static::assertSame(1, $connection->executeStatement("UPDATE s_core_plugins SET namespace = 'core' WHERE name = 'Router'"));
            static::assertSame(1, $connection->executeStatement("UPDATE s_core_plugins SET namespace = 'Backend ' WHERE name = 'Auth'"));
            $this->compareWithSingleQueries($connection);
        } finally {
            $connection->rollBack();
        }
    }

    private function compareWithSingleQueries(Connection $connection): void
    {
        $rows = new NamespaceRows(self::NAMESPACES);

        foreach (self::NAMESPACES as $namespace) {
            $plugins = $connection->fetchAllAssociative(
                'SELECT name, id, label, description, source, active, installation_date AS installationDate, update_date AS updateDate, version FROM s_core_plugins WHERE namespace = ? AND name <> ? ORDER BY id',
                [$namespace, 'Cron']
            );
            $listeners = $connection->fetchAllAssociative(
                'SELECT ce.subscribe AS name, ce.listener, ce.position, cp.name AS plugin, cp.source FROM s_core_subscribes ce JOIN s_core_plugins cp ON cp.id = ce.pluginID
                 WHERE cp.active = 1 AND ce.type = 0 AND cp.namespace = ? AND cp.name <> ? ORDER BY name, position, ce.id',
                [$namespace, 'Cron']
            );

            static::assertNotEmpty($plugins);
            static::assertSame($plugins, $rows->takePlugins($connection, $namespace, ['Cron']));
            static::assertSame($listeners, $rows->takeListeners($connection, $namespace, ['Cron']));
            static::assertNull($rows->takePlugins($connection, $namespace, ['Cron']), 'a second time the database is read again');
            static::assertNull($rows->takeListeners($connection, $namespace, ['Cron']));
        }
        static::assertNull($rows->takePlugins($connection, 'Unknown', []));
    }
}
