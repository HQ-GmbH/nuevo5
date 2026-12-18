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

use Nuevo5\Components\EInvoice\EInvoiceSettings;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3030Test extends TestCase
{
    use ContainerTrait;

    public function testSettingsFormHasAllElementsAndIsDisabledByDefault(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $rows = $connection->fetchAllKeyValue(
            "SELECT e.name, e.value FROM s_core_config_elements e
             JOIN s_core_config_forms f ON f.id = e.form_id
             JOIN s_core_config_forms parent ON parent.id = f.parent_id
             WHERE f.name = 'Nuevo5EInvoice' AND parent.name = 'Base'"
        );

        static::assertSame(array_values(EInvoiceSettings::ELEMENTS), array_values(array_intersect(array_values(EInvoiceSettings::ELEMENTS), array_keys($rows))));
        static::assertSame('b:0;', $rows['nuevo5EInvoiceActive']);
        static::assertSame('s:9:"xrechnung";', $rows['nuevo5EInvoiceFormat']);
        static::assertSame('b:1;', $rows['nuevo5EInvoiceCompaniesOnly']);

        $translated = (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM s_core_config_element_translations t
             JOIN s_core_config_elements e ON e.id = t.element_id
             JOIN s_core_locales l ON l.id = t.locale_id AND l.locale = 'en_GB'
             WHERE e.name LIKE 'nuevo5EInvoice%'"
        );
        static::assertSame(\count(EInvoiceSettings::ELEMENTS), $translated);
    }

    public function testBuyerReferenceAttributeAndResultTableExist(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');

        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM s_attribute_configuration WHERE table_name = 's_user_attributes' AND column_name = 'nuevo5_buyer_reference' AND display_in_backend = 1"
        ));
        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_user_attributes' AND COLUMN_NAME = 'nuevo5_buyer_reference'"
        ));
        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_e_invoice'"
        ));
    }
}
