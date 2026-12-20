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

/**
 * Customer account for the DATEV format "Debitoren/Kreditoren" (one row per account).
 */
final class Debtor
{
    public const TYPE_NONE = '0';

    public const TYPE_PERSON = '1';

    public const TYPE_COMPANY = '2';

    public function __construct(
        public readonly string $account,
        public readonly string $addresseeType,
        // Field 2 (company), 4/5 (person) or 6 (no type, e.g. collective accounts)
        public readonly string $company = '',
        public readonly string $lastName = '',
        public readonly string $firstName = '',
        public readonly string $name = '',
        public readonly string $shortName = '',
        // Fields 9/10: VAT ID split into country code and the rest
        public readonly string $euCountry = '',
        public readonly string $euVatId = '',
        public readonly string $street = '',
        public readonly string $zipcode = '',
        public readonly string $city = '',
        public readonly string $country = '',
        public readonly string $email = '',
        public readonly string $iban = '',
        public readonly string $bic = '',
        public readonly string $customerNumber = '',
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $value = static fn (string $key): string => \is_scalar($data[$key] ?? null) ? (string) $data[$key] : '';

        return new self(
            $value('account'), $value('addresseeType'), $value('company'), $value('lastName'), $value('firstName'),
            $value('name'), $value('shortName'), $value('euCountry'), $value('euVatId'), $value('street'),
            $value('zipcode'), $value('city'), $value('country'), $value('email'), $value('iban'), $value('bic'),
            $value('customerNumber'),
        );
    }
}
