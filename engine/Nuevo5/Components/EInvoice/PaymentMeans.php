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
 * Payment instructions of an e-invoice (BG-16): payment means type code (BT-81, UNTDID 4461), payment means text
 * (BT-82) and, for SEPA direct debit, the direct debit group (BG-19).
 *
 * Only the codes in SUPPORTED are written; for each of them the CI validates a sample invoice with the KoSIT
 * validator (EN 16931 and XRechnung 3.0). Card payments (48, 54, 55) are not supported: XRechnung then requires the
 * payment card information (BG-18) with the card number (BT-87), which the shop does not have.
 */
final class PaymentMeans
{
    /**
     * UNTDID 4461: in cash
     */
    public const IN_CASH = '10';

    /**
     * UNTDID 4461: credit transfer (not SEPA)
     */
    public const CREDIT_TRANSFER = '30';

    /**
     * UNTDID 4461: SEPA credit transfer; the default and the code of all invoices before 20.12.2026
     */
    public const SEPA_CREDIT_TRANSFER = '58';

    /**
     * UNTDID 4461: SEPA direct debit; needs mandate reference (BT-89), creditor identifier (BT-90) and debited
     * account (BT-91)
     */
    public const SEPA_DIRECT_DEBIT = '59';

    /**
     * UNTDID 4461: online payment service (e.g. PayPal)
     */
    public const ONLINE_PAYMENT_SERVICE = '68';

    /**
     * UNTDID 4461: mutually defined
     */
    public const MUTUALLY_DEFINED = 'ZZZ';

    public const SUPPORTED = [
        self::IN_CASH,
        self::CREDIT_TRANSFER,
        self::SEPA_CREDIT_TRANSFER,
        self::SEPA_DIRECT_DEBIT,
        self::ONLINE_PAYMENT_SERVICE,
        self::MUTUALLY_DEFINED,
    ];

    /**
     * Codes with the account of the seller (BG-17, BT-84); BR-61 of EN 16931 requires the IBAN for them
     */
    public const CREDIT_TRANSFER_CODES = [self::CREDIT_TRANSFER, self::SEPA_CREDIT_TRANSFER];

    public function __construct(
        // BT-81
        public readonly string $code = self::SEPA_CREDIT_TRANSFER,
        // BT-82, e.g. the name of the payment method
        public readonly string $text = '',
        // BT-89 (direct debit only)
        public readonly string $mandateReference = '',
        // BT-90 (direct debit only): SEPA creditor identifier of the seller
        public readonly string $creditorId = '',
        // BT-91 (direct debit only): IBAN of the buyer. Personal data: only for the XML, never for logs or messages.
        public readonly string $debitedIban = '',
    ) {
    }

    public function isCreditTransfer(): bool
    {
        return \in_array($this->code, self::CREDIT_TRANSFER_CODES, true);
    }

    public function isDirectDebit(): bool
    {
        return $this->code === self::SEPA_DIRECT_DEBIT;
    }
}
