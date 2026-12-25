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
use Atgp\FacturX\XsdValidator;
use Nuevo5\Components\Pdf\PdfObjects;
use Nuevo5\Components\Pdf\TaggedCpdf;
use Nuevo5\Components\Pdf\XmpMetadata;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Embeds the e-invoice (CII XML, profile EN 16931) into the PDF of the document: ZUGFeRD 2 / Factur-X as PDF/A-3 with
 * the attachment "factur-x.xml" (relationship "Data") and the XMP metadata of the profile EN 16931.
 *
 * The XML is added to the PDF of the shop itself, so that its structure for screen readers stays. Other PDFs (e.g. of
 * mPDF or of a plugin, or if this fails) go through the library atgp/factur-x (MIT): it imports the pages with FPDI,
 * which drops the structure, and writes the output intent (sRGB) and the PDF/A-3 metadata. Both ways check the XML
 * against the XSD of the profile. Whether the result conforms to PDF/A-3 in every case is not checked at runtime (to
 * verify with veraPDF).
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

    public function __construct(private readonly ?LoggerInterface $logger = null)
    {
    }

    /**
     * Errors (PDF cannot be read, XML does not match the XSD of the profile) are thrown as exceptions of the library
     * or of FPDI; EInvoiceService keeps the normal PDF then.
     */
    public function embed(string $pdf, string $xml): string
    {
        try {
            return $this->embedDirectly($pdf, $xml);
        } catch (Throwable $e) {
            $this->logger?->warning('E-invoice embedded without the structure of the PDF for screen readers', ['exception' => $e]);
        }

        // No external links are imported from the source PDF; the documents of the shop have none.
        return (new Writer(false))->generate($pdf, $xml, ProfileHandler::PROFILE_FACTURX_EN16931, true, [], false, 'Data');
    }

    private function embedDirectly(string $pdf, string $xml): string
    {
        $objects = PdfObjects::read($pdf);
        $catalog = $objects->get($objects->root);
        if (!str_contains($catalog, '/OutputIntents') || !str_contains($catalog, '/StructTreeRoot') || preg_match('~/Metadata (\d+) 0 R~', $catalog, $metadata) !== 1) {
            throw new RuntimeException('The PDF has no structure or no PDF/A metadata');
        }
        if (preg_match('~/(?:AF|Names|PageMode)\b~', $catalog) === 1) {
            throw new RuntimeException('The PDF already has attachments or a page mode');
        }
        // As the library does, for the same content of the attachment
        if (!str_starts_with($xml, '<?xml')) {
            $xml = "<?xml version='1.0' encoding='UTF-8' ?>\n" . $xml;
        }
        (new XsdValidator())->validateWithException($xml, ProfileHandler::PROFILE_FACTURX_EN16931);

        $stream = (string) gzcompress($xml);
        $file = $objects->add(sprintf(
            "<</Type /EmbeddedFile /Subtype /text#2Fxml /Filter /FlateDecode /Params <</ModDate (D:%s+00'00') /Size %d /CheckSum <%s>>> /Length %d>>\nstream\n%s\nendstream",
            gmdate('YmdHis'),
            \strlen($xml),
            md5($xml),
            \strlen($stream),
            $stream
        ));
        $name = TaggedCpdf::textString(self::XML_FILENAME);
        $specification = $objects->add("<</Type /Filespec /F $name /UF $name /Desc (Factur-X Invoice) /AFRelationship /Data /EF <</F $file 0 R /UF $file 0 R>>>>");
        $objects->extend($objects->root, " /AF [$specification 0 R] /Names <</EmbeddedFiles <</Names [$name $specification 0 R]>>>> /PageMode /UseAttachments");

        $xmp = XmpMetadata::withEInvoice($objects->stream((int) $metadata[1]), self::XML_FILENAME, 'EN 16931');
        $objects->set((int) $metadata[1], '<</Type /Metadata /Subtype /XML /Length ' . \strlen($xmp) . ">>\nstream\n" . $xmp . "\nendstream");

        return $objects->write();
    }
}
