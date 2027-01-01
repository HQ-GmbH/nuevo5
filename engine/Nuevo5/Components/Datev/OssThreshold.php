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

namespace Nuevo5\Components\Datev;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Document\DocumentPositions;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;

/**
 * Measures the threshold for distance sales to private customers in other EU countries and warns; it changes nothing in
 * the tax calculation of the shop.
 *
 * Section 3c (4) UStG (gesetze-im-internet.de, read on 20.12.2026): the supply stays taxable in the country of the
 * seller if the total of the remunerations ("Entgelte", net) for distance sales and for services under section 3a (5)
 * sentence 2 UStG to other EU countries did not exceed 10,000 euro in the previous calendar year and does not exceed it
 * in the current calendar year (sentence 1). The seller may waive this (sentence 2); the waiver binds for at least two
 * calendar years (sentence 3). Once exceeded, the supplies are taxable in the country of destination (section 3c (1)
 * UStG), which is usually declared with the One-Stop-Shop (OSS).
 *
 * Measured from the documents of the shop: invoices minus credit notes and cancellation invoices of taxed orders
 * (not tax-free) shipped to another EU country, net, in euro (with the currency factor of the order); the net amount is
 * the one of the stored positions and the country the one stored with the document, for older documents both come from
 * the order. Orders of
 * companies without a VAT ID count as well, since the shop cannot tell them apart. Electronic services are not
 * separated from goods.
 */
class OssThreshold
{
    public const STATUS_OK = 'ok';

    public const STATUS_WARNING = 'warning';

    public const STATUS_REACHED = 'reached';

    public const STATUS_PREVIOUS_YEAR = 'previousYear';

    public const STATUS_VOLUNTARY = 'voluntary';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Status by the totals (pure, for tests).
     *
     * @return array{status: string, percent: float, thresholdCents: int, warnCents: int}
     */
    public static function evaluate(int $previousCents, int $currentCents, int $thresholdEuro, int $warnPercent, bool $voluntary): array
    {
        $threshold = $thresholdEuro * 100;
        $warn = intdiv($threshold * $warnPercent, 100);
        $percent = $threshold > 0 ? round($currentCents * 100 / $threshold, 1) : 0.0;
        $status = match (true) {
            $voluntary => self::STATUS_VOLUNTARY,
            $previousCents > $threshold => self::STATUS_PREVIOUS_YEAR,
            $currentCents > $threshold => self::STATUS_REACHED,
            $currentCents >= $warn => self::STATUS_WARNING,
            default => self::STATUS_OK,
        };

        return ['status' => $status, 'percent' => $percent, 'thresholdCents' => $threshold, 'warnCents' => $warn];
    }

    /**
     * Current status with the totals of the previous and the current year, the totals per country and the countries
     * of this year without tax rules in the shop (which the shop then taxes with its own rates).
     *
     * @param list<string> $countriesWithTaxRules
     *
     * @return array<string, mixed>
     */
    public function status(DatevSettings $settings, string $sellerCountry, array $countriesWithTaxRules, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $year = (int) $today->format('Y');
        $totals = $this->totals($sellerCountry, $year - 1, $year);
        $previous = array_sum($totals[$year - 1] ?? []);
        $current = array_sum($totals[$year] ?? []);
        $evaluation = self::evaluate($previous, $current, $settings->ossThreshold, $settings->ossWarnPercent, $settings->ossVoluntary);
        $countries = $totals[$year] ?? [];
        arsort($countries);
        $destinationTax = \in_array($evaluation['status'], [self::STATUS_REACHED, self::STATUS_PREVIOUS_YEAR, self::STATUS_VOLUNTARY], true);

        return $evaluation + [
            'year' => $year,
            'previousYearCents' => $previous,
            'currentYearCents' => $current,
            'countries' => array_map(
                static fn (string $country, int $cents): array => ['country' => $country, 'cents' => $cents, 'taxRules' => \in_array($country, $countriesWithTaxRules, true)],
                array_keys($countries),
                array_values($countries)
            ),
            'countriesWithoutTaxRules' => $destinationTax
                ? array_values(array_diff(array_keys($countries), $countriesWithTaxRules))
                : [],
            'source' => '§ 3c Abs. 4 UStG',
        ];
    }

    /**
     * Net totals in cents (euro) per year and destination country.
     *
     * @return array<int, array<string, int>>
     */
    private function totals(string $sellerCountry, int $fromYear, int $toYear): array
    {
        $countries = array_values(array_diff(OrderInvoiceMapper::EU_COUNTRIES, [strtoupper($sellerCountry)]));
        $rows = $this->connection->fetchAllAssociative(
            "SELECT YEAR(d.date) AS year, COALESCE(doc_content.shipping_country, c.countryiso) AS country,
                    SUM(
                        IF(t.`key` = 'invoice', 1, -1) * COALESCE(content.net, ABS(d.amount)
                        * IF(o.invoice_amount > 0 AND o.invoice_amount_net > 0 AND ABS(ABS(d.amount) - o.invoice_amount_net) >= 0.005, o.invoice_amount_net / o.invoice_amount, 1))
                        / COALESCE(NULLIF(doc_content.currency_factor, 0), IF(o.currencyFactor > 0, o.currencyFactor, 1))
                    ) AS total
             FROM s_order_documents d
             JOIN s_core_documents t ON t.id = d.type AND t.`key` IN ('invoice', 'credit', 'cancellation')
             JOIN s_order o ON o.id = d.orderID
             LEFT JOIN s_order_shippingaddress s ON s.orderID = o.id
             LEFT JOIN s_core_countries c ON c.id = s.countryID
             LEFT JOIN " . DocumentPositions::CONTENTS . ' doc_content ON doc_content.document_id = d.id
             LEFT JOIN (
                 SELECT p.document_id, SUM(p.amount_net) AS net FROM ' . DocumentPositions::POSITIONS . ' p
                 JOIN s_order_documents pd ON pd.id = p.document_id AND pd.date >= :from AND pd.date < :to
                 GROUP BY p.document_id
             ) content ON content.document_id = d.id
             WHERE d.date >= :from AND d.date < :to AND COALESCE(doc_content.tax_free, o.taxfree) = 0
               AND COALESCE(doc_content.shipping_country, c.countryiso) IN (:countries)
             GROUP BY YEAR(d.date), COALESCE(doc_content.shipping_country, c.countryiso)',
            ['from' => sprintf('%04d-01-01', $fromYear), 'to' => sprintf('%04d-01-01', $toYear + 1), 'countries' => $countries],
            ['countries' => ArrayParameterType::STRING]
        );
        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row['year']][strtoupper((string) $row['country'])] = (int) round((float) $row['total'] * 100);
        }

        return $totals;
    }
}
