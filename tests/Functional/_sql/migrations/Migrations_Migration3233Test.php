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
use Migrations_Migration3233;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class Migrations_Migration3233Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private int $footer;

    protected function setUp(): void
    {
        parent::setUp();

        require_once __DIR__ . '/../../../../_sql/migrations/3233-shipped-texts.php';
        $this->connection = $this->getContainer()->get('dbal_connection');
        $this->footer = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'emailfooterplain'");
    }

    public function testCorrectsShippedValuesAndCanRunAgain(): void
    {
        $this->store(Migrations_Migration3233::FOOTER_SHIPPED, 'Rum&auml;nien', Migrations_Migration3233::ROLE_SHIPPED);
        foreach ([1, 2] as $_) {
            $this->migrate();
            static::assertSame([Migrations_Migration3233::FOOTER, Migrations_Migration3233::FOOTER, 'Rumänien', Migrations_Migration3233::ROLE], $this->stored());
        }
        static::assertStringNotContainsString('<', Migrations_Migration3233::FOOTER);
    }

    public function testKeepsWhatTheOperatorChanged(): void
    {
        $footer = strtolower(Migrations_Migration3233::FOOTER_SHIPPED);
        $this->store($footer, 'RUM&auml;nien', 'default group that gains access to all shop functions');
        $this->migrate();
        static::assertSame([$footer, $footer, 'RUM&auml;nien', 'default group that gains access to all shop functions'], $this->stored());
    }

    public function testKeepsTheEnglishRoleInAnEnglishShop(): void
    {
        $this->store('x', 'Romania', Migrations_Migration3233::ROLE_SHIPPED);
        $this->connection->executeStatement("UPDATE s_core_shops SET locale_id = (SELECT id FROM s_core_locales WHERE locale = 'en_GB') WHERE `default` = 1");
        $this->migrate();
        static::assertSame(['x', 'x', 'Romania', Migrations_Migration3233::ROLE_SHIPPED], $this->stored());
    }

    private function migrate(): void
    {
        $pdo = $this->connection->getNativeConnection();
        static::assertInstanceOf(PDO::class, $pdo);
        $migration = new Migrations_Migration3233($pdo);
        $migration->up(AbstractMigration::MODUS_UPDATE);
        foreach ($migration->getSql() as $sql) {
            $pdo->exec($sql);
        }
    }

    private function store(string $footer, string $country, string $role): void
    {
        $this->connection->update('s_core_config_elements', ['value' => serialize($footer)], ['id' => $this->footer]);
        $this->connection->delete('s_core_config_values', ['element_id' => $this->footer]);
        $this->connection->insert('s_core_config_values', ['element_id' => $this->footer, 'shop_id' => 1, 'value' => serialize($footer)]);
        $this->connection->update('s_core_countries', ['countryname' => $country], ['countryiso' => 'RO']);
        $this->connection->update('s_core_auth_roles', ['description' => $role], ['name' => 'local_admins']);
    }

    /**
     * @return list<mixed>
     */
    private function stored(): array
    {
        return [
            unserialize((string) $this->connection->fetchOne('SELECT value FROM s_core_config_elements WHERE id = ?', [$this->footer])),
            unserialize((string) $this->connection->fetchOne('SELECT value FROM s_core_config_values WHERE element_id = ?', [$this->footer])),
            $this->connection->fetchOne("SELECT countryname FROM s_core_countries WHERE countryiso = 'RO'"),
            $this->connection->fetchOne("SELECT description FROM s_core_auth_roles WHERE name = 'local_admins'"),
        ];
    }
}
