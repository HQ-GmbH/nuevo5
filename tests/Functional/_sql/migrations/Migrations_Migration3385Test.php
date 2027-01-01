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
use Migrations_Migration3385;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3385Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3385;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3385-sample-hosts-in-mail-previews.php';
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testInstalledMailTemplatesNameSampleHosts(): void
    {
        $contexts = $this->connection->fetchAllKeyValue("SELECT `name`, `context` FROM s_core_config_mails WHERE `context` LIKE 'a:%'");
        static::assertNotSame([], $contexts);

        foreach ($contexts as $name => $context) {
            static::assertIsString($context);
            static::assertIsArray(unserialize($context, ['allowed_classes' => false]), (string) $name);
            foreach (array_keys(Migrations_Migration3385::HOSTS) as $host) {
                static::assertStringNotContainsString($host, $context, (string) $name);
            }
        }
    }

    public function testOnlyNewInstallationsAreChanged(): void
    {
        $old = ['links' => array_map(static fn (string $host): string => 'https://' . $host . '/a', array_keys(Migrations_Migration3385::HOSTS))];
        $new = ['links' => array_map(static fn (string $host): string => 'https://' . $host . '/a', array_values(Migrations_Migration3385::HOSTS))];

        static::assertSame($old, $this->contextAfter(AbstractMigration::MODUS_UPDATE, $old));
        static::assertSame($new, $this->contextAfter(AbstractMigration::MODUS_INSTALL, $old));
    }

    /**
     * @param 'install'|'update'          $modus
     * @param array<string, list<string>> $context
     *
     * @return array<string, list<string>>
     */
    private function contextAfter(string $modus, array $context): array
    {
        $this->connection->update('s_core_config_mails', ['context' => serialize($context)], ['name' => 'sORDER']);

        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            $this->connection->executeStatement($sql);
        }

        return unserialize(
            (string) $this->connection->fetchOne("SELECT `context` FROM s_core_config_mails WHERE `name` = 'sORDER'"),
            ['allowed_classes' => false]
        );
    }
}
