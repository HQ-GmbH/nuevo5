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
use Migrations_Migration3007;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3007Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3007;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // Migrations are not part of the autoloader
        require_once __DIR__ . '/../../../../_sql/migrations/3007-neutral-backend-texts.php';
    }

    public function testNewValuesContainNoShopwareText(): void
    {
        foreach (Migrations_Migration3007::SNIPPETS as [$namespace, $name, $locale, , $new]) {
            // Not visible or technical: link targets and the file name shopware.php
            $visible = preg_replace(['#https?://[^\s\'"\\\\]+#', '/\bshopware\.php\b/i'], ' ', $new);
            static::assertIsString($visible);
            static::assertDoesNotMatchRegularExpression('/\bShopware\b/i', $visible, sprintf('%s %s [%s]', $namespace, $name, $locale));
        }
    }

    public function testDeliveredValuesAreReplaced(): void
    {
        $german = $this->getLocaleId('de_DE');
        $english = $this->getLocaleId('en_GB');
        $this->setSnippet('backend/login/view/main', 'title/login', $german, 'Shopware Backend Login', 0);
        $this->setSnippet('backend/login/view/main', 'title/login', $english, 'Shopware Backend Login', 0);
        $this->setSnippet('backend/swag_update/main', 'growl/update/title', $german, 'Eine neue Version von Shopware ist verfügbar!', 0);
        $this->connection()->executeStatement("UPDATE s_core_menu SET `name` = 'Über Shopware' WHERE controller = 'AboutShopware'");
        $this->connection()->executeStatement("UPDATE s_core_plugins SET label = 'Shopware Update' WHERE `name` = 'SwagUpdate'");
        $this->connection()->executeStatement("UPDATE s_core_config_elements SET label = 'Shopware Login Cookie erstellen' WHERE `name` = 'useSltCookie'");
        $this->setElementTranslation('useSltCookie', $english, 'Create shopware login cookie');

        $this->runMigration();

        static::assertSame('nuevo5 Backend-Login', $this->getSnippet('backend/login/view/main', 'title/login', $german));
        static::assertSame('nuevo5 Backend Login', $this->getSnippet('backend/login/view/main', 'title/login', $english));
        static::assertSame('Eine neue Version von nuevo5 ist verfügbar!', $this->getSnippet('backend/swag_update/main', 'growl/update/title', $german));
        static::assertSame('Über nuevo5', $this->connection()->fetchOne("SELECT `name` FROM s_core_menu WHERE controller = 'AboutShopware'"));
        static::assertSame('Auto-Update', $this->connection()->fetchOne("SELECT label FROM s_core_plugins WHERE `name` = 'SwagUpdate'"));
        static::assertSame('Login-Cookie (SLT) erstellen', $this->connection()->fetchOne("SELECT label FROM s_core_config_elements WHERE `name` = 'useSltCookie'"));
        static::assertSame('Create login cookie (SLT)', $this->getElementTranslation('useSltCookie', $english));
    }

    public function testValuesEditedByOperatorStayUntouched(): void
    {
        $german = $this->getLocaleId('de_DE');
        $english = $this->getLocaleId('en_GB');
        $this->setSnippet('backend/login/view/main', 'title/login', $german, 'Shopware Backend Login', 1);
        $this->setSnippet('backend/index/view/main', 'AboutShopware', $english, 'About our Shopware shop', 0);
        $this->connection()->executeStatement("UPDATE s_core_menu SET `name` = 'Über unseren Shop' WHERE controller = 'AboutShopware'");
        $this->connection()->executeStatement("UPDATE s_core_config_elements SET label = 'Shopware-Login-Cookie (angepasst)' WHERE `name` = 'useSltCookie'");

        $this->runMigration();

        static::assertSame('Shopware Backend Login', $this->getSnippet('backend/login/view/main', 'title/login', $german));
        static::assertSame('About our Shopware shop', $this->getSnippet('backend/index/view/main', 'AboutShopware', $english));
        static::assertSame('Über unseren Shop', $this->connection()->fetchOne("SELECT `name` FROM s_core_menu WHERE controller = 'AboutShopware'"));
        static::assertSame('Shopware-Login-Cookie (angepasst)', $this->connection()->fetchOne("SELECT label FROM s_core_config_elements WHERE `name` = 'useSltCookie'"));
    }

    public function testSnippetIsOnlyReplacedForItsLocale(): void
    {
        $german = $this->getLocaleId('de_DE');
        $english = $this->getLocaleId('en_GB');
        // Delivered German value stored for the English locale: no entry of the migration matches.
        $this->setSnippet('backend/index/view/main', 'AboutShopware', $english, 'Über Shopware', 0);
        $this->setSnippet('backend/index/view/main', 'AboutShopware', $german, 'Über Shopware', 0);

        $this->runMigration();

        static::assertSame('Über Shopware', $this->getSnippet('backend/index/view/main', 'AboutShopware', $english));
        static::assertSame('Über nuevo5', $this->getSnippet('backend/index/view/main', 'AboutShopware', $german));
    }

    private function runMigration(): void
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3007::class, $migration);
        $migration->up('update');

        foreach ($migration->getSql() as $sql) {
            $this->connection()->executeStatement($sql);
        }
    }

    private function getLocaleId(string $locale): int
    {
        return (int) $this->connection()->fetchOne('SELECT id FROM s_core_locales WHERE locale = ?', [$locale]);
    }

    private function setSnippet(string $namespace, string $name, int $localeId, string $value, int $dirty): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)
             VALUES (:namespace, 1, :localeId, :name, :value, NOW(), NOW(), :dirty)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), dirty = VALUES(dirty)',
            ['namespace' => $namespace, 'localeId' => $localeId, 'name' => $name, 'value' => $value, 'dirty' => $dirty]
        );
    }

    private function getSnippet(string $namespace, string $name, int $localeId): string
    {
        return (string) $this->connection()->fetchOne(
            'SELECT `value` FROM s_core_snippets WHERE `namespace` = ? AND shopID = 1 AND localeID = ? AND `name` = ?',
            [$namespace, $localeId, $name]
        );
    }

    private function setElementTranslation(string $element, int $localeId, string $label): void
    {
        $elementId = (int) $this->connection()->fetchOne('SELECT id FROM s_core_config_elements WHERE `name` = ?', [$element]);
        static::assertGreaterThan(0, $elementId, $element);

        $this->connection()->executeStatement(
            'INSERT INTO s_core_config_element_translations (element_id, locale_id, label)
             VALUES (:elementId, :localeId, :label)
             ON DUPLICATE KEY UPDATE label = VALUES(label)',
            ['elementId' => $elementId, 'localeId' => $localeId, 'label' => $label]
        );
    }

    private function getElementTranslation(string $element, int $localeId): string
    {
        return (string) $this->connection()->fetchOne(
            'SELECT t.label FROM s_core_config_element_translations t
             JOIN s_core_config_elements e ON e.id = t.element_id
             WHERE e.`name` = ? AND t.locale_id = ?',
            [$element, $localeId]
        );
    }

    private function connection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
