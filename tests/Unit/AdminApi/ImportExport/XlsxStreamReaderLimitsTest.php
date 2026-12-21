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
declare(strict_types=1);

namespace Shopware\Tests\Unit\AdminApi\ImportExport;

use Generator;
use Nuevo5\AdminApi\ImportExport\TableException;
use Nuevo5\AdminApi\ImportExport\XlsxStreamReader;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class XlsxStreamReaderLimitsTest extends TestCase
{
    private const NS = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-xlsx-limits-' . getmypid();
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testReadsSharedStringsAndValues(): void
    {
        $path = $this->create('normal', '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1"><v>5</v></c></row>', '<si><t>Name</t></si>');

        static::assertSame([1 => ['Name', 5]], iterator_to_array(XlsxStreamReader::rows($path, 200)));
    }

    public function testTooManySharedStrings(): void
    {
        $path = $this->create('strings', '', str_repeat('<si/>', XlsxStreamReader::MAX_SHARED_STRINGS + 1));

        $this->assertReason('size', $path);
    }

    public function testTooMuchTextInOneRow(): void
    {
        $text = str_repeat('x', 1000000);
        $cells = str_repeat('<c t="inlineStr"><is><t>' . $text . '</t></is></c>', (int) ceil(XlsxStreamReader::MAX_ROW_BYTES / 1000000) + 1);
        $path = $this->create('row', '<row r="1">' . $cells . '</row>');

        $this->assertReason('size', $path);
    }

    public function testWorksheetLargerThanStatedInThePackage(): void
    {
        $rows = str_repeat('<row><c><v>1</v></c></row>', 20000);
        $path = $this->create('forged', $rows);
        $this->forgeUnpackedSize($path, 'xl/worksheets/sheet1.xml', 1000);

        $this->assertReason('size', $path);

        // The next file is read normally (the limit of the earlier file does not remain)
        static::assertCount(20000, iterator_to_array($this->rows($this->create('large', $rows))));
    }

    private function assertReason(string $reason, string $path): void
    {
        try {
            iterator_to_array($this->rows($path));
            static::fail('TableException expected');
        } catch (TableException $e) {
            static::assertSame($reason, $e->reason, $e->getMessage());
        }
    }

    /**
     * @return Generator<int, list<mixed>>
     */
    private function rows(string $path): Generator
    {
        return XlsxStreamReader::rows($path, 200);
    }

    private function create(string $name, string $sheetData, ?string $strings = null): string
    {
        $path = $this->directory . '/' . $name . '.xlsx';
        $zip = new ZipArchive();
        static::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook ' . self::NS . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="A" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $relationships = '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>';
        if ($strings !== null) {
            $relationships .= '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>';
            $zip->addFromString('xl/sharedStrings.xml', '<sst ' . self::NS . '>' . $strings . '</sst>');
        }
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $relationships . '</Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet ' . self::NS . '><sheetData>' . $sheetData . '</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    /**
     * Writes a smaller unpacked size into the local header and the central directory of an entry.
     */
    private function forgeUnpackedSize(string $path, string $entry, int $size): void
    {
        $data = (string) file_get_contents($path);
        foreach (["PK\x03\x04" => [26, 30, 22], "PK\x01\x02" => [28, 46, 24]] as $signature => [$nameLength, $nameOffset, $sizeOffset]) {
            for ($position = strpos($data, $signature); $position !== false; $position = strpos($data, $signature, $position + 4)) {
                $length = (int) unpack('v', substr($data, $position + $nameLength, 2))[1];
                if (substr($data, $position + $nameOffset, $length) === $entry) {
                    $data = substr_replace($data, pack('V', $size), $position + $sizeOffset, 4);
                }
            }
        }
        file_put_contents($path, $data);
    }
}
