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
use Migrations_Migration3194;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3194Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3194;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3194-input-error-color-contrast.php';
    }

    public function testDefaultOfResponsiveIsTheNewValue(): void
    {
        $theme = file_get_contents(__DIR__ . '/../../../../themes/Frontend/Responsive/Theme.php');
        static::assertIsString($theme);
        static::assertStringContainsString("'input-error-color' => '" . Migrations_Migration3194::NEW_VALUE . "'", $theme);
    }

    public function testChangesOnlyDeliveredValuesOfThemesOtherThanNuevo5(): void
    {
        $connection = $this->getConnection();
        $shopId = (int) $connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $responsive = $this->createElement('Responsive');
        // Own value of the shop owner, in a further theme that inherits from Responsive.
        $responsiveOwn = $this->createElement('N5ContrastTest');
        $nuevo5 = $this->createElement('Nuevo5');
        $connection->insert('s_core_templates_config_values', ['element_id' => $responsive, 'shop_id' => $shopId, 'value' => serialize(Migrations_Migration3194::DELIVERED)]);
        $connection->insert('s_core_templates_config_values', ['element_id' => $responsiveOwn, 'shop_id' => $shopId, 'value' => serialize('#990000')]);
        $connection->insert('s_core_templates_config_values', ['element_id' => $nuevo5, 'shop_id' => $shopId, 'value' => serialize(Migrations_Migration3194::DELIVERED)]);

        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3194::class, $migration);
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $connection->executeStatement($sql);
        }

        static::assertSame(Migrations_Migration3194::NEW_VALUE, $this->value($responsive));
        static::assertSame(Migrations_Migration3194::NEW_VALUE, $this->defaultValue($responsive));
        static::assertSame('#990000', $this->value($responsiveOwn));
        static::assertSame(Migrations_Migration3194::DELIVERED, $this->value($nuevo5));
        static::assertSame(Migrations_Migration3194::DELIVERED, $this->defaultValue($nuevo5));
    }

    /**
     * Element "input-error-color" with the delivered default for the theme with the directory name $template (created
     * if missing). An existing element is replaced, so the test does not depend on the state of the installed themes.
     */
    private function createElement(string $template): int
    {
        $connection = $this->getConnection();
        $templateId = $connection->fetchOne('SELECT id FROM s_core_templates WHERE template = ?', [$template]);
        if ($templateId === false) {
            $connection->insert('s_core_templates', [
                'template' => $template,
                'name' => $template,
                'version' => 3,
                'esi' => 1,
                'style_support' => 1,
                'emotion' => 1,
            ]);
            $templateId = $connection->lastInsertId();
        }
        $templateId = (int) $templateId;
        $connection->executeStatement(
            'DELETE FROM s_core_templates_config_elements WHERE template_id = ? AND `name` = ?',
            [$templateId, 'input-error-color']
        );
        $connection->insert('s_core_templates_config_elements', [
            'template_id' => $templateId,
            'type' => 'theme-color-picker',
            'name' => 'input-error-color',
            'container_id' => 0,
            'default_value' => serialize(Migrations_Migration3194::DELIVERED),
            'position' => 0,
            'support_text' => '',
            'allow_blank' => 1,
            'less_compatible' => 1,
        ]);

        return (int) $connection->lastInsertId();
    }

    private function value(int $elementId): mixed
    {
        $value = $this->getConnection()->fetchOne(
            'SELECT `value` FROM s_core_templates_config_values WHERE element_id = ?',
            [$elementId]
        );
        static::assertIsString($value);

        return unserialize($value);
    }

    private function defaultValue(int $elementId): mixed
    {
        $value = $this->getConnection()->fetchOne(
            'SELECT default_value FROM s_core_templates_config_elements WHERE id = ?',
            [$elementId]
        );
        static::assertIsString($value);

        return unserialize($value);
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
