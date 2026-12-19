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

use Atgp\FacturX\Utils\ProfileHandler;
use Atgp\FacturX\Writer;

/**
 * Embeds the e-invoice (CII XML, profile EN 16931) into the PDF of the document: ZUGFeRD 2 / Factur-X as PDF/A-3 with
 * the attachment "factur-x.xml" (relationship "Data") and the XMP metadata of the profile EN 16931.
 *
 * Uses the library atgp/factur-x (MIT): it imports the pages of the PDF created by Dompdf with FPDI, writes the
 * output intent (sRGB) and the PDF/A-3 metadata and checks the XML against the XSD of the profile. Whether the
 * result conforms to PDF/A-3 in every case (e.g. embedded fonts) is not checked at runtime (to verify with veraPDF).
 *
 * Only for XML with the specification identifier of EN 16931 (urn:cen.eu:en16931:2017); the library does not know
 * the profile XRECHNUNG of ZUGFeRD.
 */
class ZugferdPdfWriter
{
    /**
     * Name of the embedded XML (Factur-X 1.0 / ZUGFeRD 2.x)
     */
    public const XML_FILENAME = 'factur-x.xml';

    /**
     * Errors (PDF cannot be read, XML does not match the XSD of the profile) are thrown as exceptions of the library
     * or of FPDI; EInvoiceService keeps the normal PDF then.
     */
    public function embed(string $pdf, string $xml): string
    {
        // No external links are imported from the source PDF; the documents of the shop have none.
        return (new Writer(false))->generate($pdf, $xml, ProfileHandler::PROFILE_FACTURX_EN16931, true, [], false, 'Data');
    }
}
