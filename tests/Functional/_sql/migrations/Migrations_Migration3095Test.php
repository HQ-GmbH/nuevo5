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

use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3095Test extends TestCase
{
    use ContainerTrait;

    public function testNewSettingsAndDefaults(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $rows = $connection->fetchAllKeyValue(
            "SELECT e.name, e.value FROM s_core_config_elements e
             JOIN s_core_config_forms f ON f.id = e.form_id
             WHERE f.name = 'Nuevo5EInvoice' AND e.name IN ('nuevo5EInvoiceZugferdPdf', 'nuevo5EInvoiceReverseChargeTaxIds',
                 'nuevo5EInvoiceReverseChargeTaxFree', 'nuevo5EInvoiceReasonReverseCharge')"
        );

        static::assertSame('b:1;', $rows['nuevo5EInvoiceZugferdPdf'] ?? null);
        static::assertSame('a:0:{}', $rows['nuevo5EInvoiceReverseChargeTaxIds'] ?? null, 'reverse charge is off by default');
        static::assertSame('s:3:"off";', $rows['nuevo5EInvoiceReverseChargeTaxFree'] ?? null, 'reverse charge is off by default');
        static::assertSame(serialize('Steuerschuldnerschaft des Leistungsempfängers'), $rows['nuevo5EInvoiceReasonReverseCharge'] ?? null);
    }

    public function testResultColumnNumberRangeAndSnippets(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');

        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_e_invoice' AND COLUMN_NAME = 'pdf'"
        ));
        static::assertSame(1, (int) $connection->fetchOne("SELECT COUNT(*) FROM s_order_number WHERE name = 'doc_3'"));
        static::assertSame(2, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM s_core_snippets WHERE namespace = 'documents/index_sr' AND name = 'DocumentIndexCancelationOwnNumber' AND shopID = 1"
        ));
    }
}
