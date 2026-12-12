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
use Migrations_Migration3005;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3005Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3005;

    public function testFooterSnippetNamesProject(): void
    {
        $values = $this->getConnection()->fetchFirstColumn(
            "SELECT `value` FROM s_core_snippets WHERE `namespace` = 'frontend/index/footer' AND `name` = 'IndexCopyright' AND (`dirty` = 0 OR `dirty` IS NULL)"
        );

        foreach ($values as $value) {
            static::assertDoesNotMatchRegularExpression('/\bShopware\b/i', $value);
        }
    }

    public function testDeliveredValuesAreReplaced(): void
    {
        $this->createMigration();
        $localeId = $this->getLocaleId('de_DE');
        $this->setSnippet('frontend/index/footer', 'IndexCopyright', $localeId, 'Realisiert mit Shopware', 0);
        $this->setSnippet('newsletter/index/footer', 'NewsletterFooterCopyright', $localeId, 'Copyright ©  - Alle Rechte vorbehalten', 0);
        $this->setInvoiceDescription(Migrations_Migration3005::INVOICE_DESCRIPTION_DE);
        $formMails = Migrations_Migration3005::getFormMails();
        $template = (string) array_key_first($formMails['email_template']);
        $formId = $this->insertForm($template, 'Kontaktformular Shopware');

        $this->runMigration();

        static::assertSame('Realisiert mit nuevo5', $this->getSnippet('frontend/index/footer', 'IndexCopyright', $localeId));
        static::assertSame('© {config name=shopName}', $this->getSnippet('newsletter/index/footer', 'NewsletterFooterCopyright', $localeId));
        static::assertSame(Migrations_Migration3005::INVOICE_DESCRIPTION_DE_NEUTRAL, $this->getInvoiceDescription());

        $form = $this->getConnection()->fetchAssociative('SELECT email_template, email_subject FROM s_cms_support WHERE id = ?', [$formId]);
        static::assertIsArray($form);
        static::assertSame(str_replace('Shopware Demoshop', '{sShopname}', $template), $form['email_template']);
        static::assertSame('Kontaktformular {sShopname}', $form['email_subject']);
    }

    public function testValuesEditedByOperatorStayUntouched(): void
    {
        $localeId = $this->getLocaleId('de_DE');
        $this->setSnippet('frontend/index/footer', 'IndexCopyright', $localeId, 'Realisiert mit Shopware', 1);
        $this->setInvoiceDescription('Zahlung auf Rechnung, Shopware-Text vom Betreiber');
        $formId = $this->insertForm('Kontaktformular Shopware Demoshop (angepasst)', 'Kontakt');

        $this->runMigration();

        static::assertSame('Realisiert mit Shopware', $this->getSnippet('frontend/index/footer', 'IndexCopyright', $localeId));
        static::assertSame('Zahlung auf Rechnung, Shopware-Text vom Betreiber', $this->getInvoiceDescription());
        static::assertSame(
            'Kontaktformular Shopware Demoshop (angepasst)',
            $this->getConnection()->fetchOne('SELECT email_template FROM s_cms_support WHERE id = ?', [$formId])
        );
    }

    private function createMigration(): Migrations_Migration3005
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3005::class, $migration);

        return $migration;
    }

    private function runMigration(): void
    {
        $migration = $this->createMigration();
        $migration->up('update');

        foreach ($migration->getSql() as $sql) {
            $this->getConnection()->executeStatement($sql);
        }
    }

    private function getLocaleId(string $locale): int
    {
        return (int) $this->getConnection()->fetchOne('SELECT id FROM s_core_locales WHERE locale = ?', [$locale]);
    }

    private function setSnippet(string $namespace, string $name, int $localeId, string $value, int $dirty): void
    {
        $this->getConnection()->executeStatement(
            'INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)
             VALUES (:namespace, 1, :localeId, :name, :value, NOW(), NOW(), :dirty)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), dirty = VALUES(dirty)',
            ['namespace' => $namespace, 'localeId' => $localeId, 'name' => $name, 'value' => $value, 'dirty' => $dirty]
        );
    }

    private function getSnippet(string $namespace, string $name, int $localeId): string
    {
        return (string) $this->getConnection()->fetchOne(
            'SELECT `value` FROM s_core_snippets WHERE `namespace` = ? AND shopID = 1 AND localeID = ? AND `name` = ?',
            [$namespace, $localeId, $name]
        );
    }

    private function setInvoiceDescription(string $description): void
    {
        $this->getConnection()->executeStatement(
            "UPDATE s_core_paymentmeans SET additionaldescription = ? WHERE `name` = 'invoice'",
            [$description]
        );
    }

    private function getInvoiceDescription(): string
    {
        return (string) $this->getConnection()->fetchOne("SELECT additionaldescription FROM s_core_paymentmeans WHERE `name` = 'invoice'");
    }

    private function insertForm(string $template, string $subject): int
    {
        $this->getConnection()->executeStatement(
            "INSERT INTO s_cms_support (`name`, `text`, email, email_template, email_subject, text2, ticket_typeID)
             VALUES ('nuevo5 migration test', '', 'shop@example.org', ?, ?, '', 0)",
            [$template, $subject]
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
