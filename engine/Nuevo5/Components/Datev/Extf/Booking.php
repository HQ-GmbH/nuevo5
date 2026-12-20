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

namespace Nuevo5\Components\Datev\Extf;

use DateTimeImmutable;

/**
 * One data row of a DATEV booking batch (format "EXTF", category 21 "Buchungsstapel"). Amounts in cents.
 *
 * Source of the fields: DATEV Developer Portal, DATEV-Format, "Formatbeschreibung Buchungsstapel"
 * (developer.datev.de; DATEV document no. 1003221). See docs/handbuch/datev-export.md.
 */
final class Booking
{
    public const DEBIT = 'S';

    public const CREDIT = 'H';

    /**
     * @param int                    $amountCents     field 1, gross amount, always positive
     * @param string                 $debitCredit     field 2, "S" or "H" (from the view of $account)
     * @param string                 $currency        field 3, ISO code of the amount
     * @param string                 $account         field 7 (customer account or general ledger account)
     * @param string                 $contraAccount   field 8 (without tax key)
     * @param string                 $taxKey          field 9 ("BU-Schlüssel"), empty for automatic accounts
     * @param string                 $documentNumber  field 11 ("Belegfeld 1"), already cleaned
     * @param string                 $text            field 14, at most 60 characters
     * @param float|null             $rate            field 4: 1 EUR = $rate units of $currency (foreign currency only)
     * @param int|null               $baseAmountCents field 5: amount in EUR (foreign currency only)
     * @param string                 $euCountryVatId  field 40 "EU-Land u. USt-IdNr. (Bestimmung)"
     * @param float|null             $euRate          field 41 "EU-Steuersatz (Bestimmung)"
     * @param DateTimeImmutable|null $serviceDate     field 115 "Leistungsdatum", only written with the setting
     */
    public function __construct(
        public readonly int $amountCents,
        public readonly string $debitCredit,
        public readonly string $currency,
        public readonly string $account,
        public readonly string $contraAccount,
        public readonly string $taxKey,
        public readonly DateTimeImmutable $documentDate,
        public readonly string $documentNumber,
        public readonly string $text,
        public readonly ?float $rate = null,
        public readonly ?int $baseAmountCents = null,
        public readonly string $euCountryVatId = '',
        public readonly ?float $euRate = null,
        public readonly ?DateTimeImmutable $serviceDate = null,
        // Field 20 "Beleglink", e.g. BEDI "<GUID>" for a document image in DATEV Unternehmen online
        public readonly string $documentLink = '',
    ) {
    }

    public function withDocumentLink(string $link): self
    {
        return new self(
            $this->amountCents, $this->debitCredit, $this->currency, $this->account, $this->contraAccount, $this->taxKey,
            $this->documentDate, $this->documentNumber, $this->text, $this->rate, $this->baseAmountCents,
            $this->euCountryVatId, $this->euRate, $this->serviceDate, $link,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'amount' => $this->amountCents,
            'debitCredit' => $this->debitCredit,
            'currency' => $this->currency,
            'account' => $this->account,
            'contraAccount' => $this->contraAccount,
            'taxKey' => $this->taxKey,
            'date' => $this->documentDate->format('Y-m-d'),
            'number' => $this->documentNumber,
            'text' => $this->text,
            'rate' => $this->rate,
            'baseAmount' => $this->baseAmountCents,
            'euCountryVatId' => $this->euCountryVatId,
            'euRate' => $this->euRate,
            'serviceDate' => $this->serviceDate?->format('Y-m-d'),
            'documentLink' => $this->documentLink,
        ];
    }

    /**
     * @param array<string, mixed> $data as written by toArray()
     */
    public static function fromArray(array $data): self
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($data['date'] ?? ''));
        $service = \is_string($data['serviceDate'] ?? null) ? DateTimeImmutable::createFromFormat('!Y-m-d', $data['serviceDate']) : false;

        return new self(
            (int) ($data['amount'] ?? 0),
            (string) ($data['debitCredit'] ?? ''),
            (string) ($data['currency'] ?? 'EUR'),
            (string) ($data['account'] ?? ''),
            (string) ($data['contraAccount'] ?? ''),
            (string) ($data['taxKey'] ?? ''),
            $date === false ? new DateTimeImmutable('@0') : $date,
            (string) ($data['number'] ?? ''),
            (string) ($data['text'] ?? ''),
            isset($data['rate']) ? (float) $data['rate'] : null,
            isset($data['baseAmount']) ? (int) $data['baseAmount'] : null,
            (string) ($data['euCountryVatId'] ?? ''),
            isset($data['euRate']) ? (float) $data['euRate'] : null,
            $service === false ? null : $service,
            (string) ($data['documentLink'] ?? ''),
        );
    }
}
