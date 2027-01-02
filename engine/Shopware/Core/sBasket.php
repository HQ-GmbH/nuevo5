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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\ParameterType;
use Nuevo5\Components\Dbal\GroupedResult;
use Nuevo5\Components\Dbal\MatchingRows;
use Nuevo5\Components\Order\DividedPrices;
use Nuevo5\Components\Template\StorefrontTexts;
use Nuevo5\Components\Voucher\VoucherType;
use Nuevo5\Math\Cents;
use Nuevo5\Math\CentSplit;
use Nuevo5\Math\Rounding;
use Shopware\Bundle\CartBundle\CartKey;
use Shopware\Bundle\CartBundle\CartPositionsMode;
use Shopware\Bundle\OrderBundle\Service\OrderListProductServiceInterface;
use Shopware\Bundle\StoreFrontBundle;
use Shopware\Bundle\StoreFrontBundle\Gateway\ListProductGatewayInterface;
use Shopware\Bundle\StoreFrontBundle\Service\AdditionalTextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ListProductServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Components\Cart\BasketHelperInterface;
use Shopware\Components\Cart\CartOrderNumberProviderInterface;
use Shopware\Components\Cart\Struct\CartItemStruct;
use Shopware\Components\Cart\Struct\DiscountContext;
use Shopware\Components\Random;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Shopware Class that handles cart operations
 *
 * @phpstan-type BasketArray array{content?:array<array<string, mixed>>, Amount?:string, AmountNet?:string, Quantity?:int, AmountNumeric?:float, AmountNetNumeric?:float, AmountWithTax?:string, AmountWithTaxNumeric?:float}
 */
class sBasket implements \Enlight_Hook
{
    /**
     * nuevo5: value of "sBasketVoucherRemovedInCart" if voucher and discounts were worth more than the products
     */
    public const VOUCHER_ABOVE_CART_VALUE = 'aboveCartValue';

