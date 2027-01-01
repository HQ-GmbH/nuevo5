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

use Doctrine\DBAL\Connection;
use Nuevo5\Components\EInvoice\EInvoiceSettingsReader;

/**
 * Overview of the DATEV export for the Admin API, the console and the hint on the start page: missing settings and
 * accounts, OSS threshold, open runs, final exports.
 */
class DatevStatus
{
    /**
     * Without the evidence, which is read on its own ({@see ExportEvidence})
     */
    private const EXPORTS = 'SELECT e.id, e.run_id, e.period_from, e.period_to, e.created_at, e.user_name, e.documents, e.bookings, e.file_name, e.sha256, e.unlocked_at, e.unlocked_by, e.unlock_reason,
        (SELECT COUNT(*) FROM ' . DatevLock::DOCUMENTS . ' x WHERE x.export_id = e.id) AS locked
        FROM ' . DatevLock::EXPORTS . ' e';

    public function __construct(
        private readonly Connection $connection,
        private readonly DatevSettingsStore $store,
        private readonly DatevDocumentLoader $loader,
        private readonly OssThreshold $oss,
        private readonly EInvoiceSettingsReader $taxSettings,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $settings = $this->store->load();
        $sellerCountry = strtoupper($this->taxSettings->forShop(1)->sellerCountry);

        return [
            'active' => $settings->active,
            'chart' => $settings->chart,
            'missingSettings' => self::missingSettings($settings),
            'missingAccounts' => self::missingAccounts($settings),
            'oss' => $this->oss($settings, $sellerCountry),
            'openRuns' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . DatevRuns::RUNS . " WHERE status = 'open'"),
            'lastExport' => $this->exports(1)[0] ?? null,
        ];
    }

    /**
     * Country of the seller from the settings of the e-invoice (shop 1); Germany if not set.
     */
    public function sellerCountry(): string
    {
        $country = strtoupper(trim($this->taxSettings->forShop(1)->sellerCountry));

        return $country !== '' ? $country : 'DE';
    }

    /**
     * @return array<string, mixed>
     */
    public function oss(?DatevSettings $settings = null, ?string $sellerCountry = null): array
    {
        $settings ??= $this->store->load();
        $sellerCountry ??= strtoupper($this->taxSettings->forShop(1)->sellerCountry);

        return $this->oss->status($settings, $sellerCountry, $this->loader->ossCountries($sellerCountry)) + [
            'thresholdEuro' => $settings->ossThreshold,
            'warnPercent' => $settings->ossWarnPercent,
            'voluntary' => $settings->ossVoluntary,
            'sellerCountry' => $sellerCountry,
        ];
    }

    /**
     * Final exports, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function exports(int $limit = 50): array
    {
        $rows = $this->connection->fetchAllAssociative(
            self::EXPORTS . ' ORDER BY e.id DESC LIMIT ' . max(1, min(500, $limit))
        );

        return array_map(self::presentExport(...), $rows);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function export(int $exportId): ?array
    {
        $row = $this->connection->fetchAssociative(self::EXPORTS . ' WHERE e.id = ?', [$exportId]);

        return $row !== false ? self::presentExport($row) : null;
    }

    /**
     * Fields the export needs, by name of the setting.
     *
     * @return list<string>
     */
    public static function missingSettings(DatevSettings $settings): array
    {
        return array_keys(array_filter([
            'consultantNumber' => $settings->consultantNumber === '',
            'clientNumber' => $settings->clientNumber === '',
            'chart' => $settings->chart === '',
            'collectiveDebtor' => $settings->debtorMode === DatevSettings::DEBTORS_COLLECTIVE && $settings->collectiveDebtor === '',
        ]));
    }

    /**
     * Accounts with a default account in the chart that are empty in the settings (slots without a default account,
     * e.g. single-purpose vouchers, are not listed: the preview names them when a document needs them).
     *
     * @return list<string>
     */
    public static function missingAccounts(DatevSettings $settings): array
    {
        if ($settings->chart === '') {
            return [];
        }
        $missing = [];
        foreach (ChartOfAccounts::defaults($settings->chart) as $slot => $default) {
            if ($default['account'] !== '' && ($settings->accounts[$slot]['account'] ?? '') === '') {
                $missing[] = $slot;
            }
        }

        return $missing;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function presentExport(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'runId' => $row['run_id'] !== null ? (int) $row['run_id'] : null,
            'from' => (string) $row['period_from'],
            'to' => (string) $row['period_to'],
            'createdAt' => (string) $row['created_at'],
            'userName' => (string) $row['user_name'],
            'documents' => (int) $row['documents'],
            'bookings' => (int) $row['bookings'],
            'fileName' => (string) $row['file_name'],
            'sha256' => (string) $row['sha256'],
            'lockedDocuments' => (int) $row['locked'],
            'unlockedAt' => $row['unlocked_at'] !== null ? (string) $row['unlocked_at'] : null,
            'unlockedBy' => $row['unlocked_by'] !== null ? (string) $row['unlocked_by'] : null,
            'unlockReason' => $row['unlock_reason'] !== null ? (string) $row['unlock_reason'] : null,
        ];
    }
}
