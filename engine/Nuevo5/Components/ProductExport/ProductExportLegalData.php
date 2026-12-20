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

namespace Nuevo5\Components\ProductExport;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;
use Nuevo5\Components\PriceHistory\LowestPriceProvider;
use Nuevo5\Components\PriceHistory\LowestPriceSubscriber;
use Shopware_Components_Config;

/**
 * Legal data for the product exports (module "Produktexporte", sExport; docs/ROADMAP.md R4 and R7).
 *
 * Adds to the rows of an export (variable $sArticle of the export templates):
 * - "nuevo5_lowest_price_30_days" and "nuevo5_lowest_netprice_30_days": the lowest price of the last 30 days before
 *   a price reduction (§ 11 PAngV), converted like "price" and "netprice" of the row (tax, discounts, currency).
 *   Only for rows with a crossed-out price ("pseudoprice" above "price") and a reliable history; not for rows whose
 *   free text field "nuevo5_perishable_notice" is filled (exception of § 11 Abs. 4 Nr. 2 PAngV; the notice itself is
 *   in the row under that name). Switched off with config.php "nuevo5_price_history" => ["display" => false].
 * - "nuevo5_gpsr": manufacturer details and safety information (Art. 19 Regulation (EU) 2023/988) as an array with
 *   "manufacturer" (registered or trade name, otherwise the manufacturer name), "address", "email", "outside_eu",
 *   "responsible_name", "responsible_address", "responsible_email" (from the manufacturer) and "identifier",
 *   "warnings" (from the variant, translated like the other fields of the row). Empty details are null. Only if
 *   "nuevo5GpsrActive" (basic settings, legal product information) is on for the shop of the export.
 *
 * Listens to Shopware_Modules_Export_ExportResult_Filter_Fixed (blocks of up to 50 rows). Plugins with their own
 * exports (e.g. marketplaces) can call enrichRows() with rows of the same shape, or read the attributes directly.
 */
class ProductExportLegalData implements SubscriberInterface
{
    public const LOWEST_PRICE = 'nuevo5_lowest_price_30_days';

    public const LOWEST_NET_PRICE = 'nuevo5_lowest_netprice_30_days';

    public const GPSR = 'nuevo5_gpsr';

    /**
     * Columns of s_articles_supplier_attributes (migration 3030) by key of "nuevo5_gpsr".
     */
    private const SUPPLIER_COLUMNS = [
        'manufacturer' => 'nuevo5_gpsr_name',
        'address' => 'nuevo5_gpsr_address',
        'email' => 'nuevo5_gpsr_email',
        'outside_eu' => 'nuevo5_gpsr_outside_eu',
        'responsible_name' => 'nuevo5_gpsr_rp_name',
        'responsible_address' => 'nuevo5_gpsr_rp_address',
        'responsible_email' => 'nuevo5_gpsr_rp_email',
    ];

    /**
     * @var array<int, array<string, string|bool|null>|null>
     */
    private array $manufacturers = [];

    /**
     * @param array{display?: bool} $priceHistoryConfig block nuevo5_price_history of config.php
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly LowestPriceProvider $lowestPriceProvider,
        private readonly Shopware_Components_Config $config,
        private readonly array $priceHistoryConfig = []
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'Shopware_Modules_Export_ExportResult_Filter_Fixed' => 'onExportRows',
        ];
    }

    /**
     * @return array<mixed>
     */
    public function onExportRows(Enlight_Event_EventArgs $args): array
    {
        $rows = $args->getReturn();
        if (!\is_array($rows)) {
            return [];
        }

        return $this->enrichRows($rows);
    }

    /**
     * Rows as built by sExport::executeExport(); used are "articledetailsID", "supplierID", "price", "price_numeric",
     * "netprice_numeric", "pseudoprice", "nuevo5_base_price", "nuevo5_price_group" and the free text fields.
     *
     * @param array<mixed> $rows
     *
     * @return array<mixed>
     */
    public function enrichRows(array $rows): array
    {
        if ($rows === []) {
            return $rows;
        }
        if ((bool) ($this->priceHistoryConfig['display'] ?? true)) {
            $rows = $this->addLowestPrices($rows);
        }
        if ((bool) $this->config->get('nuevo5GpsrActive')) {
            $rows = $this->addGpsr($rows);
        }

        return $rows;
    }

