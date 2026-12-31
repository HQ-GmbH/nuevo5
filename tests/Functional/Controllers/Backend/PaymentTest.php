<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;

class PaymentTest extends Enlight_Components_Test_Controller_TestCase
{
    private $testDataCreate = [
        'name' => 'New payment',
        'description' => 'New payment',
        'source' => 1,
        'template' => '',
        'class' => '',
        'table' => '',
        'hide' => 0,
        'additionaldescription' => '',
        'debitPercent' => 0,
        'surcharge' => 0,
        'surchargeString' => '',
        'position' => 0,
        'active' => 0,
        'esdActive' => 0,
        'embedIFrame' => '',
        'hideProspect' => '',
    ];

    /**
     * Standard set up for every test - just disable auth
     */
    public function setUp(): void
    {
        parent::setUp();

        // Disable auth and acl
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
    }

    /**
     * Tests the getPaymentsAction()
     * to test if reading the payments is working
     */
    public function testGetPayments()
    {
        /* @var \Enlight_Controller_Response_ResponseTestCase */
        $this->dispatch('backend/payment/getPayments');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
    }

    /**
     * Tests the getCountriesAction()
     * to test if reading the countries is working
     */
    public function testGetCountries()
    {
        /* @var \Enlight_Controller_Response_ResponseTestCase */
        $this->dispatch('backend/payment/getCountries');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
    }

    /**
     * Function to test creating a new payment
     */
    public function testCreatePayments()
    {
        Shopware()->Db()->exec('DELETE FROM s_core_paymentmeans WHERE name = "New payment"');

        $this->Request()->setMethod('POST');

        $this->Request()->setPost($this->testDataCreate);
        $this->dispatch('backend/payment/createPayments');

        static::assertTrue($this->View()->success);
        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);

        return $jsonBody['data'];
    }

    /**
     * The technical fields have a fixed format.
     */
    #[DataProvider('technicalFields')]
    public function testChecksTechnicalFields(string $field, string $value, bool $isValid): void
    {
        $connection = Shopware()->Container()->get('dbal_connection');
        $connection->beginTransaction();
        try {
            $this->Request()->setMethod('POST');
            $others = array_filter($this->testDataCreate, static fn (string $name): bool => strcasecmp($name, $field) !== 0, ARRAY_FILTER_USE_KEY);
            $this->Request()->setPost([$field => $value, 'name' => 'N5 technical fields'] + $others);
            $this->dispatch('backend/payment/createPayments');

            static::assertSame($isValid, $this->View()->getAssign('success'));
            static::assertSame($isValid ? 1 : 0, (int) $connection->fetchOne("SELECT COUNT(*) FROM s_core_paymentmeans WHERE name = 'N5 technical fields'"));
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function technicalFields(): iterable
    {
        yield 'table' => ['table', 's_acme_payment', true];
        yield 'invalid table' => ['table', 'not a table', false];
        yield 'invalid table in another spelling of the field' => ['Table', 'not a table', false];
        yield 'invalid class' => ['class', 'not a class', false];
        yield 'invalid template' => ['template', '../debit.tpl', false];
        yield 'page of the shop' => ['embedIFrame', 'engine/connectors/pay/form.php', true];
        yield 'page of a provider' => ['embedIFrame', 'https://pay.example/form', true];
        yield 'invalid page' => ['embedIFrame', 'other:page', false];
    }

    /**
     * Values a shop has stored already do not stop other changes.
     */
    public function testStoredTechnicalFieldsStaySavable(): void
    {
        $connection = Shopware()->Container()->get('dbal_connection');
        $connection->beginTransaction();
        try {
            $connection->insert('s_core_paymentmeans', [
                'name' => 'N5 old payment', 'description' => 'Old', 'template' => '', 'class' => 'old class', '`table`' => '', 'hide' => 0, 'additionaldescription' => '',
                'debit_percent' => 0, 'surcharge' => 0, 'surchargestring' => '', 'position' => 0, 'active' => 0, 'esdactive' => 0, 'embediframe' => '', 'hideprospect' => 0,
            ]);
            $id = (int) $connection->lastInsertId();
            $this->Request()->setMethod('POST');
            $this->Request()->setPost(['id' => $id, 'name' => 'N5 old payment', 'description' => 'New', 'class' => 'old class']);
            $this->dispatch('backend/payment/updatePayments');

            static::assertTrue($this->View()->getAssign('success'));
            static::assertSame('New', $connection->fetchOne('SELECT description FROM s_core_paymentmeans WHERE id = ?', [$id]));
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * Function to test updating a payment
     *
     * @param array $data Contains the data of the created payment
     */
    #[Depends('testCreatePayments')]
    public function testUpdatePayments($data)
    {
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $data['id'], 'name' => 'Neue Zahlungsart']);

        /* @var \Enlight_Controller_Response_ResponseTestCase */
        $this->dispatch('backend/payment/updatePayments');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
    }

    /**
     * Function to test deleting a payment
     *
     * @param array $data Contains the data of the created payment
     */
    #[Depends('testCreatePayments')]
    public function testDeletePayment($data)
    {
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $data['id']]);

        /* @var \Enlight_Controller_Response_ResponseTestCase */
        $this->dispatch('backend/payment/deletePayment');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('success', $jsonBody);
    }
}
