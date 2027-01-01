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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Throwable;

/**
 * Calls the list actions of the backend like the Ext JS stores do: offset and limit as strings ("start", "limit",
 * "page"). Doctrine ORM 3 and DBAL 4 type setFirstResult()/setMaxResults() as int, so passing the request values on
 * directly fails in files with strict_types; the core casts them (the bridge of the query builders is for plugins,
 * CoreBridgeGuard fails these tests if the core uses it).
 */
class ListActionsWithStringPagingTest extends Enlight_Components_Test_Controller_TestCase
{
    use DatabaseTransactionBehaviour;

    public function setUp(): void
    {
        parent::setUp();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
    }

    /**
     * @return iterable<string, array{0: string, 1?: array<string, string>}>
     */
    public static function listActionProvider(): iterable
    {
        $actions = [
            // Application controllers (listAction of Shopware_Controllers_Backend_Application)
            'backend/CustomerStream/list' => [],
            'backend/CustomerQuickView/list' => [],
            'backend/Address/list' => ['customerId' => '1'],
            'backend/CustomFacet/list' => [],
            'backend/CustomSorting/list' => [],
            'backend/ProductStream/list' => [],
            'backend/Vote/list' => [],
            // Base stores
            'backend/Base/getTaxes' => [],
            'backend/Base/getPayments' => [],
            'backend/Base/getCustomerGroups' => [],
            'backend/Base/getCategories' => [],
            'backend/Base/getDispatches' => [],
            'backend/Base/getSuppliers' => [],
            'backend/Base/getPaymentStatus' => [],
            'backend/Base/getOrderStatus' => [],
            'backend/Base/getCountries' => [],
            'backend/Base/getArticles' => [],
            'backend/Base/getVariants' => [],
            'backend/Base/getUsers' => [],
            'backend/Base/getShops' => [],
            'backend/Base/getShopsWithThemes' => [],
            'backend/Base/getCurrencies' => [],
            'backend/Base/getLocales' => [],
            'backend/Base/getCountryAreas' => [],
            'backend/Base/getCountryStates' => [],
            'backend/Base/getDocTypes' => [],
            'backend/Base/getLandingPages' => [],
            'backend/Base/getBlogs' => [],
            'backend/Base/getStatics' => [],
            // Modules
            'backend/Order/getList' => [],
            'backend/Order/getStatusHistory' => ['orderID' => '15'],
            'backend/Order/getPartners' => [],
            'backend/CanceledOrder/getOrder' => [],
            'backend/Customer/getOrders' => ['customerID' => '1'],
            'backend/OrderProductSearch/getProductVariants' => ['orderId' => '15'],
            'backend/ProductStream/loadSelectedProducts' => ['streamId' => '1'],
            'backend/Log/getLogs' => [],
            'backend/Banner/getList' => ['categoryId' => '3'],
            'backend/Blog/getBlogComments' => ['blogID' => '3'],
            'backend/Category/getArticles' => ['categoryId' => '3'],
            'backend/Category/getCategoryArticles' => ['categoryId' => '3'],
            'backend/Emotion/list' => [],
            'backend/Form/getForms' => [],
            'backend/MediaManager/getAlbumMedia' => ['albumID' => '-1'],
            'backend/NewsletterManager/getNewsletterGroups' => [],
            'backend/NewsletterManager/getGroups' => [],
            'backend/NewsletterManager/listRecipients' => [],
            'backend/NewsletterManager/listSender' => [],
            'backend/NewsletterManager/listNewsletters' => [],
            'backend/Partner/getList' => [],
            'backend/Premium/getPremiumArticles' => [],
            'backend/ProductFeed/getFeeds' => [],
            'backend/ProductFeed/getSuppliers' => [],
            'backend/ProductFeed/getArticles' => [],
            'backend/Property/getSets' => [],
            'backend/Property/getGroups' => [],
            'backend/Search/search' => ['entity' => 'Shopware\\Models\\Article\\Article', 'query' => 'Sasse'],
            'backend/Shipping/getList' => [],
            'backend/Shipping/getPayments' => [],
            'backend/Shipping/getCountries' => [],
            'backend/Shipping/getHolidays' => [],
            'backend/Shipping/getShippingCosts' => ['dispatchId' => '9'],
            'backend/Snippet/getSnippets' => [],
            'backend/Supplier/getSuppliers' => [],
            'backend/UserManager/getUsers' => [],
            'backend/UserManager/getRoles' => [],
            'backend/Voucher/getVoucher' => [],
            'backend/Voucher/getVoucherCodes' => ['voucherID' => '1'],
            'backend/Analytics/getVisitors' => [],
            'backend/Analytics/getCustomers' => [],
            'backend/Analytics/getSearchTerms' => [],
        ];

        foreach ($actions as $uri => $params) {
            yield $uri => [$uri, $params];
        }
    }

    /**
     * @param array<string, string> $params
     */
    #[DataProvider('listActionProvider')]
    public function testListActionAcceptsStringOffsetAndLimit(string $uri, array $params = []): void
    {
        $this->Request()->setMethod('GET');
        // Request parameters are always strings, like the paging parameters of the Ext JS stores.
        $this->Request()->setQuery(['page' => '2', 'start' => '1', 'limit' => '2'] + $params);

        // Other tests may have taken the controller from the container and left it initialized; dispatch a fresh one.
        [$module, $controller] = explode('/', $uri);
        $serviceId = strtolower('shopware_controllers_' . $module . '_' . $controller);
        if (Shopware()->Container()->initialized($serviceId)) {
            Shopware()->Container()->reset($serviceId);
        }

        $this->dispatch($uri);

        $exceptions = array_map(
            static fn (Throwable $e): string => \get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(),
            $this->Response()->getException()
        );
        static::assertSame([], $exceptions);
        static::assertNotSame(500, $this->Response()->getHttpResponseCode());

        $assign = $this->View()->getAssign();
        if (\array_key_exists('success', $assign)) {
            static::assertTrue($assign['success'], (string) json_encode($assign));
        }
    }

    /**
     * Shipping methods, payments and countries of a shipping method go through their own query of the repository.
     */
    public function testListsOfShippingMethodsAreSorted(): void
    {
        foreach (['ASC' => 'sort', 'DESC' => 'rsort'] as $direction => $function) {
            $this->reset();
            $this->setUpAccess();
            $this->Request()->setMethod('GET');
            $this->Request()->setQuery(['start' => '0', 'limit' => '300', 'sort' => (string) json_encode([
                ['property' => 'iso', 'direction' => $direction],
                ['property' => 'iso, countries.id', 'direction' => 'ASC'],
                ['property' => 'id', 'direction' => 'ASC, 1'],
            ])]);
            $this->dispatch('backend/Shipping/getCountries');
            $codes = array_column($this->View()->getAssign('data'), 'iso');
            $expected = $codes;
            $function($expected);
            static::assertGreaterThan(1, \count($codes));
            static::assertSame($expected, $codes);
        }
    }

    /**
     * The query builder would take a text as an expression.
     */
    public function testSortingIsOnlyUsedAsAList(): void
    {
        foreach (['"payment.name"', 'null', '1', ''] as $sort) {
            $this->reset();
            $this->setUpAccess();
            $this->Request()->setMethod('GET');
            $this->Request()->setQuery(['sort' => $sort]);
            $this->dispatch('backend/Base/getPayments');
            static::assertSame([], $this->Request()->getParam('sort'));
            static::assertTrue($this->View()->getAssign('success'));
            static::assertNotEmpty($this->View()->getAssign('data'));
        }
    }

    private function setUpAccess(): void
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
    }
}
