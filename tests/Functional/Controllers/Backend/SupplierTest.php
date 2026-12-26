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
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use Enlight_Components_Test_Controller_TestCase;
use Exception;
use PHPUnit\Framework\Attributes\Depends;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;

class SupplierTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;

    /**
     * Supplier dummy data
     *
     * @var array
     */
    private $supplierData = [
        'name' => '__supplierTest',
        'link' => 'www.example.com',
        'description' => 'Test Supplier added by <a href="http://www.phpunit.de">unit test.</a>',
        'image' => 'media/image/testImage.jpg',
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

    public function testAcceptsOnlyLinksToPages(): void
    {
        $connection = Shopware()->Container()->get('dbal_connection');
        $old = 'javascript:void(0)';
        $connection->insert('s_articles_supplier', ['name' => 'n5 link', 'link' => $old, 'img' => '', 'description' => '', 'changed' => '2026-12-25 10:00:00']);
        $id = (int) $connection->lastInsertId();
        try {
            foreach ([
                $old => true, 'https://example.org/a?b=1:2' => true, 'www.example.org' => true, 'www.example.org:8080/a' => true, '' => true, '/a:b' => true,
                'java' . "\n" . 'script:void(1)' => false, 'data:text/html,x' => false, 'file:///x' => false, 'mailto:a@example.org' => false,
                'java&#115;cript:void(1)' => false, 'javascript&colon;void(1)' => false, 'shopware.php?a=1&b=2' => true,
            ] as $link => $isAccepted) {
                $this->reset();
                Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
                Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
                $this->Request()->setMethod('POST');
                $this->Request()->setPost(['id' => $id, 'name' => 'n5 link', 'link' => $link]);
                $this->dispatch('backend/supplier/updateSupplier');
                static::assertSame($isAccepted, $this->View()->getAssign('success'), $link);
                static::assertSame($isAccepted, $link === $connection->fetchOne('SELECT link FROM s_articles_supplier WHERE id = ?', [$id]), $link);
            }
        } finally {
            $connection->delete('s_articles_supplier', ['id' => $id]);
            Shopware()->Models()->clear();
        }
    }

    /**
     * Test Method to test
     *
     * a) can this action be dispatched
     * b) is the answer encapsulated in a JSON header
     */
    public function testGetSuppliers()
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        /* @var \Enlight_Controller_Response_ResponseTestCase */
        $this->dispatch('backend/supplier/getSuppliers');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('total', $jsonBody);
        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
    }

    /**
     * Method to test: adding a supplier to the db
     * This method has to be called before the delete test
     *
     * @return array
     */
    public function testAddSupplier()
    {
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($this->supplierData);
        $this->dispatch('backend/supplier/createSupplier');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);

        return $jsonBody['data'];
    }

    /**
     * @param array $lastSupplier
     *
     * @return array
     */
    #[Depends('testAddSupplier')]
    public function testUpdateSupplier($lastSupplier)
    {
        foreach ($lastSupplier as $key => $value) {
            if (!\is_null($value)) {
                $supplier[$key] = $value;
            }
        }
        $supplier['name'] = '___testSupplier_UPDATE';

        $this->Request()->setMethod('POST');

        $this->Request()->setPost($supplier);
        $this->dispatch('backend/supplier/updateSupplier');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);

        return $jsonBody['data'];
    }

    /**
     * Tests if the supplier can be removed from the database
     * The lastId is the id from the last add test
     */
    #[Depends('testUpdateSupplier')]
    public function testDeleteSupplier(array $lastSupplier)
    {
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $lastSupplier['id']]);
        $this->dispatch('backend/supplier/deleteSupplier');
        static::assertTrue($this->View()->success);
    }

    /**
     * Test if getSuppliers will also assign true when no suppliers have been found
     *
     * @throws Exception
     */
    public function testGetZeroSuppliers(): void
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        $this->Request()->setMethod('GET');
        $filter = json_encode([
            'property' => 'name',
            'value' => 'thismanufacturerdoesnotexist',
            'operator' => null,
            'expression' => null,
        ]);
        $query_params = urlencode(sprintf('[%s]', $filter));
        $this->dispatch('backend/supplier/getSuppliers?filter=' . $query_params);
        static::assertTrue($this->View()->getAssign('success'));

        $jsonBody = $this->View()->getAssign();
        static::assertArrayHasKey('total', $jsonBody);
        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
    }

    public function testUsedAndUnknownSuppliers(): void
    {
        $id = (int) Shopware()->Db()->fetchOne('SELECT supplierID FROM s_articles WHERE supplierID > 0 LIMIT 1');

        $used = $this->callBackend('supplier/deleteSupplier', ['id' => $id]);
        static::assertFalse($used['success']);
        static::assertNotEmpty($used['message']);
        static::assertNotFalse(Shopware()->Db()->fetchOne('SELECT 1 FROM s_articles_supplier WHERE id = ?', [$id]));

        $unknown = $this->callBackend('supplier/deleteSupplier', ['id' => 99999999]);
        static::assertFalse($unknown['success']);
        static::assertNotSame($used['message'], $unknown['message']);
    }
}
