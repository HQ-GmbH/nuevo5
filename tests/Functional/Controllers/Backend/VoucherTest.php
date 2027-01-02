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
use PHPUnit\Framework\Attributes\Depends;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Voucher\Repository;
use Shopware\Models\Voucher\Voucher;

class VoucherTest extends Enlight_Components_Test_Controller_TestCase
{
    /**
     * @var Repository
     */
    protected $repository;

    /**
     * Voucher dummy data
     */
    private array $voucherData = [
        'description' => 'description',
        'minimumCharge' => '20',
        'modus' => '1',
        'numOrder' => '0',
        'voucherCode' => '',
        'numberOfUnits' => '50',
        'orderCode' => '65168phpunit',
        'percental' => '0',
        'taxConfig' => 'none',
        'shippingFree' => '',
        'customerGroup' => '',
        'restrictArticles' => '',
        'strict' => 0,
        'shopId' => 0,
        'bindToSupplier' => '',
        'validFrom' => null,
        'validTo' => null,
        'value' => '10',
    ];

    /**
     * @var ModelManager
     */
    private $manager;

    /**
     * Standard set up for every test - just disable auth
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->manager = Shopware()->Models();
        $this->repository = Shopware()->Models()->getRepository(Voucher::class);

        // Disable auth and acl
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
    }

    /**
     * test the voucher list
     */
    public function testGetVoucher()
    {
        // Delete old data
        $vouchers = $this->repository->findBy(['orderCode' => '65168phpunit']);
        foreach ($vouchers as $voucher) {
            $this->manager->remove($voucher);
        }
        $this->manager->flush();

        $voucher = $this->createDummy();

        $this->dispatch('backend/voucher/getVoucher?page=1&start=0&limit=2000');
        static::assertTrue($this->View()->success);
        $returnData = $this->View()->data;
        static::assertNotEmpty($returnData);
        static::assertGreaterThan(0, $this->View()->totalCount);
        $lastInsert = $returnData[\count($returnData) - 1];
        static::assertEquals($voucher->getId(), $lastInsert['id']);

        $this->manager->remove($voucher);
        $this->manager->flush();
    }

