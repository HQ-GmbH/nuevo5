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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Form\ArticleInput;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\ImportExport\ArticleExportRuns;
use Nuevo5\AdminApi\ImportExport\ArticleImportRuns;
use Nuevo5\AdminApi\ImportExport\ArticleTableFields;
use Nuevo5\AdminApi\ImportExport\ImportConfigurator;
use Nuevo5\AdminApi\ImportExport\ImportExportFiles;
use Nuevo5\AdminApi\ImportExport\ImportExportSettings;
use Nuevo5\AdminApi\ImportExport\ImportProperties;
use Nuevo5\AdminApi\ImportExport\ImportTemplates;
use Nuevo5\AdminApi\ImportExport\ImportUnits;
use Nuevo5\AdminApi\ImportExport\TableException;
use Nuevo5\AdminApi\ImportExport\TableFormula;
use Nuevo5\AdminApi\ImportExport\TableReader;
use Nuevo5\AdminApi\ImportExport\TableValues;
use Nuevo5\AdminApi\ImportExport\TableWriter;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware_Components_Config;
use ZipArchive;

/**
 * Import and export of articles (CSV, XLSX): cells, files, options and limits.
 */
class ArticleImportExportTest extends TestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-import-export-test-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    /**
     * @return iterable<string, array{string, mixed, string, array<string, mixed>}>
     */
    public static function provideCells(): iterable
    {
        yield 'text' => ['text', ' Name ', ',', ['value' => ' Name ']];
        yield 'empty text' => ['text', '  ', ',', ['empty' => true]];
        yield 'null' => ['number', null, ',', ['empty' => true]];
        yield 'formula' => ['text', new TableFormula('=A1'), ',', ['error' => 'formula']];
        yield 'protected text' => ['text', "'=1+1", ',', ['value' => '=1+1']];
        yield 'apostrophe kept' => ['text', "'quoted", ',', ['value' => "'quoted"]];
        yield 'ean as number' => ['text', 4006381333931.0, ',', ['value' => '4006381333931']];
        yield 'boolean ja' => ['boolean', 'Ja', ',', ['value' => true]];
        yield 'boolean 0' => ['boolean', '0', ',', ['value' => false]];
        yield 'boolean invalid' => ['boolean', 'vielleicht', ',', ['error' => 'boolean']];
        yield 'integer' => ['integer', '12', ',', ['value' => 12]];
        yield 'integer fraction' => ['integer', '1,5', ',', ['error' => 'integer']];
        yield 'number comma' => ['number', '1.234,56', ',', ['value' => 1234.56]];
        yield 'number point' => ['number', '1,234.56', '.', ['value' => 1234.56]];
        yield 'number from xlsx' => ['number', 19.99, ',', ['value' => 19.99]];
        yield 'number invalid' => ['number', '12 Euro', ',', ['error' => 'number']];
        yield 'date iso' => ['date', '2027-01-31', ',', ['value' => '2027-01-31']];
        yield 'date german' => ['date', '31.01.2027', ',', ['value' => '2027-01-31']];
        yield 'date invalid' => ['date', '31.02.2027', ',', ['error' => 'date']];
        yield 'date from xlsx' => ['date', 46418.0, ',', ['value' => '2027-01-31']];
        yield 'datetime' => ['datetime', '31.01.2027 12:30', ',', ['value' => '2027-01-31 12:30:00']];
        yield 'unit' => ['unit', 'l', ',', ['value' => 'l']];
        yield 'ids' => ['ids', '3|5, 7;5', ',', ['value' => [3, 5, 7]]];
        yield 'ids invalid' => ['ids', '3|x', ',', ['error' => 'ids']];
        yield 'single price' => ['prices', '19,99', ',', ['value' => [['from' => 1, 'price' => 19.99]]]];
        yield 'graduated prices' => ['prices', '1:19,99|10:17,50', ',', ['value' => [['from' => 1, 'price' => 19.99], ['from' => 10, 'price' => 17.5]]]];
        yield 'prices invalid' => ['prices', '1:19,99|zehn:17', ',', ['error' => 'prices']];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('provideCells')]
    public function testParse(string $type, mixed $cell, string $decimal, array $expected): void
    {
        static::assertSame($expected, TableValues::parse($type, $cell, $decimal));
    }

    public function testFormat(): void
    {
        static::assertSame('19,99', TableValues::formatPrices([['from' => 1, 'price' => 19.99]], ','));
        static::assertSame('1:19.90|10:17.50', TableValues::formatPrices([['from' => 1, 'price' => 19.9], ['from' => 10, 'price' => 17.5]], '.'));
        static::assertSame('0,125', TableValues::decimal(0.125, ','));
        static::assertSame('3,00', TableValues::decimal(3.0, ','));
        static::assertSame(1, TableValues::format('boolean', true, ','));
        static::assertSame('3|5', TableValues::format('ids', [3, 5], ','));
        static::assertNull(TableValues::format('text', null, ','));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideProtection(): iterable
    {
        yield 'equals' => ['=HYPERLINK("x")', "'=HYPERLINK(\"x\")"];
        yield 'plus' => ['+49 30', "'+49 30"];
        yield 'minus' => ['-5', "'-5"];
        yield 'at' => ['@SUM(A1)', "'@SUM(A1)"];
        yield 'tab' => ["\tx", "'\tx"];
        yield 'harmless' => ['Shirt', 'Shirt'];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('provideProtection')]
    public function testFormulaInjectionProtection(string $value, string $expected): void
    {
        static::assertSame($expected, TableValues::protect($value));
        static::assertSame($value, TableValues::unprotect(TableValues::protect($value)));
    }

    public function testCsvRoundTripWithWindowsCharacterSet(): void
    {
        $path = $this->directory . '/export.csv';
        TableWriter::write($path, 'csv', ['number', 'name', 'price.EK'], [['SW-1', '=Größe', 19.9], ['SW-2', null, 5]], ';', 'Windows-1252', ',');

        $content = (string) file_get_contents($path);
        static::assertStringNotContainsString("\u{FEFF}", $content, 'no byte order mark for Windows-1252');
        static::assertStringContainsString("SW-1;'=Gr\xF6\xDFe;19,90\r\n", $content);
        static::assertSame(['delimiter' => ';', 'encoding' => 'Windows-1252'], TableReader::detect($path));

        $rows = iterator_to_array(TableReader::rows($path, 'csv', ';', 'Windows-1252', 10, 1024 * 1024));
        static::assertSame([1 => ['number', 'name', 'price.EK'], 2 => ['SW-1', "'=Größe", '19,90'], 3 => ['SW-2', '', '5']], $rows);
        static::assertSame(['value' => '=Größe'], TableValues::parse('text', $rows[2][1], ','));
    }

    public function testCsvInUtf8HasAByteOrderMarkThatIsRemovedWhenReading(): void
    {
        $path = $this->directory . '/export.csv';
        TableWriter::write($path, 'csv', ['number', 'name'], [['SW-1', 'Grün']], ',', 'UTF-8', '.');

        static::assertStringStartsWith("\u{FEFF}number,name\r\n", (string) file_get_contents($path));
        static::assertSame(['delimiter' => ',', 'encoding' => 'UTF-8'], TableReader::detect($path));
        static::assertSame([1 => ['number', 'name'], 2 => ['SW-1', 'Grün']], iterator_to_array(TableReader::rows($path, 'csv', ',', 'UTF-8', 10, 1024 * 1024)));
    }

    public function testCsvLimits(): void
    {
        $path = $this->directory . '/import.csv';
        file_put_contents($path, "number;name\nA;1\nB;2\nC;3\n");

        $this->assertTableException('rows', static fn () => iterator_to_array(TableReader::rows($path, 'csv', ';', 'UTF-8', 2, 1024)));
        $this->assertTableException('size', static fn () => TableReader::rows($path, 'csv', ';', 'UTF-8', 10, 10));

        file_put_contents($path, "number;name\nA;Gr\xFCn\n");
        $this->assertTableException('encoding', static fn () => iterator_to_array(TableReader::rows($path, 'csv', ';', 'UTF-8', 10, 1024)));
        static::assertSame('Grün', iterator_to_array(TableReader::rows($path, 'csv', ';', 'Windows-1252', 10, 1024))[2][1]);

        file_put_contents($path, '');
        $this->assertTableException('empty', static fn () => iterator_to_array(TableReader::rows($path, 'csv', ';', 'UTF-8', 10, 1024)));
    }

    public function testXlsxRoundTrip(): void
    {
        $path = $this->directory . '/export.xlsx';
        TableWriter::write($path, 'xlsx', ['number', 'name', 'price.EK', 'ean'], [['SW-1', '=1+1', 19.9, '0123'], ['SW-2', null, 5, null]], ';', 'UTF-8', ',');

        $rows = iterator_to_array(TableReader::rows($path, 'xlsx', ';', 'UTF-8', 10, 1024 * 1024));
        static::assertSame(['number', 'name', 'price.EK', 'ean'], $rows[1]);
        static::assertSame('SW-1', $rows[2][0]);
        static::assertSame("'=1+1", $rows[2][1], 'text stays text, protected against formula injection');
        static::assertSame(['value' => '=1+1'], TableValues::parse('text', $rows[2][1], ','));
        static::assertEqualsWithDelta(19.9, $rows[2][2], 0.0001);
        static::assertSame('0123', $rows[2][3], 'leading zeros stay');
        static::assertNull($rows[3][1]);
    }

    public function testXlsxFormulasAreNotCalculated(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([['number', 'price.EK'], ['SW-1', '=2*3']]);
        $path = $this->directory . '/formula.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $rows = iterator_to_array(TableReader::rows($path, 'xlsx', ';', 'UTF-8', 10, 1024 * 1024));
        static::assertInstanceOf(TableFormula::class, $rows[2][1]);
        static::assertSame(['error' => 'formula'], TableValues::parse('number', $rows[2][1], ','));
    }

    public function testXlsxOfOtherProgramsIsRead(): void
    {
        // Shared strings, rich text, yes/no, dates as numbers, gaps between cells, a second worksheet that is ignored
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'number');
        $sheet->setCellValue('B1', 'name');
        $sheet->setCellValue('D1', 'active');
        $sheet->setCellValue('A2', 'SW-1');
        $rich = new RichText();
        $rich->createText('Grün ');
        $rich->createTextRun('fett')->getFont()?->setBold(true);
        $sheet->setCellValue('B2', $rich);
        $sheet->setCellValue('D2', true);
        $sheet->setCellValue('E2', 46418);
        $sheet->setCellValue('A4', 'SW-2');
        $sheet->setCellValue('B4', '  Leerzeichen  ');
        $spreadsheet->createSheet()->setCellValue('A1', 'ignored');
        $path = $this->directory . '/other.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $rows = iterator_to_array(TableReader::rows($path, 'xlsx', ';', 'UTF-8', 10, 1024 * 1024));
        static::assertSame([1, 2, 4], array_keys($rows), 'empty rows are skipped, the numbers of the rows stay');
        static::assertSame(['number', 'name', null, 'active'], $rows[1]);
        static::assertSame(['SW-1', 'Grün fett', null, true, 46418], $rows[2]);
        static::assertSame(['SW-2', '  Leerzeichen  '], $rows[4]);
    }

    public function testXlsxOfTheWriterIsReadByOtherPrograms(): void
    {
        $path = $this->directory . '/written.xlsx';
        TableWriter::write($path, 'xlsx', ['number', 'name', 'price.EK'], [['SW-1', "Zeile\nzwei \u{1F600} \x01", 19.5], ['SW-2', '@Hinweis', -3]], ';', 'UTF-8', ',');

        $spreadsheet = (new XlsxReader())->load($path);
        $sheet = $spreadsheet->getActiveSheet();
        static::assertSame('Artikel', $sheet->getTitle());
        static::assertSame('A2', $sheet->getFreezePane());
        static::assertSame([['number', 'name', 'price.EK'], ['SW-1', "Zeile\nzwei \u{1F600} ", 19.5], ['SW-2', "'@Hinweis", -3]], $sheet->toArray(null, false, false));
        static::assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('C2')->getDataType());
        static::assertSame(DataType::TYPE_INLINE, $sheet->getCell('B3')->getDataType(), 'text is never a formula');
    }

    public function testXlsxWithTooManyColumns(): void
    {
        $path = $this->directory . '/wide.xlsx';
        TableWriter::write($path, 'xlsx', array_map(static fn (int $index): string => 'c' . $index, range(1, TableReader::MAX_COLUMNS + 1)), [], ';', 'UTF-8', ',');

        $this->assertTableException('columns', static fn () => iterator_to_array(TableReader::rows($path, 'xlsx', ';', 'UTF-8', 10, 1024 * 1024)));
    }

    public function testDamagedXmlInXlsx(): void
    {
        $path = $this->directory . '/damaged.xlsx';
        TableWriter::write($path, 'xlsx', ['number'], [['SW-1']], ';', 'UTF-8', ',');
        $zip = new ZipArchive();
        static::assertTrue($zip->open($path));
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>number</t></is></c></row><row r="2"><c');
        $zip->close();

        $this->assertTableException('format', static fn () => iterator_to_array(TableReader::rows($path, 'xlsx', ';', 'UTF-8', 10, 1024 * 1024)));
    }

    public function testXlsxThatIsNoZipFile(): void
    {
        $path = $this->directory . '/broken.xlsx';
        file_put_contents($path, 'no zip');

        $this->assertTableException('format', static fn () => iterator_to_array(TableReader::rows($path, 'xlsx', ';', 'UTF-8', 10, 1024)));
    }

    public function testConfiguratorOptionsOfACell(): void
    {
        $options = [['group' => 'Farbe', 'option' => 'Rot'], ['group' => 'Größe', 'option' => 'XL']];
        static::assertSame(['options' => $options], ImportConfigurator::parse(' Farbe : Rot | Größe:XL '));
        static::assertSame('Farbe: Rot|Größe: XL', ImportConfigurator::format($options));
        static::assertNull(ImportConfigurator::format([]));
        static::assertSame(['options' => [['group' => 'Zeit', 'option' => '10:30']]], ImportConfigurator::parse('Zeit: 10:30'), 'only the first colon separates');

        foreach (['Rot', 'Farbe:', ': Rot', 'Farbe: Rot|farbe: Blau', 'Farbe: Rot|', implode('|', array_map(static fn (int $index): string => 'G' . $index . ': O', range(1, ImportConfigurator::MAX_GROUPS + 1)))] as $cell) {
            static::assertSame(['error' => 'configurator'], ImportConfigurator::parse($cell), $cell);
        }
        static::assertSame(['error' => 'length'], ImportConfigurator::parse('Farbe: ' . str_repeat('x', ImportConfigurator::MAX_LENGTH + 1)));

        static::assertSame(ImportConfigurator::key($options), ImportConfigurator::key([['group' => 'GRÖßE', 'option' => 'xl'], ['group' => 'farbe', 'option' => 'ROT']]), 'order and case do not matter');
        static::assertNotSame(ImportConfigurator::key($options), ImportConfigurator::key([['group' => 'Farbe', 'option' => 'Rot'], ['group' => 'Größe', 'option' => 'L']]));
        static::assertSame(['farbe', 'größe'], ImportConfigurator::groupKeys([['group' => 'Größe', 'option' => 'XL'], ['group' => 'Farbe', 'option' => 'Rot']]));
    }

    public function testPropertyValuesOfACell(): void
    {
        $values = [['option' => 'Farbe', 'value' => 'Rot'], ['option' => 'Farbe', 'value' => 'Blau'], ['option' => 'Material', 'value' => 'Baumwolle']];
        static::assertSame(['values' => $values], ImportProperties::parse('Farbe: Rot| Farbe : Blau|Material:Baumwolle|farbe: ROT'), 'the same value twice is one value');
        static::assertSame('Farbe: Rot|Farbe: Blau|Material: Baumwolle', ImportProperties::format($values));
        static::assertNull(ImportProperties::format([]));
        static::assertSame(['values' => [['option' => 'Inhalt', 'value' => '0,5 l: Flasche']]], ImportProperties::parse('Inhalt: 0,5 l: Flasche'));
        foreach (['Rot', 'Farbe:', ': Rot', 'Farbe: Rot|'] as $cell) {
            static::assertSame(['error' => 'properties'], ImportProperties::parse($cell), $cell);
        }
        static::assertSame(['error' => 'length'], ImportProperties::parse('Farbe: ' . str_repeat('x', 256)));
        static::assertSame(ImportProperties::key($values), ImportProperties::key([['option' => 'material', 'value' => 'BAUMWOLLE'], ['option' => 'Farbe', 'value' => 'blau'], ['option' => 'Farbe', 'value' => 'Rot']]));

        $fields = ArticleTableFields::all([], []);
        static::assertSame(['group' => 'article', 'type' => 'properties', 'clear' => true, 'create' => false], $fields['properties']);
        static::assertSame(['group' => 'article', 'type' => 'text', 'clear' => false, 'create' => false], $fields['propertyGroup']);
    }

    public function testVariantFieldsOnlyWhenCreating(): void
    {
        $fields = ArticleTableFields::all([], []);
        static::assertSame(['group' => 'variant', 'type' => 'text', 'clear' => false, 'create' => true], $fields['mainNumber']);
        static::assertSame(['group' => 'variant', 'type' => 'options', 'clear' => false, 'create' => true], $fields['configurator']);
        static::assertSame(['value' => 'Farbe: Rot'], TableValues::parse('options', 'Farbe: Rot', ','));
        static::assertContains('configurator', ArticleTableFields::defaultExport($fields));
    }

    public function testFormatOf(): void
    {
        static::assertSame('csv', TableReader::formatOf('Artikel.CSV'));
        static::assertSame('csv', TableReader::formatOf('artikel.txt'));
        static::assertSame('xlsx', TableReader::formatOf('artikel.xlsx'));
        static::assertNull(TableReader::formatOf('artikel.xls'));
        static::assertNull(TableReader::formatOf('artikel.php'));
    }

    /**
     * @return iterable<string, array{string, mixed, int}>
     */
    public static function provideSettings(): iterable
    {
        yield 'default for invalid' => [ImportExportSettings::MAX_FILE_SIZE, 'abc', 20];
        yield 'string' => [ImportExportSettings::MAX_FILE_SIZE, ' 50 ', 50];
        yield 'capped' => [ImportExportSettings::MAX_FILE_SIZE, 9999, 500];
        yield 'zero' => [ImportExportSettings::MAX_IMPORT_ROWS, 0, 10000];
        yield 'whole float' => [ImportExportSettings::MAX_EXPORT_ROWS, 2000.0, 2000];
        yield 'export capped' => [ImportExportSettings::MAX_EXPORT_ROWS, 100000, 50000];
    }

    #[DataProvider('provideSettings')]
    public function testSettings(string $name, mixed $value, int $expected): void
    {
        static::assertSame($expected, ImportExportSettings::normalize($name, $value));
    }

    public function testFileSizeInBytes(): void
    {
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturn('2');

        static::assertSame(2 * 1024 * 1024, (new ImportExportSettings($config, $this->directory))->maxFileSize());
    }

    public function testUploadsBelongToTheirOwnerAndOldFilesAreDeleted(): void
    {
        $files = new ImportExportFiles(new ImportExportSettings(static::createStub(Shopware_Components_Config::class), $this->directory));
        $source = $this->directory . '/source.csv';
        file_put_contents($source, "number\nA\n");

        $id = $files->storeUpload($source, '../../Artikel.csv', 'csv', 'u1', false);
        static::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $id);
        $upload = $files->upload($id, 'u1');
        static::assertNotNull($upload);
        static::assertSame('Artikel.csv', $upload['name']);
        static::assertSame('csv', $upload['format']);
        static::assertNull($files->upload($id, 'u2'), 'another user does not get the file');
        static::assertNull($files->upload('../' . $id, 'u1'));

        touch($files->exportPath(7, 'csv'));
        touch($files->exportPath(8, 'csv'));
        static::assertSame(1, $files->cleanup(static fn (int $runId): bool => $runId === 7), 'export of a deleted run');
        static::assertFileExists($files->exportPath(7, 'csv'));
        static::assertSame(3, $files->cleanup(static fn (): bool => true, time() + ImportExportFiles::MAX_AGE + 10), 'older than a day: upload, its data and export');
        static::assertNull($files->upload($id, 'u1'));
        unlink($source);
    }

    public function testImportOptions(): void
    {
        $options = ArticleImportRuns::options(['delimiter' => "\t", 'emptyCells' => 'clear', 'create' => false], 'csv', array_keys(ArticleImportRuns::DEFAULT_OPTIONS));
        static::assertSame(['format' => 'csv', 'delimiter' => "\t", 'encoding' => 'UTF-8', 'decimal' => ',', 'emptyCells' => 'clear', 'create' => false, 'update' => true, 'backup' => true], $options);

        $errors = $this->problemErrors(static fn () => ArticleImportRuns::options(['delimiter' => '#', 'backup' => 'ja', 'other' => 1], 'csv', array_keys(ArticleImportRuns::DEFAULT_OPTIONS)));
        static::assertSame([['field' => 'options.delimiter', 'code' => 'option'], ['field' => 'options.backup', 'code' => 'option'], ['field' => 'options.other', 'code' => 'unknown']], $errors);
    }

    public function testMappingNeedsTheArticleNumberAndKnownColumns(): void
    {
        $fields = ['number' => ['type' => 'text'], 'name' => ['type' => 'text'], 'inStock' => ['type' => 'integer']];
        $headers = ['Artikelnummer', 'Bezeichnung', 'Lager', 'Lager'];

        static::assertSame(
            ['number' => ['index' => 0, 'header' => 'Artikelnummer'], 'name' => ['index' => 1, 'header' => 'Bezeichnung']],
            ArticleImportRuns::columns(['number' => 'Artikelnummer', 'name' => ' Bezeichnung '], $headers, $fields)
        );
        static::assertSame(
            [['field' => 'mapping.name', 'code' => 'column'], ['field' => 'mapping.inStock', 'code' => 'column_duplicate'], ['field' => 'mapping.price', 'code' => 'unknown'], ['field' => 'mapping.number', 'code' => 'required']],
            $this->problemErrors(static fn () => ArticleImportRuns::columns(['name' => 'Name', 'inStock' => 'Lager', 'price' => 'Preis'], $headers, $fields))
        );
    }

    public function testExportFieldsStartWithTheArticleNumber(): void
    {
        $fields = ['number' => ['type' => 'text'], 'name' => ['type' => 'text'], 'inStock' => ['type' => 'integer']];

        static::assertSame(['number', 'inStock', 'name'], ArticleExportRuns::names(['inStock', 'name', 'inStock'], $fields));
        static::assertSame([['field' => 'fields.1', 'code' => 'unknown']], $this->problemErrors(static fn () => ArticleExportRuns::names(['name', 'secret'], $fields)));
        static::assertSame(['format' => 'xlsx', 'delimiter' => ';', 'encoding' => 'UTF-8', 'decimal' => '.'], ArticleExportRuns::options(['format' => 'xlsx', 'decimal' => '.']));
        static::assertSame([['field' => 'options.format', 'code' => 'option']], $this->problemErrors(static fn () => ArticleExportRuns::options(['format' => 'xls'])));
    }

    public function testFieldsOfTheTable(): void
    {
        $fields = ArticleTableFields::all([['key' => 'EK', 'name' => 'Shopkunden'], ['key' => 'H', 'name' => 'Händler']], []);

        static::assertArrayHasKey(ArticleTableFields::KEY, $fields);
        static::assertSame('prices', $fields['price.EK']['type']);
        static::assertArrayHasKey('price.H', $fields);
        static::assertArrayHasKey('pseudoPrice.EK', $fields);
        static::assertSame(ArticleTableFields::KEY, ArticleTableFields::defaultExport($fields)[0]);
    }

    public function testExampleFile(): void
    {
        $fields = ArticleTableFields::all([['key' => 'EK', 'name' => 'Shopkunden']], []);
        $example = ImportTemplates::example($fields, null, 19.0, ['EK'], ',');

        static::assertSame([...ImportTemplates::EXAMPLE_FIELDS, 'price.EK'], $example['header']);
        $row = array_combine($example['header'], $example['rows'][1]);
        static::assertSame('BEISPIEL-2', $row['number']);
        static::assertSame(19.0, $row['tax']);
        static::assertSame('1:19,99|10:17,99', $row['price.EK']);

        $template = ImportTemplates::example($fields, ['number' => 'Artikelnummer', 'inStock' => 'Bestand', 'gone' => 'X'], 19.0, ['EK'], ',');
        static::assertSame(['Artikelnummer', 'Bestand'], $template['header']);
    }

    public function testExampleFileWithBasePrice(): void
    {
        $fields = ArticleTableFields::all([], []);
        $mapping = ['number' => 'Nummer', 'unit' => 'Einheit', 'purchaseUnit' => 'Inhalt', 'referenceUnit' => 'Grundeinheit', 'width' => 'Breite'];

        static::assertSame(['BEISPIEL-1', 'l', 0.75, 1.0, 20.0], ImportTemplates::example($fields, $mapping, 19.0, [], ',', 'l')['rows'][0]);
        static::assertSame(['BEISPIEL-1', null, null, null, 20.0], ImportTemplates::example($fields, $mapping, 19.0, [], ',')['rows'][0], 'no incomplete base price in a shop without units');
    }

    /**
     * Every field of the variant on the article page is a column of the files.
     */
    public function testVariantFieldsOfTheArticlePage(): void
    {
        $columns = array_map(static fn (string $name): string => $name === 'unitId' ? 'unit' : $name, ArticleInput::VARIANT_FIELDS);

        static::assertSame([], array_values(array_diff($columns, array_keys(ArticleTableFields::FIELDS))));
        $fields = ArticleTableFields::all([], []);
        foreach (['additionalText', 'width', 'height', 'length', ...ImportUnits::BASE_PRICE_FIELDS] as $name) {
            static::assertSame('variant', $fields[$name]['group'], $name);
            static::assertTrue($fields[$name]['clear'], $name);
            static::assertContains($name, ArticleTableFields::defaultExport($fields));
        }
    }

    /**
     * @return iterable<string, array{string, list<int>}>
     */
    public static function provideUnits(): iterable
    {
        yield 'short form' => ['l', [1]];
        yield 'name' => ['Liter', [1]];
        yield 'other case' => ['LITER', [1]];
        yield 'spaces' => ["\u{00A0}Laufende(r)  Meter ", [5]];
        yield 'same spelling first' => ['G', [3]];
        yield 'umlaut in other case' => ['STÜCK', [9, 10]];
        yield 'short form of one, name of another' => ['Stück', [9, 10]];
        yield 'unknown' => ['Eimer', []];
        yield 'empty' => [' ', []];
        yield 'id' => ['1', []];
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('provideUnits')]
    public function testUnitsByShortFormOrName(string $text, array $expected): void
    {
        static::assertSame($expected, ImportUnits::match(self::units(), $text));
    }

    public function testTextOfAUnitLeadsBackToIt(): void
    {
        $units = self::units();
        static::assertSame('l', ImportUnits::textOf($units, 1));
        static::assertSame('Stck.', ImportUnits::textOf($units, 9));
        static::assertSame('Stück einzeln', ImportUnits::textOf($units, 10), 'the short form is also the name of another unit');
        static::assertSame('Kiste', ImportUnits::textOf($units, 11), 'the same twice: no text is unique');
        static::assertNull(ImportUnits::textOf($units, 99));
    }

    public function testMissingFieldsOfABasePrice(): void
    {
        static::assertSame([], ImportUnits::missing(false, null, null));
        static::assertSame([], ImportUnits::missing(false, 0.0, 0.0));
        static::assertSame([], ImportUnits::missing(true, 0.75, 1.0));
        static::assertSame(['unit', 'referenceUnit'], ImportUnits::missing(false, 0.75, null));
        static::assertSame(['purchaseUnit'], ImportUnits::missing(true, 0.0, 1.0));
        static::assertSame(['referenceUnit'], ImportUnits::missing(true, 0.0004, 0.0004), 'the reference unit has three decimals');
    }

    public function testCsvCellsAreQuotedOnlyWhereNeeded(): void
    {
        static::assertSame('Rotes Kleid', TableWriter::csvQuote('Rotes Kleid', ';'));
        static::assertSame('Farbe: Rot|Farbe: Blau', TableWriter::csvQuote('Farbe: Rot|Farbe: Blau', ';'));
        static::assertSame('"a;b"', TableWriter::csvQuote('a;b', ';'));
        static::assertSame('a;b', TableWriter::csvQuote('a;b', ','));
        static::assertSame('"Zoll ""24"""', TableWriter::csvQuote('Zoll "24"', ';'));
        static::assertSame("\"Zeile 1\nZeile 2\"", TableWriter::csvQuote("Zeile 1\nZeile 2", ';'));
        static::assertSame("\"a\tb\"", TableWriter::csvQuote("a\tb", "\t"));
    }

    /**
     * @return list<array{id: int, unit: string, name: string}>
     */
    private static function units(): array
    {
        return [
            ['id' => 1, 'unit' => 'l', 'name' => 'Liter'],
            ['id' => 2, 'unit' => 'g', 'name' => 'Gramm'],
            ['id' => 3, 'unit' => 'G', 'name' => 'Gebinde'],
            ['id' => 5, 'unit' => 'lfm', 'name' => 'Laufende(r) Meter'],
            ['id' => 9, 'unit' => 'Stck.', 'name' => 'Stück'],
            ['id' => 10, 'unit' => 'Stück', 'name' => 'Stück einzeln'],
            ['id' => 11, 'unit' => 'Kiste', 'name' => 'Kiste'],
            ['id' => 12, 'unit' => 'Kiste', 'name' => 'Kiste'],
        ];
    }

    /**
     * @param callable(): mixed $work
     */
    private function assertTableException(string $reason, callable $work): void
    {
        try {
            $work();
        } catch (TableException $exception) {
            static::assertSame($reason, $exception->reason);

            return;
        }
        static::fail('TableException expected: ' . $reason);
    }

    /**
     * @param callable(): mixed $work
     *
     * @return array<mixed>
     */
    private function problemErrors(callable $work): array
    {
        try {
            $work();
        } catch (ProblemException $exception) {
            $problem = $exception->toArray();

            return \is_array($problem['errors'] ?? null) ? $problem['errors'] : [];
        }
        static::fail('ProblemException expected');
    }
}