    /**
     * Minimum order value of a premium in the currency of the customer (parameter: its factor), as in
     * sMarketing::sGetPremiums(). It is stored in the currency of its shop, for all shops in the one of the default shop.
     */
    private const PREMIUM_START_PRICE = 'COALESCE(premium.startprice * ? / NULLIF((
        SELECT currency.factor FROM s_core_shops shop
        INNER JOIN s_core_currencies currency ON currency.id = shop.currency_id
        WHERE (premium.subshopID = 0 AND shop.`default` = 1) OR shop.id = premium.subshopID LIMIT 1
    ), 0), 0)';

    /**
     * Pointer to sSystem object
     * Used for legacy purposes
     *
     * @var sSystem
     *
     * @deprecated
     */
    public $sSYSTEM;

    /**
     * Database connection which used for each database operation in this class.
     * Injected over the class constructor
     *
     * @var Enlight_Components_Db_Adapter_Pdo_Mysql
     */
    private $db;

    /**
     * Event manager which is used for the event system of shopware.
     * Injected over the class constructor
     *
     * @var Enlight_Event_EventManager
     */
    private $eventManager;

    /**
     * Shopware configuration object which used for
     * each config access in this class.
     * Injected over the class constructor
     *
     * @var Shopware_Components_Config
     */
    private $config;

    /**
     * Shopware session object.
     * Injected over the class constructor
     *
     * @var Enlight_Components_Session_Namespace
     */
    private $session;

    /**
     * Request wrapper object
     *
     * @var Enlight_Controller_Front
     */
    private $front;

    /**
     * The snippet manager
     *
     * @var Shopware_Components_Snippet_Manager
     */
    private $snippetManager;

    /**
     * Module manager for core class instances
     *
     * @var Shopware_Components_Modules
     */
    private $moduleManager;

    /**
     * @var ContextServiceInterface
     */
    private $contextService;

    /**
     * @var AdditionalTextServiceInterface
     */
    private $additionalTextService;

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var BasketHelperInterface
     */
    private $basketHelper;

    /**
     * @var bool
     */
    private $proportionalTaxCalculation;

    /**
     * @var StoreFrontBundle\Gateway\DBAL\FieldHelper
     */
    private $fieldHelper;

    /**
     * @var OrderListProductServiceInterface
     */
    private $orderListProductService;

    /**
     * @var CartOrderNumberProviderInterface
     */
    private $cartOrderNumberProvider;

    /**
     * @throws \Exception
     */
    public function __construct(
        ?Enlight_Components_Db_Adapter_Pdo_Mysql $db = null,
        ?Enlight_Event_EventManager $eventManager = null,
        ?Shopware_Components_Snippet_Manager $snippetManager = null,
        ?Shopware_Components_Config $config = null,
        ?Enlight_Components_Session_Namespace $session = null,
        ?Enlight_Controller_Front $front = null,
        ?Shopware_Components_Modules $moduleManager = null,
        ?sSystem $systemModule = null,
        ?ContextServiceInterface $contextService = null,
        ?AdditionalTextServiceInterface $additionalTextService = null
    ) {
        $this->db = $db ?: Shopware()->Db();
        $this->eventManager = $eventManager ?: Shopware()->Events();
        $this->snippetManager = $snippetManager ?: Shopware()->Snippets();
        $this->config = $config ?: Shopware()->Config();
        $this->session = $session ?: Shopware()->Session();
        $this->front = $front ?: Shopware()->Front();
        $this->moduleManager = $moduleManager ?: Shopware()->Modules();
        $this->sSYSTEM = $systemModule ?: Shopware()->System();

        $this->contextService = $contextService;
        $this->additionalTextService = $additionalTextService;
        $this->connection = Shopware()->Container()->get(Connection::class);

        if ($this->contextService === null) {
            $this->contextService = Shopware()->Container()->get(ContextServiceInterface::class);
        }

        if ($this->additionalTextService === null) {
            $this->additionalTextService = Shopware()->Container()->get(AdditionalTextServiceInterface::class);
        }

        if ($this->basketHelper === null) {
            $this->basketHelper = Shopware()->Container()->get(BasketHelperInterface::class);
        }

        $this->proportionalTaxCalculation = $this->config->get('proportionalTaxCalculation');
        $this->fieldHelper = Shopware()->Container()->get('shopware_storefront.field_helper_dbal');
        $this->cartOrderNumberProvider = Shopware()->Container()->get(CartOrderNumberProviderInterface::class);
        $this->orderListProductService = Shopware()->Container()->get(OrderListProductServiceInterface::class);
    }

    /**
     * Get total value of current user's cart
     * Used in multiple locations
     *
     * @return array Total amount of the user's cart
     */
    public function sGetAmount()
    {
        $result = $this->db->fetchRow(
            'SELECT SUM(quantity*(floor(price * 100 + .55)/100)) AS totalAmount
                FROM s_order_basket
                WHERE sessionID = ? GROUP BY sessionID',
            [$this->session->get('sessionId')]
        );

        return $result === false ? [] : $result;
    }

    /**
     * Get total value of current user's cart (only products)
     * Used only internally in sBasket
     *
     * @return array Total amount of the user's cart (only products)
     */
    public function sGetAmountArticles()
    {
        $queryBuilder = $this->connection->createQueryBuilder();

        $queryBuilder->select('SUM(b.quantity*(floor(b.price * 100 + .55)/100)) AS totalAmount')
            ->from('s_order_basket', 'b')
            ->where('sessionID = :sessionId')
            ->andWhere('modus = 0')
            ->groupBy('sessionID')
            ->setParameter('sessionId', $this->session->get('sessionId'));

        $this->eventManager->notify(
            'Shopware_Modules_Basket_GetAmountArticles_QueryBuilder',
            [
                'queryBuilder' => $queryBuilder,
            ]
        );

        $result = $queryBuilder->executeQuery()->fetchAssociative();

        return $result === false ? [] : $result;
    }

    /**
     * Check if all positions in cart are available
     * Used in CheckoutController
     *
     * @return array
     */
    public function sCheckBasketQuantities()
    {
        $result = $this->db->fetchAll(
            'SELECT (d.instock - b.quantity) as diffStock, b.ordernumber,
                d.laststock, IF(a.active=1, d.active, 0) as active
            FROM s_order_basket b
            LEFT JOIN s_articles_details d
              ON d.ordernumber = b.ordernumber
              AND d.articleID = b.articleID
            LEFT JOIN s_articles a
              ON a.id = d.articleID
            WHERE b.sessionID = ?
              AND b.modus = 0
            GROUP BY b.ordernumber',
            [$this->session->get('sessionId')]
        );
        $hideBasket = false;
        $products = [];
        foreach ($result as $product) {
            if (empty($product['active'])
                || (!empty($product['laststock']) && $product['diffStock'] < 0)
            ) {
                $hideBasket = true;
                $products[$product['ordernumber']]['OutOfStock'] = true;
            } else {
                $products[$product['ordernumber']]['OutOfStock'] = false;
            }
        }

        $products = $this->eventManager->filter('Shopware_Modules_Basket_CheckBasketQuantities_ProductsQuantity', $products, [
            'subject' => $this,
            'hideBasket' => $hideBasket,
        ]);

        return ['hideBasket' => $hideBasket, 'articles' => $products];
    }

    /**
     * Get cart amount for certain products / suppliers
     * Used only internally in sBasket
     *
     * @param array|null $articles Products numbers to filter
     * @param int        $supplier Supplier id to filter
     *
     * @return array Amount of products in current basket that match the current filter
     */
    public function sGetAmountRestrictedArticles($articles, $supplier)
    {
        if (!\is_array($articles) && empty($supplier)) {
            return $this->sGetAmountArticles();
        }

        $extraConditions = [];
        if (!empty($articles) && \is_array($articles)) {
            $extraConditions[] = $this->db->quoteInto('ordernumber IN (?) ', $articles);
        }
        if (!empty($supplier)) {
            $extraConditions[] = $this->db->quoteInto('s_articles.supplierID = ?', $supplier);
        }

        if (\count($extraConditions)) {
            $sqlExtra = ' AND ( ' . implode(' OR ', $extraConditions) . ' ) ';
        } else {
            $sqlExtra = '';
        }

        $result = $this->db->fetchRow(
            "SELECT SUM(quantity*(floor(price * 100 + .55)/100)) AS totalAmount
                FROM s_order_basket, s_articles
                WHERE sessionID = ?
                AND modus = 0
                AND s_order_basket.articleID = s_articles.id
                $sqlExtra
                GROUP BY sessionID",
            [$this->session->get('sessionId')]
        );

        return $result === false ? [] : $result;
    }

    /**
     * Update vouchers in cart
     * Used only internally in sBasket
     *
     * @throws \Exception
     * @throws \Enlight_Exception
     * @throws \Enlight_Event_Exception
     * @throws \Zend_Db_Adapter_Exception
     */
    public function sUpdateVoucher()
    {
        $this->session->offsetUnset('sBasketVoucherReduced');
        $voucher = $this->sGetVoucher();
        if ($voucher) {
            $this->sDeleteArticle('voucher');
            $result = $this->sAddVoucher($voucher['code']);
            if (\is_array($result)) {
                $this->session->offsetSet('sBasketVoucherRemovedInCart', $result['reason'] ?? true);
            }
        }
    }

    /**
     * Insert basket discount
     * Used only internally in sBasket::sGetBasket()
     *
     * @throws \Enlight_Exception
     * @throws \Enlight_Event_Exception
     * @throws \Zend_Db_Adapter_Exception
     */
    public function sInsertDiscount()
    {
        // Get possible discounts
        $getDiscounts = $this->db->fetchAll(
            'SELECT basketdiscount, basketdiscountstart
                FROM s_core_customergroups_discounts
                WHERE groupID = ?
                ORDER BY basketdiscountstart ASC',
            [$this->sSYSTEM->sUSERGROUPDATA['id']]
        );

        $this->db->query(
            'DELETE FROM s_order_basket WHERE sessionID = ? AND modus = 3',
            [$this->session->get('sessionId')]
        );

        // No discounts
        if (!\count($getDiscounts)) {
            return;
        }

        $sql = 'SELECT SUM(quantity*(floor(price * 100 + .55)/100)) AS totalAmount
              FROM s_order_basket
              WHERE sessionID = ? AND modus != 4
              GROUP BY sessionID';
        $params = [$this->session->get('sessionId')];

        $sql = Shopware()->Events()->filter(
            'Shopware_Modules_Basket_InsertDiscount_FilterSql_BasketAmount',
            $sql,
            ['subject' => $this, 'params' => $params]
        );
        $basketAmount = (float) $this->db->fetchOne($sql, $params);

        // If no products in basket, return
        if (!$basketAmount) {
            return;
        }

        $basketDiscount = 0.;

        // Iterate through discounts and find nearly one
        foreach ($getDiscounts as $discountRow) {
            if ($basketAmount < $discountRow['basketdiscountstart']) {
                break;
            }
            $basketDiscount = $discountRow['basketdiscount'];
        }

        if (!$basketDiscount) {
            return;
        }

        $discount = $basketAmount / 100 * $basketDiscount;
        $discount *= -1;
        $discount = Rounding::round($discount, 2);

        $taxMode = $this->config->get('sTAXAUTOMODE');
        if (!empty($taxMode)) {
            $tax = $this->getMaxTax();
        } else {
            $tax = $this->config->get('sDISCOUNTTAX');
        }

        if (!is_numeric($tax)) {
            $tax = 19;
        }

        if (!$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id']) {
            $discountNet = $discount;
        } else {
            $discountNet = Cents::net($discount, (float) $tax);
        }

        $this->sSYSTEM->sUSERGROUPDATA['basketdiscount'] = $basketDiscount;

        $name = $this->cartOrderNumberProvider->get(CartOrderNumberProviderInterface::DISCOUNT);

        $discountName = -$basketDiscount . ' % ' . $this->snippetManager
                ->getNamespace('backend/static/discounts_surcharges')
                ->get('discount_name');

        $params = [
            'sessionID' => $this->session->get('sessionId'),
            'articlename' => $discountName,
            'articleID' => 0,
            'ordernumber' => $name,
            'quantity' => 1,
            'price' => $discount,
            'netprice' => $discountNet,
            'tax_rate' => $tax,
            'datum' => date('Y-m-d H:i:s'),
            'modus' => 3,
            'currencyFactor' => $this->sSYSTEM->sCurrency['factor'],
        ];

        $notifyUntilBeforeAdd = $this->eventManager->notifyUntil(
            'Shopware_Modules_Basket_BeforeAddOrderDiscount',
            [
                'subject' => $this,
                'discount' => $params,
            ]
        );

        if ($notifyUntilBeforeAdd) {
            return;
        }

        if ($this->proportionalTaxCalculation && !$this->session->get('taxFree')) {
            $this->basketHelper->addProportionalDiscount(
                new DiscountContext(
                    $this->session->get('sessionId'),
                    BasketHelperInterface::DISCOUNT_PERCENT,
                    -$basketDiscount,
                    $discountName,
                    $name,
                    3,
                    $this->sSYSTEM->sCurrency['factor'],
                    !$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id']
                )
            );
        } else {
            $params = $this->eventManager->filter(
                'Shopware_Modules_Basket_InsertDiscount_FilterParams',
                $params,
                [
                    'subject' => $this,
                    'getDiscounts' => $getDiscounts,
                    'basketAmount' => $basketAmount,
                    'basketDiscount' => $basketDiscount,
                ]
            );

            $this->db->insert('s_order_basket', $params);
            $this->db->insert('s_order_basket_attributes', ['basketID' => $this->db->lastInsertId()]);
        }
    }

    /**
     * Check if any discount is in the cart
     * Used only internally in sBasket
     *
     * @return bool
     */
    public function sCheckForDiscount()
    {
        $discount = $this->db->fetchOne(
            'SELECT id FROM s_order_basket WHERE sessionID = ? AND modus = 3',
            [$this->session->get('sessionId')]
        );

        return (bool) $discount;
    }

    /**
     * Add premium products to cart
     * Used internally in sBasket and in CheckoutController
     *
     * @throws \Zend_Db_Adapter_Exception
     *
     * @return bool|int
     */
    public function sInsertPremium()
    {
        static $lastPremium;

        $sBasketAmount = $this->sGetAmount();
        $sBasketAmount = empty($sBasketAmount['totalAmount']) ? 0 : $sBasketAmount['totalAmount'];
        $sBasketAmount = (float) $sBasketAmount;

        $context = $this->contextService->getShopContext();
        $shopId = $context->getShop()->getId();
        $currencyFactor = $context->getCurrency()->getFactor();

        $addPremium = $this->front->Request()->getQuery('sAddPremium');
        if (empty($addPremium)) {
            $deletePremium = $this->db->fetchCol(
                'SELECT basket.id
                FROM s_order_basket basket
                LEFT JOIN s_articles a
                ON a.id = basket.articleID
                LEFT JOIN s_articles_details d
                ON d.id = a.main_detail_id
                LEFT JOIN s_addon_premiums premium
                ON IF(a.configurator_set_id IS NULL,
                   premium.ordernumber_export = basket.ordernumber,
                   premium.ordernumber = d.ordernumber
                )
                AND premium.subshopID IN (0, ?)
                AND ' . self::PREMIUM_START_PRICE . ' <= ?
                WHERE basket.modus = 1
                AND premium.id IS NULL
                AND basket.sessionID = ?',
                [$shopId, $currencyFactor, $sBasketAmount, $this->session->get('sessionId')]
            );
            if (empty($deletePremium)) {
                return true;
            }

            $this->db->delete(
                's_order_basket',
                ['id IN (?)' => $deletePremium]
            );

            return true;
        }

        if (isset($lastPremium) && $lastPremium == $addPremium) {
            return false;
        }

        $lastPremium = $addPremium;

        $this->db->delete(
            's_order_basket',
            [
                'sessionID = ?' => $this->session->get('sessionId'),
                'modus = 1',
            ]
        );

        $premium = $this->db->fetchRow(
            'SELECT premium.id, detail.ordernumber, article.id as articleID, article.name as articleName,
              article.main_detail_id,
              detail.id as variantID, detail.additionaltext, premium.ordernumber_export,
              article.configurator_set_id
            FROM
                s_addon_premiums premium,
                s_articles_details detail,
                s_articles article,
                s_articles_details detail2
            WHERE detail.ordernumber = ?
            AND premium.subshopID IN (0, ?)
            AND ' . self::PREMIUM_START_PRICE . ' <= ?
            AND premium.ordernumber = detail2.ordernumber
            AND detail2.articleID = detail.articleID
            AND detail.articleID = article.id
            ORDER BY premium.subshopID DESC, premium.id
            LIMIT 1',
            [
                $addPremium,
                $shopId,
                $currencyFactor,
                $sBasketAmount,
            ]
        );

        if (!$premium) {
            return false;
        }

        // Load translations for product or variant
        if ($premium['main_detail_id'] !== $premium['variantID']) {
            $premium = $this->moduleManager->Articles()->sGetTranslation(
                $premium,
                $premium['variantID'],
                'variant'
            );
        } else {
            $premium = $this->moduleManager->Articles()->sGetTranslation(
                $premium,
                $premium['articleID'],
                'article'
            );
        }

        if ($premium['configurator_set_id'] > 0) {
            $premium = $this->moduleManager->Articles()->sGetTranslation(
                $premium,
                $premium['variantID'],
                'variant'
            );

            $product = new StoreFrontBundle\Struct\ListProduct(
                $premium['articleID'],
                $premium['variantID'],
                $premium['ordernumber']
            );

            $product->setAdditional($premium['additionaltext']);

            $context = $this->contextService->getShopContext();
            $product = $this->additionalTextService->buildAdditionalText($product, $context);
            $premium['additionaltext'] = $product->getAdditional();
        }

        if (!empty($premium['configurator_set_id'])) {
            $number = $premium['ordernumber'];
        } else {
            $number = $premium['ordernumber_export'];
        }

        return $this->db->insert(
            's_order_basket',
            [
                'sessionID' => $this->session->get('sessionId'),
                'articlename' => trim($premium['articleName'] . ' ' . $premium['additionaltext']),
                'articleID' => $premium['articleID'],
                'ordernumber' => $number,
                'quantity' => 1,
                'price' => 0,
                'netprice' => 0,
                'tax_rate' => 0,
                'datum' => new Zend_Date(),
                'modus' => 1,
                'currencyFactor' => $this->sSYSTEM->sCurrency['factor'],
            ]
        );
    }

    /**
     * Get the max tax rate in applied in the current basket
     * Used in several places
     *
     * @return float|false May tax value, or false if none found
     */
    public function getMaxTax()
    {
        $sessionId = $this->session->get('sessionId');
        if (!\is_string($sessionId)) {
            return false;
        }

        $qb = $this->connection->createQueryBuilder();
        $qb
            ->select('product.taxID')
            ->from('s_order_basket', 'basket')
            ->join('basket', 's_articles', 'product', 'product.id = basket.articleID')
            ->where($qb->expr()->and(
                $qb->expr()->eq('basket.sessionID', ':sessionId'),
                $qb->expr()->eq('basket.modus', (string) CartPositionsMode::PRODUCT)
            ))
            ->orderBy('basket.tax_rate', 'DESC')
            ->setMaxResults(1)
            ->setParameter('sessionId', $sessionId)
        ;

        $this->eventManager->notify(
            'Shopware_Modules_Basket_GetMaxTax_QueryBuilder',
            [
                'sessionId' => $sessionId,
                'queryBuilder' => $qb,
            ]
        );

        $maxTaxId = $qb->executeQuery()->fetchOne();
        if (!$maxTaxId) {
            return false;
        }

        $tax = $this->contextService->getShopContext()->getTaxRule($maxTaxId);

        return $tax->getTax();
    }

    /**
     * Add voucher to cart
     * Used in several places
     *
     * @param string $voucherCode Voucher code
     * @param string $basket
     *
     * @throws \Exception
     * @throws \Enlight_Exception
     * @throws \Enlight_Event_Exception
     * @throws \Zend_Db_Adapter_Exception
     *
     * @return array|bool True if successful, false if stopped by an event, array with error data if one occurred
     */
    public function sAddVoucher($voucherCode, $basket = '')
    {
        if ($this->eventManager->notifyUntil(
            'Shopware_Modules_Basket_AddVoucher_Start',
            ['subject' => $this, 'code' => $voucherCode, 'basket' => $basket]
        )) {
            return false;
        }

        $voucherCode = strtolower(trim(stripslashes($voucherCode)));

        // Load the voucher details
        $date = new DateTime();
        $date = $date->format('Y-m-d');

        $voucherDetails = $this->db->fetchRow(
            'SELECT *
              FROM s_emarketing_vouchers
              WHERE modus != 1
              AND LOWER(vouchercode) = :vouchercode
              AND (
                (valid_to >= :date OR valid_to IS NULL)
                AND (valid_from <= :date OR valid_from IS NULL)
              )',
            ['vouchercode' => $voucherCode, 'date' => $date]
        ) ?: [];

        $individualCode = false;
        $usedVoucherCount = [];
        $userId = $this->session->get('sUserId');

        // Check if voucher has already been cashed
        $sErrorMessages = $this->filterUsedVoucher($userId, $voucherDetails);
        if (!empty($sErrorMessages)) {
            return ['sErrorFlag' => true, 'sErrorMessages' => $sErrorMessages];
        }

        if ($voucherDetails['id']) {
            // If we have voucher details, it's a reusable code
            // We need to check how many times it has already been used
            $usedVoucherCount = $this->db->fetchRow(
                'SELECT COUNT(id) AS vouchers
                FROM s_order_details
                WHERE articleordernumber = ?
                AND s_order_details.ordernumber != \'0\'',
                [$voucherDetails['ordercode']]
            ) ?: [];
        } else {
            // If we don't have voucher details yet, need to check if it's a one-time code
            $voucherCodeDetails = $this->db->fetchRow(
                'SELECT id, voucherID, code as vouchercode FROM s_emarketing_voucher_codes c WHERE c.code = ? AND c.cashed != 1 LIMIT 1;',
                [$voucherCode]
            ) ?: [];

            if ($voucherCodeDetails && $voucherCodeDetails['voucherID']) {
                $voucherDetails = $this->db->fetchRow(
                    'SELECT description, numberofunits, customergroup, value, restrictarticles,
                    minimumcharge, shippingfree, bindtosupplier, taxconfig, valid_from,
                    valid_to, ordercode, modus, percental, strict, subshopID, customer_stream_ids, voucher_type
                    FROM s_emarketing_vouchers
                    WHERE modus = 1 AND id = :voucherId AND (
                        (valid_to >= :date OR valid_to IS NULL) AND (valid_from <= :date OR valid_from IS NULL)
                ) LIMIT 1',
                    ['voucherId' => (int) $voucherCodeDetails['voucherID'], 'date' => $date]
                ) ?: [];
                unset($voucherCodeDetails['voucherID']);
                $voucherDetails = array_merge($voucherCodeDetails, $voucherDetails);
                $individualCode = $voucherDetails && $voucherDetails['description'];
            }
        }
        $streams = array_filter(explode('|', $voucherDetails['customer_stream_ids']));

        if (!empty($streams)) {
            $context = $this->contextService->getShopContext();
            $allowed = array_intersect($context->getActiveCustomerStreamIds(), $streams);

            if (empty($allowed)) {
                $message = $this->snippetManager->getNamespace('frontend/basket/internalMessages')->get(
                    'VoucherFailureCustomerStreams',
                    'This voucher is not available for you'
                );

                return ['sErrorFlag' => true, 'sErrorMessages' => [$message]];
            }
        }

        // Interrupt the operation if one of the following occurs:
        // 1 - No voucher details were found (individual or reusable)
        // 2 - No voucher code
        // 3 - Voucher is reusable and has already been used to the limit
        if (!$voucherDetails
            || !$voucherCode
            || ($voucherDetails['numberofunits'] <= $usedVoucherCount['vouchers'] && !$individualCode)
        ) {
            $sErrorMessages[] = $this->snippetManager->getNamespace('frontend/basket/internalMessages')->get(
                'VoucherFailureNotFound',
                'Voucher could not be found or is not valid anymore'
            );

            return ['sErrorFlag' => true, 'sErrorMessages' => $sErrorMessages];
        }

        // If voucher is limited to a specific subshop, filter that and return on failure
        $sErrorMessages = $this->filterSubShopVoucher($voucherDetails);
        if (!empty($sErrorMessages)) {
            return ['sErrorFlag' => true, 'sErrorMessages' => $sErrorMessages];
        }

        // Check if the basket already has a voucher, and break if it does
        $chkBasket = $this->db->fetchRow(
            'SELECT id
            FROM s_order_basket
            WHERE sessionID = ? AND modus = 2',
            [$this->session->get('sessionId')]
        );
        if ($chkBasket) {
            $sErrorMessages[] = $this->snippetManager->getNamespace('frontend/basket/internalMessages')->get(
                'VoucherFailureOnlyOnes',
                'Only one voucher can be processed in order'
            );

            return ['sErrorFlag' => true, 'sErrorMessages' => $sErrorMessages];
        }

        // Check if the voucher is limited to a certain customer group, and validate that
        $sErrorMessages = $this->filterCustomerGroupVoucher($userId, $voucherDetails);
        if (!empty($sErrorMessages)) {
            return ['sErrorFlag' => true, 'sErrorMessages' => $sErrorMessages];
        }

        // Check if the voucher is limited to certain products, and validate that
        [$sErrorMessages, $restrictedProducts] = $this->filterProductVoucher($voucherDetails);
        if (!empty($sErrorMessages)) {
            return ['sErrorFlag' => true, 'sErrorMessages' => $sErrorMessages];
        }

        // Check if the voucher is limited to certain supplier, and validate that
        $sErrorMessages = $this->filterSupplierVoucher($voucherDetails);
        if (!empty($sErrorMessages)) {
            return ['sErrorFlag' => true, 'sErrorMessages' => $sErrorMessages];
        }

        // Calculate the amount in the basket
        $restrictDiscount = !empty($voucherDetails['strict']);
        $allowedSupplierId = $voucherDetails['bindtosupplier'];
        if ($restrictDiscount && (!empty($restrictedProducts) || !empty($allowedSupplierId))) {
            $amount = $this->sGetAmountRestrictedArticles($restrictedProducts, $allowedSupplierId);
        } else {
            $amount = $this->sGetAmountArticles();
        }

        // Including currency factor
        $factor = 1;
        if ($this->sSYSTEM->sCurrency['factor'] && empty($voucherDetails['percental'])) {
            $factor = $this->sSYSTEM->sCurrency['factor'];
            $voucherDetails['value'] *= $factor;
        }

        $basketValue = $amount['totalAmount'] / $factor;
        // Check if the basket's value is above the voucher's
        if ($basketValue < $voucherDetails['minimumcharge']) {
            $snippet = $this->snippetManager->getNamespace('frontend/basket/internalMessages')->get(
                'VoucherFailureMinimumCharge',
                'The minimum charge for this voucher is {$sMinimumCharge|currency}'
            );
            $smarty = Shopware()->Container()->get(\Enlight_Template_Manager::class);
            $sErrorMessages[] = StorefrontTexts::fetch($smarty, (string) $snippet, ['sMinimumCharge' => $voucherDetails['minimumcharge']]);

            return ['sErrorFlag' => true, 'sErrorMessages' => $sErrorMessages];
        }

        $timeInsert = date('Y-m-d H:i:s');

        // nuevo5: the only place that names the position; cart, order, documents and e-mails have this text
        $isDiscountPromotion = VoucherType::ofStored($voucherDetails['voucher_type'] ?? null) === VoucherType::Discount;
        $discountNames = $this->snippetManager->getNamespace('backend/static/discounts_surcharges');
        $voucherName = $isDiscountPromotion ? $discountNames->get('discount_promotion_name', 'Discount') : $discountNames->get('voucher_name', 'Voucher');

        $voucherValue = 0.;
        if ($voucherDetails['percental']) {
            $voucherValue = $voucherDetails['value'];
            $voucherName .= ' ' . $voucherValue . ' %';
            $voucherDetails['value'] = ($amount['totalAmount'] / 100) * (float) $voucherValue;
        }

        // nuevo5: percentages and currency factors give fractions of a cent; payment, order and documents need one amount
        $voucherDetails['value'] = Cents::round((float) $voucherDetails['value']);

        // nuevo5: a discount promotion is worth as much as the products it is for at most
        $forfeited = $isDiscountPromotion ? max(0.0, $voucherDetails['value'] - Cents::round((float) ($amount['totalAmount'] ?? 0))) : 0.0;
        $voucherDetails['value'] = Cents::round($voucherDetails['value'] - $forfeited);

        // Tax calculation for vouchers
        [$taxRate, $tax, $voucherDetails, $freeShipping] = $this->calculateVoucherValues($voucherDetails);

        if ($this->proportionalTaxCalculation && !$this->session->get('taxFree') && $voucherDetails['taxconfig'] === 'auto') {
            $taxCalculator = Shopware()->Container()->get('shopware.cart.proportional_tax_calculator');
            $prices = $this->basketHelper->getPositionPrices(
                new DiscountContext(
                    $this->session->get('sessionId'),
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    null
                )
            );
            $hasMultipleTaxes = $taxCalculator->hasDifferentTaxes($prices);

            if ($voucherDetails['percental']) {
                $voucherPrices = DividedPrices::rounded($taxCalculator->recalculatePercentageDiscount(-$voucherValue, $prices, !$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id']));
            } else {
                $isNetPrice = !$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id'];
                $voucherPrices = DividedPrices::inCents(
                    $taxCalculator->calculate($voucherDetails['value'], $prices, $isNetPrice),
                    (float) $voucherDetails['value'],
                    $isNetPrice
                );
            }

            $voucherPrices = $this->eventManager->filter(
                'Shopware_Modules_Basket_AddVoucher_VoucherPrices',
                $voucherPrices,
                [
                    'subject' => $this,
                    'voucher' => $voucherDetails,
                    'vouchername' => $voucherName,
                    'shippingfree' => $freeShipping,
                    'tax' => $tax,
                    'prices' => $prices,
                    'hasMultipleTaxes' => $hasMultipleTaxes,
                ]
            );

            foreach ($voucherPrices as $voucherPrice) {
                $sql = '
                    INSERT INTO s_order_basket (
                      sessionID, articlename, articleID, ordernumber, shippingfree,
                      quantity, price, netprice,tax_rate, datum, modus, currencyFactor
                    )
                    VALUES (?,?,?,?,?,1,?,?,?,?,2,?)
                    ';

                $params = [
                    $this->session->get('sessionId'),
                    $voucherName . ($hasMultipleTaxes ? ' (' . $voucherPrice->getTaxRate() . '%)' : ''),
                    $voucherDetails['id'],
                    $voucherDetails['ordercode'],
                    $freeShipping,
                    $voucherPrice->getPrice(),
                    $voucherPrice->getNetPrice(),
                    $voucherPrice->getTaxRate(),
                    $timeInsert,
                    $this->sSYSTEM->sCurrency['factor'],
                ];

                $sql = $this->eventManager->filter(
                    'Shopware_Modules_Basket_AddVoucher_FilterSql',
                    $sql,
                    [
                        'subject' => $this,
                        'params' => $params,
                        'voucher' => $voucherDetails,
                        'vouchername' => $voucherName,
                        'shippingfree' => $freeShipping,
                        'tax' => $tax,
                    ]
                );

                $this->db->query($sql, $params);
                $insertId = (int) $this->db->lastInsertId('s_order_basket');
                $this->connection->insert('s_order_basket_attributes', ['basketID' => $insertId]);
            }

            return !empty($prices) && $isDiscountPromotion ? $this->limitDiscountPromotion($forfeited) : !empty($prices);
        }
        // Finally, add the discount entry to the basket
        $sql = '
        INSERT INTO s_order_basket (
          sessionID, articlename, articleID, ordernumber, shippingfree,
          quantity, price, netprice,tax_rate, datum, modus, currencyFactor
        )
        VALUES (?,?,?,?,?,1,?,?,?,?,2,?)
        ';
        $params = [
            $this->session->get('sessionId'),
            $voucherName,
            $voucherDetails['id'],
            $voucherDetails['ordercode'],
            $freeShipping,
            $voucherDetails['value'],
            $tax,
            $taxRate,
            $timeInsert,
            $this->sSYSTEM->sCurrency['factor'],
        ];
        $sql = $this->eventManager->filter(
            'Shopware_Modules_Basket_AddVoucher_FilterSql',
            $sql,
            [
                'subject' => $this,
                'params' => $params,
                'voucher' => $voucherDetails,
                'vouchername' => $voucherName,
                'shippingfree' => $freeShipping,
                'tax' => $tax,
            ]
        );

        $params = $this->eventManager->filter(
            'Shopware_Modules_Basket_AddVoucher_FilterSqlParams',
            $params,
            [
                'subject' => $this,
                'voucher' => $voucherDetails,
                'vouchername' => $voucherName,
                'shippingfree' => $freeShipping,
                'tax' => $tax,
            ]
        );

        try {
            $this->db->query($sql, $params);
        } catch (Zend_Db_Exception $e) {
            return false;
        }

        $insertId = (int) $this->db->lastInsertId('s_order_basket');
        $this->connection->insert('s_order_basket_attributes', ['basketID' => $insertId]);

        $this->eventManager->notify(
            'Shopware_Modules_Basket_AddVoucher_Inserted',
            [
                'subject' => $this,
                'basketId' => $insertId,
                'voucher' => $voucherDetails,
                'vouchername' => $voucherName,
                'shippingfree' => $freeShipping,
                'tax' => $tax,
            ]
        );

        return $isDiscountPromotion ? $this->limitDiscountPromotion($forfeited) : true;
    }

    /**
     * Get productId of all products from cart
     * Used in CheckoutController
     *
     * @return array<int>|null List of product ids in current basket, or null if none
     */
    public function sGetBasketIds()
    {
        $productIds = $this->db->fetchCol(
            'SELECT DISTINCT articleID
                FROM s_order_basket
                WHERE sessionID = ?
                AND modus = 0
                ORDER BY modus ASC, datum DESC',
            [$this->session->get('sessionId')]
        );
        if (empty($productIds)) {
            return null;
        }

        return array_map(static function ($productId) {
            return (int) $productId;
        }, $productIds);
    }

    /**
     * Check if minimum charging is reached
     * Used only in CheckoutController::getMinimumCharge()
     *
     * @return float|false Minimum order value in current currency, or false
     */
    public function sCheckMinimumCharge()
    {
        $minimumOrder = $this->sSYSTEM->sUSERGROUPDATA['minimumorder'];
        $factor = $this->sSYSTEM->sCurrency['factor'];

        if ($minimumOrder && !$this->sSYSTEM->sUSERGROUPDATA['minimumordersurcharge']) {
            $amount = $this->sGetAmount();
            if ($amount['totalAmount'] < ($minimumOrder * $factor)) {
                return $minimumOrder * $factor;
            }
        }

        return false;
    }

    /**
     * Add surcharge for payment means to cart
     * Used only internally in sBasket::sGetBasket
     *
     * @throws \Enlight_Exception
     * @throws \Zend_Db_Adapter_Exception
     *
     * @return false|null False on failure, null on success
     */
    public function sInsertSurcharge()
    {
        $name = $this->cartOrderNumberProvider->get(CartOrderNumberProviderInterface::SURCHARGE);

        // Delete previous inserted discounts
        $this->connection->createQueryBuilder()
            ->where('sessionID = :sessionId')
            ->andWhere('ordernumber IN (:names)')
            ->setParameter('names', $this->cartOrderNumberProvider->getAll(CartOrderNumberProviderInterface::SURCHARGE), ArrayParameterType::STRING)
            ->setParameter('sessionId', $this->session->get('sessionId'))
            ->delete('s_order_basket')
            ->executeStatement();

        if (!$this->sCountBasket()) {
            return false;
        }

        $minimumOrder = $this->sSYSTEM->sUSERGROUPDATA['minimumorder'];
        $minimumOrderSurcharge = $this->sSYSTEM->sUSERGROUPDATA['minimumordersurcharge'];
        if (!$minimumOrder || !$minimumOrderSurcharge) {
            return null;
        }

        $amount = $this->sGetAmount();

        if ($amount['totalAmount'] >= $minimumOrder) {
            return null;
        }

        $taxAutoMode = $this->config->get('sTAXAUTOMODE');
        if (!empty($taxAutoMode)) {
            $tax = $this->getMaxTax();
        } else {
            $tax = $this->config->get('sDISCOUNTTAX');
        }

        if (!is_numeric($tax)) {
            $tax = 19;
        }

        $surcharge = Cents::round($minimumOrderSurcharge * ($this->sSYSTEM->sCurrency['factor'] ?: 1));
        if (!$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id']) {
            $discountNet = $surcharge;
        } else {
            $discountNet = Cents::net($surcharge, (float) $tax);
        }

        $surchargeName = $this->snippetManager
            ->getNamespace('backend/static/discounts_surcharges')
            ->get('surcharge_name');

        $params = [
            'sessionID' => $this->session->get('sessionId'),
            'articlename' => $surchargeName,
            'articleID' => 0,
            'ordernumber' => $name,
            'quantity' => 1,
            'price' => $surcharge,
            'netprice' => $discountNet,
            'tax_rate' => $tax,
            'datum' => new Zend_Date(),
            'modus' => 4,
            'currencyFactor' => $this->sSYSTEM->sCurrency['factor'],
        ];

        $notifyUntilBeforeAdd = $this->eventManager->notifyUntil(
            'Shopware_Modules_Basket_BeforeAddMinimumOrderSurcharge',
            [
                'subject' => $this,
                'surcharge' => $params,
            ]
        );

        if ($notifyUntilBeforeAdd) {
            return null;
        }

        if ($this->proportionalTaxCalculation && !$this->session->get('taxFree')) {
            $this->basketHelper->addProportionalDiscount(
                new DiscountContext(
                    $this->session->get('sessionId'),
                    BasketHelperInterface::DISCOUNT_ABSOLUTE,
                    $surcharge,
                    $surchargeName,
                    $name,
                    4,
                    $this->sSYSTEM->sCurrency['factor'],
                    !$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id']
                )
            );
        } else {
            $this->db->insert('s_order_basket', $params);
            $this->db->insert('s_order_basket_attributes', ['basketID' => $this->db->lastInsertId()]);
        }

        return null;
    }

    /**
     * Add percentual surcharge
     * Used only internally in sBasket::sGetBasket
     *
     * @throws \Enlight_Exception
     * @throws \Zend_Db_Adapter_Exception
     *
     * @return false|void|null False on failure, null on success
     */
    public function sInsertSurchargePercent()
    {
        $paymentId = (int) $this->session->get('sPaymentID');
        $userId = (int) $this->session->get('sUserId');

        if (!$userId && !$paymentId) {
            return false;
        }

        if ($userId) {
            $userData = $this->db->fetchRow('SELECT paymentID FROM s_user WHERE id = ?', [$userId]);
            $paymentId = $userData['paymentID'];
        }

        $paymentInfo = $this->db->fetchRow(
            'SELECT debit_percent FROM s_core_paymentmeans WHERE id = ?',
            [$paymentId]
        );

        if (!$paymentInfo || !$paymentInfo['debit_percent']) {
            return null;
        }

        // Depends on payment mean
        $percent = $paymentInfo['debit_percent'];
        $name = $this->cartOrderNumberProvider->get(CartOrderNumberProviderInterface::PAYMENT_PERCENT);

        $this->connection->createQueryBuilder()
            ->where('sessionID = :sessionId')
            ->andWhere('ordernumber IN (:names)')
            ->setParameter('names', $this->cartOrderNumberProvider->getAll(CartOrderNumberProviderInterface::PAYMENT_PERCENT), ArrayParameterType::STRING)
            ->setParameter('sessionId', $this->session->get('sessionId'))
            ->delete('s_order_basket')
            ->executeStatement();

        if (!$this->sCountBasket()) {
            return false;
        }

        $amount = $this->sGetAmount();

        if ($percent >= 0) {
            $surchargeName = $this->snippetManager
                ->getNamespace('backend/static/discounts_surcharges')
                ->get('payment_surcharge_add');
        } else {
            $surchargeName = $this->snippetManager
                ->getNamespace('backend/static/discounts_surcharges')
                ->get('payment_surcharge_dev');
        }

        $surcharge = Cents::round($amount['totalAmount'] / 100 * $percent);

        $taxAutoMode = $this->config->get('sTAXAUTOMODE');
        if (!empty($taxAutoMode)) {
            $tax = $this->getMaxTax();
        } else {
            $tax = $this->config->get('sDISCOUNTTAX');
        }

        if (!is_numeric($tax)) {
            $tax = 19;
        }

        if (!$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id']) {
            $discountNet = $surcharge;
        } else {
            $discountNet = Cents::net($surcharge, (float) $tax);
        }

        $params = [
            'sessionID' => $this->session->get('sessionId'),
            'articlename' => $surchargeName,
            'articleID' => 0,
            'ordernumber' => $name,
            'quantity' => 1,
            'price' => $surcharge,
            'netprice' => $discountNet,
            'tax_rate' => $tax,
            'datum' => new Zend_Date(),
            'modus' => 4,
            'currencyFactor' => $this->sSYSTEM->sCurrency['factor'],
        ];

        $notifyUntilBeforeAdd = $this->eventManager->notifyUntil(
            'Shopware_Modules_Basket_BeforeAddOrderSurchargePercent',
            [
                'subject' => $this,
                'surcharge' => $params,
            ]
        );

        if ($notifyUntilBeforeAdd) {
            return null;
        }

        if ($this->proportionalTaxCalculation && !$this->session->get('taxFree')) {
            $this->basketHelper->addProportionalDiscount(
                new DiscountContext(
                    $this->session->get('sessionId'),
                    BasketHelperInterface::DISCOUNT_PERCENT,
                    $percent,
                    $surchargeName,
                    $name,
                    4,
                    $this->sSYSTEM->sCurrency['factor'],
                    !$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id']
                )
            );

            return null;
        }

        $this->db->insert('s_order_basket', $params);
        $this->db->insert('s_order_basket_attributes', ['basketID' => $this->db->lastInsertId()]);

        return null;
    }

    /**
     * Fetch count of products in basket
     * Used in multiple locations
     *
     * @return int
     */
    public function sCountBasket()
    {
        return (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM s_order_basket WHERE modus = 0 AND sessionID = ?',
            [$this->session->get('sessionId')]
        );
    }

    /**
     * Updates cart and returns it.
     *
     * @throws \Exception
     * @throws \Enlight_Exception
     * @throws \Enlight_Event_Exception
     * @throws \Zend_Db_Adapter_Exception
     *
     * @return array
     *
     * @phpstan-return BasketArray
     */
    public function sGetBasket()
    {
        // Refresh basket prices
        $basketData = $this->db->fetchAll(
            'SELECT id, modus, quantity
            FROM s_order_basket
            WHERE sessionID = ?',
            [$this->session->get('sessionId')]
        );
        $cartItems = [];
        foreach ($basketData as $basketContent) {
            if (empty($basketContent['modus'])) {
                $cartItem = new CartItemStruct();
                $cartItem->setId((int) $basketContent['id']);
                $cartItem->setQuantity((int) $basketContent['quantity']);
                $cartItems[] = $cartItem;
            }
        }
        $this->updateCartItems($cartItems);

        // Refresh voucher
        $this->sUpdateVoucher();

        // Check, if we have some free products for the client
        // nuevo5: after the voucher, whose value can follow the products
        $this->sInsertPremium();

        // Delete previous given discounts
        $premiumShipping = $this->config->get('sPREMIUMSHIPPIUNG');
        if (empty($premiumShipping)) {
            $this->db->delete(
                's_order_basket',
                [
                    'sessionID = ?' => $this->session->get('sessionId'),
                    'modus = 3',
                ]
            );
        }

        // Check for surcharges
        $this->sInsertSurcharge();

        // Check for skonto / percent surcharges
        $this->sInsertSurchargePercent();

        // Calculate global basket discount
        $this->sInsertDiscount();

        $basket = $this->sGetBasketData();

        // nuevo5: with more voucher and discounts than products the cart would look empty and could not be ordered
        if ($basket !== [] || $this->sCountBasket() === 0) {
            return $basket;
        }
        $voucher = $this->sGetVoucher();
        if ($voucher && $this->isDiscountPromotion((string) $voucher['ordernumber'])) {
            // It has been reduced already, now the discounts in percent that are calculated from the rest
            $this->limitDiscounts();
            $basket = $this->sGetBasketData();
            if ($basket !== []) {
                return $basket;
            }
        }
        if ($voucher && $this->sDeleteArticle('voucher') !== false) {
            $this->session->offsetSet('sBasketVoucherRemovedInCart', self::VOUCHER_ABOVE_CART_VALUE);

            return $this->sGetBasket();
        }
        $this->limitDiscounts();

        return $this->sGetBasketData();
    }

    /**
     * Returns all basket data without refresh
     *
     * @throws \Exception
     * @throws \Enlight_Exception
     *
     * @return array<string, mixed>
     *
     * @phpstan-return BasketArray
     */
    public function sGetBasketData()
    {
        $getProducts = $this->loadBasketProducts();

        if (empty($getProducts)) {
            return [];
        }

        // Reformatting data, add additional data fields to array
        [
            $getProducts,
            $totalAmount,
            $totalAmountWithTax,
            $totalCount,
            $totalAmountNet,
        ] = $this->getBasketProducts($getProducts);

        if ($this->missingAmounts($totalAmount, $totalAmountWithTax) !== [0.0, 0.0] || empty($totalCount)) {
            if (!$this->eventManager->notifyUntil('Shopware_Modules_Basket_sGetBasket_AllowEmptyBasket', [
                'articles' => $getProducts,
                'totalAmount' => $totalAmount,
                'totalAmountWithTax' => $totalAmountWithTax,
                'totalCount' => $totalCount,
                'totalAmountNet' => $totalAmountNet,
            ])) {
                return [];
            }
        }

        $totalAmountNumeric = $totalAmount;
        $totalAmount = $this->moduleManager->Articles()->sFormatPrice($totalAmount);

        $totalAmountWithTaxNumeric = $totalAmountWithTax;
        $totalAmountWithTax = $this->moduleManager->Articles()->sFormatPrice($totalAmountWithTax);

        $totalAmountNetNumeric = $totalAmountNet;

        $totalAmountNet = $this->moduleManager->Articles()->sFormatPrice($totalAmountNet);

        $result = [
            CartKey::POSITIONS => $getProducts,
            CartKey::AMOUNT => $totalAmount,
            CartKey::AMOUNT_NET => $totalAmountNet,
            CartKey::QUANTITY => $totalCount,
            CartKey::AMOUNT_NUMERIC => $totalAmountNumeric,
            CartKey::AMOUNT_NET_NUMERIC => $totalAmountNetNumeric,
            CartKey::AMOUNT_WITH_TAX => $totalAmountWithTax,
            CartKey::AMOUNT_WITH_TAX_NUMERIC => $totalAmountWithTaxNumeric,
        ];

        if (!empty($result[CartKey::POSITIONS])) {
            foreach ($result[CartKey::POSITIONS] as $key => $value) {
                if (!empty($value['amountWithTax'])) {
                    $t = Rounding::round((float) str_replace(',', '.', $value['amountWithTax']), 2);
                } else {
                    $t = str_replace(',', '.', $value['price']);
                    $t = (float) Rounding::round($t * $value['quantity'], 2);
                }
                $calcDifference = $this->moduleManager->Articles()->sFormatPrice($t - Cents::round((float) $value['amountnetNumeric']));
                $result[CartKey::POSITIONS][$key]['tax'] = $calcDifference;
            }
        }

        return $this->eventManager->filter(
            'Shopware_Modules_Basket_GetBasket_FilterResult',
            $result,
            ['subject' => $this]
        );
    }

    /**
     * Add product to wishlist
     * Used only in NoteController::addAction()
     *
     * @param int    $articleID
     * @param string $articleName
     * @param string $articleOrderNumber
     *
     * @throws \DomainException
     * @throws \Enlight_Exception         If entry could not be added to database
     * @throws \Zend_Db_Adapter_Exception
     *
     * @return bool If operation was successful
     */
    public function sAddNote($articleID, $articleName, $articleOrderNumber)
    {
        $cookieData = $this->front->Request()->getCookie();
        $uniqueId = $this->getNoteCookie();

        if (!empty($cookieData) && $uniqueId === null) {
            $basePath = Shopware()->Shop()->getBasePath();
            if ($basePath === null || $basePath === '') {
                $basePath = '/';
            }
            $uniqueId = Random::getAlphanumericString(32);
            $this->front->Response()->headers->setCookie(
                new Cookie(
                    'sUniqueID',
                    $uniqueId,
                    time() + (86400 * 360),
                    $basePath,
                    null,
                    $this->front->Request()->isSecure()
                )
            );
        }

        // Check if this product is already noted
        $checkForProductId = $this->db->fetchOne(
            'SELECT id FROM s_order_notes WHERE sUniqueID = ? AND ordernumber = ?',
            [$uniqueId, $articleOrderNumber]
        );

        if (!$checkForProductId) {
            $queryNewPrice = $this->db->insert(
                's_order_notes',
                [
                    'sUniqueID' => $uniqueId ?? $this->session->get('sessionId'),
                    'userID' => $this->session->get('sUserId') ?: '0',
                    'articlename' => $articleName,
                    'articleID' => $articleID,
                    'ordernumber' => $articleOrderNumber,
                    'datum' => date('Y-m-d H:i:s'),
                ]
            );

            if (!$queryNewPrice) {
                throw new Enlight_Exception('sBasket##sAddNote##01 Error in SQL-query');
            }
        }

        return true;
    }

    /**
     * Get all products current on wishlist
     * Used in the NoteController
     *
     * @throws \Exception
     *
     * @return array Product notes
     */
    public function sGetNotes()
    {
        $notes = $this->getNoteProducts();
        if (empty($notes)) {
            return [];
        }

        $numbers = array_column($notes, 'ordernumber');

        $context = Shopware()->Container()->get(ContextServiceInterface::class)->getShopContext();

        $products = Shopware()->Container()->get(ListProductServiceInterface::class)
            ->getList($numbers, $context);

        $products = Shopware()->Container()->get(AdditionalTextServiceInterface::class)
            ->buildAdditionalTextLists($products, $context);

        $promotions = [];
        /** @var ListProduct $product */
        foreach ($products as $product) {
            $note = $notes[$product->getNumber()];
            $promotion = $this->convertListProductToNote($product, $note);
            $promotion['linkDetails'] = $promotion['linkVariant'];
            $promotions[] = $promotion;
        }

        return $this->eventManager->filter(
            'Shopware_Modules_Basket_GetNotes_FilterPromotions',
            $promotions,
            ['products' => $products]
        );
    }

    /**
     * Returns the number of wishlist entries
     * Used in several locations
     *
     * @return int
     */
    public function sCountNotes()
    {
        return (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM s_order_notes n, s_articles a
             WHERE (sUniqueID = ? OR (userID != 0 AND userID = ?))
                AND a.id = n.articleID AND a.active = 1',
            [
                $this->getNoteCookie() ?? $this->session->get('sessionId'),
                $this->session->get('sUserId', 0),
            ]
        );
    }

    /**
     * Delete a certain position from note
     * Used internally in sBasket and in NoteController
     *
     * @param int $id Id of the wishlist line
     *
     * @throws \Zend_Db_Adapter_Exception
     * @throws \Enlight_Exception         If entry could not be deleted from database
     *
     * @return bool if the operation was successful
     */
    public function sDeleteNote($id)
    {
        $id = (int) $id;

        if (empty($id)) {
            return false;
        }

        if ($this->eventManager->notifyUntil(
            'Shopware_Modules_Basket_DeleteNote_Start',
            ['subject' => $this, 'id' => $id]
        )) {
            return false;
        }

        try {
            MatchingRows::delete(
                $this->connection,
                's_order_notes',
                '(sUniqueID = ? OR (userID = ? AND userID != 0)) AND id = ?',
                [
                    $this->getNoteCookie(),
                    $this->session->get('sUserId'),
                    $id,
                ]
            );
        } catch (DbalException $e) {
            throw new Enlight_Exception('Basket sDeleteNote ##01 Could not delete item');
        }

        return true;
    }

    /**
     * Update quantity / price of a certain cart position
     * Used in several locations
     *
     * @param int $id       Basket entry id
     * @param int $quantity Quantity
     *
     * @throws \Enlight_Event_Exception
     * @throws \Zend_Db_Adapter_Exception
     * @throws \Enlight_Exception         If database could not be updated
     *
     * @return false|null
     */
    public function sUpdateArticle($id, $quantity)
    {
        $quantity = (int) $quantity;
        $id = (int) $id;

        $cartItem = new CartItemStruct();
        $cartItem->setId($id);
        $cartItem->setQuantity($quantity);

        return $this->updateCartItems([$cartItem]);
    }

    /**
     * @param CartItemStruct[] $cartItems
     *
     * @throws Enlight_Event_Exception
     * @throws Enlight_Exception
     * @throws Zend_Db_Adapter_Exception
     *
     * @return false|null
     */
    public function updateCartItems(array $cartItems)
    {
        $updateableItems = [];
        $errors = false;

        foreach ($cartItems as $cartItem) {
            $id = $cartItem->getId();
            $quantity = $cartItem->getQuantity();

            if ($this->eventManager->notifyUntil(
                'Shopware_Modules_Basket_UpdateArticle_Start',
                [
                    'subject' => $this,
                    'id' => $id,
                    'quantity' => $quantity,
                    'cartItem' => $cartItem,
                ]
            )
            ) {
                $errors = true;
                continue;
            }

            if (!$id || !$this->session->get('sessionId')) {
                $errors = true;
                continue;
            }

            $updateableItems[] = $cartItem;
        }

        if ($updateableItems) {
            $this->getAdditionalInfoForUpdateProduct($updateableItems);
            $this->getPricesForItemUpdates($updateableItems);
            $customerGroupId = $this->contextService->getShopContext()->getCurrentCustomerGroup()->getId();

            /** @var CartItemStruct $cartItem */
            foreach ($updateableItems as $cartItem) {
                $id = $cartItem->getId();
                $quantity = $cartItem->getQuantity();
                $additionalInfo = $cartItem->getAdditionalInfo();
                $updatedPrice = $cartItem->getUpdatedPrice();

                if (\in_array($customerGroupId, $additionalInfo['blocked_customer_groups'])) {
                    // if blocked for current customer group, delete product from basket
                    $this->sDeleteArticle($id);
                    $errors = true;

                    continue;
                }

                if (empty($updatedPrice['price']) && empty($updatedPrice['config'])) {
                    // If no price is set for default customer group, delete product from basket
                    $this->sDeleteArticle($id);
                    $errors = true;

                    continue;
                }

                [$taxRate, $netPrice, $grossPrice] = $this->getTaxesForUpdateProduct(
                    $quantity,
                    $updatedPrice,
                    $additionalInfo
                );

                $sql = '
            UPDATE s_order_basket
            SET quantity = ?, price = ?, netprice = ?, currencyFactor = ?, tax_rate = ?, articlename = IFNULL(?, articlename)
            WHERE id = ? AND sessionID = ? AND modus = 0
            ';
                $sql = $this->eventManager->filter(
                    'Shopware_Modules_Basket_UpdateArticle_FilterSqlDefault',
                    $sql,
                    [
                        'subject' => $this,
                        'id' => $id,
                        'quantity' => $quantity,
                        'price' => $grossPrice,
                        'netprice' => $netPrice,
                        'currencyFactor' => $this->sSYSTEM->sCurrency['factor'],
                        'articlename' => $additionalInfo['name'],
                    ]
                );

                if ($taxRate === false) {
                    $taxRate = ($grossPrice == $netPrice) ? 0.00 : $updatedPrice['tax'];
                }

                $params = $this->eventManager->filter(
                    'Shopware_Modules_Basket_UpdateArticle_FilterSqlDefaultParameters',
                    [
                        $quantity,
                        $grossPrice,
                        $netPrice,
                        $this->sSYSTEM->sCurrency['factor'],
                        $taxRate,
                        $additionalInfo['name'] ?? null,
                        $id,
                        $this->session->get('sessionId'),
                    ],
                    [
                        'subject' => $this,
                        'id' => $id,
                        'quantity' => $quantity,
                        'price' => $grossPrice,
                        'netprice' => $netPrice,
                        'currencyFactor' => $this->sSYSTEM->sCurrency['factor'],
                        'cartItem' => $cartItem,
                    ]
                );

                try {
                    $this->db->query(
                        $sql,
                        $params
                    );
                } catch (Zend_Db_Exception $e) {
                    throw new Enlight_Exception(sprintf('Basket Update ##01 Could not update quantity %s', $sql));
                }
            }
        }

        $this->eventManager->notify('Shopware_Modules_Basket_UpdateCartItems_Updated', [
            'subject' => $this,
            'items' => $cartItems,
            'updateableItems' => $updateableItems,
        ]);

        if ($errors) {
            return false;
        }

        return null;
    }

    /**
     * Check if the current basket has any ESD product
     * Used in sAdmin and CheckoutController
     *
     * @return bool If an ESD product is present in the current basket
     */
    public function sCheckForESD()
    {
        $getProductsId = $this->db->fetchOne(
            'SELECT id
            FROM s_order_basket
            WHERE sessionID = ?
            AND esdarticle = 1
            LIMIT 1;',
            [$this->session->get('sessionId')]
        );

        return (bool) $getProductsId;
    }

    /**
     * Truncate cart
     * Used on sAdmin tests and SwagBonusSystem
     * See @ticket PT-1845
     *
     * @return false|null False on no session, null otherwise
     */
    public function sDeleteBasket()
    {
        $sessionId = $this->session->get('sessionId');
        if (empty($sessionId)) {
            return false;
        }

        $this->db->delete(
            's_order_basket',
            ['sessionID = ?' => $sessionId]
        );

        $this->eventManager->notify('Shopware_Modules_Basket_BasketCleared', [
            'subject' => $this,
            'sessionId' => $this->session->get('sessionId'),
        ]);

        return null;
    }

    /**
     * Delete a certain position from the basket
     * Used in multiple locations
     *
     * @param int|string $id Id of the basket line
     *
     * @throws Enlight_Exception If entry could not be deleted from the database
     */
    public function sDeleteArticle($id)
    {
        if ($this->eventManager->notifyUntil(
            'Shopware_Modules_Basket_DeleteArticle_Start',
            ['subject' => $this, 'id' => $id]
        )) {
            return false;
        }

        if ($id === 'voucher') {
            $this->db->delete(
                's_order_basket',
                [
                    'sessionID = ?' => $this->session->get('sessionId'),
                    'modus = ?' => 2,
                ]
            );
        } else {
            $this->db->delete(
                's_order_basket',
                [
                    'sessionID = ?' => $this->session->get('sessionId'),
                    'id = ?' => (int) $id,
                ]
            );
        }

        $this->eventManager->notify('Shopware_Modules_Basket_DeletedArticle', [
            'subject' => $this,
            'id' => $id,
        ]);
    }

    /**
     * Add product to cart
     * Used in multiple locations
     *
     * @param string $id       Order number (s_articles_details.ordernumber)
     * @param int    $quantity Amount
     *
     * @throws \Exception
     * @throws \Enlight_Exception         If no price could be determined, or a database error occurs
     * @throws \Enlight_Event_Exception
     * @throws \Zend_Db_Adapter_Exception
     *
     * @return int|false Id of the inserted basket entry, or false on failure
     */
    public function sAddArticle($id, $quantity = 1)
    {
        $sessionId = $this->session->get('sessionId');
        if ($this->session->get('Bot') || empty($sessionId)) {
            return false;
        }

        $quantity = (empty($quantity) || !is_numeric($quantity)) ? 1 : (int) $quantity;
        if ($quantity <= 0) {
            $quantity = 1;
        }

        if ($this->eventManager->notifyUntil(
            'Shopware_Modules_Basket_AddArticle_Start',
            [
                'subject' => $this,
                'id' => $id,
                'quantity' => $quantity,
            ]
        )) {
            return false;
        }

        $product = $this->getProductForAddProduct($id);

        if (!$product) {
            return false;
        }

        $quantity = max($quantity, (int) $product['minpurchase']);

        $chkBasketForProduct = $this->checkIfProductIsInBasket(
            $product['articleID'],
            $product['ordernumber'],
            $sessionId
        );

        $quantity = $this->getBasketQuantity($quantity, $chkBasketForProduct, $product);

        if ($quantity <= 0) {
            return false;
        }

        if ($chkBasketForProduct) {
            $this->sUpdateArticle($chkBasketForProduct['id'], $quantity);

            return (int) $chkBasketForProduct['id'];
        }

        $price = $this->getPriceForAddProduct($product);

        // For variants, extend the product name
        if ($product['additionaltext']) {
            $product['articleName'] .= ' ' . $product['additionaltext'];
        }

        if (!$product['shippingfree']) {
            $product['shippingfree'] = '0';
        }

        // Check if product is an esd-product
        // - add flag to basket
        $getEsd = $this->db->fetchOne(
            'SELECT s_articles_esd.id AS id, serials
            FROM s_articles_esd, s_articles_details
            WHERE s_articles_esd.articleID = ?
            AND s_articles_esd.articledetailsID = s_articles_details.id
            AND s_articles_details.ordernumber = ?',
            [$product['articleID'], $product['ordernumber']]
        );

        $sEsd = $getEsd ? '1' : '0';

        $quantity = (int) $quantity;
        $sql = '
            INSERT INTO s_order_basket (id, sessionID, userID, articlename, articleID,
                ordernumber, shippingfree, quantity, price, netprice,
                datum, esdarticle, partnerID, config)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ? )
        ';

        $params = [
            '',
            (string) $sessionId,
            (string) $this->session->get('sUserId'),
            $product['articleName'],
            $product['articleID'],
            (string) $product['ordernumber'],
            $product['shippingfree'],
            $quantity,
            $price['price'],
            $price['netprice'],
            date('Y-m-d H:i:s'),
            $sEsd,
            (string) $this->session->get('sPartner'),
            '',
        ];

        $sql = $this->eventManager->filter(
            'Shopware_Modules_Basket_AddArticle_FilterSql',
            $sql,
            [
                'subject' => $this,
                'article' => $product,
                'price' => $price,
                'esd' => $sEsd,
                'quantity' => $quantity,
                'partner' => $this->session->get('sPartner'),
            ]
        );

        try {
            $this->db->query($sql, $params);
        } catch (Zend_Db_Exception $e) {
            throw new Enlight_Exception(sprintf('BASKET-INSERT #02 SQL-Error%s', $sql));
        }

        $insertId = (int) $this->db->lastInsertId();

        $this->db->insert(
            's_order_basket_attributes',
            [
                'basketID' => $insertId,
                'attribute1' => '',
            ]
        );

        $this->eventManager->notify('Shopware_Modules_Basket_AddArticle_Added', ['id' => $insertId]);

        $this->sUpdateArticle($insertId, $quantity);

        return $insertId;
    }

    /**
     * @deprecated with 5.5, will be removed with 5.7. Use sDeleteBasket instead
     *
     * Clear basket for current user
     */
    public function clearBasket()
    {
        $this->sDeleteBasket();
    }

    /**
     * Refresh basket after login / currency change
     * Used in multiple locations
     *
     * @throws \Exception
     * @throws \Enlight_Exception
     * @throws \Enlight_Event_Exception
     * @throws \Zend_Db_Adapter_Exception
     */
    public function sRefreshBasket()
    {
        // Update basket data
        $this->moduleManager->Admin()->sGetUserData();
        $this->sGetBasket();
        $this->moduleManager->Admin()->sGetPremiumShippingcosts();

        // Update basket data in session
        $this->session->offsetSet('sBasketCurrency', Shopware()->Shop()->getCurrency()->getId());
        $this->session->offsetSet('sBasketQuantity', $this->sCountBasket());
        $amount = $this->sGetAmount();
        $this->session->offsetSet('sBasketAmount', empty($amount) ? 0 : array_shift($amount));
    }

    /**
     * Checks if the vouchers on the current basket have already been used.
     * Return true if the current cart doesn't have a voucher or if the voucher is valid
     * Returns false if the current voucher has already been used.
     *
     * @param string $sessionId
     * @param int    $userId
     *
     * @return bool
     */
    public function validateVoucher($sessionId, $userId)
    {
        $sql = '
            SELECT
                vouchers.modus AS voucherMode,
                details.articleID as voucherId,
                details.articleordernumber AS voucherOrderNumber,
                vouchers.numorder AS maxPerUser,
                vouchers.numberofunits AS maxGlobal,
                vouchers.customer_stream_ids
            FROM s_emarketing_vouchers AS vouchers
            LEFT JOIN s_order_details details ON vouchers.ordercode = details.articleordernumber
            LEFT JOIN s_order AS orders ON details.orderID = orders.id
            WHERE orders.temporaryID = :sessionId
            AND details.modus = 2
        ';

        $voucherData = $this->db->fetchRow($sql, ['sessionId' => $sessionId]);

        if (!$voucherData) {
            return true;
        }

        if ((int) $voucherData['voucherMode'] === 1) {
            $sql = '
                SELECT id
                FROM s_emarketing_voucher_codes
                WHERE id = :voucherId AND cashed != 1
            ';

            $result = $this->db->fetchRow($sql, ['voucherId' => $voucherData['voucherId']]);

            return (bool) $result;
        }

        $sql = '
            SELECT
              COUNT(DISTINCT details.id) AS usedVoucherCount,
              SUM(CASE WHEN orders.userID = :userID THEN 1 ELSE 0 END) usedByUserVoucherCount
            FROM s_order_details details
            LEFT JOIN s_order orders ON orders.id = details.orderID
            WHERE articleordernumber = :voucherOrderNumber
            AND details.ordernumber != 0
        ';

        $result = $this->db->fetchRow(
            $sql,
            [
                'voucherOrderNumber' => $voucherData['voucherOrderNumber'],
                'userID' => $userId,
            ]
        );

        if (!$result) {
            return true;
        }

        $passedVoucherPerUserLimit = $result['usedByUserVoucherCount'] < $voucherData['maxPerUser'];
        $passedVoucherGlobalLimit = $result['usedVoucherCount'] < $voucherData['maxGlobal'];

        return $passedVoucherPerUserLimit && $passedVoucherGlobalLimit;
    }

    /**
     * Returns the current basket voucher or false
     *
     * @return array|false
     */
    public function sGetVoucher()
    {
        $voucher = $this->db->fetchRow(
            'SELECT id basketID, ordernumber, articleID as voucherID
                FROM s_order_basket
                WHERE modus = 2 AND sessionID = ?',
            [$this->session->get('sessionId')]
        );
        if (!empty($voucher)) {
            $voucher['code'] = $this->db->fetchOne(
                'SELECT vouchercode FROM s_emarketing_vouchers WHERE ordercode = ?',
                [$voucher['ordernumber']]
            );
            if (empty($voucher['code'])) {
                $voucher['code'] = $this->db->fetchOne(
                    'SELECT code FROM s_emarketing_voucher_codes WHERE id = ?',
                    [$voucher['voucherID']]
                );
            }
        }

        return $voucher;
    }

    /**
     * @throws \Exception
     *
     * @return array
     */
    private function convertListProductToNote(ListProduct $product, array $note)
    {
        $structConverter = Shopware()->Container()->get(\Shopware\Components\Compatibility\LegacyStructConverter::class);
        /** @var array $promotion */
        $promotion = $structConverter->convertListProductStruct($product);

        $promotion['id'] = $note['id'];
        $promotion['datum_add'] = $note['datum'];
        $promotion['articlename'] = $promotion['articleName'];
        if ($product->hasConfigurator() && $product->getAdditional()) {
            $promotion['articlename'] .= ' ' . $product->getAdditional();
        }

        $promotion['linkDelete'] = $this->config->get('sBASEFILE') . '?sViewport=note&sDelete=' . $note['id'];

        return $promotion;
    }

    /**
     * nuevo5: Identifier of the wish list, from the response if it is new. Null without one, and for a cookie the shop
     * cannot have written: the column does not store every character, and such notes are never found again. Shops have
     * written letters, digits, "+" and "/", up to 32 characters; the others are for plugins.
     */
    private function getNoteCookie(): ?string
    {
        foreach ($this->front->Response()->getCookies() as $cookie) {
            if ($cookie['name'] === 'sUniqueID' && !empty($cookie['value'])) {
                return $cookie['value'];
            }
        }
        $uniqueId = $this->front->Request()->getCookie('sUniqueID');

        return \is_string($uniqueId) && preg_match('~^[A-Za-z0-9+/=_.,-]{1,70}$~D', $uniqueId) === 1 ? $uniqueId : null;
    }

    private function getNoteProducts()
    {
        $notes = $this->db->fetchAssoc(
            'SELECT n.ordernumber as arrayKey, n.*
            FROM s_order_notes n, s_articles a
            WHERE (sUniqueID = ? OR (userID != 0 AND userID = ?))
            AND a.id = n.articleID AND a.active = 1
            ORDER BY n.datum DESC',
            [
                $this->getNoteCookie() ?? $this->session->get('sessionId'),
                $this->session->get('sUserId', 0),
            ]
        );

        return $notes;
    }

    /**
     * Check if product is already in basket
     *
     * @param int    $productId
     * @param string $orderNumber
     * @param string $sessionId
     *
     * @throws \Enlight_Event_Exception
     *
     * @return array Example: ["id" => "731", "quantity" => "100"]
     */
    private function checkIfProductIsInBasket($productId, $orderNumber, $sessionId)
    {
        $builder = Shopware()->Models()->getConnection()->createQueryBuilder();

        $builder->select('basket.id', 'basket.quantity')
            ->from('s_order_basket', 'basket')
            ->where('basket.articleID = :articleId')
            ->andWhere('basket.sessionID = :sessionId')
            ->andWhere('basket.ordernumber = :ordernumber')
            ->andWhere('basket.modus != 1')
            ->setParameter('articleId', $productId)
            ->setParameter('sessionId', $sessionId)
            ->setParameter('ordernumber', $orderNumber);

        $this->eventManager->notify(
            'Shopware_Modules_Basket_AddArticle_CheckBasketForArticle',
            [
                'queryBuilder' => $builder,
                'subject' => $this,
            ]
        );

        return $builder->executeQuery()->fetchAssociative() ?: [];
    }

    /**
     * Check if voucher has already been cashed
     *
     * @param int   $userId         The current user id
     * @param array $voucherDetails The voucher details
     *
     * @return array Messages for detected errors
     */
    private function filterUsedVoucher($userId, $voucherDetails)
    {
        $sErrorMessages = [];
        if ($userId && $voucherDetails['id']) {
            $queryVoucher = $this->db->fetchAll(
                'SELECT s_order_details.id AS id
                    FROM s_order, s_order_details
                    WHERE s_order.userID = ?
                    AND s_order_details.orderID = s_order.id
                    AND s_order_details.articleordernumber = ?
                    AND s_order_details.ordernumber != \'0\'',
                [
                    $userId,
                    $voucherDetails['ordercode'],
                ]
            );

            if (!$voucherDetails['modus'] && \count($queryVoucher) >= $voucherDetails['numorder']) {
                $sErrorMessages[] = $this->snippetManager
                    ->getNamespace('frontend/basket/internalMessages')->get(
                        'VoucherFailureAlreadyUsed',
                        'This voucher was used in an previous order'
                    );

                return $sErrorMessages;
            }
        }

        return $sErrorMessages;
    }

    /**
     * Filter voucher by subshop
     *
     * @param array $voucherDetails
     *
     * @return array Messages for detected errors
     */
    private function filterSubShopVoucher($voucherDetails)
    {
        $sErrorMessages = [];

        if (!empty($voucherDetails['subshopID'])) {
            if ($this->contextService->getShopContext()->getShop()->getId() !== (int) $voucherDetails['subshopID']) {
                $sErrorMessages[] = $this->snippetManager->getNamespace('frontend/basket/internalMessages')->get(
                    'VoucherFailureNotFound',
                    'Voucher could not be found or is not valid anymore'
                );
            }
        }

        return $sErrorMessages;
    }

    /**
     * Filter voucher by customer group
     *
     * @param int   $userId         The current user id
     * @param array $voucherDetails The voucher details
     *
     * @return array Messages for detected errors
     */
    private function filterCustomerGroupVoucher($userId, $voucherDetails)
    {
        $sErrorMessages = [];

        if (!empty($voucherDetails['customergroup'])) {
            $queryCustomerGroup = [];

            if (!empty($userId)) {
                // Get customer group
                $queryCustomerGroup = $this->db->fetchRow(
                    'SELECT s_core_customergroups.id, customergroup
                    FROM s_user, s_core_customergroups
                    WHERE s_user.id = ?
                    AND s_user.customergroup = s_core_customergroups.groupkey',
                    [$userId]
                );
            }

            $customerGroup = $queryCustomerGroup['customergroup'];
            if ($customerGroup != $voucherDetails['customergroup']
                && $voucherDetails['customergroup'] != $queryCustomerGroup['id']
                && $voucherDetails['customergroup'] != $this->sSYSTEM->sUSERGROUPDATA['id']
            ) {
                $sErrorMessages[] = $this->snippetManager->getNamespace('frontend/basket/internalMessages')->get(
                    'VoucherFailureCustomerGroup',
                    'This voucher is not available for your customer group'
                );
            }
        }

        return $sErrorMessages;
    }

    /**
     * Filter voucher by product id
     *
     * @param array $voucherDetails The voucher details
     *
     * @return array Array of arrays, containing messages for detected errors and restricted products
     */
    private function filterProductVoucher($voucherDetails)
    {
        $sErrorMessages = [];
        $restrictedProducts = [];

        if (!empty($voucherDetails['restrictarticles'])) {
            $restrictedProducts = array_filter(explode(';', $voucherDetails['restrictarticles']));
            if (\count($restrictedProducts) === 0) {
                $restrictedProducts[] = $voucherDetails['restrictarticles'];
            }

            $foundMatchingProduct = $this->db->fetchOne(
                $this->db
                    ->select()
                    ->from('s_order_basket', 'id')
                    ->where('sessionID = ?', $this->session->get('sessionId'))
                    ->where('modus = 0')
                    ->where('ordernumber IN (?)', $restrictedProducts)
            );

            if (empty($foundMatchingProduct)) {
                $sErrorMessages[] = $this->snippetManager->getNamespace('frontend/basket/internalMessages')->get(
                    'VoucherFailureProducts',
                    'This voucher is only available in combination with certain products'
                );
            }
        }

        return [$sErrorMessages, $restrictedProducts];
    }

    /**
     * Filter voucher by product id
     *
     * @param array $voucherDetails The voucher details
     *
     * @return array Messages for detected errors
     */
    private function filterSupplierVoucher(array $voucherDetails)
    {
        $sErrorMessages = [];

        $allowedSupplierId = $voucherDetails['bindtosupplier'];
        if ($allowedSupplierId) {
            $allowedBasketEntriesBySupplier = $this->db->fetchRow(
                'SELECT s_order_basket.id
                FROM s_order_basket, s_articles, s_articles_supplier
                WHERE s_order_basket.articleID = s_articles.id
                AND s_articles.supplierID = ?
                AND s_order_basket.sessionID = ?',
                [$allowedSupplierId, $this->session->get('sessionId')]
            );

            if (!$allowedBasketEntriesBySupplier) {
                $allowedSupplierName = $this->db->fetchRow(
                    'SELECT name FROM s_articles_supplier WHERE id = ?',
                    [$allowedSupplierId]
                );

                $sErrorMessages[] = str_replace(
                    '{sSupplier}',
                    $allowedSupplierName['name'],
                    $this->snippetManager->getNamespace('frontend/basket/internalMessages')->get(
                        'VoucherFailureSupplier',
                        'This voucher is only available for products from {sSupplier}'
                    )
                );
            }
        }

        return $sErrorMessages;
    }

    /**
     * @return array
     */
    private function calculateVoucherValues(array $voucherDetails)
    {
        $taxRate = 0;
        if ($voucherDetails['taxconfig'] === 'none'
            || (!$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id'])
        ) {
            // if net customer group - calculate without tax
            $tax = $voucherDetails['value'] * -1;
            if ($voucherDetails['taxconfig'] === 'default' || empty($voucherDetails['taxconfig'])) {
                $taxRate = $this->config->get('sVOUCHERTAX');
            } elseif ($voucherDetails['taxconfig'] === 'auto') {
                $taxRate = $this->getMaxTax();
            } elseif ((int) $voucherDetails['taxconfig']) {
                $temporaryTax = $voucherDetails['taxconfig'];
                $getTaxRate = $this->db->fetchOne(
                    'SELECT tax FROM s_core_tax WHERE id = ?',
                    [$temporaryTax]
                );
                $taxRate = $getTaxRate;
            }
        } else {
            if ($voucherDetails['taxconfig'] === 'default' || empty($voucherDetails['taxconfig'])) {
                $tax = Cents::net((float) $voucherDetails['value'], (float) $this->config->get('sVOUCHERTAX')) * -1;
                $taxRate = $this->config->get('sVOUCHERTAX');
            // Pre 3.5.4 behaviour
            } elseif ($voucherDetails['taxconfig'] === 'auto') {
                // Check max. used tax-rate from basket
                $tax = $this->getMaxTax();
                $taxRate = $tax;
                $tax = Cents::net((float) $voucherDetails['value'], (float) $tax) * -1;
            } elseif ((int) $voucherDetails['taxconfig']) {
                // Fix defined tax
                $temporaryTax = $voucherDetails['taxconfig'];
                $getTaxRate = $this->db->fetchOne(
                    'SELECT tax FROM s_core_tax WHERE id = ?',
                    [$temporaryTax]
                );
                $taxRate = $getTaxRate;
                $tax = Cents::net((float) $voucherDetails['value'], (float) $getTaxRate) * -1;
            } else {
                // No tax
                $tax = $voucherDetails['value'] * -1;
            }
        }

        $voucherDetails['value'] *= -1;
        $freeShipping = '0';

        if ($voucherDetails['shippingfree']) {
            $freeShipping = '1';
        }

        return [$taxRate, $tax, $voucherDetails, $freeShipping];
    }

    /**
     * @param array $image
     *
     * @return array
     */
    private function getBasketImage($image)
    {
        return array_merge(
            $image,
            [
                'src' => array_merge(
                    ['original' => $image['source']],
                    array_column($image['thumbnails'], 'source')
                ),
                'srchd' => array_merge(
                    ['original' => $image['source']],
                    array_column($image['thumbnails'], 'retinaSource')
                ),
                'res' => [
                    'original' => [
                        'width' => $image['height'],
                        'height' => $image['width'],
                    ],
                ],
            ]
        );
    }

    /**
     * nuevo5: by how much the positions are below zero: in the prices of the cart, and with tax. A voucher or discount with
     * a higher tax rate than the products can be worth more than them with tax only. Tax-free orders are paid without it.
     *
     * @return array{float, float}
     */
    private function missingAmounts(float $total, float $totalWithTax): array
    {
        return [
            max(0.0, -Cents::round($total)),
            $this->session->get('taxFree') ? 0.0 : max(0.0, -Cents::round($totalWithTax)),
        ];
    }

    /**
     * nuevo5: discounts of payment method, dispatch and customer group take off the value of the products at most
     */
    private function limitDiscounts(): void
    {
        $percentNumbers = $this->cartOrderNumberProvider->getAll(CartOrderNumberProviderInterface::PAYMENT_PERCENT);
        $isPercent = static fn (array $position): bool => \in_array($position['ordernumber'], $percentNumbers, true);
        $isCustomerGroup = static fn (array $position): bool => (int) $position['modus'] === CartPositionsMode::CUSTOMER_GROUP_DISCOUNT;
        $isDiscount = static fn (array $position): bool => $position['priceNumeric'] < 0
            && ($isCustomerGroup($position) || (int) $position['modus'] === CartPositionsMode::PAYMENT_SURCHARGE_OR_DISCOUNT);

        // The fixed ones first
        if ($this->reduceDiscounts($this->loadFixedPositions(), $isDiscount)) {
            $this->sInsertSurcharge();
            $this->sInsertDiscount();
            $this->reduceDiscounts(array_filter($this->loadBasketProducts(), static fn (array $position): bool => !$isPercent($position)), $isCustomerGroup);
            $this->sInsertSurchargePercent();
        }
        $this->reduceDiscounts($this->loadBasketProducts(), static fn (array $position): bool => $isDiscount($position) && ($isPercent($position) || $isCustomerGroup($position)));
        $this->reduceDiscounts($this->loadBasketProducts(), $isDiscount);
    }

    /**
     * nuevo5: the cart without what is calculated from the rest: discounts in percent and the surcharge for small orders
     *
     * @return array<array<string, mixed>>
     */
    private function loadFixedPositions(): array
    {
        $calculated = [
            ...$this->cartOrderNumberProvider->getAll(CartOrderNumberProviderInterface::PAYMENT_PERCENT),
            ...$this->cartOrderNumberProvider->getAll(CartOrderNumberProviderInterface::SURCHARGE),
        ];

        return array_filter($this->loadBasketProducts(), static fn (array $position): bool => (int) $position['modus'] !== CartPositionsMode::CUSTOMER_GROUP_DISCOUNT
            && !\in_array($position['ordernumber'], $calculated, true));
    }

    private function isDiscountPromotion(string $orderCode): bool
    {
        return VoucherType::ofStored($this->connection->fetchOne('SELECT voucher_type FROM s_emarketing_vouchers WHERE ordercode = ?', [$orderCode])) === VoucherType::Discount;
    }

    /**
     * nuevo5: reduces the discount promotion in the cart to what the products cost after the fixed discounts. It does not
     * pay surcharges. Every refresh of the cart starts again with its full value, see sUpdateVoucher().
     *
     * @param float $forfeited what it has lost already because the products cost less
     *
     * @return array{sErrorFlag: true, sErrorMessages: list<string>, reason: string}|true the error if nothing is left of it
     */
    private function limitDiscountPromotion(float $forfeited): array|bool
    {
        $positions = array_filter($this->loadFixedPositions(), static fn (array $position): bool => (int) $position['modus'] !== CartPositionsMode::PAYMENT_SURCHARGE_OR_DISCOUNT || $position['price'] < 0);
        $before = $this->getVoucherAmount();
        if ($this->isNearZero($positions)) {
            $this->reduceDiscounts($positions, static fn (array $position): bool => (int) $position['modus'] === CartPositionsMode::VOUCHER && $position['priceNumeric'] < 0);
        }
        $used = $this->getVoucherAmount();
        $forfeited = Cents::round($forfeited + $before - $used);
        if ($forfeited <= 0) {
            return true;
        }
        if ($used <= 0) {
            $this->sDeleteArticle('voucher');

            return ['sErrorFlag' => true, 'reason' => self::VOUCHER_ABOVE_CART_VALUE, 'sErrorMessages' => [(string) $this->snippetManager->getNamespace('frontend/checkout/error_messages')->get(
                'VoucherAboveCartValue',
                'The voucher and the discounts together are worth more than the products in the shopping cart. The voucher has therefore been removed and is still valid.'
            )]];
        }
        // For the message in the cart; the amount itself is the one of the position
        $this->session->offsetSet('sBasketVoucherReduced', ['used' => $used, 'value' => Cents::round($used + $forfeited)]);

        return true;
    }

    private function getVoucherAmount(): float
    {
        return Cents::round(-(float) $this->connection->fetchOne(
            'SELECT SUM(price) FROM s_order_basket WHERE sessionID = ? AND modus = ?',
            [$this->session->get('sessionId'), CartPositionsMode::VOUCHER]
        ));
    }

    /**
     * False if the positions are worth more than 0.00 for sure. Saves loading all products for the exact amount, as almost
     * always with vouchers that are smaller than the cart.
     *
     * @param array<array<string, mixed>> $positions
     */
    private function isNearZero(array $positions): bool
    {
        $total = 0.0;
        $totalWithTax = 0.0;
        foreach ($positions as $position) {
            $amount = $position['quantity'] * $position['price'];
            // at most this much is lost by rounding each piece and the position
            $total += $amount - 0.02 * ($position['quantity'] + 1);
            $totalWithTax += $amount * (100 + $position['tax_rate']) / 100 - 0.02 * ($position['quantity'] + 1);
        }

        return min($total, $totalWithTax) <= 0;
    }

    /**
     * Reduces these discounts, each by its share, until the positions are worth 0.00 together.
     *
     * @param array<array<string, mixed>>         $positions
     * @param Closure(array<string, mixed>): bool $isDiscount
     */
    private function reduceDiscounts(array $positions, Closure $isDiscount): bool
    {
        [$positions, $total, $totalWithTax] = $this->getBasketProducts($positions);
        $missing = $this->missingAmounts($total, $totalWithTax);
        $discounts = array_values(array_filter($positions, $isDiscount));
        if ($missing === [0.0, 0.0] || $discounts === []) {
            return false;
        }

        $shares = CentSplit::divide($missing[0], array_map(static fn (array $discount): float => -(float) $discount['priceNumeric'], $discounts));
        $sharesWithTax = CentSplit::divide($missing[1], array_map(static fn (array $discount): float => -(float) ($discount['amountWithTax'] ?? 0), $discounts));
        $showsNetPrices = !$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id'];
        foreach ($discounts as $index => $discount) {
            $tax = (float) $discount['tax_rate'];
            // rounded up, otherwise a cent could be missing with tax
            $shareFromTax = ceil(Rounding::round($sharesWithTax[$index] * 10000 / (100 + $tax), 6)) / 100;
            $price = Cents::round(min(0.0, $discount['priceNumeric'] + max($shares[$index], $shareFromTax)));
            if ($price === 0.0) {
                $this->db->delete('s_order_basket', ['id = ?' => $discount['id']]);
            } else {
                $this->db->update('s_order_basket', ['price' => $price, 'netprice' => $showsNetPrices ? $price : Cents::net($price, $tax)], ['id = ?' => $discount['id']]);
            }
        }

        return true;
    }

    /**
     * Loads relevant associated data for the provided products
     * Used in sGetBasket
     *
     * @param array<array<string, mixed>> $getProducts
     *
     * @throws \Exception
     * @throws \Enlight_Event_Exception
     *
     * @return array{0: array<array<string, mixed>>, 1: float, 2: float, 3: int, 4: float}
     */
    private function getBasketProducts(array $getProducts): array
    {
        $totalAmount = 0.0;
        $discount = 0.0;
        $totalAmountWithTax = 0.0;
        $totalAmountNet = 0.0;
        $totalCount = 0;

        $numbers = [];
        foreach ($getProducts as $product) {
            if (empty($product['modus'])) {
                $numbers[] = $product['ordernumber'];
            }
        }
        $additionalDetails = $this->orderListProductService->getList($numbers, $this->contextService->getShopContext());

        $showsNetPrices = !$this->sSYSTEM->sUSERGROUPDATA['tax'] && ($this->config->get('sARTICLESOUTPUTNETTO') || $this->sSYSTEM->sUSERGROUPDATA['id']);

        foreach (array_keys($getProducts) as $key) {
            $getProducts[$key] = $this->eventManager->filter(
                'Shopware_Modules_Basket_GetBasket_FilterItemStart',
                $getProducts[$key],
                ['subject' => $this, 'getArticles' => $getProducts]
            );

            $getProducts[$key]['shippinginfo'] = empty($getProducts[$key]['modus']);

            if (!empty($getProducts[$key]['releasedate'])
                && (int) strtotime($getProducts[$key]['releasedate']) <= time()
            ) {
                $getProducts[$key]['sReleaseDate'] = $getProducts[$key]['releasedate'] = '';
            }
            $getProducts[$key]['esd'] = $getProducts[$key]['esdarticle'];

            if (empty($getProducts[$key]['minpurchase'])) {
                $getProducts[$key]['minpurchase'] = 1;
            }
            if (empty($getProducts[$key]['purchasesteps'])) {
                $getProducts[$key]['purchasesteps'] = 1;
            }
            if ($getProducts[$key]['purchasesteps'] <= 0) {
                unset($getProducts[$key]['purchasesteps']);
            }

            if (empty($getProducts[$key]['maxpurchase'])) {
                $getProducts[$key]['maxpurchase'] = $this->config->get('sMAXPURCHASE');
            }
            if (!empty($getProducts[$key]['laststock'])
                && $getProducts[$key]['instock'] < $getProducts[$key]['maxpurchase']
            ) {
                $getProducts[$key]['maxpurchase'] = $getProducts[$key]['instock'];
            }

            // Get additional basket meta data for each product
            if ($getProducts[$key]['modus'] == CartPositionsMode::PRODUCT) {
                if (isset($additionalDetails[$getProducts[$key]['ordernumber']])) {
                    $getProducts[$key]['additional_details'] = $additionalDetails[$getProducts[$key]['ordernumber']];
                    $getProducts[$key]['shippingtime'] = $additionalDetails[$getProducts[$key]['ordernumber']]['shippingtime'];
                }
            }

            $getUnitData = [];

            // If unitID is set, query it
            if (!empty($getProducts[$key]['unitID'])) {
                $getUnitData = $this->moduleManager->Articles()->sGetUnit($getProducts[$key]['unitID']);
                $getProducts[$key]['itemUnit'] = $getUnitData['description'];
            } else {
                unset($getProducts[$key]['unitID']);
            }

            if (!empty($getProducts[$key]['packunit'])) {
                $getPackUnit = [];

                // If we are loading a variant, look for a translation in the variant translation set
                if ($getProducts[$key]['mainDetailId'] != $getProducts[$key]['articleDetailId']) {
                    $getPackUnit = $this->moduleManager->Articles()->sGetTranslation(
                        [],
                        $getProducts[$key]['articleDetailId'],
                        'variant',
                        $this->sSYSTEM->sLanguage
                    );
                }

                // If we are using the main variant or the variant has no translation
                // look for translation in the product translation set
                if ($getProducts[$key]['mainDetailId'] == $getProducts[$key]['articleDetailId']
                    || empty($getPackUnit['packunit'])
                ) {
                    $getPackUnit = $this->moduleManager->Articles()->sGetTranslation(
                        [],
                        $getProducts[$key]['articleID'],
                        'article',
                        $this->sSYSTEM->sLanguage
                    );
                }

                if (!empty($getPackUnit['packunit'])) {
                    $getProducts[$key]['packunit'] = $getPackUnit['packunit'];
                }
            }

            $quantity = $getProducts[$key]['quantity'];
            $price = $getProducts[$key]['price'];
            $netprice = $getProducts[$key]['netprice'];
            $tax = $getProducts[$key]['tax_rate'];

            // If shop is in net mode, we have to consider
            // the tax separately
            if ($showsNetPrices) {
                if (empty($getProducts[$key]['modus'])) {
                    $getProducts[$key]['amountWithTax'] = Shopware()->Container()->get('shopware.cart.net_rounding')
                        ->round($netprice, $tax, $quantity);

                    // If basket comprised any discount, calculate brutto-value for the discount
                    if ($this->sSYSTEM->sUSERGROUPDATA['basketdiscount'] && $this->sCheckForDiscount()) {
                        $discount += ($getProducts[$key]['amountWithTax'] / 100 * $this->sSYSTEM->sUSERGROUPDATA['basketdiscount']);
                    }
                } elseif ($getProducts[$key]['modus'] == CartPositionsMode::CUSTOMER_GROUP_DISCOUNT) {
                    $getProducts[$key]['amountWithTax'] = Rounding::round(1 * (Rounding::round($price, 2) / 100 * (100 + $tax)), 2);
                // Basket discount
                } elseif ($getProducts[$key]['modus'] == CartPositionsMode::VOUCHER) {
                    $getProducts[$key]['amountWithTax'] = Rounding::round(1 * (Rounding::round($price, 2) / 100 * (100 + $tax)), 2);

                    if ($this->sSYSTEM->sUSERGROUPDATA['basketdiscount'] && $this->sCheckForDiscount()) {
                        $discount += ($getProducts[$key]['amountWithTax'] / 100 * $this->sSYSTEM->sUSERGROUPDATA['basketdiscount']);
                    }
                } elseif ($getProducts[$key]['modus'] == CartPositionsMode::PAYMENT_SURCHARGE_OR_DISCOUNT
                                 || $getProducts[$key]['modus'] == CartPositionsMode::SWAG_BUNDLE_DISCOUNT
                ) {
                    $getProducts[$key]['amountWithTax'] = Rounding::round(1 * ($price / 100 * (100 + $tax)), 2);
                    if ($this->sSYSTEM->sUSERGROUPDATA['basketdiscount'] && $this->sCheckForDiscount()) {
                        $discount += ($getProducts[$key]['amountWithTax'] / 100 * $this->sSYSTEM->sUSERGROUPDATA['basketdiscount']);
                    }
                }
            }

            $getProducts[$key]['amount'] = $quantity * Rounding::round($price, 2);

            // reset purchaseunit and save the original value in purchaseunitTemp
            if ($getProducts[$key]['purchaseunit'] > 0) {
                $getProducts[$key]['purchaseunitTemp'] = $getProducts[$key]['purchaseunit'];
                $getProducts[$key]['purchaseunit'] = 1;
            }

            // If price per unit is not referring to 1, calculate base-price
            // Choose 1000, quantity refers to 500, calculate price / 1000 * 500 as reference
            if ($getProducts[$key]['purchaseunit'] != 0) {
                $getProducts[$key]['itemInfo'] = $getProducts[$key]['purchaseunit'] . " {$getUnitData['description']} / " . $this->moduleManager->Articles()->sFormatPrice($getProducts[$key]['amount'] / $quantity * $getProducts[$key]['purchaseunit']);
                $getProducts[$key]['itemInfoArray']['reference'] = $getProducts[$key]['purchaseunit'];
                $getProducts[$key]['itemInfoArray']['unit'] = $getUnitData;
                $getProducts[$key]['itemInfoArray']['price'] = $this->moduleManager->Articles()->sFormatPrice($getProducts[$key]['amount'] / $quantity * $getProducts[$key]['purchaseunit']);
            }

            if ($showsNetPrices) {
                $getProducts[$key]['amountnet'] = $quantity * Rounding::round($getProducts[$key]['modus'] == CartPositionsMode::VOUCHER ? $price : $netprice, 2);
            } else {
                // nuevo5: from the amount, as the documents. The stored net price of a piece has lost decimal places.
                $getProducts[$key]['amountnet'] = Cents::net($getProducts[$key]['amount'], (float) $tax);
            }

            $totalAmount += Rounding::round($getProducts[$key]['amount'], 2);
            // Needed if shop is in net-mode
            if (isset($getProducts[$key]['amountWithTax'])) {
                $totalAmountWithTax += Rounding::round($getProducts[$key]['amountWithTax'], 2);
            }

            // Ignore vouchers and premiums by counting products
            if (!$getProducts[$key]['modus']) {
                ++$totalCount;
            }

            $totalAmountNet += Rounding::round($getProducts[$key]['amountnet'], 2);

            $getProducts[$key]['priceNumeric'] = $getProducts[$key]['price'];
            $getProducts[$key]['amountNumeric'] = $getProducts[$key]['amount'];
            $getProducts[$key]['amountnetNumeric'] = $getProducts[$key]['amountnet'];
            $getProducts[$key]['price'] = $this->moduleManager->Articles()
                ->sFormatPrice($getProducts[$key]['price']);
            $getProducts[$key]['amount'] = $this->moduleManager->Articles()
                ->sFormatPrice($getProducts[$key]['amount']);
            $getProducts[$key]['amountnet'] = $this->moduleManager->Articles()
                ->sFormatPrice($getProducts[$key]['amountnet']);

            if (!empty($getProducts[$key]['purchaseunitTemp'])) {
                $getProducts[$key]['purchaseunit'] = $getProducts[$key]['purchaseunitTemp'];
                $getProducts[$key]['itemInfo'] = $getProducts[$key]['purchaseunit'] . " {$getUnitData['description']} / " . $this->moduleManager->Articles()->sFormatPrice(str_replace(',', '.', $getProducts[$key]['amount']) / $quantity);
            }

            if (!empty($getProducts[$key]['additional_details']['image'])) {
                $getProducts[$key]['image'] = $this->getBasketImage($getProducts[$key]['additional_details']['image']);
            } elseif ((int) $getProducts[$key]['modus'] === CartPositionsMode::PREMIUM_PRODUCT && !empty($getProducts[$key]['articleID'])) {
                $getProducts[$key]['image'] = $this->moduleManager->Articles()
                    ->sGetArticlePictures(
                        $getProducts[$key]['articleID'],
                        true,
                        $this->config->get('sTHUMBBASKET'),
                        $getProducts[$key]['ordernumber']
                    );
            }

            // Links to details, basket
            $getProducts[$key]['linkDetails'] = $this->config->get('sBASEFILE') . '?sViewport=detail&sArticle=' . $getProducts[$key]['articleID'];
            if ($getProducts[$key]['modus'] == CartPositionsMode::VOUCHER) {
                $getProducts[$key]['linkDelete'] = $this->config->get('sBASEFILE') . '?sViewport=basket&sDelete=voucher';
            } else {
                $getProducts[$key]['linkDelete'] = $this->config->get('sBASEFILE') . '?sViewport=basket&sDelete=' . $getProducts[$key]['id'];
            }

            $getProducts[$key]['linkNote'] = $this->config->get('sBASEFILE') . '?sViewport=note&sAdd=' . $getProducts[$key]['ordernumber'];

            $getProducts[$key] = $this->eventManager->filter(
                'Shopware_Modules_Basket_GetBasket_FilterItemEnd',
                $getProducts[$key],
                ['subject' => $this, 'getArticles' => $getProducts]
            );
        }

        return [$getProducts, $totalAmount, $totalAmountWithTax, $totalCount, $totalAmountNet];
    }

    /**
     * @throws \Enlight_Event_Exception
     *
     * @return array<array<string, mixed>>
     */
    private function loadBasketProducts(): array
    {
        $attrs = $this->fieldHelper->getTableFields('s_order_basket_attributes', 's_order_basket_attributes');

        $sql = "
        SELECT
            s_order_basket.*,
            COALESCE (NULLIF(ad.packunit, ''), mad.packunit) AS packunit,
            a.main_detail_id AS mainDetailId,
            ad.id AS articleDetailId,
            ad.minpurchase,
            a.taxID,
            ad.instock AS instock,
            ad.suppliernumber,
            ad.maxpurchase,
            ad.purchasesteps,
            ad.purchaseunit,
            COALESCE (ad.unitID, mad.unitID) AS unitID,
            ad.laststock,
            ad.shippingtime,
            ad.releasedate,
            ad.releasedate AS sReleaseDate,
            COALESCE (ad.ean, mad.ean) AS ean,
            ad.stockmin,
            s_order_basket_attributes.attribute1 as ob_attr1,
            s_order_basket_attributes.attribute2 as ob_attr2,
            s_order_basket_attributes.attribute3 as ob_attr3,
            s_order_basket_attributes.attribute4 as ob_attr4,
            s_order_basket_attributes.attribute5 as ob_attr5,
            s_order_basket_attributes.attribute6 as ob_attr6,
           " . implode(',', $attrs) . '
        FROM s_order_basket
        LEFT JOIN s_articles_details AS ad ON ad.ordernumber = s_order_basket.ordernumber
        LEFT JOIN s_articles a ON (a.id = ad.articleID)
        LEFT JOIN s_articles_details AS mad ON mad.id = a.main_detail_id
        LEFT JOIN s_order_basket_attributes ON s_order_basket.id = s_order_basket_attributes.basketID
        WHERE sessionID=?
        ORDER BY id ASC, datum DESC
        ';
        $sql = $this->eventManager->filter(
            'Shopware_Modules_Basket_GetBasket_FilterSQL',
            $sql,
            ['subject' => $this]
        );

        return $this->db->fetchAll($sql, [$this->session->get('sessionId')]);
    }

    /**
     * Gets additional product info for sUpdateArticle
     *
     * @param array<CartItemStruct> $cartItems
     */
    private function getAdditionalInfoForUpdateProduct(array $cartItems): void
    {
        $ids = [];
        foreach ($cartItems as $cartItem) {
            $ids[] = $cartItem->getId();
        }

        $sql = <<<SQL
SELECT s_order_basket.id,
       s_articles_details.minpurchase,
       s_articles_details.purchasesteps,
       s_articles_details.maxpurchase,
       s_articles_details.purchaseunit,
       pricegroupID,
       pricegroupActive,
       s_order_basket.ordernumber,
       s_order_basket.articleID,
       GROUP_CONCAT(avoid.customergroupID SEPARATOR '|') as blocked_customer_groups,
       IFNULL(catRo.id, 0) as hasCategory,
       s_articles_details.ordernumber
FROM s_articles, s_order_basket, s_articles_details
LEFT JOIN s_articles_avoid_customergroups avoid
  ON avoid.articleID = s_articles_details.articleID
LEFT JOIN s_articles_categories_ro catRo ON(catRo.articleID = s_articles_details.articleID AND catRo.categoryID = :mainCategoryId)
WHERE s_order_basket.articleID = s_articles.id
AND s_order_basket.ordernumber = s_articles_details.ordernumber
AND s_order_basket.id IN (:ids)
AND s_order_basket.sessionID = :sessionId
GROUP BY s_articles.id, s_order_basket.id
SQL;

        $stmt = $this->connection->executeQuery(
            $sql,
            [
                'ids' => $ids,
                'sessionId' => $this->session->get('sessionId'),
                'mainCategoryId' => $this->contextService->getContext()->getShop()->getCategory()->getId(),
            ],
            [
                'ids' => ArrayParameterType::INTEGER,
                'sessionId' => ParameterType::STRING,
                'mainCategoryId' => ParameterType::INTEGER,
            ]
        );

        $additionalInformation = $stmt->fetchAllAssociativeIndexed();
        $products = Shopware()->Container()->get(ListProductGatewayInterface::class)->getList(
            array_column($additionalInformation, 'ordernumber'),
            $this->contextService->getShopContext()
        );
        $this->additionalTextService->buildAdditionalTextLists(
            $products,
            $this->contextService->getShopContext()
        );

        foreach ($cartItems as $cartItem) {
            $additionalInfo = [];
            $quantity = $cartItem->getQuantity();

            if ($additionalInformation[$cartItem->getId()]) {
                $additionalInfo = $additionalInformation[$cartItem->getId()];
            }
            // Check if quantity matches minimum purchase
            if (!$additionalInfo['minpurchase']) {
                $additionalInfo['minpurchase'] = 1;
            }

            $additionalInfo['blocked_customer_groups'] = array_filter(explode('|', $additionalInfo['blocked_customer_groups']));

            if ($quantity < $additionalInfo['minpurchase']) {
                $quantity = $additionalInfo['minpurchase'];
            }

            // Check if quantity matches the step requirements
            if (!$additionalInfo['purchasesteps']) {
                $additionalInfo['purchasesteps'] = 1;
            }

            if (($quantity / $additionalInfo['purchasesteps']) != (int) ($quantity / $additionalInfo['purchasesteps'])) {
                $quantity = (int) (($quantity / $additionalInfo['purchasesteps']) * $additionalInfo['purchasesteps']);
            }

            $maxPurchase = $this->config->get('sMAXPURCHASE');
            if (empty($additionalInfo['maxpurchase']) && !empty($maxPurchase)) {
                $additionalInfo['maxpurchase'] = $maxPurchase;
            }

            // Check if quantity matches max purchase
            if ($quantity > $additionalInfo['maxpurchase'] && !empty($additionalInfo['maxpurchase'])) {
                $quantity = $additionalInfo['maxpurchase'];
            }

            if (!empty($additionalInfo['purchaseunit'])) {
                $additionalInfo['purchaseunit'] = 1;
            }

            if (isset($products[$additionalInfo['ordernumber']])) {
                $additionalInfo['product'] = $products[$additionalInfo['ordernumber']];

                $additionalInfo['name'] = $additionalInfo['product']->getName();

                if ($additionalInfo['product']->getAdditional()) {
                    $additionalInfo['name'] .= ' ' . $additionalInfo['product']->getAdditional();
                }
            }

            $cartItem->setQuantity($quantity);
            $cartItem->setAdditionalInfo($additionalInfo);
        }
    }

    /**
     * Gets product base price info for sUpdateArticle
     *
     * @param CartItemStruct[] $cartItems
     *
     * @throws \Enlight_Event_Exception
     */
    private function getPricesForItemUpdates(array $cartItems)
    {
        $ids = [];
        foreach ($cartItems as $cartItem) {
            $ids[] = $cartItem->getId();
        }
        $defaultPriceGroup = 'EK';

        $queryBuilder = $this->connection->createQueryBuilder()
            ->select('order_cart.id, product_price.pricegroup, product_price.price, product.taxID, tax.tax,
              order_cart.tax_rate, product_detail.id AS articleDetailsID, product_detail.articleID,
              order_cart.config, order_cart.ordernumber, product_price.from, product_price.to')
            ->from('s_order_basket', 'order_cart')
            ->innerJoin('order_cart', 's_articles_details', 'product_detail', 'order_cart.ordernumber = product_detail.ordernumber')
            ->innerJoin('product_detail', 's_articles', 'product', 'product.id = product_detail.articleID')
            ->innerJoin('product_detail', 's_articles_prices', 'product_price', 'product_detail.id = product_price.articledetailsID')
            ->innerJoin('product', 's_core_tax', 'tax', 'product.taxID = tax.id')
            ->where('order_cart.id IN (:ids) AND order_cart.sessionID = :sessionId')
            ->andWhere('product_price.pricegroup = :pricegroup OR product_price.pricegroup = :defaultPriceGroup')
            // nuevo5: the last matching row counts, so the price must not depend on the order the database chooses
            ->orderBy('product_price.`from`', 'ASC')
            ->addOrderBy('product_price.id', 'ASC')
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER)
            ->setParameter('sessionId', $this->session->get('sessionId'))
            ->setParameter('pricegroup', $this->sSYSTEM->sUSERGROUP)
            ->setParameter('defaultPriceGroup', $defaultPriceGroup);

        $this->eventManager->notify(
            'Shopware_Modules_Basket_getPricesForItemUpdates_QueryBuilder',
            [
                'subject' => $this,
                'queryBuilder' => $queryBuilder,
            ]
        );

        $itemPrices = GroupedResult::fetchAllAssociativeGrouped($queryBuilder->executeQuery());
        $customerPriceGroup = $this->sSYSTEM->sUSERGROUP;

        /** @var CartItemStruct $cartItem */
        foreach ($cartItems as $cartItem) {
            $quantity = $cartItem->getQuantity();
            $prices = $itemPrices[$cartItem->getId()];
            $additionalInfo = $cartItem->getAdditionalInfo();
            $priceResult = [];

            $prices = $this->eventManager->filter(
                'Shopware_Modules_Basket_getPricesForItemUpdates_FilterCartItemPrices',
                $prices,
                [
                    'subject' => $this,
                    'quantity' => $quantity,
                    'additionalInfo' => $additionalInfo,
                ]
            );

            if ($prices === null) {
                continue;
            }

            foreach ($prices as $price) {
                if ($additionalInfo['pricegroupActive'] && $price['from'] === '1') {
                    $priceResult[$price['pricegroup']] = $price;
                } elseif ((int) $price['from'] <= $quantity && ((int) $price['to'] >= $quantity || (int) $price['to'] === 0)) {
                    $priceResult[$price['pricegroup']] = $price;
                }
            }
            $updatedPrice = $priceResult[$defaultPriceGroup];
            if (isset($priceResult[$customerPriceGroup])) {
                $updatedPrice = $priceResult[$customerPriceGroup];
            }

            $updatedPrice = $this->eventManager->filter(
                'Shopware_Modules_Basket_getPriceForUpdateArticle_FilterPrice',
                $updatedPrice,
                [
                    'id' => $cartItem->getId(),
                    'subject' => $this,
                    'quantity' => $quantity,
                ]
            );

            $cartItem->setUpdatedPrice($updatedPrice);
        }
    }

    /**
     * Calculates product tax values for sUpdateArticle
     *
     * @param int $quantity
     *
     * @throws \Enlight_Exception
     *
     * @return array
     */
    private function getTaxesForUpdateProduct($quantity, array $queryNewPrice, array $queryAdditionalInfo)
    {
        // Determinate tax rate for this cart position
        $taxRate = $this->moduleManager->Articles()->getTaxRateByConditions($queryNewPrice['taxID']);

        $netPrice = $queryNewPrice['price'];

        // Recalculate price if purchase unit is set
        $grossPrice = $this->moduleManager->Articles()->sCalculatingPriceNum(
            $netPrice,
            $queryNewPrice['tax'],
            false,
            false,
            $queryNewPrice['taxID'],
            false,
            $queryNewPrice
        );

        // Check if tax free
        if (($this->config->get('sARTICLESOUTPUTNETTO') && !$this->sSYSTEM->sUSERGROUPDATA['tax'])
            || (!$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id'])
        ) {
            $netPrice = $grossPrice;
        } else {
            // Round to right value, if no purchase unit is set
            if ($queryAdditionalInfo['purchaseunit'] == 1) {
                $grossPrice = Rounding::round($grossPrice, 2);
            }
            // Consider global discount for net price
            $netPrice = $grossPrice / (100 + $taxRate) * 100;
        }

        // Recalculate price per item, if purchase unit is set
        if ($queryAdditionalInfo['purchaseunit'] != 0) {
            $grossPrice = $grossPrice / $queryAdditionalInfo['purchaseunit'];
            $netPrice = $netPrice / $queryAdditionalInfo['purchaseunit'];
        }

        if (empty($this->sSYSTEM->sCurrency['factor'])) {
            $this->sSYSTEM->sCurrency['factor'] = 1;
        }

        if ($queryAdditionalInfo['pricegroupActive']) {
            $grossPrice = $this->moduleManager->Articles()->sGetPricegroupDiscount(
                $this->sSYSTEM->sUSERGROUP,
                $queryAdditionalInfo['pricegroupID'],
                $grossPrice,
                $quantity,
                false
            );
            $grossPrice = $this->moduleManager->Articles()->sRound($grossPrice);
            if (($this->config->get('sARTICLESOUTPUTNETTO') && !$this->sSYSTEM->sUSERGROUPDATA['tax'])
                || (!$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id'])
            ) {
                $netPrice = $this->moduleManager->Articles()->sRound(
                    $this->moduleManager->Articles()->sGetPricegroupDiscount(
                        $this->sSYSTEM->sUSERGROUP,
                        $queryAdditionalInfo['pricegroupID'],
                        $netPrice,
                        $quantity,
                        false
                    )
                );
            } else {
                // nuevo5: as without a price group, only the amount of the position is rounded
                $netPrice = $grossPrice / (100 + $taxRate) * 100;
            }
        }

        return [$taxRate, $netPrice, $grossPrice];
    }

    /**
     * @throws \Enlight_Exception
     *
     * @return array
     */
    private function getPriceForAddProduct(array $product)
    {
        $defaultPriceGroup = 'EK';

        $prices = $this->connection->createQueryBuilder()
            ->select('price.pricegroup, price, tax.tax')
            ->from('s_articles_details', 'product_detail')
            ->innerJoin('product_detail', 's_articles_prices', 'price', 'product_detail.id = price.articledetailsID')
            ->innerJoin('product_detail', 's_core_tax', 'tax', 'tax.id = :taxId')
            ->where('product_detail.id = :detailId')
            ->andWhere('price.pricegroup = :pricegroup OR price.pricegroup = :defaultPriceGroup')
            ->setParameter('detailId', $product['articledetailsID'])
            ->setParameter('taxId', $product['taxID'])
            ->setParameter('pricegroup', $this->sSYSTEM->sUSERGROUP)
            ->setParameter('defaultPriceGroup', $defaultPriceGroup)
            ->executeQuery()
            ->fetchAllAssociativeIndexed();

        $price = $prices[$defaultPriceGroup];

        if (isset($prices[$this->sSYSTEM->sUSERGROUP]['price'])) {
            $price = $prices[$this->sSYSTEM->sUSERGROUP];
        }

        if (!$price['price'] && !$product['free']) {
            // No price could acquired
            throw new Enlight_Exception('BASKET-INSERT #01 No price acquired');
        }

        // If configuration product
        if (($this->config->get('sARTICLESOUTPUTNETTO') && !$this->sSYSTEM->sUSERGROUPDATA['tax'])
            || (!$this->sSYSTEM->sUSERGROUPDATA['tax'] && $this->sSYSTEM->sUSERGROUPDATA['id'])
        ) {
            // If netto set both values to net-price
            $price['price'] = $this->moduleManager->Articles()->sCalculatingPriceNum(
                $price['price'],
                $price['tax'],
                false,
                false,
                $product['taxID'],
                false,
                $product
            );
            $price['netprice'] = $price['price'];
        } else {
            // If brutto, save net
            $price['netprice'] = $price['price'];
            $price['price'] = $this->moduleManager->Articles()->sCalculatingPriceNum(
                $price['price'],
                $price['tax'],
                false,
                false,
                $product['taxID'],
                false,
                $product
            );
        }

        return $price;
    }

    /**
     * Get product data for sAddArticle
     *
     * @param string $id Product order number
     *
     * @throws \Exception
     *
     * @return array|false Product data, or false if none found
     */
    private function getProductForAddProduct($id)
    {
        $sql = '
            SELECT s_articles.id AS articleID, s_articles.main_detail_id, name AS articleName, taxID,
              additionaltext, s_articles_details.shippingfree, s_articles_details.laststock, instock,
              s_articles_details.id as articledetailsID, ordernumber,
              s_articles_details.minpurchase,
              s_articles.configurator_set_id
            FROM s_articles, s_articles_details
            WHERE s_articles_details.ordernumber = ?
            AND s_articles_details.articleID = s_articles.id
            AND s_articles.active = 1
            AND (
                SELECT articleID
                FROM s_articles_avoid_customergroups
                WHERE articleID = s_articles.id AND customergroupID = ?
            ) IS NULL
        ';

        $product = $this->db->fetchRow(
            $sql,
            [$id, $this->sSYSTEM->sUSERGROUPDATA['id']]
        );

        $product = $this->eventManager->filter(
            'Shopware_Modules_Basket_getArticleForAddArticle_FilterArticle',
            $product,
            [
                'id' => $id,
                'subject' => $this,
                'partner' => $this->sSYSTEM->_SESSION['sPartner'],
            ]
        );

        if (!$product) {
            return false;
        }

        $product = $this->moduleManager->Articles()->sGetTranslation(
            $product,
            $product['articleID'],
            'article'
        );

        $product = $this->moduleManager->Articles()->sGetTranslation(
            $product,
            $product['articledetailsID'],
            'variant'
        );

        if ($product['configurator_set_id'] > 0) {
            $context = $this->contextService->getShopContext();
            $productStruct = Shopware()->Container()->get(ListProductServiceInterface::class)
                ->get($product['ordernumber'], $context);
            if ($productStruct === null) {
                return false;
            }
            $productStruct = $this->additionalTextService->buildAdditionalText($productStruct, $context);
            $product['additionaltext'] = $productStruct->getAdditional();
        }

        return $product;
    }

    private function getBasketQuantity(int $quantity, array $basketProduct, array $product): int
    {
        $newQuantity = ($quantity + $basketProduct['quantity']) ?: 0;

        if ($product['laststock'] && $newQuantity > $product['instock']) {
            return (int) $product['instock'];
        }

        return (int) $newQuantity;
    }
}