    public function testSearchStaysWithinTheVoucher(): void
    {
        $connection = $this->manager->getConnection();
        $connection->beginTransaction();
        try {
            $ids = [];
            foreach (['a' => 1, 'b' => 0, 'c' => 5] as $name => $modus) {
                $connection->insert('s_emarketing_vouchers', [
                    'description' => 'N5 ' . $name, 'vouchercode' => '', 'numberofunits' => 1, 'value' => 5, 'minimumcharge' => 0, 'shippingfree' => 0,
                    'ordercode' => 'n5-search-' . $name, 'modus' => $modus, 'percental' => 0, 'numorder' => 1, 'restrictarticles' => '', 'strict' => 0, 'taxconfig' => 'none',
                ]);
                $ids[$name] = (int) $connection->lastInsertId();
                $connection->insert('s_emarketing_voucher_codes', ['voucherID' => $ids[$name], 'code' => 'N5CODE' . $name, 'cashed' => 0]);
            }
            $customer = $connection->fetchAssociative('SELECT id, lastname FROM s_user WHERE lastname <> "" LIMIT 1');
            static::assertIsArray($customer);
            $connection->update('s_emarketing_voucher_codes', ['userID' => (int) $customer['id']], ['voucherID' => $ids['b']]);

            foreach (['N5CODE' => ['N5CODEa'], $customer['lastname'] => [], '' => ['N5CODEa']] as $filter => $expected) {
                $codes = $this->repository->getVoucherCodeListQuery($ids['a'], (string) $filter)->getArrayResult();
                static::assertSame($expected, array_column($codes, 'code'), (string) $filter);
            }

            // Other modes, e.g. of plugins, stay out of the list also when searching
            $this->reset();
            Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
            Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
            $this->Request()->setParam('filter', [['property' => 'filter', 'value' => 'N5 ']]);
            $this->Request()->setParam('limit', 20);
            $this->dispatch('backend/voucher/getVoucher');
            static::assertTrue($this->View()->getAssign('success'));
            static::assertEqualsCanonicalizing([$ids['a'], $ids['b']], array_map(intval(...), array_column($this->View()->getAssign('data'), 'id')));

            // Only known columns are used for the sorting
            foreach ([['description', 'DESC', ['N5 b', 'N5 a']], ['checkedIn', 'ASC', null], ['description, 1', 'DESC', null]] as [$property, $direction, $expected]) {
                $this->reset();
                Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
                Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
                $this->Request()->setParam('filter', [['property' => 'filter', 'value' => 'N5 ']]);
                $this->Request()->setParam('sort', [['property' => $property, 'direction' => $direction]]);
                $this->Request()->setParam('limit', 20);
                $this->dispatch('backend/voucher/getVoucher');
                $names = array_column($this->View()->getAssign('data'), 'description');
                static::assertCount(2, $names, $property);
                if ($expected !== null) {
                    static::assertSame($expected, $names);
                }
            }
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * test adding a voucher
     *
     * @return string The id to for the testUpdateVoucher Method
     */
    public function testAddVoucher()
    {
        $this->manager->getConnection()->executeStatement('DELETE FROM s_emarketing_vouchers WHERE ordercode = :code', [
            'code' => $this->voucherData['orderCode'],
        ]);

        $params = $this->voucherData;
        $this->Request()->setParams($params);
        $this->dispatch('backend/voucher/saveVoucher');
        static::assertTrue($this->View()->success);
        static::assertEquals($params['description'], $this->View()->data['description']);

        return $this->View()->data['id'];
    }

    /**
     * The classic module does not know the type
     */
    #[Depends('testAddVoucher')]
    public function testSavingKeepsTheType(string|int $id): void
    {
        $id = (int) $id;
        $connection = $this->manager->getConnection();
        $type = 'SELECT voucher_type FROM s_emarketing_vouchers WHERE id = ?';
        static::assertNull($connection->fetchOne($type, [$id]));
        $connection->update('s_emarketing_vouchers', ['voucher_type' => 'discount'], ['id' => $id]);
        $this->manager->clear();
        $this->Request()->setParams(['id' => $id, 'description' => 'N5'] + $this->voucherData);
        $this->dispatch('backend/voucher/saveVoucher');
        static::assertTrue($this->View()->getAssign('success'));
        static::assertSame(['N5', 'discount'], [$this->View()->getAssign('data')['description'], $connection->fetchOne($type, [$id])]);
        $connection->update('s_emarketing_vouchers', ['voucher_type' => null, 'description' => 'description'], ['id' => $id]);
        $this->manager->clear();
    }

    /**
     * the the getVoucherDetail Method
     *
     * @param string $id
     *
     * @return string the id to for the testUpdateVoucher Method
     */
    #[Depends('testAddVoucher')]
    public function testGetVoucherDetail($id)
    {
        $params['voucherID'] = $id;
        $this->Request()->setParams($params);
        $this->dispatch('backend/voucher/getVoucherDetail');
        static::assertTrue($this->View()->success);
        $returningData = $this->View()->data;
        $voucherData = $this->voucherData;
        static::assertEquals($voucherData['description'], $returningData['description']);
        static::assertEquals($voucherData['numberOfUnits'], $returningData['numberOfUnits']);
        static::assertEquals($voucherData['minimumCharge'], $returningData['minimumCharge']);
        static::assertEquals($voucherData['orderCode'], $returningData['orderCode']);
        static::assertEquals($voucherData['modus'], $returningData['modus']);
        static::assertEquals($voucherData['taxConfig'], $returningData['taxConfig']);

        return $id;
    }

    /**
     * test the voucherCode validation methods with the created voucher
     */
    #[Depends('testAddVoucher')]
    public function testValidateVoucherCode()
    {
        $params = [];
        $voucherModel = $this->createDummy(false);
        $voucherData = Shopware()->Models()->toArray($voucherModel);
        $params['value'] = $voucherData['voucherCode'];
        $params['param'] = $voucherData['id'];
        $this->Request()->setParams($params);
        $this->dispatch('backend/voucher/validateVoucherCode');

        static::assertEquals(1, $this->Response()->getBody());

        $this->Request()->clearParams();
        $this->Response()->clearBody();

        $params['value'] = $voucherData['voucherCode'];

        // Test with an unknown voucher id
        $params['param'] = 416531;
        $this->Request()->setParams($params);
        $this->dispatch('backend/voucher/validateVoucherCode');

        static::assertEmpty($this->Response()->getBody());
        $this->manager->remove($voucherModel);
        $this->manager->flush();
    }

    /**
     * Test the orderCode validation methods with the created voucher
     *
     * @param string $id
     */
    #[Depends('testAddVoucher')]
    public function testValidateOrderCode($id)
    {
        $params = [];
        $voucherData = $this->voucherData;
        $params['value'] = $voucherData['orderCode'];
        $params['param'] = $id;

        $this->Request()->setParams($params);
        $this->dispatch('backend/voucher/validateOrderCode');

        static::assertEquals(1, $this->Response()->getBody());

        $this->Request()->clearParams();
        $this->Response()->clearBody();

        $params['value'] = $voucherData['orderCode'];

        // Test with an unknown voucher id
        $params['param'] = 416531;
        $this->Request()->setParams($params);
        $this->dispatch('backend/voucher/validateOrderCode');
        static::assertEmpty($this->Response()->getBody());
    }

    /**
     * Test updating a voucher
     *
     * @param string $id
     */
    #[Depends('testGetVoucherDetail')]
    public function testUpdateVoucher($id)
    {
        $params = $this->voucherData;
        $params['id'] = $id;
        $params['description'] = 'description_update';
        $this->Request()->setParams($params);

        $this->dispatch('backend/voucher/saveVoucher');
        static::assertTrue($this->View()->success);
        static::assertEquals($params['description'], $this->View()->data['description']);

        return $id;
    }

    public function testCodesStayWhenTheVoucherIsSaved(): void
    {
        $connection = $this->manager->getConnection();
        $connection->beginTransaction();
        try {
            $voucher = $this->createDummy();
            $connection->insert('s_emarketing_voucher_codes', ['voucherID' => $voucher->getId(), 'code' => 'N5CODE', 'cashed' => 0]);
            $this->manager->clear();

            foreach (['codes', 'Codes'] as $field) {
                $this->Request()->setParams([
                    'id' => $voucher->getId(),
                    'description' => 'n5 ' . $field,
                    $field => [['code' => 'N5OTHER', 'cashed' => 0]],
                ] + $this->voucherData);
                $this->dispatch('backend/voucher/saveVoucher');
                static::assertTrue($this->View()->getAssign('success'));
                static::assertSame('n5 ' . $field, $this->View()->getAssign('data')['description']);
                static::assertSame(['N5CODE'], $connection->fetchFirstColumn('SELECT code FROM s_emarketing_voucher_codes WHERE voucherID = ?', [$voucher->getId()]));
                $this->Request()->clearParams();
            }
        } finally {
            $connection->rollBack();
            $this->manager->clear();
        }
    }

    /**
     * Test generating voucher codes
     *
     * @param string $id
     */
    #[Depends('testUpdateVoucher')]
    public function testGenerateVoucherCodes($id)
    {
        $voucherData = $this->voucherData;
        $params = [];
        $params['numberOfUnits'] = $voucherData['numberOfUnits'];
        $params['voucherId'] = (int) $id;
        $this->Request()->setParams($params);
        $this->dispatch('backend/voucher/createVoucherCodes');
        static::assertTrue($this->View()->success);

        return $id;
    }

    /**
     * Test the listing of the voucher codes
     *
     * @param string $id
     */
    #[Depends('testGenerateVoucherCodes')]
    public function testGetVoucherCodes($id)
    {
        $this->dispatch('backend/voucher/getVoucherCodes?voucherID=' . $id);
        static::assertTrue($this->View()->success);
        static::assertCount(50, $this->View()->data);

        return $id;
    }

    /**
     * Test the exportVoucherCode Method
     *
     * @param string $id
     */
    #[Depends('testGetVoucherCodes')]
    public function testExportVoucherCode($id)
    {
        $params = [];
        $params['voucherId'] = (int) $id;
        $this->Request()->setParams($params);
        $this->dispatch('backend/voucher/exportVoucherCode');
        $header = $this->Response()->getHeaders();

        $lastHeader = array_pop($header);
        static::assertEquals('Content-Disposition', $lastHeader['name']);
        static::assertEquals('attachment;filename=voucherCodes.csv', $lastHeader['value']);
        $body = $this->Response()->getBody();
        static::assertIsString($body);
        static::assertGreaterThan(1000, mb_strlen($body));

        return $id;
    }

    public function testExportVoucherWithoutCodes(): void
    {
        $this->Request()->setParams(['voucherId' => 0]);
        $this->dispatch('backend/voucher/exportVoucherCode');

        static::assertSame(200, $this->Response()->getHttpResponseCode());
        static::assertSame("\xEF\xBB\xBF", $this->Response()->getBody());
    }

    /**
     * Test the delete the voucher method
     *
     * @param string $id
     */
    #[Depends('testExportVoucherCode')]
    public function testDeleteVoucher($id)
    {
        $params = [];
        $params['id'] = (int) $id;
        $this->Request()->setParams($params);
        $this->dispatch('backend/voucher/deleteVoucher');
        static::assertTrue($this->View()->success);
        static::assertNull($this->repository->find($params['id']));
    }

    /**
     * Test getTaxConfiguration Method
     */
    public function testGetTaxConfiguration()
    {
        $this->dispatch('backend/voucher/getTaxConfiguration');
        static::assertTrue($this->View()->success);
        static::assertNotEmpty($this->View()->data);
    }

    /**
     * Creates the dummy voucher
     *
     * @param bool $individualMode
     *
     * @return Voucher
     */
    private function getDummyVoucher($individualMode = true)
    {
        $voucher = new Voucher();
        $voucherData = $this->voucherData;
        if (!$individualMode) {
            $voucherData['modus'] = 0;
            $voucherData['voucherCode'] = 'phpUnitVoucherCode';
        }
        $voucher->fromArray($voucherData);

        return $voucher;
    }

    /**
     * Helper method to create the dummy object
     *
     * @param bool $individualMode
     *
     * @return Voucher
     */
    private function createDummy($individualMode = true)
    {
        $voucher = $this->getDummyVoucher($individualMode);
        $this->manager->persist($voucher);
        $this->manager->flush();

        return $voucher;
    }
}
