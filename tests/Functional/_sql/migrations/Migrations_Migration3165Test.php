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
use Migrations_Migration3165;
use Nuevo5\Components\EInvoice\PaymentMeans;
use Nuevo5\Components\EInvoice\PaymentMeansResolver;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3165Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3165-e-invoice-payment-means.php';
    }

    public function testFreeTextFieldOfThePaymentMethodsIsASelectionOfTheSupportedCodes(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');

        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_core_paymentmeans_attributes' AND COLUMN_NAME = ?",
            [Migrations_Migration3165::COLUMN]
        ));
        $config = $connection->fetchAssociative(
            "SELECT column_type, display_in_backend, label, array_store FROM s_attribute_configuration WHERE table_name = 's_core_paymentmeans_attributes' AND column_name = ?",
            [Migrations_Migration3165::COLUMN]
        );
        static::assertIsArray($config);
        static::assertSame('combobox', $config['column_type']);
        static::assertSame(1, (int) $config['display_in_backend']);
        static::assertSame('E-Rechnung: Zahlungsart (BT-81)', $config['label']);
        $store = json_decode((string) $config['array_store'], true);
        static::assertIsArray($store);
        $keys = array_column($store, 'key');
        sort($keys);
        $supported = PaymentMeans::SUPPORTED;
        sort($supported);
        static::assertSame($supported, $keys, 'the selection offers exactly the supported codes');
    }

    /**
     * The demo data empty s_core_paymentmeans_attributes after the migrations, so up() runs here again on payment
     * methods without a row: the defaults are written, values set before are kept.
     */
    public function testDefaultsAreTheDefaultsOfTheResolver(): void
    {
        // The migration keeps them as literals (the updater has no autoloader of the shop)
        // Read at runtime: both constants are literals, a static comparison would be decided by the analysis
        static::assertSame(PaymentMeansResolver::DEFAULT_CODES, (new ReflectionClassConstant(Migrations_Migration3165::class, 'DEFAULTS'))->getValue());
    }

    public function testDefaultsForThePaymentMethodsOfTheCore(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $ids = $connection->fetchAllKeyValue("SELECT name, id FROM s_core_paymentmeans WHERE name IN ('sepa', 'cash', 'invoice')");
        static::assertCount(3, $ids);

        $connection->executeStatement('DELETE FROM s_core_paymentmeans_attributes WHERE paymentmeanID IN (?, ?, ?)', array_values(array_map('intval', $ids)));
        $connection->insert('s_core_paymentmeans_attributes', ['paymentmeanID' => (int) $ids['invoice'], PaymentMeansResolver::ATTRIBUTE => PaymentMeans::ONLINE_PAYMENT_SERVICE]);

        $migration = $this->getMigration($this->createPDOConnection(), 3165);
        static::assertInstanceOf(Migrations_Migration3165::class, $migration);
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $connection->executeStatement($sql);
        }

        $codes = $connection->fetchAllKeyValue(
            'SELECT p.name, a.' . PaymentMeansResolver::ATTRIBUTE . " FROM s_core_paymentmeans p
             JOIN s_core_paymentmeans_attributes a ON a.paymentmeanID = p.id WHERE p.name IN ('sepa', 'cash', 'invoice')"
        );
        ksort($codes);

        static::assertSame(
            ['cash' => PaymentMeans::IN_CASH, 'invoice' => PaymentMeans::ONLINE_PAYMENT_SERVICE, 'sepa' => PaymentMeans::SEPA_DIRECT_DEBIT],
            array_map('strval', $codes),
            'defaults written, the value set before is kept'
        );
        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM s_attribute_configuration WHERE table_name = 's_core_paymentmeans_attributes' AND column_name = ?",
            [PaymentMeansResolver::ATTRIBUTE]
        ), 'running up() again adds no second free text field');
    }

    public function testCreditorIdSettingAndNoTextFieldForPaymentMethods(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');

        static::assertSame('s:0:"";', $connection->fetchOne("SELECT value FROM s_core_config_elements WHERE name = 'nuevo5EInvoiceCreditorId'"));
        static::assertFalse($connection->fetchOne("SELECT 1 FROM s_core_config_elements WHERE name = 'nuevo5EInvoicePaymentMeans'"));
    }
}
