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

/**
 * Default accounts of the standard charts of accounts SKR 03 and SKR 04 for the slots of the DATEV export
 * ({@see AccountSlots}). Every entry names the account, its DATEV label, the source and whether its use for the slot
 * still has to be confirmed with the tax adviser ("verify"). An empty account means that DATEV has no standard account
 * for it; the operator enters one or the fallback of the slot applies.
 *
 * Sources: DATEV-Kontenrahmen nach dem Bilanzrichtlinie-Umsetzungsgesetz, Standardkontenrahmen (SKR) 03, Art.-Nr. 11174,
 * and SKR 04, Art.-Nr. 11175, both "Gültig für 2026", Stand 2026-01-01, published on datev.de (read on 20.12.2026).
 * Footnote 3 there: accounts for supplies taxable in another EU country can be booked with tax key ("BU-Schlüssel")
 * 10; EU country and foreign rate are given in the EU fields.
 */
final class ChartOfAccounts
{
    public const SKR03 = 'SKR03';

    public const SKR04 = 'SKR04';

    public const CHARTS = [self::SKR03, self::SKR04];

    public const SOURCE_SKR03 = 'DATEV-Kontenrahmen SKR 03, Art.-Nr. 11174, gültig für 2026';

    public const SOURCE_SKR04 = 'DATEV-Kontenrahmen SKR 04, Art.-Nr. 11175, gültig für 2026';

    /**
     * Personal accounts of both charts (DATEV-Kontenrahmen, page 36): customers 10000-69999 at account length 4
     * (one digit more than the general ledger accounts).
     */
    public const DEBTOR_FROM = 10000;

    public const DEBTOR_TO = 69999;

    /**
     * slot => [SKR 03 account, SKR 03 label, SKR 04 account, SKR 04 label, tax key, page, verify, note]
     */
    private const DEFAULTS = [
        'revenue.domestic.19' => ['8400', 'Erlöse 19 % USt', '4400', 'Erlöse 19 % USt', '', 'SKR 03 S. 27, SKR 04 S. 15', false, ''],
        'revenue.domestic.7' => ['8300', 'Erlöse 7 % USt', '4300', 'Erlöse 7 % USt', '', 'SKR 03 S. 26, SKR 04 S. 15', false, ''],
        'revenue.domestic.0' => ['8290', 'Erlöse 0 % USt', '4290', 'Erlöse 0 % USt', '', '', true, 'Nur für steuerpflichtige Umsätze mit 0 % (z. B. § 12 Abs. 3 UStG); Zuordnung mit der Steuerberatung klären.'],
        'revenue.intraCommunity' => ['8125', 'Steuerfreie innergemeinschaftliche Lieferungen § 4 Nr. 1b UStG', '4125', 'Steuerfreie innergemeinschaftliche Lieferungen § 4 Nr. 1b UStG', '', 'SKR 03 S. 26, SKR 04 S. 14', false, ''],
        'revenue.export' => ['8120', 'Steuerfreie Umsätze § 4 Nr. 1a UStG', '4120', 'Steuerfreie Umsätze § 4 Nr. 1a UStG', '', 'SKR 03 S. 26, SKR 04 S. 14', false, ''],
        'revenue.exempt' => ['8100', 'Steuerfreie Umsätze § 4 Nr. 8 ff. UStG', '4100', 'Steuerfreie Umsätze § 4 Nr. 8 ff. UStG', '', '', true, 'Steuerfreie Bestellungen im Inland sind im Shop selten; ob § 4 Nr. 8 ff. UStG passt, mit der Steuerberatung klären.'],
        'revenue.reverseChargeEu' => ['8336', 'Erlöse aus im anderen EU-Land steuerpflichtigen sonstigen Leistungen, für die der Leistungsempfänger die Umsatzsteuer schuldet', '4336', 'Erlöse aus im anderen EU-Land steuerpflichtigen sonstigen Leistungen, für die der Leistungsempfänger die Umsatzsteuer schuldet', '', 'SKR 03 S. 27, SKR 04 S. 15', false, 'Für sonstige Leistungen. Warenlieferungen an Unternehmen im EU-Ausland sind innergemeinschaftliche Lieferungen.'],
        'revenue.reverseChargeDomestic' => ['', '', '', '', '', '', true, 'Kein Standardkonto belegt (Umsätze nach § 13b UStG im Inland); Konto mit der Steuerberatung festlegen.'],
        'revenue.oss' => ['8320', 'Erlöse aus im anderen EU-Land steuerpflichtigen Lieferungen, im Inland nicht steuerbar', '4320', 'Erlöse aus im anderen EU-Land steuerpflichtigen Lieferungen, im Inland nicht steuerbar', '10', 'SKR 03 S. 27, SKR 04 S. 15, Fußnote 3', false, 'BU-Schlüssel 10 mit EU-Land und ausländischem Steuersatz (Fußnote 3 des Kontenrahmens).'],
        'credit.domestic.19' => ['8720', 'Erlösschmälerungen 19 % USt', '4720', 'Erlösschmälerungen 19 % USt', '', 'SKR 03 S. 28, SKR 04 S. 16', false, ''],
        'credit.domestic.7' => ['8710', 'Erlösschmälerungen 7 % USt', '4710', 'Erlösschmälerungen 7 % USt', '', 'SKR 03 S. 28, SKR 04 S. 16', false, ''],
        'credit.intraCommunity' => ['8724', 'Erlösschmälerungen aus steuerfreien innergemeinschaftlichen Lieferungen', '4724', 'Erlösschmälerungen aus steuerfreien innergemeinschaftlichen Lieferungen', '', 'SKR 03 S. 28, SKR 04 S. 16', false, ''],
        'credit.export' => ['8705', 'Erlösschmälerungen aus steuerfreien Umsätzen § 4 Nr. 1a UStG', '4705', 'Erlösschmälerungen aus steuerfreien Umsätzen § 4 Nr. 1a UStG', '', 'SKR 03 S. 28, SKR 04 S. 16', false, ''],
        'credit.oss' => ['8727', 'Erlösschmälerungen aus im anderen EU-Land steuerpflichtigen Lieferungen', '4727', 'Erlösschmälerungen aus im anderen EU-Land steuerpflichtigen Lieferungen', '10', 'SKR 03 S. 28, SKR 04 S. 16, Fußnote 3', false, 'BU-Schlüssel 10 mit EU-Land und ausländischem Steuersatz (Fußnote 3 des Kontenrahmens).'],
        'discount.domestic.19' => ['8790', 'Gewährte Rabatte 19 % USt', '4790', 'Gewährte Rabatte 19 % USt', '', 'SKR 03 S. 28, SKR 04 S. 16', false, ''],
        'discount.domestic.7' => ['8780', 'Gewährte Rabatte 7 % USt', '4780', 'Gewährte Rabatte 7 % USt', '', 'SKR 03 S. 28, SKR 04 S. 16', false, ''],
        'voucher.multiPurpose' => ['1796', 'Ausgegebene Geschenkgutscheine', '3786', 'Ausgegebene Geschenkgutscheine', '', 'SKR 03 S. 11, SKR 04 S. 13', true, 'Konto belegt; dass Mehrzweckgutscheine darauf gebucht werden, steht nicht im Kontenrahmen. Mit der Steuerberatung abstimmen.'],
        'voucher.singlePurpose' => ['', '', '', '', '', '', true, 'Kein Standardkonto belegt (Einlösung von Einzweckgutscheinen, deren Umsatz schon beim Verkauf versteuert wurde); Konto mit der Steuerberatung festlegen.'],
        'rounding.income' => ['8603', 'Sonstige betriebliche Erträge', '4830', 'Sonstige betriebliche Erträge', '', 'SKR 03 S. 27, SKR 04 S. 17', true, 'Kein eigenes Konto für Rundungsdifferenzen belegt; Vorschlag, mit der Steuerberatung abstimmen.'],
        'rounding.expense' => ['4900', 'Sonstige betriebliche Aufwendungen', '6300', 'Sonstige betriebliche Aufwendungen', '', 'SKR 03 S. 25, SKR 04 S. 23', true, 'Kein eigenes Konto für Rundungsdifferenzen belegt; Vorschlag, mit der Steuerberatung abstimmen.'],
    ];

