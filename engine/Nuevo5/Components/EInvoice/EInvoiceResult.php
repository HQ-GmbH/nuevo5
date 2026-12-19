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
 * Outcome of creating the e-invoice for a document, as stored in s_nuevo5_e_invoice.
 */
final class EInvoiceResult
{
    public const STATUS_CREATED = 'created';

    public const STATUS_FAILED = 'failed';

    /**
     * @param list<string> $messages problems if the e-invoice could not be created, or why the ZUGFeRD PDF could
     *                               not be created
     */
    public function __construct(
        public readonly string $status,
        public readonly string $format,
        public readonly array $messages = [],
        public readonly ?string $xml = null,
        // EInvoiceService::PDF_*: whether the XML was embedded into the PDF (ZUGFeRD)
        public readonly string $pdf = '',
    ) {
    }

    public function isCreated(): bool
    {
        return $this->status === self::STATUS_CREATED;
    }
}