    /**
     * @param array<mixed> $rows
     *
     * @return array<mixed>
     */
    private function addLowestPrices(array $rows): array
    {
        $ids = [];
        $groups = [];
        foreach ($rows as $row) {
            if (\is_array($row) && $this->needsLowestPrice($row)) {
                $ids[] = (int) $row['articledetailsID'];
                $groups[] = (string) $row['nuevo5_price_group'];
            }
        }
        if ($ids === []) {
            return $rows;
        }
        $this->lowestPriceProvider->preload($ids, $groups);

        foreach ($rows as $index => $row) {
            if (!\is_array($row) || !$this->needsLowestPrice($row)) {
                continue;
            }
            $base = (float) $row['nuevo5_base_price'];
            $entry = $this->lowestPriceProvider->get((int) $row['articledetailsID'], (string) $row['nuevo5_price_group']);
            // The history is outdated if it does not know the price that is valid now: no value.
            if ($entry === null || $entry['lowest'] === null || abs($entry['current'] - $base) > 0.000001) {
                continue;
            }
            // Same factors as the price of the row (tax, discounts, currency)
            $row[self::LOWEST_PRICE] = round($entry['lowest'] * (float) $row['price_numeric'] / $base, 2);
            $row[self::LOWEST_NET_PRICE] = round($entry['lowest'] * (float) $row['netprice_numeric'] / $base, 2);
            $rows[$index] = $row;
        }

        return $rows;
    }

    /**
     * @param array<mixed> $row
     */
    private function needsLowestPrice(array $row): bool
    {
        if (!isset($row['articledetailsID'], $row['nuevo5_price_group'], $row['price_numeric'], $row['netprice_numeric'])
            || !is_numeric($row['nuevo5_base_price'] ?? null) || (float) $row['nuevo5_base_price'] <= 0) {
            return false;
        }
        if (!is_numeric($row['pseudoprice'] ?? null) || !is_numeric($row['price'] ?? null) || (float) $row['pseudoprice'] <= (float) $row['price']) {
            return false;
        }
        $notice = $row[LowestPriceSubscriber::PERISHABLE_ATTRIBUTE] ?? null;

        return !\is_string($notice) || trim($notice) === '';
    }

    /**
     * @param array<mixed> $rows
     *
     * @return array<mixed>
     */
    private function addGpsr(array $rows): array
    {
        $supplierIds = [];
        foreach ($rows as $row) {
            if (\is_array($row) && (int) ($row['supplierID'] ?? 0) > 0) {
                $supplierIds[] = (int) $row['supplierID'];
            }
        }
        $this->loadManufacturers($supplierIds);

        foreach ($rows as $index => $row) {
            if (!\is_array($row)) {
                continue;
            }
            $manufacturer = $this->manufacturers[(int) ($row['supplierID'] ?? 0)] ?? null;
            $gpsr = $manufacturer ?? array_fill_keys(array_keys(self::SUPPLIER_COLUMNS), null);
            $gpsr['outside_eu'] = ($gpsr['outside_eu'] ?? null) === true;
            $gpsr['identifier'] = self::text($row['nuevo5_gpsr_identifier'] ?? null);
            $gpsr['warnings'] = self::text($row['nuevo5_gpsr_warnings'] ?? null);
            $row[self::GPSR] = $gpsr;
            $rows[$index] = $row;
        }

        return $rows;
    }

    /**
     * Loads the manufacturer details once per request.
     *
     * @param list<int> $supplierIds
     */
    private function loadManufacturers(array $supplierIds): void
    {
        $missing = array_values(array_diff(array_unique($supplierIds), array_keys($this->manufacturers)));
        if ($missing === []) {
            return;
        }
        foreach ($missing as $id) {
            $this->manufacturers[$id] = null;
        }

        $columns = implode(', ', array_map(static fn (string $column): string => 'a.' . $column, self::SUPPLIER_COLUMNS));
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, ' . $columns . ' FROM s_articles_supplier s
             LEFT JOIN s_articles_supplier_attributes a ON a.supplierID = s.id
             WHERE s.id IN (:ids)',
            ['ids' => $missing],
            ['ids' => ArrayParameterType::INTEGER]
        );
        foreach ($rows as $row) {
            $details = [];
            foreach (self::SUPPLIER_COLUMNS as $key => $column) {
                $details[$key] = $key === 'outside_eu' ? (int) ($row[$column] ?? 0) === 1 : self::text($row[$column] ?? null);
            }
            // Art. 19 (a): registered name, trade name or trade mark; the manufacturer name if not maintained
            $details['manufacturer'] ??= self::text(htmlspecialchars_decode((string) $row['name']));
            $this->manufacturers[(int) $row['id']] = $details;
        }
    }

    private static function text(mixed $value): ?string
    {
        if (!\is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
