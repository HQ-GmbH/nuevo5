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
use Migrations_Migration3006;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3006Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3006;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // Migrations are not part of the autoloader
        require_once __DIR__ . '/../../../../_sql/migrations/3006-neutral-shop-name.php';
    }

    public function testDefaultShopNameNamesProject(): void
    {
        static::assertSame(
            serialize(Migrations_Migration3006::SHOP_NAME_NEW),
            $this->getConnection()->fetchOne("SELECT `value` FROM s_core_config_elements WHERE `name` = 'shopName'")
        );
    }

    public function testDeliveredValuesAreReplaced(): void
    {
        $this->setShopNameDefault(serialize(Migrations_Migration3006::SHOP_NAME_OLD));
        $formIds = [];
        foreach (array_keys(Migrations_Migration3006::DEMO_FORM_MAILS) as $template) {
            $formIds[$template] = $this->insertForm($template);
        }

        $this->runMigration();

        static::assertSame(serialize(Migrations_Migration3006::SHOP_NAME_NEW), $this->getShopNameDefault());
        foreach ($formIds as $template => $formId) {
            $newTemplate = (string) $this->getConnection()->fetchOne('SELECT email_template FROM s_cms_support WHERE id = ?', [$formId]);
            static::assertSame(Migrations_Migration3006::DEMO_FORM_MAILS[$template], $newTemplate);
            static::assertStringNotContainsString('Shopware', $newTemplate);
            static::assertStringNotContainsString('Rükgabe', $newTemplate);
        }
    }

    public function testValuesEditedByOperatorStayUntouched(): void
    {
        $this->setShopNameDefault(serialize('Mein Laden'));
        $formId = $this->insertForm('Rükgabe - Shopware Demoshop (angepasst)');

        $this->runMigration();

        static::assertSame(serialize('Mein Laden'), $this->getShopNameDefault());
        static::assertSame(
            'Rükgabe - Shopware Demoshop (angepasst)',
            $this->getConnection()->fetchOne('SELECT email_template FROM s_cms_support WHERE id = ?', [$formId])
        );
    }

    private function runMigration(): void
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3006::class, $migration);
        $migration->up('update');

        foreach ($migration->getSql() as $sql) {
            $this->getConnection()->executeStatement($sql);
        }
    }

    private function setShopNameDefault(string $value): void
    {
        $this->getConnection()->executeStatement(
            "UPDATE s_core_config_elements SET `value` = ? WHERE `name` = 'shopName'",
            [$value]
        );
    }

    private function getShopNameDefault(): string
    {
        return (string) $this->getConnection()->fetchOne("SELECT `value` FROM s_core_config_elements WHERE `name` = 'shopName'");
    }

    private function insertForm(string $template): int
    {
        $this->getConnection()->executeStatement(
            "INSERT INTO s_cms_support (`name`, `text`, email, email_template, email_subject, text2, ticket_typeID)
             VALUES ('nuevo5 migration test', '', 'shop@example.org', ?, 'Test', '', 0)",
            [$template]
        );

        return (int) $this->getConnection()->lastInsertId();
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
