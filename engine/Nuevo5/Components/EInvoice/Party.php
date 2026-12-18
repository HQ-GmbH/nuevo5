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

namespace Nuevo5\Components\EInvoice;

/**
 * Seller (BG-4), buyer (BG-7) or deliver-to party (BG-13) of an e-invoice.
 */
final class Party
{
    public function __construct(
        public readonly string $name,
        public readonly string $street,
        public readonly string $postcode,
        public readonly string $city,
        // ISO 3166-1 alpha-2
        public readonly string $countryCode,
        // BT-31 / BT-48, with ISO country prefix
        public readonly string $vatId = '',
        // BT-32 (seller only): tax number of the German tax office
        public readonly string $taxNumber = '',
        // BT-34 / BT-49: electronic address, sent as e-mail address (scheme EM)
        public readonly string $email = '',
        // BT-41 / BT-56
        public readonly string $contactName = '',
        // BT-42 / BT-57
        public readonly string $phone = '',
        // BT-43 / BT-58
        public readonly string $contactEmail = '',
        // BT-29 / BT-46: identifier of the party, e.g. the customer number
        public readonly string $id = '',
        // Second address line (BT-36, BT-51, BT-76), e.g. department or additional address line
        public readonly string $addressLine2 = '',
    ) {
    }
}
