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
 * VAT category codes of EN 16931 (BT-118, BT-151; code list UNTDID 5305, subset of the standard).
 *
 * Category "O" (not subject to VAT) is not offered: it must not be combined with other categories in one invoice
 * (BR-O-11 to BR-O-14) and the shop has no data that would identify such sales.
 */
final class TaxCategory
{
    /**
     * Standard or reduced rate
     */
    public const STANDARD = 'S';

    /**
     * Zero rated (e.g. section 12 (3) UStG)
     */
    public const ZERO = 'Z';

    /**
     * Exempt from VAT
     */
    public const EXEMPT = 'E';

    /**
     * Reverse charge (section 13b UStG)
     */
    public const REVERSE_CHARGE = 'AE';

    /**
     * Intra-community supply
     */
    public const INTRA_COMMUNITY = 'K';

    /**
     * Export outside the EU
     */
    public const EXPORT = 'G';

    public const ALL = [self::STANDARD, self::ZERO, self::EXEMPT, self::REVERSE_CHARGE, self::INTRA_COMMUNITY, self::EXPORT];

    private function __construct()
    {
    }

    /**
     * BR-E-10, BR-AE-10, BR-IC-10, BR-G-10: an exemption reason (BT-120) is required; BR-S-10 and BR-Z-10
     * forbid it for the other categories.
     */
    public static function requiresExemptionReason(string $category): bool
    {
        return \in_array($category, [self::EXEMPT, self::REVERSE_CHARGE, self::INTRA_COMMUNITY, self::EXPORT], true);
    }

    /**
     * Only category S carries VAT; all others have the rate 0 (BR-Z-05, BR-E-05, BR-AE-05, BR-IC-05, BR-G-05).
     */
    public static function hasTax(string $category): bool
    {
        return $category === self::STANDARD;
    }
}
