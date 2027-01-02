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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\ProductExport\ExportEngine;
use Nuevo5\AdminApi\ProductExport\ExportFailure;
use Nuevo5\AdminApi\ProductExport\ExportRuns;
use Nuevo5\AdminApi\Sql\SqlTrial;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use sExport;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Product exports through the Admin API.
 */
class ProductExportApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const FIELDS = ['name' => 'n5 export', 'fileName' => 'n5.csv', 'header' => 'id{#S#}name{#L#}', 'body' => '{$sArticle.articleID}{#S#}{$sArticle.name|escape}{#L#}'];

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('product-exports');
    }

    public function testCreatesChangesAndDeletes(): void
    {
        $this->signIn();
        static::assertSame(['name' => 'required', 'fileName' => 'required'], $this->codes('POST', '/v1/product-exports', []));
        $created = $this->create();
        $path = '/v1/product-exports/' . $created['id'];
        static::assertSame([false, 86400, 2, true, null, null, []], [$created['active'], $created['interval'], $created['encodingId'], $created['activeOnly'], $created['shopId'], $created['lastExport'], $created['blockedArticleIds']]);
        $address = $created['url'];
        static::assertMatchesRegularExpression('~/backend/export/index/n5\.csv\?feedID=' . $created['id'] . '&hash=[0-9a-f]{32}$~', $address);

        $categories = $this->ids('s_categories', 2);
        $manufacturers = $this->ids('s_articles_supplier', 1);
        $changes = [
            'active' => true, 'formatId' => 4, 'encodingId' => 1, 'interval' => -1, 'shopId' => 1, 'categoryId' => $categories[0], 'customerGroupId' => 1, 'currencyId' => 1, 'partnerId' => 'n5',
            'allVariants' => true, 'activeOnly' => false, 'withImageOnly' => true, 'aboveMinStock' => true, 'minStock' => 2, 'minPrice' => 9.5, 'limit' => 100, 'ownFilter' => 'a.id > 0',
            'blockedCategoryIds' => $categories, 'blockedManufacturerIds' => $manufacturers, 'blockedArticleIds' => $this->ids('s_articles', 3),
        ];
        $changed = $this->requestJson(200, 'PUT', $path, $changes + ['changed' => $created['changed']]);
        foreach ($changes as $field => $value) {
            static::assertSame($value, $changed[$field], $field);
        }
        static::assertSame($address, $changed['url']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['active' => false, 'changed' => $created['changed']])['code']);

        // What is not sent stays, an empty list clears
        $renamed = $this->requestJson(200, 'PUT', $path, ['fileName' => 'n5 new.txt', 'changed' => $changed['changed']]);
        static::assertSame(array_diff_key($changed, ['fileName' => 1, 'url' => 1, 'changed' => 1]), array_diff_key($renamed, ['fileName' => 1, 'url' => 1, 'changed' => 1]));
        static::assertSame(substr($address, (int) strpos($address, '?')), substr($renamed['url'], (int) strpos($renamed['url'], '?')));
        static::assertEquals(
            ['blockedCategoryIds' => 'required', 'blockedArticleIds' => 'not_found', 'shopId' => 'not_found', 'interval' => 'min', 'hash' => 'unknown'],
            $this->codes('PUT', $path, ['blockedCategoryIds' => null, 'blockedArticleIds' => [99999999], 'shopId' => 99999, 'interval' => 5, 'hash' => 'abc', 'changed' => $renamed['changed']])
        );
        $cleared = $this->requestJson(200, 'PUT', $path, ['blockedCategoryIds' => [$categories[1]], 'blockedArticleIds' => [], 'changed' => $renamed['changed']]);
        static::assertSame([[$categories[1]], $manufacturers, []], [$cleared['blockedCategoryIds'], $cleared['blockedManufacturerIds'], $cleared['blockedArticleIds']]);

        $list = $this->requestJson(200, 'GET', '/v1/product-exports?q=n5%20new.txt&filter[active][eq]=true')['data'];
        static::assertSame([$created['id'], true, 'n5 new.txt'], [$list[0]['id'], $list[0]['hasOwnFilter'], $list[0]['fileName']]);
        static::assertStringNotContainsString('hash', json_encode($list, JSON_THROW_ON_ERROR));

        static::assertSame('', $this->request('DELETE', $path)->getContent());
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_export_categories WHERE feedID = ?', [$created['id']]));
        $this->requestJson(404, 'GET', $path);
    }

    #[DataProvider('fileNames')]
    public function testFileNames(string $name, bool $allowed): void
    {
        $this->signIn();
        static::assertSame($allowed ? [] : ['fileName' => 'file_name'], $allowed ? array_diff_key($this->create(['fileName' => $name]), $this->create()) : $this->codes('POST', '/v1/product-exports', ['fileName' => $name] + self::FIELDS));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function fileNames(): iterable
    {
        yield 'text' => ['idealo-2026_neu.txt', true];
        yield 'without an extension' => ['idealo', true];
        yield 'folder' => ['a/b.csv', false];
        yield 'folder above' => ['..csv', false];
        yield 'hidden' => ['.htaccess', false];
        yield 'program' => ['export.php', false];
        yield 'program in the middle' => ['export.phtml.csv', false];
        yield 'query' => ['a?b.csv', false];
        yield 'control character' => ["a\u{85}b.csv", false];
        yield 'writing direction' => ["a\u{202E}b.csv", false];
    }

    /**
     * The files of the portals depend on every character of the templates.
     */
    public function testKeepsTemplatesExactly(): void
    {
        $this->signIn();
        $templates = ['header' => "\t id\t\r\n", 'body' => " \t{\$sArticle.articleID}\t \r\n\n", 'footer' => "\n\n  "];
        $export = $this->create($templates);
        $row = $this->connection()->fetchAssociative('SELECT header, body, footer, dirty FROM s_export WHERE id = ?', [$export['id']]);
        static::assertIsArray($row);
        static::assertSame(1, (int) $row['dirty']);
        static::assertSame($templates, array_intersect_key($row, $templates));
        static::assertSame($templates, array_intersect_key($export, $templates));

        static::assertSame(['body' => 'characters'], $this->codes('PUT', '/v1/product-exports/' . $export['id'], ['body' => "\u{1F600}", 'changed' => $export['changed']]));
    }

    public function testFaultyTemplates(): void
    {
        $this->signIn();
        $faulty = ['body' => "{\$sArticle.name}\n{if \$sArticle.price > 1}\nx"];
        $problem = $this->requestJson(409, 'POST', '/v1/product-exports', $faulty + self::FIELDS);
        static::assertSame(['template_error', 'body', 'syntax', true], [$problem['code'], $problem['templateErrors'][0]['field'], $problem['templateErrors'][0]['code'], $problem['ignorable']]);

        $export = $this->create($faulty + ['ignoreTemplateErrors' => true]);
        $path = '/v1/product-exports/' . $export['id'];
        static::assertFalse($this->requestJson(409, 'PUT', $path, ['active' => true, 'ignoreTemplateErrors' => true, 'changed' => $export['changed']])['ignorable']);

        $preview = $this->requestJson(200, 'POST', $path . '/preview', []);
        static::assertSame([null, 'template', 'body', 'syntax'], [$preview['output'], $preview['reason'], $preview['templateError']['field'], $preview['templateError']['code']]);
        // The loop around the articles does not count as a line
        $preview = $this->requestJson(200, 'POST', $path . '/preview', ['body' => "a\nb {\$sArticle.name|n5unknown}"]);
        static::assertSame(['body', 2], [$preview['templateError']['field'], $preview['templateError']['line']]);
        $preview = $this->requestJson(200, 'POST', $path . '/preview', ['body' => 'a', 'footer' => '{$x.}']);
        static::assertSame('footer', $preview['templateError']['field']);
    }

    public function testPreviewSavesNothing(): void
    {
        $this->signIn();
        $article = (int) $this->connection()->fetchOne('SELECT a.id FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id JOIN s_articles_categories_ro c ON c.articleID = a.id AND c.categoryID = 3 WHERE a.active = 1 AND d.active = 1 AND a.mode = 0 ORDER BY a.id LIMIT 1');
        $export = $this->create(['ownFilter' => 'a.id = ' . $article]);
        $path = '/v1/product-exports/' . $export['id'];
        $preview = $this->requestJson(200, 'POST', $path . '/preview', []);
        static::assertSame([null, 1, false], [$preview['reason'], $preview['articles'], $preview['limited']], json_encode($preview, JSON_THROW_ON_ERROR));
        static::assertStringStartsWith("id;name\r\n" . $article . ';', $preview['output']);

        $blocked = $this->requestJson(200, 'POST', $path . '/preview', ['blockedArticleIds' => [$article], 'footer' => 'end {$sConfig.esdKey} {config name=mailer_password}']);
        static::assertSame([0, "id;name\r\nend [esdKey] [mailer_password]", ['esdKey', 'mailer_password']], [$blocked['articles'], $blocked['output'], $blocked['hiddenSettings']]);
        static::assertSame($export['changed'], $this->requestJson(200, 'GET', $path)['changed']);
        static::assertNull($this->requestJson(200, 'GET', $path)['lastExport']);

        $new = $this->requestJson(200, 'POST', '/v1/product-exports/preview', ['body' => "ä{\$sArticle.name|escape}\n", 'encodingId' => 1, 'limit' => 2]);
        static::assertSame([null, 2, true], [$new['reason'], $new['articles'], $new['limited']]);
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_export WHERE id = 0'));

        $this->signInWithPrivileges(['productfeed' => ['read']]);
        $this->requestJson(200, 'POST', $path . '/preview', []);
        $this->requestJson(403, 'POST', $path . '/preview', ['footer' => 'x']);
    }

    /**
     * Without the privilege nobody sees or changes the own filter, and a faulty one never gets into use.
     */
    public function testOwnFilter(): void
    {
        $this->signIn();
        static::assertSame(['ownFilter' => 'sql_unknown_column'], $this->codes('POST', '/v1/product-exports', ['ownFilter' => 'a.n5_unknown = 1'] + self::FIELDS));
        $export = $this->create(['ownFilter' => 'a.id > 0']);
        $path = '/v1/product-exports/' . $export['id'];

        $this->signInWithPrivileges(['productfeed' => ['read', 'create', 'update']]);
        $this->requestJson(403, 'POST', '/v1/product-exports/test-sql', ['sql' => '1']);
        $export = $this->requestJson(200, 'GET', $path);
        static::assertSame([null, true, false], [$export['ownFilter'], $export['hasOwnFilter'], $export['ownFilterEditable']]);
        static::assertSame(['ownFilter' => 'sql_privilege'], $this->codes('PUT', $path, ['ownFilter' => 'a.id > 0', 'changed' => $export['changed']]));
        static::assertSame(['ownFilter' => 'sql_privilege'], $this->codes('POST', $path . '/preview', ['ownFilter' => null]));
        $export = $this->requestJson(200, 'PUT', $path, ['name' => 'n5 renamed', 'active' => true, 'changed' => $export['changed']]);
        static::assertSame('a.id > 0', $this->connection()->fetchOne('SELECT own_filter FROM s_export WHERE id = ?', [$export['id']]));
        $preview = $this->requestJson(200, 'POST', $path . '/preview', ['header' => '[{$sSettings.own_filter}]', 'body' => '']);
        static::assertSame('[]', $preview['output']);
        $copy = $this->requestJson(201, 'POST', $path . '/duplicate', ['name' => 'n5 copy']);
        static::assertSame([null, true, false], [$copy['ownFilter'], $copy['hasOwnFilter'], $copy['active']]);
        static::assertNotSame($export['url'], str_replace('feedID=' . $copy['id'], 'feedID=' . $export['id'], $copy['url']));

        // Saved by the Ext JS backend or a plugin: it can be switched off, but not on again
        $this->connection()->update('s_export', ['own_filter' => 'faulty('], ['id' => (int) $export['id']]);
        $export = $this->requestJson(200, 'PUT', $path, ['active' => false, 'changed' => $this->requestJson(200, 'GET', $path)['changed']]);
        static::assertSame(['active' => 'sql_faulty'], $this->codes('PUT', $path, ['active' => true, 'changed' => $export['changed']]));
        $preview = $this->requestJson(200, 'POST', $path . '/preview', []);
        static::assertSame(['sql', null], [$preview['reason'], $preview['sqlProblem']]);
    }

    #[DataProvider('trials')]
    public function testTriesFilter(string $sql, ?string $code, bool $matches, ?string $term = null): void
    {
        $this->signIn();
        static::assertSame(['problem' => $code !== null ? ['code' => $code, 'term' => $term] : null, 'matches' => $matches], $this->requestJson(200, 'POST', '/v1/product-exports/test-sql', ['sql' => $sql]));
    }

    /**
     * @return iterable<string, array{0: string, 1: string|null, 2: bool, 3?: string}>
     */
    public static function trials(): iterable
    {
        yield 'article' => ['a.id > 0 AND d.ordernumber IS NOT NULL AND s.name IS NOT NULL', null, true];
        yield 'free text field and price' => ["(at.attr1 IS NULL OR at.attr1 <> 'n5') AND p.price > 0", null, true];
        yield 'no article' => ['a.id < 0', null, false];
        yield 'subselect' => ['a.id IN (SELECT articleID FROM s_articles_categories)', null, true];
        yield 'syntax' => ['a.id >', 'syntax', false];
        yield 'unknown column' => ['a.n5_unknown > 1', 'unknown_column', false, 'a.n5_unknown'];
        yield 'second statement' => ['1); DELETE FROM s_export', 'parentheses', false, ')'];
        yield 'waits' => ['SLEEP(20) = 0', 'not_allowed', false, 'SLEEP'];
    }

    public function testGeneratesTheFile(): void
    {
        $this->signIn();
        $export = $this->create(['limit' => 3]);
        $path = '/v1/product-exports/' . $export['id'];
        static::assertSame('inactive', $this->requestJson(409, 'POST', $path . '/runs')['code']);
        $export = $this->requestJson(200, 'PUT', $path, ['active' => true, 'interval' => 0, 'changed' => $export['changed']]);
        static::assertSame('live', $this->requestJson(409, 'POST', $path . '/runs')['code']);
        $export = $this->requestJson(200, 'PUT', $path, ['interval' => 3600, 'changed' => $export['changed']]);

        $run = $this->requestJson(201, 'POST', $path . '/runs')['id'];
        static::assertSame($run, $this->requestJson(201, 'POST', $path . '/runs')['id']);
        static::assertSame($run, $this->requestJson(200, 'GET', $path)['runId']);
        $runs = $this->getContainer()->get(ExportRuns::class);
        static::assertSame(1, $runs->workStep($run, 'open'));
        $progress = $this->requestJson(200, 'GET', '/v1/background-runs/product_export/' . $run);
        static::assertSame(['done', 3, 3, true, null], [$progress['status'], $progress['done'], $progress['total'], $progress['finished'], $progress['result']['error']]);
        $file = $this->file((int) $export['id']);
        static::assertFileExists($file);
        static::assertSame(4, substr_count((string) file_get_contents($file), "\r\n"));
        $generated = $this->requestJson(200, 'GET', $path);
        static::assertSame([3, null, $export['url']], [$generated['articleCount'], $generated['runId'], $generated['url']]);
        static::assertNotNull($generated['lastExport']);

        // A template that fails: the portals still get the old file
        $this->connection()->update('s_export', ['footer' => '{$x.}'], ['id' => (int) $export['id']]);
        $run = $this->requestJson(201, 'POST', $path . '/runs')['id'];
        $runs->workStep($run, 'open');
        $progress = $this->requestJson(200, 'GET', '/v1/background-runs/product_export/' . $run);
        static::assertSame(['failed', 'template', 'footer'], [$progress['status'], $progress['result']['error']['reason'], $progress['result']['error']['templateError']['field']]);
        static::assertSame(4, substr_count((string) file_get_contents($file), "\r\n"));
        static::assertSame($generated['lastExport'], $this->requestJson(200, 'GET', $path)['lastExport']);

        $run = $this->requestJson(201, 'POST', $path . '/runs')['id'];
        static::assertSame('', $this->request('POST', $path . '/runs/' . $run . '/cancel')->getContent());
        static::assertSame('cancelled', $runs->runStatus($run));

        // The file is no longer reachable under the old address
        $renewed = $this->requestJson(200, 'POST', $path . '/renew-key');
        static::assertNotSame($export['url'], $renewed['url']);
        static::assertFileDoesNotExist($file);
    }

    /**
     * The background writes the same bytes as the module of the core, and the preview shows their start.
     */
    #[DataProvider('deliveredTemplates')]
    public function testDeliveredTemplatesStayTheSame(int $id): void
    {
        $connection = $this->connection();
        // More than one batch of 50 articles
        $connection->update('s_export', ['active' => 1, '`interval`' => 3600, 'count_filter' => 60], ['id' => $id]);
        $runs = $this->getContainer()->get(ExportRuns::class);
        $row = $connection->fetchAssociative('SELECT * FROM s_export WHERE id = ?', [$id]);
        static::assertIsArray($row);
        $this->signIn();
        // Saving with the same values changes nothing in the templates
        $path = '/v1/product-exports/' . $id;
        $stored = $this->requestJson(200, 'GET', $path);
        $this->requestJson(200, 'PUT', $path, array_intersect_key($stored, ['header' => 1, 'body' => 1, 'footer' => 1, 'changed' => 1]) + ['name' => 'n5']);
        static::assertSame([$row['header'], $row['body'], $row['footer'], $row['hash'], $row['dirty']], array_values((array) $connection->fetchAssociative('SELECT header, body, footer, hash, dirty FROM s_export WHERE id = ?', [$id])));

        $expected = $this->coreFile($row);
        static::assertNotSame('', $expected);
        $run = $this->requestJson(201, 'POST', $path . '/runs')['id'];
        $runs->workStep($run, 'open');
        static::assertSame('done', $runs->runStatus($run), (string) $connection->fetchOne('SELECT error FROM ' . ExportRuns::TABLE . ' WHERE id = ?', [$run]));
        static::assertSame(bin2hex($expected), bin2hex((string) file_get_contents($this->file($id))));

        $connection->update('s_export', ['count_filter' => 10], ['id' => $id]);
        $expected = $this->coreFile(['count_filter' => 10] + $row);
        $preview = $this->requestJson(200, 'POST', $path . '/preview', []);
        static::assertSame([null, 10], [$preview['reason'], $preview['articles']], json_encode($preview, JSON_THROW_ON_ERROR));
        $lines = array_map(static fn (string $line): string => mb_check_encoding($line, 'UTF-8') ? $line : mb_convert_encoding($line, 'UTF-8', 'ISO-8859-1'), explode("\n", $expected));
        static::assertSame(implode("\n", $lines), $preview['output']);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function deliveredTemplates(): iterable
    {
        foreach (range(1, 17) as $id) {
            yield 'export ' . $id => [$id];
        }
    }

    /**
     * Broken own SQL of a shipping method must end neither the request nor the background worker.
     */
    public function testShippingCostsWithFaultySql(): void
    {
        $this->signIn();
        $export = $this->create(['active' => true, 'limit' => 1, 'body' => '{$sArticle|@shippingcost:"prepayment":"de"}']);
        $this->connection()->update('s_premium_dispatch', ['calculation' => 3, 'calculation_sql' => 'b.n5_unknown'], ['id' => 9]);
        $path = '/v1/product-exports/' . $export['id'];
        $preview = $this->requestJson(200, 'POST', $path . '/preview', []);
        static::assertSame(['template', 'body', 'runtime'], [$preview['reason'], $preview['templateError']['field'], $preview['templateError']['code']]);
        static::assertStringNotContainsString('n5_unknown', $preview['templateError']['message']);

        $run = $this->requestJson(201, 'POST', $path . '/runs')['id'];
        $runs = $this->getContainer()->get(ExportRuns::class);
        $runs->workStep($run, 'open');
        static::assertSame('failed', $runs->runStatus($run));
    }

    /**
     * A run that ends the whole worker each time (memory, time limit) must not hold up the others for ever.
     */
    public function testGivesUpAfterSeveralCrashes(): void
    {
        $this->signIn();
        $export = $this->create(['active' => true, 'limit' => 1]);
        $path = '/v1/product-exports/' . $export['id'] . '/runs';
        $run = $this->requestJson(201, 'POST', $path)['id'];
        $this->connection()->update(ExportRuns::TABLE, ['attempts' => 3], ['id' => (int) $run]);
        $runs = $this->getContainer()->get(ExportRuns::class);
        static::assertSame(1, $runs->workStep($run, 'open'));
        $progress = $this->requestJson(200, 'GET', '/v1/background-runs/product_export/' . $run);
        static::assertSame(['failed', 'crashed'], [$progress['status'], $progress['result']['error']['reason']]);

        // Asked for again by the user: a new chance
        $run = $this->requestJson(201, 'POST', $path)['id'];
        $this->connection()->update(ExportRuns::TABLE, ['attempts' => 3], ['id' => (int) $run]);
        static::assertSame($run, $this->requestJson(201, 'POST', $path)['id']);
        $runs->workStep($run, 'open');
        static::assertSame('done', $runs->runStatus($run));
        $this->file((int) $export['id']);
    }

    /**
     * Two workers, saving or cancelling while the file is generated: the portals keep the old file.
     */
    public function testKeepsTheOldFileWhileOthersWork(): void
    {
        $this->signIn();
        $id = (int) $this->create(['active' => true, 'limit' => 2])['id'];
        $engine = $this->engine();
        $nothing = static function (): void {};
        static::assertSame(2, $engine->generate($id, $nothing));
        $file = $this->file($id);
        file_put_contents($file, 'old');

        $run = $this->requestJson(201, 'POST', '/v1/product-exports/' . $id . '/runs')['id'];
        $other = SqlTrial::connect((array) $this->getContainer()->getParameter('shopware.db'), 5);
        static::assertTrue(ShopLock::acquire($other, 'nuevo5_product_export_' . $id));
        try {
            $this->getContainer()->get(ExportRuns::class)->workStep($run, 'open');
            static::fail('Generated twice at the same time');
        } catch (ProblemException $exception) {
            static::assertSame('busy', $exception->toArray()['code']);
        } finally {
            ShopLock::release($other, 'nuevo5_product_export_' . $id);
            $other->close();
        }
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT attempts FROM ' . ExportRuns::TABLE . ' WHERE id = ?', [$run]));

        $facts = 'SELECT last_export, count_articles FROM s_export WHERE id = ' . $id;
        $before = $this->connection()->fetchAssociative($facts);
        foreach ([
            ExportFailure::CHANGED => fn (): int|string => $this->connection()->update('s_export', ['partnerID' => 'n5'], ['id' => $id]),
            ExportFailure::CANCELLED => static fn () => throw new ExportFailure(ExportFailure::CANCELLED),
        ] as $reason => $meanwhile) {
            try {
                $engine->generate($id, static function () use ($meanwhile): void {
                    $meanwhile();
                });
                static::fail('Should have stopped: ' . $reason);
            } catch (ExportFailure $failure) {
                static::assertSame($reason, $failure->reason);
            }
            static::assertSame('old', file_get_contents($file));
            static::assertSame($before, $this->connection()->fetchAssociative($facts));
        }
        static::assertSame([], glob(\dirname($file) . '/new??????'));
    }

    public function testFullDiskIsAnError(): void
    {
        if (!file_exists('/dev/full')) {
            static::markTestSkipped('Needs /dev/full.');
        }
        $this->signIn();
        $id = (int) $this->create(['active' => true, 'limit' => 1])['id'];
        $engine = $this->engine();
        $row = $this->connection()->fetchAssociative('SELECT * FROM s_export WHERE id = ?', [$id]);
        $this->expectExceptionObject(new ExportFailure(ExportFailure::DIRECTORY));
        (new ReflectionMethod($engine, 'isolated'))->invoke($engine, $row, function (sExport $export) use ($engine): void {
            $smarty = clone $this->getContainer()->get('template');
            (new ReflectionMethod($engine, 'prepare'))->invoke($engine, $export, $smarty);
            (new ReflectionMethod($engine, 'render'))->invoke($engine, $export, $smarty, '/dev/full', static function (): void {});
        });
    }

    private function engine(): ExportEngine
    {
        $engine = (new ReflectionProperty(ExportRuns::class, 'engine'))->getValue($this->getContainer()->get(ExportRuns::class));
        static::assertInstanceOf(ExportEngine::class, $engine);

        return $engine;
    }

    /**
     * File as the cron job of the core generates it.
     *
     * @param array<string, mixed> $row
     */
    private function coreFile(array $row): string
    {
        $container = $this->getContainer();
        $export = $container->get('modules')->Export();
        $export->sSYSTEM = $container->get('modules')->System();
        $export->sFeedID = (int) $row['id'];
        $export->sHash = (string) $row['hash'];
        $export->sInitSettings();
        $export->sSmarty = clone $container->get('template');
        // Not the compiled files of other tests, whose Smarty can have been set up in another way
        $directory = sys_get_temp_dir() . '/n5-export-' . bin2hex(random_bytes(6));
        $export->sSmarty->setCompileDir($directory);
        $export->sInitSmarty();
        $this->files[] = $file = (string) tempnam(sys_get_temp_dir(), 'n5');
        $handle = fopen($file, 'w');
        static::assertIsResource($handle);
        $export->executeExport($handle);
        (new Filesystem())->remove($directory);

        return (string) file_get_contents($file);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function create(array $fields = []): array
    {
        return $this->requestJson(201, 'POST', '/v1/product-exports', $fields + self::FIELDS);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, string> code by field
     */
    private function codes(string $method, string $path, array $body): array
    {
        return array_column($this->requestJson(422, $method, $path, $body)['errors'], 'code', 'field');
    }

    /**
     * @return list<int>
     */
    private function ids(string $table, int $count): array
    {
        return array_map(intval(...), $this->connection()->fetchFirstColumn('SELECT id FROM ' . $table . ' ORDER BY id LIMIT ' . $count));
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get('dbal_connection');
    }

    private function file(int $id): string
    {
        $row = $this->connection()->fetchAssociative('SELECT hash, filename FROM s_export WHERE id = ?', [$id]);
        static::assertIsArray($row);

        return $this->files[] = $this->getContainer()->getParameter('shopware.product_export.cache_dir') . $row['hash'] . '_' . $row['filename'];
    }
}
