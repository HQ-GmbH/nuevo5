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

use Migrations_Migration3180;
use Nuevo5\AdminApi\ImportExport\ImportExportSettings;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3180Test extends TestCase
{
    use ContainerTrait;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3180-article-import-export.php';
    }

    public function testRunTablesKnowTheTypeAndTheRowsOfAnImport(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $columns = static fn (string $table): array => array_map('strval', $connection->fetchFirstColumn(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        ));

        static::assertContains('type', $columns('s_nuevo5_article_mass_edit_runs'));
        static::assertSame([], array_values(array_diff(['data', 'plan', 'result', 'main_number'], $columns('s_nuevo5_article_mass_edit_items'))));
        static::assertSame(
            [],
            array_values(array_diff(['id', 'name', 'mapping', 'options', 'user_name', 'created_at', 'changed_at'], $columns('s_nuevo5_article_import_templates')))
        );
        $default = (string) $connection->fetchOne(
            "SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_article_mass_edit_runs' AND COLUMN_NAME = 'type'"
        );
        // MySQL answers mass_edit, MariaDB 'mass_edit'
        static::assertSame('mass_edit', trim($default, "'"), 'existing runs of the mass editing keep their type');
    }

    public function testPrivilegesWithRequirements(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $required = $connection->fetchAllAssociative(
            "SELECT p.name AS privilege, rr.name AS resource, rp.name AS required
             FROM s_core_acl_privileges p
             INNER JOIN s_core_acl_resources r ON r.id = p.resourceID AND r.name = 'articlelist'
             INNER JOIN s_core_acl_privilege_requirements q ON q.privilege_id = p.id
             INNER JOIN s_core_acl_privileges rp ON rp.id = q.required_privilege_id
             INNER JOIN s_core_acl_resources rr ON rr.id = rp.resourceID
             WHERE p.name IN ('import', 'export') ORDER BY p.name, rr.name, rp.name"
        );

        static::assertSame([
            ['privilege' => 'export', 'resource' => 'articlelist', 'required' => 'read'],
            ['privilege' => 'import', 'resource' => 'article', 'required' => 'save'],
            ['privilege' => 'import', 'resource' => 'articlelist', 'required' => 'read'],
        ], $required);
    }

    public function testSettingsWithDefaults(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $elements = $connection->fetchAllKeyValue(
            "SELECT e.name, e.value FROM s_core_config_elements e INNER JOIN s_core_config_forms f ON f.id = e.form_id
             WHERE f.name = 'Nuevo5ArticleImportExport' ORDER BY e.position"
        );

        $expected = [];
        foreach (ImportExportSettings::LIMITS as $name => [$default]) {
            $expected[$name] = serialize($default);
        }
        static::assertSame($expected, array_map('strval', array_intersect_key($elements, $expected)));
        static::assertSame(3, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM s_core_config_element_translations t
             INNER JOIN s_core_config_elements e ON e.id = t.element_id
             INNER JOIN s_core_locales l ON l.id = t.locale_id
             WHERE e.name IN (?, ?, ?) AND l.locale = 'en_GB'",
            array_keys(ImportExportSettings::LIMITS)
        ));
    }

    public function testLimitsOfTheMigrationAreThoseOfTheSettings(): void
    {
        // The migration keeps them as literals (the updater has no autoloader of the shop); read at runtime
        $settings = (new ReflectionClassConstant(Migrations_Migration3180::class, 'SETTINGS'))->getValue();
        static::assertIsArray($settings);
        $limits = [];
        foreach ($settings as $name => $setting) {
            static::assertIsArray($setting);
            $limits[$name] = \array_slice($setting, 0, 3);
        }

        static::assertSame(ImportExportSettings::LIMITS, $limits);
    }
}
