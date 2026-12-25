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

namespace Nuevo5\Components\Pdf;

use RuntimeException;

/**
 * Statements about standards in the XMP metadata of a PDF.
 *
 * Not an interface for plugins.
 */
final class XmpMetadata
{
    private const PDF_UA = 'http://www.aiim.org/pdfua/ns/id/';

    private const FACTUR_X = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';

    public static function withPdfUa(string $metadata): string
    {
        return self::add($metadata, '<rdf:Description xmlns:pdfuaid="' . self::PDF_UA . '" rdf:about=""><pdfuaid:part>1</pdfuaid:part></rdf:Description>');
    }

    /**
     * PDF/A-3b with the profile of the embedded e-invoice. PDF/A wants every property explained that it does not know.
     */
    public static function withEInvoice(string $metadata, string $file, string $level): string
    {
        $schemas = self::schema('Factur-X PDFA Extension Schema', self::FACTUR_X, 'fx', [
            ['DocumentFileName', 'Text', 'external', 'name of the embedded XML invoice file'],
            ['DocumentType', 'Text', 'external', 'INVOICE'],
            ['Version', 'Text', 'external', 'The actual version of the Factur-X XML schema'],
            ['ConformanceLevel', 'Text', 'external', 'The conformance level of the embedded Factur-X data'],
        ]);
        if (str_contains($metadata, self::PDF_UA)) {
            $schemas .= self::schema('PDF/UA identification schema', self::PDF_UA, 'pdfuaid', [['part', 'Integer', 'internal', 'Part of ISO 14289 the document conforms to']]);
        }

        return self::add(
            $metadata,
            '<rdf:Description xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/" rdf:about=""><pdfaid:part>3</pdfaid:part><pdfaid:conformance>B</pdfaid:conformance></rdf:Description>' . "\n"
            . '<rdf:Description xmlns:fx="' . self::FACTUR_X . '" rdf:about=""><fx:DocumentType>INVOICE</fx:DocumentType><fx:DocumentFileName>' . $file
            . '</fx:DocumentFileName><fx:Version>1.0</fx:Version><fx:ConformanceLevel>' . $level . '</fx:ConformanceLevel></rdf:Description>' . "\n"
            . '<rdf:Description xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/" xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#" rdf:about="">'
            . '<pdfaExtension:schemas><rdf:Bag>' . $schemas . '</rdf:Bag></pdfaExtension:schemas></rdf:Description>'
        );
    }

    /**
     * @param list<array{string, string, string, string}> $properties
     */
    private static function schema(string $name, string $namespace, string $prefix, array $properties): string
    {
        $list = '';
        foreach ($properties as [$property, $type, $category, $description]) {
            $list .= '<rdf:li rdf:parseType="Resource"><pdfaProperty:name>' . $property . '</pdfaProperty:name><pdfaProperty:valueType>' . $type
                . '</pdfaProperty:valueType><pdfaProperty:category>' . $category . '</pdfaProperty:category><pdfaProperty:description>' . $description . '</pdfaProperty:description></rdf:li>';
        }

        return '<rdf:li rdf:parseType="Resource"><pdfaSchema:schema>' . $name . '</pdfaSchema:schema><pdfaSchema:namespaceURI>' . $namespace
            . '</pdfaSchema:namespaceURI><pdfaSchema:prefix>' . $prefix . '</pdfaSchema:prefix><pdfaSchema:property><rdf:Seq>' . $list . '</rdf:Seq></pdfaSchema:property></rdf:li>';
    }

    private static function add(string $metadata, string $descriptions): string
    {
        $end = strrpos($metadata, '</rdf:RDF>');
        if ($end === false) {
            throw new RuntimeException('Unknown metadata of the PDF');
        }

        return substr($metadata, 0, $end) . $descriptions . "\n" . substr($metadata, $end);
    }
}
