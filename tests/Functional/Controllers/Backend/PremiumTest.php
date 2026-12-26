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
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;

class PremiumTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;

    private $premiumData = [
        'orderNumber' => 'SW10003',
        'pseudoOrderNumber' => 'SW123',
        'startPrice' => 123,
        'shopId' => 1,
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
     * Tests the getPremiumArticlesAction()
     * to test if reading the articles is working
     * Additionally this method tests the search-function
     */
    public function testGetPremiumArticles()
    {
        /* @var \Enlight_Controller_Response_ResponseTestCase */
        $this->dispatch('backend/premium/getPremiumArticles');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('total', $jsonBody);
        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);

        // Testing the search-function
        $filter = [
            'filter' => json_encode([[
                'value' => 'test',
            ]]),
        ];
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($filter);
        $this->dispatch('backend/premium/getPremiumArticles');
        $jsonBody = $this->View()->getAssign();
        static::assertArrayHasKey('total', $jsonBody);
        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
    }

    /**
     * This test tests the creating of a new premium-article.
     * The response has to contain the id of the created article.
     * This function is called before testEditPremiumArticle and testDeletePremiumArticle
     *
     * @return string
     */
    public function testCreatePremiumArticle()
    {
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($this->premiumData);

        $this->dispatch('backend/premium/createPremiumArticle');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
        static::assertArrayHasKey('id', $jsonBody['data']);

        return $jsonBody['data']['id'];
    }

    /**
     * This test method tests the editing of
     * a premium-article.
     * The testCreatePremiumArticle method is called before.
     *
     * @param string $lastId The id of the last created article
     */
    #[Depends('testCreatePremiumArticle')]
    public function testEditPremiumArticle($lastId)
    {
        // Clear entitymanager to prevent weird 'model shop not persisted' errors.
        Shopware()->Models()->clear();

        $premiumData = $this->premiumData;
        $premiumData['pseudoOrderNumber'] = 'SW987';
        $premiumData['id'] = $lastId;

        $this->Request()->setMethod('POST');

        $this->Request()->setPost($premiumData);

        $this->dispatch('backend/premium/editPremiumArticle');

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
    }

    /**
     * This test-method tests the deleting of a premium-article.
     *
     * @param string $lastId
     */
    #[Depends('testCreatePremiumArticle')]
    public function testDeletePremiumArticle($lastId)
    {
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $lastId]);

        $this->dispatch('backend/premium/deletePremiumArticle');

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('success', $jsonBody);
    }

    public function testAnUnknownProductIsRefusedWithTheReason(): void
    {
        $result = $this->callBackend('premium/createPremiumArticle', ['orderNumber' => 'SW2001_test'] + $this->premiumData);
        static::assertFalse($result['success']);
        static::assertNotEmpty($result['errorMsg']);
        static::assertFalse(Shopware()->Db()->fetchOne("SELECT 1 FROM s_addon_premiums WHERE ordernumber = 'SW2001_test'"));
    }

    public function testDuplicatesAndUnknownIds(): void
    {
        $ids = [];
        // The second row of the same article must be found as well
        foreach ([2, 1] as $shopId) {
            Shopware()->Db()->insert('s_addon_premiums', ['startprice' => 10, 'ordernumber' => 'SW10239_reste', 'ordernumber_export' => 'x', 'subshopID' => $shopId]);
            $ids[$shopId] = Shopware()->Db()->lastInsertId();
        }
        Shopware()->Db()->insert('s_addon_premiums', ['startprice' => 10, 'ordernumber' => 'other_reste', 'ordernumber_export' => 'x', 'subshopID' => 1]);
        $other = Shopware()->Db()->lastInsertId();

        try {
            $data = ['orderNumber' => 'SW10239_reste', 'startPrice' => 5, 'shopId' => 1];
            static::assertFalse($this->callBackend('premium/createPremiumArticle', $data)['success']);
            $result = $this->callBackend('premium/editPremiumArticle', ['id' => $other] + $data);
            static::assertFalse($result['success']);
            static::assertNotEmpty($result['errorMsg']);
            static::assertFalse($this->callBackend('premium/editPremiumArticle', ['id' => 99999999] + $data)['success']);
            static::assertFalse($this->callBackend('premium/deletePremiumArticle', ['id' => 99999999])['success']);
            static::assertTrue($this->callBackend('premium/deletePremiumArticle', [['id' => $ids[1]], ['id' => 99999999]])['success']);
            static::assertFalse(Shopware()->Db()->fetchOne('SELECT 1 FROM s_addon_premiums WHERE id = ?', [$ids[1]]));
        } finally {
            Shopware()->Db()->query("DELETE FROM s_addon_premiums WHERE ordernumber IN ('SW10239_reste', 'other_reste')");
        }
    }
}
