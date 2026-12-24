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
use Migrations_Migration3009;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3009Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3009;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // Migrations are not part of the autoloader
        require_once __DIR__ . '/../../../../_sql/migrations/3009-store-disabled-cleanup.php';
    }

    public function testNewSnippetsExistInGermanAndEnglish(): void
    {
        foreach (Migrations_Migration3009::NEW_SNIPPETS as [$namespace, $name, $german, $english]) {
            static::assertSame($german, $this->getSnippet($namespace, $name, 'de_DE'), $name);
            static::assertSame($english, $this->getSnippet($namespace, $name, 'en_GB'), $name);
        }
    }

    public function testStoreTeaserMenuEntriesAreHidden(): void
    {
        foreach (Migrations_Migration3009::HIDDEN_MENU_ENTRIES as [$name, $controller, $action]) {
            $active = $this->getConnection()->fetchOne(
                'SELECT active FROM s_core_menu WHERE `name` = ? AND controller = ? AND `action` = ?',
                [$name, $controller, $action]
            );
            static::assertNotSame(1, (int) $active, $name);
        }

        static::assertSame(1, (int) $this->getConnection()->fetchOne(
            "SELECT active FROM s_core_menu WHERE controller = 'PluginManager' AND `action` = 'Index'"
        ), 'The plugin manager itself stays in the menu.');
    }

    public function testMigrationChangesOnlyDeliveredValues(): void
    {
        $connection = $this->getConnection();

        // delivered state before the migration
        $connection->executeStatement("UPDATE s_core_menu SET active = 1 WHERE controller = 'PluginManager' AND `action` IN ('PremiumPlugins', 'ImportExport')");
        $connection->executeStatement(
            "INSERT INTO s_core_menu (parent, `name`, onclick, class, position, active, pluginID, controller, shortcut, `action`)
             VALUES (NULL, 'Import/Export', NULL, 'sprite-test', 0, 1, NULL, 'SwagImportExport', NULL, 'Index')"
        );
        $connection->executeStatement("UPDATE s_core_snippets SET `value` = 'Prüfe Shopware Store...', dirty = 0 WHERE `namespace` = 'backend/plugin_manager/translation' AND `name` = 'checking_sbp' AND localeID = (SELECT id FROM s_core_locales WHERE locale = 'de_DE')");
        $connection->executeStatement("UPDATE s_core_snippets SET `value` = 'Own text', dirty = 1 WHERE `namespace` = 'backend/plugin_manager/translation' AND `name` = 'checking_sbp' AND localeID = (SELECT id FROM s_core_locales WHERE locale = 'en_GB')");
        $connection->executeStatement("DELETE FROM s_core_snippets WHERE `namespace` = 'backend/plugin_manager/translation' AND `name` = 'nuevo5_store/coming_soon_title'");
        $connection->executeStatement(
            "INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)
             SELECT 'backend/plugin_manager/translation', 1, id, 'nuevo5_store/coming_soon_title', 'Our own store', NOW(), NOW(), 1 FROM s_core_locales WHERE locale = 'en_GB'"
        );
        $connection->executeStatement("INSERT IGNORE INTO s_core_config_forms (parent_id, `name`, label, description, position, plugin_id) VALUES (NULL, 'CoreLicense', 'Shopware-Lizenz', NULL, 0, NULL)");
        $connection->executeStatement("DELETE FROM s_core_config_elements WHERE `name` = 'updateWizardStarted'");

        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3009::class, $migration);
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $connection->executeStatement($sql);
        }

        static::assertSame(0, (int) $connection->fetchOne("SELECT active FROM s_core_menu WHERE controller = 'PluginManager' AND `action` = 'PremiumPlugins'"));
        static::assertSame(0, (int) $connection->fetchOne("SELECT active FROM s_core_menu WHERE controller = 'PluginManager' AND `action` = 'ImportExport'"));
        static::assertSame(1, (int) $connection->fetchOne("SELECT active FROM s_core_menu WHERE controller = 'SwagImportExport' AND `name` = 'Import/Export'"));

        static::assertSame('Plugin Manager wird geladen ...', $this->getSnippet('backend/plugin_manager/translation', 'checking_sbp', 'de_DE'));
        static::assertSame('Own text', $this->getSnippet('backend/plugin_manager/translation', 'checking_sbp', 'en_GB'));
        static::assertSame('Our own store', $this->getSnippet('backend/plugin_manager/translation', 'nuevo5_store/coming_soon_title', 'en_GB'));
        static::assertSame('nuevo5-Store folgt bald', $this->getSnippet('backend/plugin_manager/translation', 'nuevo5_store/coming_soon_title', 'de_DE'));

        static::assertFalse($connection->fetchOne("SELECT id FROM s_core_config_forms WHERE `name` = 'CoreLicense'"));
        static::assertSame('b:1;', $connection->fetchOne("SELECT `value` FROM s_core_config_elements WHERE `name` = 'updateWizardStarted'"));
    }

    private function getSnippet(string $namespace, string $name, string $locale): ?string
    {
        $value = $this->getConnection()->fetchOne(
            'SELECT s.`value` FROM s_core_snippets s JOIN s_core_locales l ON l.id = s.localeID
             WHERE s.`namespace` = ? AND s.`name` = ? AND s.shopID = 1 AND l.locale = ?',
            [$namespace, $name, $locale]
        );

        return $value === false ? null : (string) $value;
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