    /**
     * Default of a slot in a chart, or null if the slot has none (e.g. per country or rate entered by the operator).
     *
     * @return array{account: string, taxKey: string, label: string, source: string, verify: bool, note: string}|null
     */
    public static function default(string $chart, string $slot): ?array
    {
        $entry = self::DEFAULTS[$slot] ?? null;
        if ($entry === null || !\in_array($chart, self::CHARTS, true)) {
            return null;
        }
        $skr03 = $chart === self::SKR03;
        $page = $entry[5];

        return [
            'account' => $skr03 ? $entry[0] : $entry[2],
            'taxKey' => $entry[4],
            'label' => $skr03 ? $entry[1] : $entry[3],
            'source' => ($skr03 ? self::SOURCE_SKR03 : self::SOURCE_SKR04) . ($page !== '' ? ' (' . $page . ')' : ''),
            'verify' => $entry[6],
            'note' => $entry[7],
        ];
    }

    /**
     * All defaults of a chart, by slot.
     *
     * @return array<string, array{account: string, taxKey: string, label: string, source: string, verify: bool, note: string}>
     */
    public static function defaults(string $chart): array
    {
        $defaults = [];
        foreach (array_keys(self::DEFAULTS) as $slot) {
            $default = self::default($chart, $slot);
            if ($default !== null) {
                $defaults[$slot] = $default;
            }
        }

        return $defaults;
    }

    /**
     * Accounts of a chart filled in for the slots with a default account (what the settings page takes over when the
     * chart is chosen).
     *
     * @return array<string, array{account: string, taxKey: string}>
     */
    public static function accounts(string $chart): array
    {
        $accounts = [];
        foreach (self::defaults($chart) as $slot => $default) {
            if ($default['account'] !== '') {
                $accounts[$slot] = ['account' => $default['account'], 'taxKey' => $default['taxKey']];
            }
        }

        return $accounts;
    }
}
