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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Controller\ArticleMassEditController;
use Nuevo5\AdminApi\ImportExport\RunStore;
use Nuevo5\AdminApi\Snippet\SnippetCaches;
use Nuevo5\AdminApi\Snippet\SnippetImportRuns;
use Nuevo5\AdminApi\Snippet\SnippetSets;
use Nuevo5\AdminApi\Snippet\SnippetTextCheck;
use Nuevo5\AdminApi\Snippet\SnippetWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Components\Snippet\Writer\DatabaseWriter;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Text snippets in the Admin API (docs/backend/snippets.md).
 */
class SnippetApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const AREA = 'frontend/n5_test';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('snippets');
        // An import changes texts as well
        $this->signInWithPrivileges(['snippet' => ['create']]);
        $this->requestJson(403, 'POST', '/v1/snippets/imports/1/start', []);
    }

    public function testListShowsTheTextOfTheShop(): void
    {
        $this->signIn();
        $this->insert('one', 'N5 Hallo Welt');
        $this->insert('one', 'N5 Hello world', 1, 2, 1);
        $this->insert('two', 'N5 Nur deutsch');
        $this->insert('three', '');
        $this->insert('other', 'N5 Hallo woanders', 1, 1, 0, 'frontend/n5_testing');

        $german = $this->rows('');
        static::assertSame(['one' => 'N5 Hallo Welt', 'three' => '', 'two' => 'N5 Nur deutsch'], array_column($german, 'text', 'name'));
        $english = array_column($this->rows('&locale=2'), null, 'name');
        static::assertSame(['N5 Hello world', 'N5 Hallo Welt', true, true], [$english['one']['text'], $english['one']['inherited'], $english['one']['customized'], $english['one']['translated']]);
        static::assertSame(['N5 Nur deutsch', null, false, ['shopId' => 1, 'localeId' => 1]], [$english['two']['text'], $english['two']['own'], $english['two']['translated'], $english['two']['source']]);

        // The search finds the text shown, also if it comes from the default language
        static::assertSame(['two'], array_column($this->rows('&locale=2&q=nur+DEUTSCH'), 'name'));
        static::assertSame([], $this->rows('&locale=2&q=Hallo+Welt'));
        static::assertSame(['three', 'two'], array_column($this->rows('&locale=2&filter[translated]=0'), 'name'));
        static::assertSame(['three'], array_column($this->rows('&filter[empty]=1'), 'name'));
        static::assertSame(['one'], array_column($this->rows('&locale=2&filter[customized]=1'), 'name'));
        $first = $this->requestJson(200, 'GET', '/v1/snippets?namespace=' . urlencode(self::AREA) . '&limit=2');
        static::assertSame(3, $first['meta']['total']);
        static::assertSame(['two'], array_column($this->requestJson(200, 'GET', '/v1/snippets?namespace=' . urlencode(self::AREA) . '&limit=2&after=' . $first['meta']['next'])['data'], 'name'));

        static::assertContains(['namespace' => self::AREA, 'count' => 3], $this->requestJson(200, 'GET', '/v1/snippets/namespaces')['data']);
        $this->requestJson(400, 'GET', '/v1/snippets?shop=987654');
        static::assertContains('text', array_column($this->requestJson(200, 'GET', '/v1/snippets/schema')['columns'], 'name'));
        $sets = $this->requestJson(200, 'GET', '/v1/snippets/options')['sets'];
        static::assertSame([1, 1, true], [$sets[0]['shopId'], $sets[0]['localeId'], $sets[0]['shopLanguage']]);
    }

    public function testSavedTextsSurviveAnUpdate(): void
    {
        $this->signIn();
        $this->insert('one', 'N5 Alt');
        $row = $this->rows('')[0];
        $saved = $this->save([['name' => 'one', 'text' => 'N5 Neu', 'changed' => $row['changed']]]);
        static::assertSame([1, 0, 0, true], [$saved['saved'], $saved['removed'], $saved['unchanged'], $saved['cachesCleared']]);
        static::assertTrue($this->rows('')[0]['customized']);

        // What an update does with the delivered texts
        (new DatabaseWriter($this->connection))->write(['one' => 'N5 Aus dem Update'], self::AREA, 1, 1);
        static::assertSame('N5 Neu', $this->rows('')[0]['text']);

        $conflict = $this->requestJson(409, 'PUT', '/v1/snippets/values', ['items' => [self::item(['name' => 'one', 'text' => 'N5 X', 'changed' => $row['changed']])]]);
        static::assertSame('changed', $conflict['code']);
        $this->save([['name' => 'one', 'text' => 'N5 X', 'changed' => null]], true);
        static::assertSame('N5 X', $this->rows('')[0]['text']);
    }

    public function testTranslatesAndGoesBackToTheDefaultText(): void
    {
        $this->signIn();
        $this->insert('one', 'N5 Hallo');
        $variants = array_column($this->variants('one'), null, 'localeId');
        static::assertSame([null, 'N5 Hallo', ['shopId' => 1, 'localeId' => 1]], [$variants[2]['own'], $variants[2]['inherited'], $variants[2]['inheritedFrom']]);

        $this->save([['name' => 'one', 'localeId' => 2, 'text' => ' 0 ', 'changed' => $variants[2]['changed']], ['name' => 'one', 'text' => 'N5 Hallo', 'changed' => $variants[1]['changed']]]);
        $variants = array_column($this->variants('one'), null, 'localeId');
        // As typed, with the spaces; an unchanged text does not become a text of the shop
        static::assertSame([' 0 ', true, false], [$variants[2]['own'], $variants[2]['customized'], $variants[1]['customized']]);

        $result = $this->save([['name' => 'one', 'localeId' => 2, 'text' => null, 'changed' => $variants[2]['changed']]]);
        static::assertSame(1, $result['removed']);
        static::assertSame('N5 Hallo', $this->rows('&locale=2')[0]['text']);
        // The base text is the last one the shop looks up
        $problem = $this->requestJson(422, 'PUT', '/v1/snippets/values', ['items' => [self::item(['name' => 'one', 'text' => null])], 'force' => true]);
        static::assertSame(['items.0.text' => 'required'], array_column($problem['errors'], 'code', 'field'));
        $this->requestJson(404, 'GET', '/v1/snippets/variants?namespace=n5&name=unknown');
    }

    public function testMistakesAreReportedAtTheField(): void
    {
        $this->signIn();
        $this->insert('one', 'N5 Hallo {n5Placeholder}');
        $this->insert('two', 'N5 Hallo');
        $problem = $this->requestJson(422, 'PUT', '/v1/snippets/values', ['force' => true, 'items' => [
            self::item(['name' => 'two', 'text' => 'N5 gut']),
            self::item(['name' => 'one', 'text' => "Zeile\n{if \$a}offen"]),
        ]]);
        static::assertSame(['items.1.text' => 'template'], array_column($problem['errors'], 'code', 'field'));
        static::assertSame(['items.1.text', 'syntax'], [$problem['templateErrors'][0]['field'], $problem['templateErrors'][0]['code']]);
        // All or none
        static::assertSame('N5 Hallo', $this->connection->fetchOne('SELECT value FROM s_core_snippets WHERE namespace = ? AND name = ?', [self::AREA, 'two']));

        // Placeholders that are in use already are no mistakes, in other texts they are
        $this->save([['name' => 'one', 'text' => 'N5 Moin {n5Placeholder} {$a|escape}']], true);
        $check = fn (string $name, string $text): array => $this->requestJson(200, 'POST', '/v1/snippets/check', ['namespace' => self::AREA, 'name' => $name, 'text' => $text])['errors'];
        static::assertSame([], $check('one', '{n5Placeholder}'));
        static::assertSame('syntax', $check('two', '{n5Placeholder}')[0]['code'] ?? null);

        $smile = "\u{1F600}";
        $problem = $this->requestJson(422, 'PUT', '/v1/snippets/values', ['force' => true, 'items' => [self::item(['name' => 'two', 'text' => $smile]), self::item(['name' => 'nowhere', 'text' => 'x']), self::item(['name' => 'one', 'shopId' => 98765, 'text' => 'x'])]]);
        static::assertSame(['items.1.name' => 'not_found', 'items.2.shopId' => 'not_found'], array_column($problem['errors'], 'code', 'field'));
        if ($this->connection->fetchOne("SELECT CHARACTER_SET_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_core_snippets' AND COLUMN_NAME = 'value'") !== 'utf8mb4') {
            $problem = $this->requestJson(422, 'POST', '/v1/snippets/check', ['text' => $smile]);
            static::assertSame(['text' => 'characters'], array_column($problem['errors'], 'code', 'field'));
        }
    }

    public function testDeliveredTextsPassTheCheck(): void
    {
        $check = new SnippetTextCheck($this->getContainer()->get('template'));
        $rows = $this->connection->fetchAllAssociative("SELECT namespace, name, value FROM s_core_snippets WHERE value LIKE '%{%'");
        static::assertNotSame([], $rows);
        $failed = [];
        foreach ($rows as $row) {
            $error = $check->check('text', (string) $row['value'], [(string) $row['value']]);
            if ($error !== null) {
                $failed[] = $row['namespace'] . ' ' . $row['name'] . ': ' . $error->getMessage();
            }
        }
        static::assertSame([], $failed);
    }

    public function testCommandsThatAreNotAllowedOnPagesAreRejected(): void
    {
        $this->signIn();
        $text = "n5\n{fetch file='n5'}";
        $errors = $this->requestJson(200, 'POST', '/v1/snippets/check', ['text' => $text])['errors'];
        static::assertSame([['blocked', 2]], array_map(static fn (array $error): array => [$error['code'], $error['line']], $errors));
        static::assertSame([], $this->requestJson(200, 'POST', '/v1/snippets/check', ['text' => 'n5 {$name|upper} {if $name}1{/if}'])['errors']);
        $this->insert('n5', 'N5');
        $problem = $this->requestJson(422, 'PUT', '/v1/snippets/values', ['force' => true, 'items' => [self::item(['name' => 'n5', 'text' => $text])]]);
        static::assertSame(['items.0.text' => 'blocked'], array_column($problem['errors'], 'code', 'field'));
    }

    public function testTextsThatContainThemselvesAreRejected(): void
    {
        $this->signIn();
        $this->insert('one', 'N5');
        $this->insert('two', 'N5 {s name="ONE"}{/s}');
        $this->insert('three', 'N5');
        $code = function (string $name, string $text): ?string {
            $response = $this->request('POST', '/v1/snippets/check', ['namespace' => self::AREA, 'name' => $name, 'text' => $text]);

            return json_decode((string) $response->getContent(), true)['errors'][0]['code'] ?? null;
        };
        // The core would replace these without end, or stop with an error
        static::assertSame('nested', $code('one', 'x {s name="one"}y{/s}'));
        static::assertSame('nested', $code('one', "x {se name='two' namespace='" . self::AREA . "'}{/se}"));
        static::assertSame('nested', $code('one', 'x {s name="three"}{/s} {s}{/s}'));
        static::assertNull($code('one', 'x {s name="three"}y{/s} {s name="one" namespace="frontend/n5_other"}{/s}'));
        $problem = $this->requestJson(422, 'PUT', '/v1/snippets/values', ['force' => true, 'items' => [self::item(['name' => 'one', 'text' => '{s name="one"}{/s}'])]]);
        static::assertSame(['items.0.text' => 'nested'], array_column($problem['errors'], 'code', 'field'));
    }

    public function testCreatesRenamesAndDeletes(): void
    {
        $this->signIn();
        $input = ['namespace' => self::AREA . '/new', 'name' => 'n5Name', 'shopId' => 1, 'localeId' => 1, 'text' => 'N5 Neu'];
        $created = $this->requestJson(201, 'POST', '/v1/snippets', $input);
        static::assertTrue($created['cachesCleared']);
        foreach ([
            [[], ['name' => 'taken']],
            [['name' => ''], ['name' => 'required']],
            [['namespace' => '/a b/'], ['namespace' => 'format']],
            [['name' => 'x', 'text' => '{/if}'], ['text' => 'template']],
            [['name' => 'x', 'localeId' => 2, 'text' => ''], ['text' => 'required']],
            [['name' => 'x', 'shopId' => 98765], ['shopId' => 'not_found']],
        ] as [$change, $errors]) {
            $problem = $this->requestJson(422, 'POST', '/v1/snippets', $change + $input);
            static::assertSame($errors, array_column($problem['errors'], 'code', 'field'));
        }
        $this->insert('one', 'N5 Hallo');
        $this->insert('one', 'N5 Hello', 1, 2);

        $rename = ['namespace' => self::AREA, 'name' => 'one', 'newNamespace' => self::AREA . '/new', 'newName' => 'n5name'];
        static::assertSame(['newName' => 'taken'], array_column($this->requestJson(422, 'POST', '/v1/snippets/rename', $rename)['errors'], 'code', 'field'));
        $this->requestJson(200, 'POST', '/v1/snippets/rename', ['newName' => 'uno'] + $rename);
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_snippets WHERE namespace = ? AND name = ? AND dirty = 1', [self::AREA . '/new', 'uno']));

        static::assertSame(1, $this->requestJson(200, 'POST', '/v1/snippets/delete', ['items' => [['namespace' => self::AREA . '/new', 'name' => 'uno'], ['namespace' => 'n5', 'name' => 'unknown']]])['deleted']);
        static::assertSame(['n5Name'], array_column($this->rows(''), 'name'));
    }

    public function testDeletesExactlyTheNamespace(): void
    {
        $this->signIn();
        $this->insert('one', 'N5');
        $this->insert('one', 'N5 en', 1, 2);
        $this->insert('two', 'N5', 1, 1, 0, self::AREA . '/below');
        // "_" and "%" are no wildcards
        $this->insert('three', 'N5', 1, 1, 0, 'frontend/n5Xtest/below');
        $path = '/v1/snippets/namespaces/delete';
        static::assertSame('changed', $this->requestJson(409, 'POST', $path, ['namespace' => self::AREA, 'below' => true, 'expected' => 1])['code']);
        static::assertSame(1, $this->requestJson(200, 'POST', $path, ['namespace' => self::AREA, 'below' => false, 'expected' => 1])['deleted']);
        static::assertSame(['two'], array_column($this->rows(''), 'name'));
        $this->requestJson(200, 'POST', $path, ['namespace' => self::AREA, 'below' => true, 'expected' => 1]);
        $this->requestJson(404, 'POST', $path, ['namespace' => self::AREA, 'below' => true, 'expected' => 1]);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_snippets WHERE namespace = ?', ['frontend/n5Xtest/below']));
    }

    public function testExportCanBeImported(): void
    {
        $this->signIn();
        $this->insert('one', '=N5 "Hallo"; Welt', 1, 1, 1);
        $this->insert('one', "N5 Hello\nworld", 1, 2);
        $this->insert('two', 'N5 Nur deutsch ');
        foreach (['csv', 'xlsx'] as $format) {
            $response = $this->request('GET', '/v1/snippets/export?format=' . $format . '&sets[]=1-1&sets[]=1-2&namespace=' . urlencode(self::AREA));
            static::assertInstanceOf(BinaryFileResponse::class, $response);
            $path = $response->getFile()->getPathname();
            if ($format === 'csv') {
                $content = (string) file_get_contents($path);
                static::assertStringContainsString('namespace;name;value-de_DE-1;dirty-de_DE-1;value-en_GB-1;dirty-en_GB-1', $content);
                // A formula would run in a spreadsheet
                static::assertStringContainsString(';"\'=N5 ""Hallo""; Welt";1;', $content);
            }
            $run = $this->upload($path, 'export.' . $format);
            static::assertSame(['checked', 3, 3], [$run['status'], $run['total'], $run['counts']['unchanged']], $format);
        }
        static::assertStringNotContainsString('Nur deutsch', (string) file_get_contents($this->export('&customized=1')));
        $this->requestJson(400, 'GET', '/v1/snippets/export?sets[]=1-98765');
    }

    public function testImportShowsAPreviewAndSaves(): void
    {
        $this->signIn();
        $this->insert('one', 'N5 Alt');
        $this->insert('two', 'N5 Bleibt');
        $this->insert('three', 'N5 Drei');
        $run = $this->upload($this->file([
            'namespace;name;value-de_DE-1;dirty-de_DE-1;value-en_GB-1;value-xx_XX-1',
            self::AREA . ';one;"N5 Neu; mit Strichpunkt";0;N5 New;x',
            self::AREA . ';two;N5 Bleibt;0;;',
            self::AREA . ';three;{if};0;;',
            self::AREA . ';three;N5 Doppelt;0;;',
            self::AREA . ';;N5 Ohne Name;0;;',
        ]), 'texte.csv');
        static::assertSame(['checked', ['value-xx_XX-1']], [$run['status'], $run['ignored']]);
        static::assertSame(['new' => 1, 'change' => 1, 'unchanged' => 1, 'rejected' => 3, 'open' => 2, 'saved' => 0, 'failed' => 0], $run['counts']);
        static::assertSame('N5 Alt', $this->connection->fetchOne('SELECT value FROM s_core_snippets WHERE namespace = ? AND name = ?', [self::AREA, 'one']));

        $path = '/v1/snippets/imports/' . $run['id'];
        $change = $this->requestJson(200, 'GET', $path . '/rows?filter=change')['items'][0];
        static::assertSame([2, 'N5 Alt', 'N5 Neu; mit Strichpunkt'], [$change['line'], $change['before'], $change['text']]);
        static::assertSame(['template', 'duplicate', 'key_required'], array_column(array_column($this->requestJson(200, 'GET', $path . '/rows?filter=rejected')['items'], 'problem'), 'code'));
        $this->requestJson(400, 'GET', $path . '/rows?filter=other');
        $this->requestJson(200, 'GET', '/v1/background-runs/' . SnippetImportRuns::TYPE . '/' . $run['id']);

        // Somebody writes the English text while the preview is open
        $this->insert('one', 'N5 Dazwischen', 1, 2);
        $done = $this->requestJson(200, 'POST', $path . '/start', []);
        static::assertSame(['done', 1, 1, true], [$done['status'], $done['counts']['saved'], $done['counts']['failed'], $done['cachesCleared']]);
        static::assertSame(['one'], array_column($this->requestJson(200, 'GET', $path . '/rows?filter=failed')['items'], 'name'));
        static::assertSame(['N5 Neu; mit Strichpunkt', 'N5 Dazwischen'], $this->connection->fetchFirstColumn('SELECT value FROM s_core_snippets WHERE namespace = ? AND name = ? ORDER BY localeID', [self::AREA, 'one']));
        // An imported text is one of the shop, whatever the file says
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT dirty FROM s_core_snippets WHERE namespace = ? AND name = ? AND localeID = 1', [self::AREA, 'one']));
        static::assertSame('closed', $this->requestJson(409, 'POST', $path . '/start', [])['code']);
        static::assertSame($run['id'], $this->requestJson(200, 'GET', '/v1/snippets/imports')['data'][0]['id']);
        $this->requestJson(200, 'POST', $path . '/pause', []);
        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(404, 'GET', $path);
    }

    public function testAnImportThatStopsShowsTheSavedTexts(): void
    {
        $this->signIn();
        $sets = new SnippetSets($this->connection);
        $writer = static::createStub(SnippetWriter::class);
        $writer->method('stored')->willReturn(null);
        $writer->method('save')->willThrowException(new RuntimeException('N5 stop'));
        $caches = $this->createMock(SnippetCaches::class);
        $caches->expects(static::exactly(3))->method('refresh')->with([''])->willReturn(true);
        $runs = new SnippetImportRuns(new RunStore($this->connection), $sets, $writer, $caches);

        $id = (int) $this->upload($this->file(['namespace;name;value-de_DE-1', self::AREA . ';one;N5 Eins', self::AREA . ';two;N5 Zwei']), 'texte.csv')['id'];
        $runs->pause($id);
        // The first text is saved, the second one is still open
        $this->connection->update('s_nuevo5_article_mass_edit_runs', ['status' => 'open'], ['id' => $id]);
        $this->connection->update('s_nuevo5_article_mass_edit_items', ['state' => ArticleMassEditController::STATE_DONE], ['run_id' => $id, 'position' => 0]);
        $runs->pause($id);
        try {
            $runs->workStep($id, 'open');
            static::fail('The step must fail.');
        } catch (RuntimeException $exception) {
            static::assertSame('N5 stop', $exception->getMessage());
        }
        $runs->delete($id);
    }

    public function testFilesOfOtherProgramsKeepTheTexts(): void
    {
        $this->signIn();
        // "CSV for Excel" of the Ext JS backend
        $path = $this->file(['namespace;name;value-de_DE-1', self::AREA . ';one;N5 für 5 €']);
        file_put_contents($path, mb_convert_encoding((string) file_get_contents($path), 'ISO-8859-15', 'UTF-8'));
        $run = $this->upload($path, 'export.csv');
        static::assertSame('N5 für 5 €', $this->requestJson(200, 'GET', '/v1/snippets/imports/' . $run['id'] . '/rows')['items'][0]['text']);

        // Longer than a cell of a spreadsheet: the cut text must not replace the whole one
        $this->insert('long', str_repeat('N5 lang ', 5000));
        $run = $this->upload($this->export('&format=xlsx'), 'export.xlsx');
        static::assertSame([1, 0], [$run['counts']['rejected'], $run['counts']['change']]);
        static::assertSame('truncated', $this->requestJson(200, 'GET', '/v1/snippets/imports/' . $run['id'] . '/rows')['items'][0]['problem']['code']);

        // Characters the table cannot hold are reported for their text only
        $run = $this->upload($this->file(['namespace;name;value-de_DE-1', self::AREA . ";smile;N5 \u{1F600}", self::AREA . ';plain;N5']), 'texte.csv');
        static::assertSame('checked', $run['status']);
        static::assertSame(2, $run['counts']['new'] + $run['counts']['rejected']);
    }

    public function testFilesThatCannotBeImported(): void
    {
        $this->signIn();
        foreach ([
            ['texte.pdf', ['namespace;name;value-de_DE-1', 'a;b;c'], 'format'],
            ['texte.csv', ['bereich;name;value-de_DE-1', 'a;b;c'], 'columns'],
            ['texte.csv', ['namespace;name;value-xx_XX-1', 'a;b;c'], 'no_texts'],
            ['texte.csv', ['namespace;name;value-de_DE-1', 'a;b;'], 'empty'],
        ] as [$name, $lines, $code]) {
            static::assertSame($code, $this->upload($this->file($lines), $name, 422)['code']);
        }
        $this->requestJson(400, 'POST', '/v1/snippets/imports', []);
    }

    private function insert(string $name, string $value, int $shopId = 1, int $localeId = 1, int $dirty = 0, string $namespace = self::AREA): void
    {
        $this->connection->insert('s_core_snippets', ['namespace' => $namespace, 'name' => $name, 'value' => $value, 'shopID' => $shopId, 'localeID' => $localeId, 'dirty' => $dirty, 'created' => '2026-01-01 00:00:00', 'updated' => '2026-01-01 00:00:00']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $query): array
    {
        return $this->requestJson(200, 'GET', '/v1/snippets?namespace=' . urlencode(self::AREA) . $query)['data'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function variants(string $name): array
    {
        return array_values(array_filter(
            $this->requestJson(200, 'GET', '/v1/snippets/variants?namespace=' . urlencode(self::AREA) . '&name=' . $name)['values'],
            static fn (array $value): bool => $value['shopId'] === 1
        ));
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     */
    private static function item(array $item): array
    {
        return $item + ['namespace' => self::AREA, 'shopId' => 1, 'localeId' => 1, 'changed' => null];
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array<string, mixed>
     */
    private function save(array $items, bool $force = false): array
    {
        return $this->requestJson(200, 'PUT', '/v1/snippets/values', ['items' => array_map(self::item(...), $items), 'force' => $force]);
    }

    private function export(string $query): string
    {
        $response = $this->request('GET', '/v1/snippets/export?namespace=' . urlencode(self::AREA) . $query);
        static::assertInstanceOf(BinaryFileResponse::class, $response);

        return $response->getFile()->getPathname();
    }

    /**
     * @param list<string> $lines
     */
    private function file(array $lines): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'n5snippets');
        file_put_contents($path, implode("\r\n", $lines) . "\r\n");

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function upload(string $path, string $name, int $status = 201): array
    {
        $request = $this->createRequest('POST', '/v1/snippets/imports', null, true, true, ['CONTENT_TYPE' => 'multipart/form-data']);
        $request->files->set('file', new UploadedFile($path, $name, null, null, true));
        $response = $this->send($request);
        static::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
