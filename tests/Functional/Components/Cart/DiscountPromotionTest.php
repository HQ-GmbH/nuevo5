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

namespace Shopware\Tests\Functional\Components\Cart;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Voucher\VoucherType;
use Nuevo5\Math\Cents;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use sBasket;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Locale;
use Shopware\Tests\Functional\Components\CheckoutTest;
use Shopware_Models_Document_Order;

/**
 * A discount promotion that is worth more than the products is reduced to their value, the rest is forfeited. Vouchers without
 * a type: see VoucherAboveCartValueTest.
 */
#[Group('Basket')]
class DiscountPromotionTest extends CheckoutTest
{
    public bool $clearBasketOnReset = false;

    private Connection $connection;

    private sBasket $basket;

    public function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->basket = $this->getContainer()->get('modules')->Basket();
        $this->prepareOrders();
    }

    protected function tearDown(): void
    {
        $this->resetOrders();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, float}>
     */
    public static function customerGroups(): array
    {
        return ['gross prices' => ['EK', 14.18], 'net prices' => ['H', 11.92]];
    }

    /**
     * The customer pays the shipping costs only. Position, order and invoice have the same amount.
     */
    #[DataProvider('customerGroups')]
    public function testIsReducedToTheValueOfTheProducts(string $group, float $price): void
    {
        $this->loginFrontendCustomer($group);
        $this->addProduct($this->createProduct(14.18, 19.0));
        $this->addVoucher(20.0);
        foreach (['/checkout/cart', '/checkout/ajaxCart', '/checkout/confirm', '/checkout/confirm'] as $page) {
            $this->reset();
            $this->dispatch($page);
            static::assertSame([0 => $price, 2 => -$price], $this->amounts(), $page);
            static::assertSame(['used' => $price, 'value' => 20.0], $this->View()->getAssign('sBasketVoucherReduced'));
            static::assertNull($this->View()->getAssign('sBasketVoucherRemovedInCart'));
            $body = $this->Response()->getBody();
            static::assertIsString($body);
            static::assertStringContainsString('Genutzt werden ' . number_format($price, 2, ','), $body, $page);
            static::assertStringContainsString('Der Rabatt ist höher als der Warenwert', $body, $page);
        }

        $order = $this->finishOrder();
        static::assertGreaterThan(0.0, (float) $order['invoice_shipping']);
        static::assertSame((float) $order['invoice_shipping'], (float) $order['invoice_amount']);
        static::assertSame((float) $order['invoice_shipping_net'], (float) $order['invoice_amount_net']);
        static::assertSame(-$price, (float) $this->connection->fetchOne('SELECT price FROM s_order_details WHERE orderID = ? AND modus = 2', [$order['id']]));
        $this->assertInvoice($order);
    }

    /**
     * Cart, order and invoice have the name of the position; it does not depend on the entry in s_emarketing_vouchers later.
     */
    #[TestWith(['de_DE', false, 'Rabatt'])]
    #[TestWith(['de_DE', true, 'Rabatt 100 %'])]
    #[TestWith(['en_GB', false, 'Discount'])]
    public function testNameOfThePosition(string $language, bool $percental, string $name): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0));
        $snippets = $this->getContainer()->get('snippets');
        $locale = $this->getContainer()->get(ModelManager::class)->getRepository(Locale::class)->findOneBy(['locale' => $language]);
        static::assertInstanceOf(Locale::class, $locale);
        $snippets->setLocale($locale);
        try {
            $this->addVoucher($percental ? 100.0 : 20.0, 'default', $percental);
        } finally {
            $snippets->setShop($this->getContainer()->get('shop'));
        }
        static::assertSame($name, $this->connection->fetchOne('SELECT articlename FROM s_order_basket WHERE modus = 2'));
        if ($language !== 'de_DE') {
            return;
        }

        $this->visitConfirm();
        $order = $this->finishOrder();
        static::assertSame($name, $this->connection->fetchOne('SELECT name FROM s_order_details WHERE orderID = ? AND modus = 2', [$order['id']]));
        $document = new Shopware_Models_Document_Order((int) $order['id'], ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => true]);
        static::assertSame([$name], array_column(array_filter((array) $document->__get('positions'), static fn (array $position): bool => (int) $position['modus'] === 2), 'name'));
    }

    /**
     * Without a type it is a voucher, as before.
     */
    public function testNameWithoutAType(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0));
        static::assertTrue($this->basket->sAddVoucher($this->createVoucher(5.0, 0, false)));
        $this->visitConfirm();

        static::assertSame('Gutschein', $this->connection->fetchOne('SELECT articlename FROM s_order_basket WHERE modus = 2'));
    }

    #[DataProvider('customerGroups')]
    public function testFollowsTheQuantity(string $group, float $price): void
    {
        $this->loginFrontendCustomer($group);
        $this->addProduct($this->createProduct(14.18, 19.0));
        $this->addVoucher(20.0);
        $this->visitConfirm();
        foreach ([2 => 20.0, 1 => $price, 3 => 20.0] as $quantity => $used) {
            $this->basket->sUpdateArticle((int) $this->connection->fetchOne('SELECT id FROM s_order_basket WHERE modus = 0'), $quantity);
            $this->visitConfirm();
            static::assertSame([0 => Cents::round($quantity * $price), 2 => -$used], $this->amounts());
            static::assertSame($used < 20.0, $this->View()->getAssign('sBasketVoucherReduced') !== null);
        }
        $order = $this->finishOrder();
        static::assertEqualsWithDelta(42.54 - ($group === 'EK' ? 20.0 : 23.8) + (float) $order['invoice_shipping'], (float) $order['invoice_amount'], 0.011);
    }

    /**
     * With proportional taxes nothing is left at any rate.
     */
    #[TestWith(['EK'])]
    #[TestWith(['H'])]
    public function testSeveralTaxRates(string $group): void
    {
        $this->setConfig('proportionalTaxCalculation', true);
        foreach ([[14.18, 20.0], [0.03, 99.99], [33.33, 0.07]] as [$high, $low]) {
            $this->loginFrontendCustomer($group);
            $this->connection->executeStatement('DELETE FROM s_order_basket');
            $this->addProduct($this->createProduct($high, 19.0));
            $this->addProduct($this->createProduct($low, 7.0));
            $this->addVoucher(500.0, 'auto');
            $this->visitConfirm();
            $this->visitConfirm();

            static::assertSame(['Rabatt (19%)', 'Rabatt (7%)'], $this->connection->fetchFirstColumn('SELECT articlename FROM s_order_basket WHERE modus = 2 ORDER BY articlename'));
            foreach ($this->connection->fetchAllKeyValue('SELECT tax_rate, SUM(ROUND(price, 2)) FROM s_order_basket GROUP BY tax_rate') as $rate => $left) {
                static::assertEqualsWithDelta(0.0, (float) $left, $group === 'EK' ? 0.001 : 0.011, $rate . ' %');
            }
            $order = $this->finishOrder();
            static::assertEqualsWithDelta((float) $order['invoice_shipping'], (float) $order['invoice_amount'], 0.011);
            static::assertGreaterThanOrEqual((float) $order['invoice_shipping'], (float) $order['invoice_amount']);
            $this->assertInvoice($order);
        }
    }

    /**
     * 93.46 net with 7 % are 100.00, a voucher of 84.03 net with 19 % as well.
     */
    public function testNetPricesAndAHigherTaxRateOfTheVoucher(): void
    {
        foreach ([[false, 84.03], [true, 93.46]] as [$taxFree, $used]) {
            $this->connection->executeStatement('UPDATE s_core_countries SET taxfree = ?', [(int) $taxFree]);
            $this->loginFrontendCustomer('H');
            $this->connection->executeStatement('DELETE FROM s_order_basket');
            $this->addProduct($this->createProduct(100.0, 7.0));
            $this->addVoucher(93.46, 'default');
            $this->visitConfirm();

            static::assertSame([0 => 93.46, 2 => -$used], $this->amounts());
            static::assertSame($taxFree ? null : ['used' => $used, 'value' => 93.46], $this->View()->getAssign('sBasketVoucherReduced'));
            $order = $this->finishOrder();
            static::assertSame((float) $order['invoice_shipping'], (float) $order['invoice_amount']);
        }
    }

    /**
     * The fixed discount counts first. The surcharge for small orders is paid, percentages are calculated from the rest.
     */
    #[DataProvider('customerGroups')]
    public function testWithOtherDiscountsAndSurcharges(string $group, float $price): void
    {
        foreach ([false, true] as $proportional) {
            $this->setConfig('proportionalTaxCalculation', $proportional);
            $this->setPaymentSurcharge(-5.0, -10.0);
            $this->setCustomerGroupSurcharge(50.0, 3.0);
            $this->addCustomerGroupDiscount($group, 1, 5.0);
            $this->loginFrontendCustomer($group);
            $this->connection->executeStatement('DELETE FROM s_order_basket');
            $this->addProduct($this->createProduct(14.18, 19.0));
            $this->addVoucher(20.0, 'auto');
            $this->visitConfirm();
            $first = $this->amounts();
            for ($call = 0; $call < 3; ++$call) {
                $this->visitConfirm();
                static::assertSame($first, $this->amounts());
            }

            static::assertSame([$price, Cents::round(5.0 - $price)], [$first[0], $first[2]]);
            static::assertSame(3.0, (float) $this->connection->fetchOne('SELECT price FROM s_order_basket WHERE modus = 4 AND price > 0'));
            static::assertGreaterThan(0.0, array_sum($first));
            static::assertNotEmpty($this->finishOrder());
        }
    }

    public function testDoesNotPayTheSurchargeOfThePaymentMethod(): void
    {
        $this->loginFrontendCustomer();
        $this->setPaymentSurcharge(3.0);
        $this->addProduct($this->createProduct(14.18, 19.0));
        $this->addVoucher(20.0);
        $this->visitConfirm();

        static::assertSame([0 => 14.18, 2 => -14.18, 4 => 3.0], $this->amounts());
    }

    /**
     * Nothing is left for the voucher, so it is not redeemed for nothing.
     */
    public function testLeavesTheCartIfOtherDiscountsTakeOffEverything(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0));
        $code = $this->addVoucher(20.0);
        $this->setPaymentSurcharge(-50.0);
        $this->visitConfirm();

        static::assertSame([0 => 14.18, 4 => -14.18], $this->amounts());
        static::assertSame([sBasket::VOUCHER_ABOVE_CART_VALUE, null], [$this->View()->getAssign('sBasketVoucherRemovedInCart'), $this->View()->getAssign('sBasketVoucherReduced')]);
        $result = $this->basket->sAddVoucher($code);
        static::assertIsArray($result);
        static::assertStringContainsString('bleibt gültig', $result['sErrorMessages'][0]);
        static::assertSame([0 => 14.18, 4 => -14.18], $this->amounts());
    }

    public function testInPercent(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0));
        $this->addVoucher(100.0, '0', true);
        $this->visitConfirm();
        static::assertSame([0 => 14.18, 2 => -14.18], $this->amounts());
        static::assertNull($this->View()->getAssign('sBasketVoucherReduced'));

        $this->setPaymentSurcharge(-5.0);
        $this->visitConfirm();
        static::assertSame([0 => 14.18, 2 => -9.18, 4 => -5.0], $this->amounts());
        static::assertSame(['used' => 9.18, 'value' => 14.18], $this->View()->getAssign('sBasketVoucherReduced'));
    }

    public function testOnlyForCertainProducts(): void
    {
        $this->loginFrontendCustomer();
        $number = $this->createProduct(14.18, 19.0);
        $this->addProduct($number);
        $this->addProduct($this->createProduct(100.0, 19.0));
        $code = $this->addVoucher(50.0);
        static::assertSame([0 => 114.18, 2 => -50.0], $this->amounts());

        $this->connection->update('s_emarketing_vouchers', ['restrictarticles' => ';' . $number . ';', 'strict' => 1], ['ordercode' => $code]);
        $this->visitConfirm();
        static::assertSame([0 => 114.18, 2 => -14.18], $this->amounts());
    }

    public function testInAnotherCurrency(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0));
        $before = $this->basket->sSYSTEM->sCurrency;
        $this->basket->sSYSTEM->sCurrency['factor'] = 2;
        try {
            $this->addVoucher(10.0);
        } finally {
            $this->basket->sSYSTEM->sCurrency = $before;
        }
        static::assertSame(['used' => 14.18, 'value' => 20.0], $this->getContainer()->get('session')->get('sBasketVoucherReduced'));
    }

    /**
     * Individual codes, free shipping: the customer pays nothing at all.
     */
    public function testIndividualCodeWithFreeShipping(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0));
        $number = $this->createVoucher(20.0, 0, false);
        $this->connection->update('s_emarketing_vouchers', ['modus' => 1, 'vouchercode' => '', 'shippingfree' => 1, 'voucher_type' => VoucherType::Discount->value], ['ordercode' => $number]);
        $id = (int) $this->connection->fetchOne('SELECT id FROM s_emarketing_vouchers WHERE ordercode = ?', [$number]);
        $this->connection->insert('s_emarketing_voucher_codes', ['voucherID' => $id, 'code' => 'n5' . $number, 'cashed' => 0]);
        static::assertTrue($this->basket->sAddVoucher('n5' . $number));
        $this->visitConfirm();

        static::assertSame([0 => 14.18, 2 => -14.18], $this->amounts());
        static::assertSame(0.0, (float) $this->finishOrder()['invoice_amount']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT cashed FROM s_emarketing_voucher_codes WHERE voucherID = ?', [$id]));
    }

    /**
     * 28.36 with a voucher of 20.00 are not enough for a premium from 10.00, whatever the voucher took off before.
     */
    public function testPremiumDoesNotDependOnTheFormerAmount(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0));
        $this->addVoucher(20.0);
        $this->visitConfirm();
        $premium = $this->createProduct(1.0, 19.0);
        $this->connection->insert('s_addon_premiums', ['startprice' => 10, 'ordernumber' => $premium, 'ordernumber_export' => $premium, 'subshopID' => 0]);
        $row = $this->connection->fetchAssociative('SELECT * FROM s_order_basket WHERE modus = 0');
        static::assertIsArray($row);
        $this->connection->insert('s_order_basket', [
            'articleID' => (int) $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE ordernumber = ?', [$premium]), 'ordernumber' => $premium, 'modus' => 1, 'price' => 0, 'netprice' => 0,
        ] + array_diff_key($row, ['id' => 0]));
        $this->basket->sUpdateArticle((int) $row['id'], 2);
        $this->visitCart();

        static::assertSame([0 => 28.36, 2 => -20.0], $this->amounts());
    }

    /**
     * @param array<string, mixed> $order
     */
    private function assertInvoice(array $order): void
    {
        $document = new Shopware_Models_Document_Order((int) $order['id'], ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => true]);
        $amount = $document->__get('amount');
        static::assertIsNumeric($amount);
        static::assertEqualsWithDelta((float) $order['invoice_amount'], (float) $amount, 0.011);
        $voucher = array_sum(array_map(static fn (array $position): float => (int) $position['modus'] === 2 ? Cents::round((float) $position['price']) : 0.0, (array) $document->__get('positions')));
        static::assertSame(
            // the invoice shows prices with tax
            (float) $this->connection->fetchOne('SELECT SUM(ROUND(price * (100 + IF(? = 1, tax_rate, 0)) / 100, 2)) FROM s_order_details WHERE orderID = ? AND modus = 2', [$order['net'], $order['id']]),
            Cents::round($voucher)
        );
    }

    private function addVoucher(float $value, string $tax = 'default', bool $percental = false): string
    {
        $code = $this->createVoucher($value, 0, $percental);
        $this->connection->update('s_emarketing_vouchers', ['taxconfig' => $tax, 'voucher_type' => VoucherType::Discount->value], ['ordercode' => $code]);
        static::assertTrue($this->basket->sAddVoucher($code));

        return $code;
    }

    /**
     * @return array<int, float> by kind of position
     */
    private function amounts(): array
    {
        $amounts = [];
        foreach ($this->connection->fetchAllNumeric('SELECT modus, SUM(quantity * ROUND(price, 2)) FROM s_order_basket GROUP BY modus ORDER BY modus') as [$mode, $amount]) {
            $amounts[(int) $mode] = Cents::round((float) $amount);
        }

        return $amounts;
    }
}
