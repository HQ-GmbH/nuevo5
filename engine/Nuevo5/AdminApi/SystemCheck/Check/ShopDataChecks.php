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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Maintenance\CategoryCheck;
use Nuevo5\AdminApi\Payment\FallbackPayment;
use Nuevo5\AdminApi\ProductStream\ProductConditionCatalog;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\RecordLabels;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SqlCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;
use Nuevo5\Components\Order\IncompleteOrders;

/**
 * Categories, streams, shipping, payment, shops, customer accounts and orders (docs/backend/system-check.md, "Regeln der
 * Datenprüfungen").
 */
final class ShopDataChecks implements SystemCheckProvider
{
    /**
     * The index of the shown articles contains those of the categories below as well.
     */
    private const CATEGORY_EMPTY = "SELECT c.id AS entity_id, 'empty' AS reason
        FROM s_categories c
        WHERE c.active = 1 AND c.parent IS NOT NULL AND c.blog = 0 AND c.stream_id IS NULL
            AND COALESCE(c.external, '') = '' AND COALESCE(c.cmstext, '') = ''
            AND NOT EXISTS (SELECT 1 FROM s_core_shops s WHERE s.category_id = c.id)
            AND NOT EXISTS (SELECT 1 FROM s_categories child WHERE child.parent = c.id AND child.active = 1)
            AND NOT EXISTS (SELECT 1 FROM s_emotion_categories ec
                JOIN s_emotion e ON e.id = ec.emotion_id AND e.active = 1 AND e.preview_id IS NULL WHERE ec.category_id = c.id)
            AND NOT EXISTS (SELECT 1 FROM s_articles_categories_ro ro
                JOIN s_articles a ON a.id = ro.articleID AND a.active = 1 WHERE ro.categoryID = c.id)";

    /**
     * Type 1 is the fallback, which needs neither countries nor payment methods. "No assignment" does not mean
     * "everywhere" here: the checkout joins both tables.
     */
    private const SHIPPING_INCOMPLETE = "SELECT y.id AS entity_id,
            CASE WHEN y.no_costs = 1 THEN 'no_costs' WHEN y.no_country = 1 THEN 'no_country' ELSE 'no_payment' END AS reason
        FROM (
            SELECT d.id, d.`type` AS kind,
                NOT EXISTS (SELECT 1 FROM s_premium_dispatch_countries dc
                    JOIN s_core_countries c ON c.id = dc.countryID AND c.active = 1 WHERE dc.dispatchID = d.id) AS no_country,
                NOT EXISTS (SELECT 1 FROM s_premium_dispatch_paymentmeans dp
                    JOIN s_core_paymentmeans p ON p.id = dp.paymentID AND p.active = 1 WHERE dp.dispatchID = d.id) AS no_payment,
                NOT EXISTS (SELECT 1 FROM s_premium_shippingcosts sc WHERE sc.dispatchID = d.id) AS no_costs
            FROM s_premium_dispatch d WHERE d.active = 1 AND d.`type` IN (0, 1)
        ) y WHERE y.no_costs = 1 OR (y.kind = 0 AND (y.no_country = 1 OR y.no_payment = 1))";

    /**
     * The checkout ignores the tax rate of surcharges and discounts (types above 1). Without a tax rate the highest one
     * of the cart applies, or the division by the setting "proportionalTaxCalculation".
     */
    private const SHIPPING_FIXED_TAX = "SELECT d.id AS entity_id, 'fixed_tax' AS reason
        FROM s_premium_dispatch d WHERE d.active = 1 AND d.`type` IN (0, 1) AND d.tax_calculation > 0";

    private const COUNTRY_WITHOUT_SHIPPING = "SELECT c.id AS entity_id, 'no_shipping' AS reason
        FROM s_core_countries c
        WHERE c.active = 1 AND c.allow_shipping = 1
            AND NOT EXISTS (SELECT 1 FROM s_premium_dispatch f WHERE f.active = 1 AND f.`type` = 1)
            AND NOT EXISTS (SELECT 1 FROM s_premium_dispatch_countries dc
                JOIN s_premium_dispatch d ON d.id = dc.dispatchID AND d.active = 1 AND d.`type` = 0 WHERE dc.countryID = c.id)";

