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

use Nuevo5\Components\Datev\Extf\Debtor;

/**
 * Customer account of a document for the DATEV format "Debitoren/Kreditoren": the account as in the bookings; for an
 * account per customer the billing address of the document, for a collective account only a name ("Sammeldebitor",
 * by country or customer group), because many customers share it.
 */
final class DebtorRecordBuilder
{
    /**
     * @param array{iban?: string, bic?: string} $bank only if the settings allow it
     */
    public static function build(DatevDocument $document, string $account, DatevSettings $settings, array $bank = []): Debtor
    {
        if ($settings->debtorMode !== DatevSettings::DEBTORS_PER_CUSTOMER) {
            $name = 'Sammeldebitor';
            if (($settings->debtorsByCountry[$document->billingCountry] ?? null) === $account) {
                $name .= ' ' . $document->billingCountry;
            } elseif (($settings->debtorsByCustomerGroup[$document->customerGroup] ?? null) === $account) {
                $name .= ' Kundengruppe ' . $document->customerGroup;
            }

            return new Debtor(account: $account, addresseeType: Debtor::TYPE_NONE, name: $name, shortName: $name);
        }

        $address = $document->address;
        $company = trim((string) ($address['company'] ?? ''));
        $lastName = trim((string) ($address['lastname'] ?? ''));
        $firstName = trim((string) ($address['firstname'] ?? ''));
        if ($company === '' && $lastName === '' && $firstName === '') {
            $lastName = $document->customerName;
        }
        $zipcode = trim((string) ($address['zipcode'] ?? ''));
        $city = trim((string) ($address['city'] ?? ''));
        if ($zipcode !== '' && preg_match('/^[0-9]{1,10}$/', $zipcode) !== 1) {
            // DATEV takes digits only (e.g. not "1012 AB" or "SW1A 1AA"): zip code in front of the city
            $city = trim($zipcode . ' ' . $city);
            $zipcode = '';
        }
        [$euCountry, $euVatId] = self::splitVatId($document->vatId);
        $iban = strtoupper((string) preg_replace('/\s+/', '', (string) ($bank['iban'] ?? '')));
        $iban = preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{1,30}$/', $iban) === 1 ? $iban : '';

        return new Debtor(
            account: $account,
            addresseeType: $company !== '' ? Debtor::TYPE_COMPANY : Debtor::TYPE_PERSON,
            company: $company,
            lastName: $lastName,
            firstName: $firstName,
            shortName: $company !== '' ? $company : $lastName,
            euCountry: $euCountry,
            euVatId: $euVatId,
            street: trim((string) ($address['street'] ?? '')),
            zipcode: $zipcode,
            city: $city,
            country: $document->billingCountry,
            email: trim((string) ($address['email'] ?? '')),
            iban: $iban,
            bic: $iban !== '' ? strtoupper(trim((string) ($bank['bic'] ?? ''))) : '',
            customerNumber: $document->customerNumber,
        );
    }

    /**
     * VAT ID as country code and the rest (fields 9 and 10). Greece is "EL" as in the VAT ID itself.
     *
     * @return array{0: string, 1: string}
     */
    public static function splitVatId(string $vatId): array
    {
        $vatId = strtoupper((string) preg_replace('/[\s.\-]+/', '', $vatId));
        if (preg_match('/^([A-Z]{2})([A-Z0-9+*]{2,13})$/', $vatId, $match) !== 1) {
            return ['', ''];
        }

        return [$match[1], $match[2]];
    }
}
