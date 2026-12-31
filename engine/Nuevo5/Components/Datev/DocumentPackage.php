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

use DateTimeImmutable;
use XMLWriter;

/**
 * Document images as "Document-Package" of the DATEV XML interface online: a ZIP file with the PDFs and exactly one
 * "document.xml" that lists them, each document with a GUID. The package is uploaded with the app "DATEV
 * Belegtransfer" to DATEV Unternehmen online; the bookings carry the document link BEDI "<GUID>" (field 20 of the
 * booking batch), so DATEV links each booking to its image.
 *
 * Sources (read on 20.12.2026): DATEV Developer Portal (developer.datev.de), "DATEV XML-Schnittstelle online":
 * - "Einstieg": document package = ZIP file without sub-folders, at most 465 MB (recommended: packages of 100 MB),
 *   single files at most 20 MB; file types incl. PDF.
 * - "Zeichensatz": UTF-8; file names ASCII only (e.g. a GUID).
 * - "Formatbeschreibung" > "Verwaltungsdatendatei": file "document.xml", root "archive" with namespace
 *   http://xml.datev.de/bedi/tps/document/v06.0, schema "Document_v060.xsd", version "6.0", optional
 *   "generatingSystem"; "header/date" required, other header elements not recommended; "content" with 1 to 4999
 *   "document" elements; "document" attribute "guid" (RFC 4122) to store the document under this ID in the DATEV data
 *   centre and to link bookings, requires an extension of type "File"; "extension xsi:type=File name=…". Elements
 *   and attributes without content are rejected, the order of the elements is fixed.
 * - XSD "Document_v060.xsd" and "Document_types_v060.xsd" (download "XSD" on the page "XML-Schnittstelle online",
 *   checked on 20.12.2026; not part of the repository, see the terms of use of the portal): "content" holds 1 to
 *   4999 "document" elements; "document/@type" 1 = Belegkreis Rechnungseingang, 2 = Belegkreis Rechnungsausgang;
 *   "document/@processID" 1 = inbox (Posteingang), 2 = filing directory given by "repository", then locked.
 * - Use case "Belegbildern mit GUID zur reinen Archivierung in Belege online (für Belegverlinkung)".
 * DATEV-Format, "Buchungsstapel", field 20 "Beleglink": program code and GUID, e.g. "BEDI ""<GUID>""" (BEDI =
 * Unternehmen online).
 *
 * Used: type="2" (all exported documents are outgoing: invoices, credit notes, cancellations). Not used:
 * "processID" and "repository". In the inbox (1) DATEV may propose booking data for the images, which would book them
 * twice next to the booking batch; filing (2) needs a filing directory of the client and locks the images. Without
 * both, the images are only stored under their GUID for the document link.
 */
final class DocumentPackage
{
    public const NAMESPACE = 'http://xml.datev.de/bedi/tps/document/v06.0';

    public const SCHEMA = 'Document_v060.xsd';

    public const VERSION = '6.0';

    public const FILE = 'document.xml';

    /**
     * Maximum of "document" elements in one document.xml (XSD: maxOccurs 4999).
     */
    public const MAX_DOCUMENTS = 4999;

    /**
     * Belegkreis Rechnungsausgang (XSD type p25).
     */
    public const TYPE_OUTGOING = '2';

    /**
     * Size of a package recommended by DATEV (the limit is 465 MB).
     */
    public const MAX_BYTES = 100 * 1024 * 1024;

    public const MAX_FILE_BYTES = 20 * 1024 * 1024;

    public const GENERATING_SYSTEM = 'nuevo5';

    /**
     * Document link for field 20 of the booking batch (quotes are doubled when the field is written).
     */
    public static function link(string $guid): string
    {
        return 'BEDI "' . strtoupper($guid) . '"';
    }

    /**
     * File name in the package: ASCII only, unique by the document ID.
     */
    public static function fileName(string $type, string $number, int $documentId, string $extension = 'pdf'): string
    {
        $prefix = match ($type) {
            DatevDocument::TYPE_CREDIT => 'GS',
            DatevDocument::TYPE_CANCELLATION => 'SR',
            default => 'RE',
        };
        $number = trim(substr((string) preg_replace('/[^A-Za-z0-9-]+/', '-', $number), 0, 40), '-');

        return implode('_', array_filter([$prefix, $number, (string) $documentId], static fn (string $part): bool => $part !== '')) . '.' . $extension;
    }

    /**
     * Whether a file still fits into a package with $count documents and $bytes so far.
     */
    public static function fits(int $count, int $bytes, int $size): bool
    {
        return $count === 0 || ($count < self::MAX_DOCUMENTS && $bytes + $size <= self::MAX_BYTES);
    }

    /**
     * Random GUID (RFC 4122, version 4), upper case as in the example of the format description.
     */
    public static function newGuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);
        $hex = bin2hex($bytes);

        return strtoupper(sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)));
    }

    /**
     * Writes document.xml for the files of a package into $path.
     *
     * @param iterable<array{guid: string, file: string}> $documents
     */
    public static function writeDocumentXml(string $path, iterable $documents, DateTimeImmutable $created): void
    {
        $xml = new XMLWriter();
        if (!@$xml->openUri($path)) {
            throw new DatevFileException('document.xml could not be written.');
        }
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'utf-8');
        $xml->startElement('archive');
        $xml->writeAttribute('xmlns', self::NAMESPACE);
        $xml->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $xml->writeAttribute('xsi:schemaLocation', self::NAMESPACE . ' ' . self::SCHEMA);
        $xml->writeAttribute('version', self::VERSION);
        $xml->writeAttribute('generatingSystem', self::GENERATING_SYSTEM);
        $xml->startElement('header');
        $xml->writeElement('date', $created->format('Y-m-d\TH:i:s'));
        $xml->endElement();
        $xml->startElement('content');
        $count = 0;
        foreach ($documents as $document) {
            $xml->startElement('document');
            $xml->writeAttribute('guid', $document['guid']);
            $xml->writeAttribute('type', self::TYPE_OUTGOING);
            $xml->startElement('extension');
            $xml->writeAttribute('xsi:type', 'File');
            $xml->writeAttribute('name', $document['file']);
            $xml->endElement();
            $xml->endElement();
            if (++$count % 500 === 0) {
                $xml->flush();
            }
        }
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
        unset($xml);
        // XMLWriter does not report a failed write: the end of the file shows whether it is complete
        $size = @filesize($path);
        if ($size === false || !str_ends_with(rtrim((string) @file_get_contents($path, false, null, max(0, $size - 32))), '</archive>')) {
            throw new DatevFileException('document.xml was not written completely.');
        }
    }
}
