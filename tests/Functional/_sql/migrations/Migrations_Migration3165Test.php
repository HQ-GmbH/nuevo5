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

use Migrations_Migration3165;
use Nuevo5\Components\EInvoice\EInvoiceSettings;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3165Test extends TestCase
{
    use ContainerTrait;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3165-e-invoice-payment-means.php';
    }

    public function testPaymentMeansSettingsWithDefaultsForTheCorePaymentMethods(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $rows = $connection->fetchAllAssociativeIndexed(
            "SELECT e.name, e.value, e.type FROM s_core_config_elements e
             JOIN s_core_config_forms f ON f.id = e.form_id
             WHERE f.name = 'Nuevo5EInvoice' AND e.name IN ('nuevo5EInvoicePaymentMeans', 'nuevo5EInvoiceCreditorId')"
        );

        static::assertSame('textarea', $rows['nuevo5EInvoicePaymentMeans']['type'] ?? null);
        static::assertSame(serialize(Migrations_Migration3165::DEFAULT_PAYMENT_MEANS), $rows['nuevo5EInvoicePaymentMeans']['value'] ?? null);
        static::assertSame(
            EInvoiceSettings::DEFAULT_PAYMENT_MEANS,
            EInvoiceSettings::parsePaymentMeans(Migrations_Migration3165::DEFAULT_PAYMENT_MEANS),
            'the default of the setting and the default without setting are the same'
        );
        static::assertSame('s:0:"";', $rows['nuevo5EInvoiceCreditorId']['value'] ?? null);
    }
}