    /**
     * Only type 0: surcharges and discounts are no way to ship, although they have payment methods as well.
     */
    private const PAYMENT_UNUSABLE = 'SELECT p.id
        FROM s_core_paymentmeans p
        WHERE p.active = 1
            AND NOT EXISTS (SELECT 1 FROM s_premium_dispatch f WHERE f.active = 1 AND f.`type` = 1)
            AND NOT EXISTS (SELECT 1 FROM s_premium_dispatch_paymentmeans dp
                JOIN s_premium_dispatch d ON d.id = dp.dispatchID AND d.active = 1 AND d.`type` = 0 WHERE dp.paymentID = p.id)
        ORDER BY p.id';

    /**
     * Shops and currencies have different reasons, so that the same id does not mean the same finding.
     */
    private const SHOP_SETUP = "SELECT s.id AS entity_id,
            CASE WHEN c.id IS NULL THEN 'no_category' WHEN cu.id IS NULL THEN 'no_currency'
                WHEN l.id IS NULL THEN 'no_locale' ELSE 'no_customer_group' END AS reason
        FROM s_core_shops s
        LEFT JOIN s_categories c ON c.id = s.category_id AND c.active = 1
        LEFT JOIN s_core_currencies cu ON cu.id = s.currency_id
        LEFT JOIN s_core_locales l ON l.id = s.locale_id
        LEFT JOIN s_core_customergroups g ON g.id = s.customer_group_id
        WHERE s.active = 1 AND (c.id IS NULL OR cu.id IS NULL OR l.id IS NULL OR g.id IS NULL)
        UNION ALL
        SELECT c.id, IF(c.factor <= 0, 'factor_zero', 'factor_one')
        FROM s_core_currencies c
        WHERE (c.factor <= 0 OR (c.factor = 1 AND c.standard <> 1))
            AND (EXISTS (SELECT 1 FROM s_core_shops s WHERE s.active = 1 AND s.currency_id = c.id)
                OR EXISTS (SELECT 1 FROM s_core_shop_currencies sc
                    JOIN s_core_shops s ON s.id = sc.shop_id AND s.active = 1 WHERE sc.currency_id = c.id))";

