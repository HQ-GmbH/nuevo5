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

namespace Shopware\Tests\Functional\AdminApi;

use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Import and export of articles (CSV, XLSX) through the Admin API
 * (docs/admin-api/article-import-export.md).
 */
class ArticleImportExportApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->marker = 'n5i' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testExportImportAndRestore(): void
    {
        $first = $this->createArticle('Eins', 5, 119.0);
        $this->createArticle('Zwei', 2, 59.5);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $fields = $this->decode($this->request('GET', '/v1/articles/import-export/fields', $cookies));
        static::assertTrue($fields['canImport']);
        static::assertTrue($fields['canExport']);
        $names = array_column($fields['fields'], 'name');
        foreach (['number', 'name', 'inStock', 'price.EK', 'pseudoPrice.EK', 'categories', 'supplier', 'tax'] as $name) {
            static::assertContains($name, $names);
        }

        // Export: the rows of a filter, collected in steps, then the file
        $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $this->marker]]], 'mainVariantsOnly' => true];
        $response = $this->request('POST', '/v1/articles/export/runs', $cookies, $writing, $source + ['fields' => ['name', 'inStock', 'price.EK'], 'options' => ['format' => 'csv']]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $export = $this->decode($response);
        static::assertSame(2, $export['total']);
        static::assertSame(['number', 'name', 'inStock', 'price.EK'], $export['fields']);
        static::assertSame(409, $this->request('GET', '/v1/articles/export/runs/' . $export['id'] . '/download', $cookies)->getStatusCode(), 'no file before the last step');
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs/' . $export['id'] . '/step', $cookies, $writing, ['limit' => 1]));
        static::assertSame('open', $export['status']);
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs/' . $export['id'] . '/step', $cookies, $writing, []));
        static::assertSame('done', $export['status']);
        static::assertTrue($export['fileReady']);

        $download = $this->request('GET', '/v1/articles/export/runs/' . $export['id'] . '/download', $cookies);
        static::assertInstanceOf(BinaryFileResponse::class, $download);
        $content = (string) file_get_contents($download->getFile()->getPathname());
        static::assertStringStartsWith("\u{FEFF}number;name;inStock;price.EK\r\n", $content);
        static::assertStringContainsString($this->marker . '-Eins;Eins ' . $this->marker . ";5;119,00\r\n", $content);

        // Import: the exported file with a changed stock and a new article
        $content = str_replace($this->marker . '-Eins;Eins ' . $this->marker . ';5;', $this->marker . '-Eins;Eins ' . $this->marker . ';7;', $content);
        $content = str_replace('number;name;inStock;price.EK', 'number;name;inStock;price.EK;supplier;tax', $content);
        $content .= $this->marker . '-Neu;Neu ' . $this->marker . ';3;1:20,00|10:18,00;' . $this->marker . ' Hersteller;19' . "\r\n";
        $content .= $this->marker . '-Eins;Doppelt;1;1,00;;' . "\r\n";

        $upload = $this->upload($content, 'artikel.csv', $cookies, $writing);
        static::assertSame(201, $upload->getStatusCode(), (string) $upload->getContent());
        $file = $this->decode($upload);
        static::assertSame(['delimiter' => ';', 'encoding' => 'UTF-8'], $file['options']);
        static::assertSame(['number', 'name', 'inStock', 'price.EK', 'supplier', 'tax'], $file['headers']);
        static::assertSame(array_combine($file['headers'], $file['headers']), $file['mapping']);

        $response = $this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => $file['mapping'], 'options' => ['backup' => true]]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $run = $this->decode($response);
        static::assertSame('checking', $run['status']);
        static::assertSame(4, $run['total']);
        static::assertSame(409, $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, [])->getStatusCode(), 'import only after the test run');

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/check', $cookies, $writing, ['limit' => 200]));
        static::assertSame('checked', $run['status']);
        static::assertSame(1, $run['plans']['new']);
        static::assertSame(1, $run['plans']['change']);
        static::assertSame(1, $run['plans']['unchanged']);
        static::assertSame(1, $run['plans']['error']);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']), 'the test run saves nothing');

        $rows = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=error', $cookies));
        static::assertSame(1, $rows['total']);
        static::assertSame(5, $rows['items'][0]['line']);
        static::assertSame([['field' => 'number', 'code' => 'duplicate']], $rows['items'][0]['errors']);
        $rows = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=change', $cookies));
        static::assertSame($this->marker . '-Eins', $rows['items'][0]['number']);
        static::assertSame(['inStock'], array_column($rows['items'][0]['changes'], 'field'));

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['limit' => 200]));
        static::assertSame('done', $run['status']);
        static::assertSame(1, $run['counts']['changed']);
        static::assertSame(1, $run['counts']['created']);
        static::assertSame(1, $run['counts']['failed']);
        static::assertSame(7, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));
        $created = $this->connection->fetchAssociative(
            'SELECT a.id, a.active, s.name AS supplier FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id JOIN s_articles_supplier s ON s.id = a.supplierID WHERE d.ordernumber = ?',
            [$this->marker . '-Neu']
        );
        static::assertIsArray($created);
        static::assertSame(0, (int) $created['active'], 'new articles are inactive unless the file says otherwise');
        static::assertSame($this->marker . ' Hersteller', $created['supplier']);
        static::assertSame(['1', '10'], array_map('strval', $this->connection->fetchFirstColumn("SELECT `from` FROM s_articles_prices WHERE articleID = ? AND pricegroup = 'EK' ORDER BY `from`", [(int) $created['id']])));

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/restore', $cookies, $writing, []));
        static::assertSame('restored', $run['status']);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));
        static::assertSame($first, (int) $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));

        static::assertSame(204, $this->request('DELETE', '/v1/articles/import/runs/' . $run['id'], $cookies, $writing)->getStatusCode());
        static::assertSame(204, $this->request('DELETE', '/v1/articles/export/runs/' . $export['id'], $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/articles/export/runs/' . $export['id'], $cookies)->getStatusCode());
    }

    /**
     * Base price, dimensions and additional text: units by short form or name, unknown and ambiguous ones per row,
     * hints for incomplete base prices, export and import again without changes, restoring.
     */
    public function testBasePriceAndDimensions(): void
    {
        foreach (['Eins', 'Zwei', 'Drei', 'Vier', 'Doppelt'] as $name) {
            $this->createArticle($name, 5, 119.0);
        }
        $m = $this->marker;
        $unit = function (string $short, string $name): int {
            $this->connection->insert('s_core_units', ['unit' => $short, 'description' => $name]);

            return (int) $this->connection->lastInsertId();
        };
        $liter = $unit('l' . $m, 'Liter ' . $m);
        $bottle = $unit('Fl' . $m, 'Flasche ' . $m);
        $twice = $unit('x' . $m, 'Kiste ' . $m);
        $unit('x' . $m, 'Kiste ' . $m);
        $this->connection->update('s_articles_details', ['unitID' => $bottle, 'purchaseunit' => '3', 'width' => '7'], ['ordernumber' => $m . '-Eins']);
        $this->connection->update('s_articles_details', ['unitID' => $twice, 'purchaseunit' => '1', 'referenceunit' => '1'], ['ordernumber' => $m . '-Doppelt']);

        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $header = 'number;unit;purchaseUnit;referenceUnit;width;height;length;additionalText;name;supplier;tax;price.EK';
        $lines = [
            $header,
            "{$m}-Eins;LITER {$m};0,7525;1;20,5;1.000,125;30;rot / XL;;;;",
            "{$m}-Zwei;l{$m};0,5;;;;;;;;;",
            "{$m}-Drei;Eimer {$m};0,5;1;;;;;;;;",
            "{$m}-Vier;x{$m};abc;1;-1;;;;;;;",
            "{$m}-Neu;l{$m};0,75;1;1;2;3;neu;Neu {$m};{$m} Hersteller;19;11,90",
            "{$m}-Halb;;0,75;;;;;;Halb {$m};{$m} Hersteller;19;11,90",
        ];
        $run = $this->checkedRun(implode("\r\n", $lines) . "\r\n", $cookies, $writing);
        static::assertSame(['new' => 2, 'change' => 2, 'error' => 2], array_filter($run['plans']));
        $items = [];
        foreach ($this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows', $cookies))['items'] as $item) {
            $items[$item['number']] = $item;
        }
        static::assertSame(['field' => 'unit', 'before' => 'Fl' . $m, 'after' => 'l' . $m], $items[$m . '-Eins']['changes'][0]);
        static::assertSame([], $items[$m . '-Eins']['warnings']);
        static::assertSame([['field' => 'referenceUnit', 'code' => 'base_price']], $items[$m . '-Zwei']['warnings']);
        static::assertSame([['field' => 'unit', 'code' => 'unit_unknown']], $items[$m . '-Drei']['errors']);
        static::assertSame([], $items[$m . '-Drei']['warnings'], 'an unknown unit is not missing');
        static::assertEqualsCanonicalizing(
            [['field' => 'purchaseUnit', 'code' => 'number'], ['field' => 'unit', 'code' => 'unit_ambiguous'], ['field' => 'width', 'code' => 'min']],
            $items[$m . '-Vier']['errors']
        );
        static::assertSame([], $items[$m . '-Neu']['warnings']);
        static::assertSame(['unit', 'referenceUnit'], array_column($items[$m . '-Halb']['warnings'], 'field'));

        $units = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_units');
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['limit' => 200]));
        static::assertEquals(['changed' => 2, 'created' => 2, 'failed' => 2], array_filter($run['counts']));
        static::assertSame($units, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_units'), 'units are never created');
        static::assertSame([$liter, 0.7525, 1.0, 20.5, 1000.125, 30.0, 'rot / XL'], $this->basePrice($m . '-Eins'));
        static::assertSame([$liter, 0.5, null, null, null, null, null], $this->basePrice($m . '-Zwei'));
        static::assertSame([$liter, 0.75, 1.0, 1.0, 2.0, 3.0, 'neu'], $this->basePrice($m . '-Neu'));

        // Exported and imported again: nothing changes, also with a unit whose texts are not unique
        foreach ([['csv', ','], ['csv', '.'], ['xlsx', ',']] as [$format, $decimal]) {
            $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $m]]], 'mainVariantsOnly' => true];
            $export = $this->decode($this->request('POST', '/v1/articles/export/runs', $cookies, $writing, $source + [
                'fields' => ['unit', 'purchaseUnit', 'referenceUnit', 'width', 'height', 'length', 'additionalText'],
                'options' => ['format' => $format, 'decimal' => $decimal],
            ]));
            $export = $this->decode($this->request('POST', '/v1/articles/export/runs/' . $export['id'] . '/step', $cookies, $writing, []));
            $download = $this->request('GET', '/v1/articles/export/runs/' . $export['id'] . '/download', $cookies);
            static::assertInstanceOf(BinaryFileResponse::class, $download);
            $content = (string) file_get_contents($download->getFile()->getPathname());
            if ($format === 'csv') {
                static::assertStringContainsString(str_replace(',', $decimal, "{$m}-Eins;l{$m};0,7525;1,00;20,50;1000,125;30,00;rot / XL\r\n"), $content);
                static::assertStringContainsString("{$m}-Doppelt;x{$m};", $content);
            }
            $again = $this->checkedRun($content, $cookies, $writing, ['decimal' => $decimal, 'emptyCells' => 'clear'], 'artikel.' . $format);
            static::assertSame(['unchanged' => 7], array_filter($again['plans']), $format . ' ' . $decimal);
        }

        // Restoring brings back the unit, the empty fields and the length
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/restore', $cookies, $writing, []));
        static::assertSame('restored', $run['status']);
        static::assertSame([$bottle, 3.0, null, 7.0, null, null, null], $this->basePrice($m . '-Eins'));
        static::assertSame([null, null, null, null, null, null, null], $this->basePrice($m . '-Zwei'));

        // Empty cells empty the fields only with the option
        $empty = "{$header}\r\n{$m}-Neu;;;;;;;;;;;\r\n";
        static::assertSame(['unchanged' => 1], array_filter($this->checkedRun($empty, $cookies, $writing)['plans']));
        $run = $this->checkedRun($empty, $cookies, $writing, ['emptyCells' => 'clear']);
        static::assertSame(['change' => 1], array_filter($run['plans']));
        $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, []);
        static::assertSame([null, null, null, null, null, null, null], $this->basePrice($m . '-Neu'));
        $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/restore', $cookies, $writing, []);
        static::assertSame([$liter, 0.75, 1.0, 1.0, 2.0, 3.0, 'neu'], $this->basePrice($m . '-Neu'));
    }

    /**
     * Base price and dimensions of further variants: created and changed through the Variant resource.
     */
    public function testBasePriceOfFurtherVariants(): void
    {
        $m = $this->marker;
        $this->connection->insert('s_core_units', ['unit' => 'l' . $m, 'description' => 'Liter ' . $m]);
        $liter = (int) $this->connection->lastInsertId();
        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $lines = [
            'number;mainNumber;configurator;name;supplier;tax;price.EK;unit;purchaseUnit;referenceUnit;length',
            "{$m}-W;;Größe {$m}: klein;Wein {$m};{$m} Hersteller;19;11,90;l{$m};0,75;1;30",
            "{$m}-W.2;{$m}-W;Größe {$m}: groß;;;;;Liter {$m};1,5;1;40",
            "{$m}-W.3;{$m}-W;Größe {$m}: mini;;;;;Eimer;1,5;1;",
        ];
        $run = $this->checkedRun(implode("\r\n", $lines) . "\r\n", $cookies, $writing);
        static::assertSame(['new' => 2, 'error' => 1], array_filter($run['plans']));
        $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['limit' => 200]);
        static::assertSame([$liter, 0.75, 1.0, null, null, 30.0], \array_slice($this->basePrice($m . '-W'), 0, 6));
        static::assertSame([$liter, 1.5, 1.0, null, null, 40.0], \array_slice($this->basePrice($m . '-W.2'), 0, 6));

        $run = $this->checkedRun("number;unit;purchaseUnit;referenceUnit;length\r\n{$m}-W.2;;;;41,5\r\n", $cookies, $writing, ['emptyCells' => 'clear']);
        static::assertSame(['change' => 1], array_filter($run['plans']));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, []));
        static::assertSame(1, $run['counts']['changed']);
        static::assertSame([null, null, null, null, null, 41.5], \array_slice($this->basePrice($m . '-W.2'), 0, 6));
        $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/restore', $cookies, $writing, []);
        static::assertSame([$liter, 1.5, 1.0, null, null, 40.0], \array_slice($this->basePrice($m . '-W.2'), 0, 6));
    }

    /**
     * Second stage (decision of the project lead 2026-12-20): new variants and configurators. A new article gets a
     * configurator from its row, later rows of the same file add variants to it; existing articles keep their
     * configurator, errors are reported per row in the test run.
     */
    public function testNewVariantsAndConfigurators(): void
    {
        $this->createArticle('Eins', 5, 119.0);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $m = $this->marker;
        $color = 'Farbe ' . $m;
        $size = 'Größe ' . $m;

        $lines = [
            'number;mainNumber;configurator;name;supplier;tax;price.EK;inStock;variantActive',
            "{$m}-K;;{$color}: Rot|{$size}: S;Kleid {$m};{$m} Hersteller;19;11,90;1;",
            "{$m}-K.2;{$m}-K;{$size}: S|{$color}: Blau;;;;;2;",
            "{$m}-K.3;{$m}-K;" . mb_strtolower($color) . ": ROT|{$size}: S;;;;;;",
            "{$m}-K.4;{$m}-K;{$color}: Grün;;;;;;",
            "{$m}-Eins.2;{$m}-Eins;{$color}: Rot;;;;;;",
            "{$m}-X.1;{$m}-Unbekannt;{$color}: Rot;;;;;;",
            "{$m}-K.5;{$m}-K;{$color}: Grün|{$size}: M;Ignoriert;;;23,80;4;1",
            "{$m}-K;{$m}-K;{$color}: Blau|{$size}: S;;;;;;",
        ];
        $upload = $this->upload(implode("\r\n", $lines) . "\r\n", 'varianten.csv', $cookies, $writing);
        static::assertSame(201, $upload->getStatusCode(), (string) $upload->getContent());
        $file = $this->decode($upload);
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => $file['mapping'], 'options' => ['backup' => true]]));

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/check', $cookies, $writing, ['limit' => 200]));
        static::assertSame('checked', $run['status']);
        static::assertSame(3, $run['plans']['new'], 'the article and two variants');
        static::assertSame(5, $run['plans']['error']);
        $errors = [];
        foreach ($this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=error', $cookies))['items'] as $item) {
            $errors[$item['line']] = $item['errors'];
        }
        static::assertSame([
            4 => [['field' => 'configurator', 'code' => 'configurator_taken']],
            5 => [['field' => 'configurator', 'code' => 'configurator_groups']],
            6 => [['field' => 'mainNumber', 'code' => 'configurator_none']],
            7 => [['field' => 'mainNumber', 'code' => 'main_unknown']],
            9 => [['field' => 'number', 'code' => 'duplicate']],
        ], $errors);
        $warnings = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=warning', $cookies))['items'];
        static::assertSame([8], array_column($warnings, 'line'));
        static::assertSame([['field' => 'name', 'code' => 'variant_article']], $warnings[0]['warnings']);

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['limit' => 200]));
        static::assertSame('done', $run['status']);
        static::assertSame(3, $run['counts']['created']);
        static::assertSame(5, $run['counts']['failed']);

        $article = $this->connection->fetchAssociative(
            'SELECT a.id, a.name, a.configurator_set_id FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id WHERE d.ordernumber = ?',
            [$m . '-K']
        );
        static::assertIsArray($article);
        static::assertSame('Kleid ' . $m, $article['name'], 'article fields of a variant row are not taken');
        static::assertGreaterThan(0, (int) $article['configurator_set_id']);
        $variants = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, ordernumber, kind, active, instock FROM s_articles_details WHERE articleID = ? ORDER BY ordernumber', [(int) $article['id']]) as $row) {
            $variants[(string) $row['ordernumber']] = $row;
        }
        static::assertSame([$m . '-K', $m . '-K.2', $m . '-K.5'], array_keys($variants));
        static::assertSame(['1', '2', '2'], array_map(static fn (array $row): string => (string) $row['kind'], array_values($variants)));
        static::assertSame(0, (int) $variants[$m . '-K.2']['active'], 'inactive without "variantActive"');
        static::assertSame(1, (int) $variants[$m . '-K.5']['active']);
        static::assertSame(4, (int) $variants[$m . '-K.5']['instock']);

        $options = fn (int $variantId): array => array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT o.name FROM s_article_configurator_option_relations r JOIN s_article_configurator_options o ON o.id = r.option_id
             JOIN s_article_configurator_groups g ON g.id = o.group_id WHERE r.article_id = ? ORDER BY g.name',
            [$variantId]
        ));
        static::assertSame(['Rot', 'S'], $options((int) $variants[$m . '-K']['id']));
        static::assertSame(['Blau', 'S'], $options((int) $variants[$m . '-K.2']['id']));
        static::assertSame(['Grün', 'M'], $options((int) $variants[$m . '-K.5']['id']));
        static::assertSame(['Blau', 'Grün', 'M', 'Rot', 'S'], array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT o.name FROM s_article_configurator_set_option_relations r JOIN s_article_configurator_options o ON o.id = r.option_id WHERE r.set_id = ? ORDER BY o.name',
            [(int) $article['configurator_set_id']]
        )), 'new options are part of the configurator');

        $price = fn (string $number): float => round((float) $this->connection->fetchOne(
            "SELECT p.price FROM s_articles_prices p JOIN s_articles_details d ON d.id = p.articledetailsID WHERE d.ordernumber = ? AND p.pricegroup = 'EK' AND p.`from` = 1",
            [$number]
        ), 2);
        static::assertSame(10.0, $price($m . '-K'));
        static::assertSame(10.0, $price($m . '-K.2'), 'the prices of the main variant');
        static::assertSame(20.0, $price($m . '-K.5'));

        // Export: number of the main variant and options, so that the file can be imported again
        $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $m . '-K']]], 'mainVariantsOnly' => false];
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs', $cookies, $writing, $source + ['fields' => ['mainNumber', 'configurator'], 'options' => ['format' => 'csv']]));
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs/' . $export['id'] . '/step', $cookies, $writing, []));
        static::assertSame('done', $export['status']);
        $download = $this->request('GET', '/v1/articles/export/runs/' . $export['id'] . '/download', $cookies);
        static::assertInstanceOf(BinaryFileResponse::class, $download);
        $content = (string) file_get_contents($download->getFile()->getPathname());
        static::assertStringContainsString("{$m}-K.2;{$m}-K;", $content);
        static::assertMatchesRegularExpression('/' . preg_quote($m . '-K.5;' . $m . '-K;', '/') . '[^\r]*Grün/u', $content);

        // Imported again unchanged: existing variants keep their options, a changed option is an error
        $again = (string) preg_replace('/(' . preg_quote($m . '-K.2;' . $m . '-K;', '/') . ')[^\r]*/u', '${1}' . $color . ': Blau|' . $size . ': M', $content);
        $file = $this->decode($this->upload($again, 'wieder.csv', $cookies, $writing));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => $file['mapping'], 'options' => ['backup' => false]]));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/check', $cookies, $writing, ['limit' => 200]));
        static::assertSame(2, $run['plans']['unchanged']);
        static::assertSame(1, $run['plans']['error']);
        $rows = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=error', $cookies));
        static::assertSame($m . '-K.2', $rows['items'][0]['number']);
        static::assertSame([['field' => 'configurator', 'code' => 'configurator_change']], $rows['items'][0]['errors']);
    }

    /**
     * Properties (second stage): group by name, values replace those of the article, restoring brings the values
     * before back; new articles get them when created.
     */
    public function testProperties(): void
    {
        $first = $this->createArticle('Eins', 5, 119.0);
        $m = $this->marker;
        $this->connection->insert('s_filter', ['name' => 'Gruppe ' . $m, 'position' => 0, 'comparable' => 1, 'sortmode' => 0]);
        $groupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_filter_options', ['name' => 'Farbe ' . $m, 'filterable' => 1]);
        $optionId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_filter_relations', ['groupID' => $groupId, 'optionID' => $optionId, 'position' => 0]);
        $this->connection->insert('s_filter_values', ['optionID' => $optionId, 'value' => 'Rot', 'position' => 0]);
        $redId = (int) $this->connection->lastInsertId();
        $this->connection->update('s_articles', ['filtergroupID' => $groupId], ['id' => $first]);
        $this->connection->insert('s_filter_articles', ['articleID' => $first, 'valueID' => $redId]);

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $color = 'farbe ' . $m;
        $lines = [
            'number;propertyGroup;properties;name;supplier;tax;price.EK',
            "{$m}-Eins;;{$color}: Rot|{$color}: Blau|Material {$m}: Baumwolle;;;;",
            "{$m}-Neu;Gruppe {$m};{$color}: Grün;Neu {$m};{$m} Hersteller;19;11,90",
            "{$m}-Fehler;Unbekannt {$m};{$color}: Grün;Fehler {$m};{$m} Hersteller;19;11,90",
            "{$m}-Falsch;Gruppe {$m};Rot;Falsch {$m};{$m} Hersteller;19;11,90",
        ];
        $file = $this->decode($this->upload(implode("\r\n", $lines) . "\r\n", 'eigenschaften.csv', $cookies, $writing));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => $file['mapping'], 'options' => ['backup' => true]]));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/check', $cookies, $writing, ['limit' => 200]));
        static::assertSame(['new' => 1, 'change' => 1, 'error' => 2], array_filter($run['plans']));
        $rows = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=change', $cookies))['items'];
        static::assertSame([[
            'field' => 'properties',
            'before' => "Gruppe {$m} Farbe {$m}: Rot",
            'after' => "Gruppe {$m} {$color}: Rot|{$color}: Blau|Material {$m}: Baumwolle",
        ]], $rows[0]['changes']);
        $errors = [];
        foreach ($this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=error', $cookies))['items'] as $item) {
            $errors[$item['line']] = $item['errors'];
        }
        static::assertSame([4 => [['field' => 'propertyGroup', 'code' => 'property_group_unknown']], 5 => [['field' => 'properties', 'code' => 'properties']]], $errors);

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['limit' => 200]));
        static::assertSame(1, $run['counts']['changed']);
        static::assertSame(1, $run['counts']['created']);
        $values = fn (int $articleId): array => array_map('strval', $this->connection->fetchFirstColumn(
            "SELECT CONCAT(o.name, ': ', v.value) FROM s_filter_articles fa JOIN s_filter_values v ON v.id = fa.valueID JOIN s_filter_options o ON o.id = v.optionID WHERE fa.articleID = ? ORDER BY o.name, v.value",
            [$articleId]
        ));
        static::assertSame(["Farbe {$m}: Blau", "Farbe {$m}: Rot", "Material {$m}: Baumwolle"], $values($first), 'the spelling of the shop stays, a new property is created');
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_filter_values WHERE optionID = ? AND value = ?', [$optionId, 'Rot']), 'the existing value is used');
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_filter_relations WHERE groupID = ?', [$groupId]), 'the new property belongs to the group');
        $created = (int) $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE ordernumber = ?', [$m . '-Neu']);
        static::assertSame($groupId, (int) $this->connection->fetchOne('SELECT filtergroupID FROM s_articles WHERE id = ?', [$created]));
        static::assertSame(["Farbe {$m}: Grün"], $values($created));

        // Export writes group and values, restoring brings the values before back
        $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $m . '-Eins']]], 'mainVariantsOnly' => true];
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs', $cookies, $writing, $source + ['fields' => ['propertyGroup', 'properties'], 'options' => ['format' => 'csv']]));
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs/' . $export['id'] . '/step', $cookies, $writing, []));
        $download = $this->request('GET', '/v1/articles/export/runs/' . $export['id'] . '/download', $cookies);
        static::assertInstanceOf(BinaryFileResponse::class, $download);
        static::assertStringContainsString("{$m}-Eins;Gruppe {$m};Farbe {$m}: ", (string) file_get_contents($download->getFile()->getPathname()));

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/restore', $cookies, $writing, []));
        static::assertSame('restored', $run['status']);
        static::assertSame(["Farbe {$m}: Rot"], $values($first));
    }

    /**
     * Images (second stage): media of the media manager by path or file name, order and preview image, restoring
     * brings the images before back; addresses are refused while the basic setting is off.
     */
    public function testImages(): void
    {
        $first = $this->createArticle('Eins', 5, 119.0);
        $m = $this->marker;
        /** @var array<string, int> $media */
        $media = [];
        foreach (['a' => ['jpg', 'IMAGE', -1], 'b' => ['png', 'IMAGE', -1], 'c' => ['jpg', 'IMAGE', -1], 'doc' => ['pdf', 'PDF', -6], 'doppelt' => ['jpg', 'IMAGE', -1], 'doppelt2' => ['jpg', 'IMAGE', -1]] as $key => [$extension, $type, $album]) {
            $name = $m . '-' . ($key === 'doppelt2' ? 'doppelt' : $key);
            $folder = $type === 'IMAGE' ? 'image' : 'pdf';
            $this->connection->insert('s_media', [
                'albumID' => $album, 'name' => $name, 'description' => '', 'path' => 'media/' . $folder . '/' . $name . ($key === 'doppelt2' ? '-2' : '') . '.' . $extension,
                'type' => $type, 'extension' => $extension, 'file_size' => 1000, 'width' => 10, 'height' => 10, 'userID' => 0, 'created' => date('Y-m-d'),
            ]);
            $media[$key] = (int) $this->connection->lastInsertId();
        }
        $resource = $this->getContainer()->get('shopware.api.article');
        static::assertInstanceOf(ArticleResource::class, $resource);
        $resource->update($first, ['images' => [['mediaId' => $media['a'], 'main' => 1, 'position' => 1, 'description' => 'Alt A']]]);
        $resource->getManager()->clear();

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $new = ";Artikel {$m};{$m} Hersteller;19;11,90";
        $lines = [
            'number;images;name;supplier;tax;price.EK',
            "{$m}-Eins;media/image/{$m}-b.png|{$m}-a.jpg;;;;",
            "{$m}-Neu;{$m}-c.jpg" . $new,
            "{$m}-F1;{$m}-unbekannt.jpg" . $new,
            "{$m}-F2;https://bilder.example/{$m}.jpg" . $new,
            "{$m}-F3;{$m}-doc.pdf" . $new,
            "{$m}-F4;{$m}-doppelt.jpg" . $new,
        ];
        $file = $this->decode($this->upload(implode("\r\n", $lines) . "\r\n", 'bilder.csv', $cookies, $writing));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => $file['mapping'], 'options' => ['backup' => true]]));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/check', $cookies, $writing, ['limit' => 200]));
        static::assertSame(['new' => 1, 'change' => 1, 'error' => 4], array_filter($run['plans']));
        $rows = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=change', $cookies))['items'];
        static::assertSame([['field' => 'images', 'before' => "media/image/{$m}-a.jpg", 'after' => "media/image/{$m}-b.png|{$m}-a.jpg"]], $rows[0]['changes']);
        $errors = [];
        foreach ($this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=error', $cookies))['items'] as $item) {
            $errors[$item['line']] = $item['errors'];
        }
        static::assertSame([
            4 => [['field' => 'images', 'code' => 'image_unknown']],
            5 => [['field' => 'images', 'code' => 'image_url_disabled']],
            6 => [['field' => 'images', 'code' => 'image_not_image']],
            7 => [['field' => 'images', 'code' => 'image_ambiguous']],
        ], $errors);

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['limit' => 200]));
        static::assertSame(1, $run['counts']['changed']);
        static::assertSame(1, $run['counts']['created']);
        $images = fn (int $articleId): array => array_map(static fn (array $row): string => $row['path'] . ':' . $row['main'] . ':' . $row['description'], $this->connection->fetchAllAssociative(
            'SELECT m.path, i.main, i.description FROM s_articles_img i JOIN s_media m ON m.id = i.media_id WHERE i.articleID = ? AND i.parent_id IS NULL ORDER BY i.position, i.id',
            [$articleId]
        ));
        static::assertSame(["media/image/{$m}-b.png:1:", "media/image/{$m}-a.jpg:2:Alt A"], $images($first), 'new order, the first is the preview image, a kept image keeps its description');
        $created = (int) $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE ordernumber = ?', [$m . '-Neu']);
        static::assertSame(["media/image/{$m}-c.jpg:1:"], $images($created));

        $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $m . '-Eins']]], 'mainVariantsOnly' => true];
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs', $cookies, $writing, $source + ['fields' => ['images'], 'options' => ['format' => 'csv']]));
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs/' . $export['id'] . '/step', $cookies, $writing, []));
        $download = $this->request('GET', '/v1/articles/export/runs/' . $export['id'] . '/download', $cookies);
        static::assertInstanceOf(BinaryFileResponse::class, $download);
        static::assertStringContainsString("{$m}-Eins;media/image/{$m}-b.png|media/image/{$m}-a.jpg\r\n", (string) file_get_contents($download->getFile()->getPathname()));

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/restore', $cookies, $writing, []));
        static::assertSame('restored', $run['status']);
        static::assertSame(["media/image/{$m}-a.jpg:1:Alt A"], $images($first));
        static::assertSame(6, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_media WHERE name LIKE ?', [$m . '-%']), 'media stay in the media manager');
    }

    /**
     * Background processing (decision of the project lead 2026-12-20): the runs are handed to the worker, the
     * browser only reads the progress; pausing takes a run out of the background.
     */
    public function testBackgroundProcessingOfExportImportAndMassEditing(): void
    {
        $first = $this->createArticle('Eins', 5, 119.0);
        $this->createArticle('Zwei', 2, 59.5);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $worker = $this->getContainer()->get(BackgroundRuns::class);
        $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $this->marker]]], 'mainVariantsOnly' => true];

        // Export
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs', $cookies, $writing, $source + ['fields' => ['inStock'], 'options' => ['format' => 'csv'], 'background' => true]));
        static::assertTrue($export['background']);
        static::assertNull($export['backgroundError']);
        $status = $this->decode($this->request('GET', '/v1/background-runs/status', $cookies));
        static::assertGreaterThanOrEqual(1, $status['pending']);
        static::assertSame(BackgroundRuns::STALE_SECONDS, $status['staleSeconds']);

        $result = $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        static::assertFalse($result['busy']);
        $export = $this->decode($this->request('GET', '/v1/articles/export/runs/' . $export['id'], $cookies));
        static::assertSame('done', $export['status']);
        static::assertTrue($export['fileReady']);
        static::assertFalse($export['background'], 'a finished run leaves the background');
        $status = $this->decode($this->request('GET', '/v1/background-runs/status', $cookies));
        static::assertSame('console', $status['via']);
        static::assertFalse($status['stale']);

        // Import: test run in the background, then waiting for the confirmation
        $content = "number;inStock\r\n" . $this->marker . "-Eins;9\r\n";
        $file = $this->decode($this->upload($content, 'artikel.csv', $cookies, $writing));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => $file['mapping'], 'background' => true]));
        static::assertTrue($run['background']);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        $run = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'], $cookies));
        static::assertSame('checked', $run['status']);
        static::assertFalse($run['background'], 'the import waits for the confirmation');
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));

        // Confirmation, pause, continue
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['background' => true]));
        static::assertSame('open', $run['status']);
        static::assertTrue($run['background']);
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/pause', $cookies, $writing, []));
        static::assertFalse($run['background']);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']), 'a paused run is left alone');
        $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['background' => true]);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        $run = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'], $cookies));
        static::assertSame('done', $run['status']);
        static::assertSame(9, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));

        // Restoring in the background
        $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/restore', $cookies, $writing, ['background' => true]);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        $run = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'], $cookies));
        static::assertSame('restored', $run['status']);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));

        // Mass editing, unchanged except for the background
        $response = $this->request('POST', '/v1/articles/mass-edit/runs', $cookies, $writing, $source + ['operations' => [['field' => 'inStock', 'operator' => 'add', 'value' => 2]], 'background' => true]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $massEdit = $this->decode($response);
        static::assertTrue($massEdit['background']);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        $massEdit = $this->decode($this->request('GET', '/v1/articles/mass-edit/runs/' . $massEdit['id'], $cookies));
        static::assertSame('done', $massEdit['status']);
        static::assertSame(2, $massEdit['counts']['done']);
        static::assertSame(7, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE articleID = ?', [$first]));
        $massEdit = $this->decode($this->request('POST', '/v1/articles/mass-edit/runs/' . $massEdit['id'] . '/restore', $cookies, $writing, ['background' => true]));
        static::assertSame('restoring', $massEdit['status']);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE articleID = ?', [$first]));
        static::assertSame(422, $this->request('POST', '/v1/articles/mass-edit/runs/' . $massEdit['id'] . '/step', $cookies, $writing, ['background' => true, 'limit' => 5])->getStatusCode());
    }

    public function testTemplatesAndExampleFile(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $body = ['name' => 'Lieferant ' . $this->marker, 'mapping' => ['number' => 'Artikelnummer', 'inStock' => 'Bestand'], 'options' => ['delimiter' => ',', 'decimal' => '.']];
        $response = $this->request('POST', '/v1/articles/import-templates', $cookies, $writing, $body);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $template = $this->decode($response);
        static::assertSame($body['mapping'], $template['mapping']);
        static::assertSame(',', $template['options']['delimiter']);
        static::assertSame(422, $this->request('POST', '/v1/articles/import-templates', $cookies, $writing, $body)->getStatusCode(), 'names are unique');
        $invalid = $this->request('POST', '/v1/articles/import-templates', $cookies, $writing, ['name' => 'x', 'mapping' => ['inStock' => 'Bestand', 'secret' => 'y']]);
        static::assertSame(['mapping.secret', 'mapping.number'], array_column($this->decode($invalid)['errors'], 'field'));

        $example = $this->request('GET', '/v1/articles/import/example?template=' . $template['id'], $cookies);
        static::assertInstanceOf(BinaryFileResponse::class, $example);
        $content = (string) file_get_contents($example->getFile()->getPathname());
        static::assertStringStartsWith("\u{FEFF}Artikelnummer,Bestand\r\nBEISPIEL-1,10\r\n", $content);
        $xlsx = $this->request('GET', '/v1/articles/import/example?format=xlsx', $cookies);
        static::assertSame(200, $xlsx->getStatusCode());

        static::assertSame(204, $this->request('DELETE', '/v1/articles/import-templates/' . $template['id'], $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('DELETE', '/v1/articles/import-templates/' . $template['id'], $cookies, $writing)->getStatusCode());
    }

    public function testFilesAreCheckedWhenUploaded(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $response = $this->upload('<?php echo 1;', 'artikel.php', $cookies, $writing);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame('format', $this->decode($response)['code']);

        $response = $this->upload("number;name\nA;Gr\xFCn\n", 'artikel.csv', $cookies, $writing);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $file = $this->decode($response);
        static::assertSame('Windows-1252', $file['options']['encoding']);
        static::assertSame([['A', 'Grün']], $file['sample']);

        $response = $this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => ['name' => 'name'], 'options' => ['encoding' => 'Windows-1252']]);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'mapping.number', 'code' => 'required']], $this->decode($response)['errors']);

        $this->createUser('n5_other_importer', $this->roleWith(['articlelist' => ['read', 'import'], 'article' => ['read', 'save']]));
        $this->getContainer()->reset('acl');
        $csrf = $this->login('n5_other_importer', 'secret-password-1');
        $response = $this->request('POST', '/v1/articles/import/runs', $this->sessionCookie(), ['HTTP_X_CSRF_TOKEN' => $csrf], ['fileId' => $file['fileId'], 'mapping' => ['number' => 'number']]);
        static::assertSame(404, $response->getStatusCode(), 'uploads belong to their user');
    }

    public function testWithoutThePrivilegesOfImportAndExport(): void
    {
        $this->createUser('n5_import_reader', $this->roleWith(['articlelist' => ['read'], 'article' => ['read', 'save']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_import_reader', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $fields = $this->decode($this->request('GET', '/v1/articles/import-export/fields', $cookies));
        static::assertFalse($fields['canImport']);
        static::assertFalse($fields['canExport']);
        static::assertSame(403, $this->request('GET', '/v1/articles/import/runs', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/export/runs', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['variantIds' => [1]])->getStatusCode());
    }

    public function testImportAlsoNeedsArticleSave(): void
    {
        $this->createUser('n5_import_nosave', $this->roleWith(['articlelist' => ['read', 'import', 'export'], 'article' => ['read']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_import_nosave', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $fields = $this->decode($this->request('GET', '/v1/articles/import-export/fields', $cookies));
        static::assertFalse($fields['canImport'], 'importing also needs article/save');
        static::assertTrue($fields['canExport']);
        static::assertSame(403, $this->upload("number\nA\n", 'a.csv', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf])->getStatusCode());
    }

    /**
     * Uploads a file with the field names as columns and runs the test run.
     *
     * @param array<string, string> $cookies
     * @param array<string, string> $writing
     * @param array<string, mixed>  $options
     *
     * @return array<string, mixed>
     */
    private function checkedRun(string $content, array $cookies, array $writing, array $options = [], string $name = 'artikel.csv'): array
    {
        $file = $this->decode($this->upload($content, $name, $cookies, $writing));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => $file['mapping'], 'options' => $options]));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/check', $cookies, $writing, ['limit' => 200]));
        static::assertSame('checked', $run['status']);

        return $run;
    }

    /**
     * Unit, content, reference unit, width, height, length and additional text as stored.
     *
     * @return list<int|float|string|null>
     */
    private function basePrice(string $number): array
    {
        $row = $this->connection->fetchNumeric('SELECT unitID, purchaseunit, referenceunit, width, height, `length`, additionaltext FROM s_articles_details WHERE ordernumber = ?', [$number]);
        static::assertIsArray($row, $number);
        $decimal = static fn (mixed $value): ?float => $value !== null ? (float) $value : null;

        return [
            (int) $row[0] > 0 ? (int) $row[0] : null,
            $decimal($row[1]),
            $decimal($row[2]),
            $decimal($row[3]),
            $decimal($row[4]),
            $decimal($row[5]),
            (string) $row[6] !== '' ? (string) $row[6] : null,
        ];
    }

    private function createArticle(string $name, int $inStock, float $price): int
    {
        $resource = $this->getContainer()->get('shopware.api.article');
        static::assertInstanceOf(ArticleResource::class, $resource);

        return $resource->create([
            'name' => $name . ' ' . $this->marker,
            'active' => true,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'mainDetail' => [
                'number' => $this->marker . '-' . $name,
                'active' => true,
                'inStock' => $inStock,
                'prices' => [['customerGroupKey' => 'EK', 'price' => $price]],
            ],
        ])->getId();
    }

    /**
     * @param array<string, string> $cookies
     * @param array<string, string> $server
     */
    private function upload(string $content, string $name, array $cookies, array $server): Response
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'n5-import-test-');
        $this->files[] = $path;
        file_put_contents($path, $content);
        $request = Request::create('/admin-api/v1/articles/import/uploads', 'POST', [], $cookies, ['file' => new UploadedFile($path, $name, null, null, true)], $server + ['HTTP_ORIGIN' => 'http://localhost']);

        return $this->handler->handle($request);
    }

    /**
     * @param array<string, list<string>> $privileges
     */
    private function roleWith(array $privileges): int
    {
        $this->connection->insert('s_core_auth_roles', [
            'name' => 'n5_import_test_role_' . $this->marker . '_' . bin2hex(random_bytes(2)),
            'description' => 'test',
            'source' => 'custom',
            'enabled' => 1,
            'admin' => 0,
        ]);
        $roleId = (int) $this->connection->lastInsertId();
        foreach ($privileges as $resource => $names) {
            $resourceId = (int) $this->connection->fetchOne('SELECT id FROM s_core_acl_resources WHERE name = ?', [$resource]);
            static::assertGreaterThan(0, $resourceId, $resource);
            foreach ($names as $privilege) {
                $privilegeId = (int) $this->connection->fetchOne('SELECT id FROM s_core_acl_privileges WHERE resourceID = ? AND name = ?', [$resourceId, $privilege]);
                static::assertGreaterThan(0, $privilegeId, $resource . '/' . $privilege);
                $this->connection->insert('s_core_acl_roles', ['roleID' => $roleId, 'resourceID' => $resourceId, 'privilegeID' => $privilegeId]);
            }
        }

        return $roleId;
    }

    private function createUser(string $username, int $roleId): void
    {
        $registry = $this->getContainer()->get('passwordencoder');
        $encoder = $registry->getEncoderByName($registry->getDefaultPasswordEncoderName());

        $this->connection->insert('s_core_auth', [
            'roleID' => $roleId,
            'username' => $username,
            'password' => $encoder->encodePassword('secret-password-1'),
            'encoder' => $encoder->getName(),
            'localeID' => 1,
            'name' => $username,
            'email' => $username . '@example.org',
            'active' => 1,
            'failedlogins' => 0,
            'lockeduntil' => (new DateTime('1970-01-01'))->format('Y-m-d H:i:s'),
        ]);
    }

    private function login(string $username = 'demo', string $password = 'demo'): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => $username, 'password' => $password]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $csrf = $this->decode($response)['csrfToken'];
        static::assertIsString($csrf);

        return $csrf;
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => 'http://localhost'];
        }

        return $this->handler->handle(Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $json !== null ? (string) json_encode($json) : null));
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookie(): array
    {
        $session = $this->getContainer()->get('backendsession');

        return [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