    private const CUSTOMER_RECORDS = "SELECT u.id AS entity_id, IF(g.id IS NULL, 'no_group', 'no_address') AS reason
        FROM s_user u
        LEFT JOIN s_core_customergroups g ON g.groupkey = u.customergroup
        LEFT JOIN s_user_addresses b ON b.id = u.default_billing_address_id AND b.user_id = u.id
        LEFT JOIN s_user_addresses sh ON sh.id = u.default_shipping_address_id AND sh.user_id = u.id
        WHERE u.active = 1 AND (g.id IS NULL OR b.id IS NULL OR sh.id IS NULL)";

    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly Connection $connection,
        private readonly CategoryCheck $categories,
        private readonly ProductConditionCatalog $conditions,
        private readonly FallbackPayment $fallbackPayment,
        private readonly ShopSettings $settings,
    ) {
    }

    /**
     * @return iterable<SystemCheck>
     */
    public function checks(): iterable
    {
        yield new ListCheck('category-index', SystemCheck::GROUP_DATA, [['performance', 'read']], $this->acknowledgements, $this->categoryIndex(...), onDemand: true);
        yield $this->sql('category-empty', ['category', 'read'], self::CATEGORY_EMPTY, ['empty' => [Severity::Hint, RecordLabels::CATEGORY]]);
        yield new ListCheck('stream-references', SystemCheck::GROUP_DATA, [['productstream', 'read']], $this->acknowledgements, $this->streams(...), listed: true);
        yield $this->sql('shipping-incomplete', ['shipping', 'read'], self::SHIPPING_INCOMPLETE, [
            'no_costs' => [Severity::Error, RecordLabels::SHIPPING_METHOD],
            'no_country' => [Severity::Error, RecordLabels::SHIPPING_METHOD],
            'no_payment' => [Severity::Error, RecordLabels::SHIPPING_METHOD],
        ]);
        yield $this->sql('shipping-fixed-tax', ['shipping', 'read'], self::SHIPPING_FIXED_TAX, ['fixed_tax' => [Severity::Warning, RecordLabels::SHIPPING_METHOD]]);
        yield new ListCheck('tax-division', SystemCheck::GROUP_DATA, [['config', 'read']], $this->acknowledgements, $this->taxDivision(...), listed: true);
        yield $this->sql('country-without-shipping', ['config', 'read'], self::COUNTRY_WITHOUT_SHIPPING, ['no_shipping' => [Severity::Warning, RecordLabels::COUNTRY]]);
        yield new ListCheck('payment-unusable', SystemCheck::GROUP_DATA, [['payment', 'read']], $this->acknowledgements, $this->payments(...), listed: true);
        yield $this->sql('shop-setup', ['config', 'read'], self::SHOP_SETUP, [
            'no_category' => [Severity::Error, RecordLabels::SHOP],
            'no_currency' => [Severity::Error, RecordLabels::SHOP],
            'no_locale' => [Severity::Error, RecordLabels::SHOP],
            'no_customer_group' => [Severity::Error, RecordLabels::SHOP],
            'factor_zero' => [Severity::Error, RecordLabels::CURRENCY],
            'factor_one' => [Severity::Warning, RecordLabels::CURRENCY],
        ]);
        yield $this->sql('customer-records', ['customer', 'read'], self::CUSTOMER_RECORDS, [
            'no_group' => [Severity::Error, RecordLabels::CUSTOMER],
            'no_address' => [Severity::Hint, RecordLabels::CUSTOMER],
        ]);
        yield $this->sql('order-incomplete', ['order', 'read'], IncompleteOrders::SQL, [
            IncompleteOrders::NO_ITEMS => [Severity::Error, RecordLabels::ORDER],
            IncompleteOrders::NO_ADDRESS => [Severity::Error, RecordLabels::ORDER],
        ]);
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function categoryIndex(): iterable
    {
        $report = $this->categories->report();
        foreach ([
            'orphans' => $report['orphans']['total'],
            'missing' => $report['index']['missing'],
            'superfluous' => $report['index']['superfluous'],
            'paths' => $report['index']['paths'],
            'without_parent' => $report['withoutParent']['total'],
        ] as $reason => $count) {
            if ($count > 0) {
                yield CheckFinding::of($reason, Severity::Warning, count: $count);
            }
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function streams(): iterable
    {
        foreach ($this->connection->fetchAllAssociative(
            'SELECT s.id, s.type, s.conditions, s.type = 2 AND NOT EXISTS (SELECT 1 FROM s_product_streams_selection x WHERE x.stream_id = s.id) AS is_empty FROM s_product_streams s ORDER BY s.id'
        ) as $stream) {
            $id = (int) $stream['id'];
            if ((int) $stream['is_empty'] === 1) {
                yield new CheckFinding('empty_selection', Severity::Hint, 'empty_selection', $id, RecordLabels::PRODUCT_STREAM);
            }
            if ((int) $stream['type'] === 2) {
                continue;
            }
            $conditions = $this->conditions->read($stream['conditions'] !== null ? (string) $stream['conditions'] : null)['conditions'];
            $codes = array_column($this->conditions->check($conditions)['errors'], 'code');
            if (\in_array('not_found', $codes, true)) {
                yield new CheckFinding('not_found', Severity::Warning, 'not_found', $id, RecordLabels::PRODUCT_STREAM);
            } elseif ($codes !== []) {
                // The search for missing records did not take place
                yield new CheckFinding('unreadable', Severity::Unknown, 'unreadable', $id, RecordLabels::PRODUCT_STREAM);
            }
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function payments(): iterable
    {
        foreach ($this->connection->fetchFirstColumn(self::PAYMENT_UNUSABLE) as $id) {
            yield new CheckFinding('no_shipping', Severity::Warning, 'no_shipping', (int) $id, RecordLabels::PAYMENT_METHOD);
        }
        $known = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_core_paymentmeans'));
        foreach ($this->fallbackPayment->shops() as $id => $shops) {
            if (!\in_array($id, $known, true)) {
                yield new CheckFinding('no_fallback-' . $id, Severity::Error, 'no_fallback', label: implode(', ', $shops));
            }
        }
    }

    /**
     * Products with different tax rates, but the tax of the shipping costs follows the highest one.
     *
     * @return iterable<CheckFinding>
     */
    private function taxDivision(): iterable
    {
        if (!\in_array(false, array_map(boolval(...), $this->settings->ofActiveShops('proportionalTaxCalculation')), true)) {
            return;
        }
        $rates = (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT t.tax) FROM s_core_tax t WHERE t.tax > 0 AND EXISTS (SELECT 1 FROM s_articles a WHERE a.taxID = t.id AND a.active = 1)'
        );
        if ($rates > 1) {
            yield CheckFinding::of('off', Severity::Hint);
        }
    }

    /**
     * @param array{0: string, 1: string}                              $right
     * @param array<string, array{0: Severity, 1: string, 2?: string}> $reasons
     */
    private function sql(string $key, array $right, string $sql, array $reasons): SqlCheck
    {
        return new SqlCheck($key, SystemCheck::GROUP_DATA, [$right], $this->connection, $sql, $reasons);
    }
}
