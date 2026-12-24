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

use DateTimeImmutable;
use Nuevo5\AdminApi\ListExport\ListExportRuns;
use Nuevo5\Components\Plugin\LoadCheck\CheckPluginInitializer;
use Nuevo5\PluginSdk\Internal\PluginProbe;
use Nuevo5\PluginSdk\Listing\ListColumnProvider;
use Nuevo5\PluginSdk\Tags;
use PDO;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\TestCase;
use Shopware;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginInitializer;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Tests\Functional\TestKernel;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Zend_Db_Adapter_Abstract;
use Zend_Db_Table_Abstract;

/**
 * Columns of plugins in the lists of customers, orders and articles (docs/plugins/listen.md).
 */
class PluginListColumnsTest extends TestCase
{
    use AdminApiRequestTrait;

    private const PLUGINS = ['N5ColGood', 'N5ColBroken', 'N5ColOld'];

    private const ID = 'ext.n5-col.id';

    private static PluginWorld $world;

    private TestKernel $kernel;

    private Shopware $shopware;

    private ?Zend_Db_Adapter_Abstract $database;

    /**
     * The own container, not the one of the other tests
     */
    public function getContainer(): Container
    {
        return $this->kernel->getContainer();
    }

    /**
     * Once for all tests: the classes of the plugins stay loaded and name this directory.
     */
    #[BeforeClass]
    public static function createPlugins(): void
    {
        self::$world = new PluginWorld();
        self::addPlugin('N5ColGood', 'n5-col', [
            'Customers' => ['customers', '[["customer", "read"]]', [['id', 'integer', true], ['name', 'text'], ['spent', 'money'], ['vip', 'boolean'], ['seen', 'datetime'], ['born', 'date'], ['note', 'text']], <<<'PHP'
                $rows = $this->connection->fetchAllAssociativeIndexed("SELECT id AS k, id, CONCAT(firstname, ' ', lastname) AS name, '12.50' AS spent, '1' AS vip, '2026-12-23 14:05:00' AS seen, '0000-00-00' AS born, '=1+1' AS note FROM s_user WHERE id IN (?)", [$ids], [\Doctrine\DBAL\ArrayParameterType::INTEGER]);
                PHP],
            'Orders' => ['orders', '[["order", "read"]]', [['id', 'integer']], '$rows = array_combine($ids, array_map(static fn (int $id): array => ["id" => $id], $ids));'],
            'Articles' => ['articles', '[["n5_nobody", "read"], ["articlelist", "read"]]', [['id', 'integer']], '$rows = array_combine($ids, array_map(static fn (int $id): array => ["id" => $id], $ids));'],
            'Secret' => ['customers', '[["pluginmanager", "read"]]', [['secret', 'text']], '$rows = [];'],
        ]);
        self::addPlugin('N5ColBroken', 'n5-broken', [
            'Throws' => ['customers', '[["customer", "read"]]', [['throws', 'text']], 'throw new \RuntimeException("N5 cannot read");'],
            'Type' => ['customers', '[["customer", "read"]]', [['type', 'integer']], '$rows = [$ids[0] => ["type" => "many"]];'],
            'Slow' => ['customers', '[["customer", "read"]]', [['slow', 'text']], '$rows = []; $this->connection->fetchOne("SELECT SLEEP(5) FROM s_user LIMIT 1");'],
            'Lazy' => ['customers', '[["customer", "read"]]', [['lazy', 'text']], '$rows = [$ids[0] => ["lazy" => null, "foreign" => 1], 0 => ["lazy" => "x"]];'],
            'Elsewhere' => ['manufacturers', '[["customer", "read"]]', [['x', 'text']], '$rows = [];'],
            'Twice' => ['customers', '[["customer", "read"]]', [['lazy', 'text']], '$rows = [];'],
            'Label' => ['customers', '[["customer", "read"]]', [['a b', 'text']], '$rows = [];'],
        ]);
        self::addPlugin('N5ColOld', null, ['Customers' => ['customers', '[["customer", "read"]]', [['id', 'integer']], '$rows = array_combine($ids, array_map(static fn (int $id): array => ["id" => $id], $ids));']]);
    }

    #[AfterClass]
    public static function removePlugins(): void
    {
        self::$world->remove();
    }

    #[Before(100)]
    public function startShopWithPlugins(): void
    {
        $this->shopware = Shopware();
        $this->database = Zend_Db_Table_Abstract::getDefaultAdapter();
        $this->kernel = $this->createKernel();
        $this->kernel->boot();
        Shopware($this->kernel->getContainer()->get('application'));
    }

    #[After(-100)]
    public function putTheShopBack(): void
    {
        Shopware($this->shopware);
        Zend_Db_Table_Abstract::setDefaultAdapter($this->database);
    }

    public function testSchemaNamesTheColumnsTheUserMaySee(): void
    {
        $this->loginAsAdministrator();
        $columns = array_column($this->call(200, 'GET', '/v1/customers/schema')['extensionColumns'], null, 'key');
        static::assertSame(['key' => self::ID, 'label' => 'id de', 'type' => 'integer', 'plugin' => 'N5ColGood', 'visible' => true], $columns[self::ID]);
        static::assertFalse($columns['ext.n5-col.name']['visible']);
        static::assertArrayHasKey('ext.N5ColOld.id', $columns, 'a plugin without extension.json');
        static::assertArrayHasKey('ext.n5-col.secret', $columns);
        static::assertSame([], array_filter(array_keys($columns), static fn (string $key): bool => str_ends_with($key, '.x') || str_contains($key, ' ')));
        static::assertSame([self::ID], array_column($this->call(200, 'GET', '/v1/orders/schema')['extensionColumns'], 'key'));

        $this->loginWith([['customer', 'read'], ['articlelist', 'read']]);
        static::assertNotContains('ext.n5-col.secret', array_column($this->call(200, 'GET', '/v1/customers/schema')['extensionColumns'], 'key'));
        static::assertSame([self::ID], array_column($this->call(200, 'GET', '/v1/articles/schema')['extensionColumns'], 'key'), 'one of the rights is enough');
        $answer = $this->call(200, 'GET', '/v1/customers?limit=2&with=' . self::ID . ',ext.n5-col.secret,ext.gone.x');
        static::assertSame(['ext.n5-col.secret', 'ext.gone.x'], $answer['meta']['missingColumns']);
        static::assertSame(['n5-col' => ['id' => $answer['data'][0]['id']]], $answer['data'][0]['ext']);
    }

    public function testValuesHaveTheTypeOfTheirColumn(): void
    {
        $this->loginAsAdministrator();
        $row = $this->call(200, 'GET', '/v1/customers?limit=1&with=ext.n5-col.name,ext.n5-col.spent,ext.n5-col.vip,ext.n5-col.seen,ext.n5-col.born')['data'][0];
        static::assertSame($row['firstname'] . ' ' . $row['lastname'], $row['ext']['n5-col']['name']);
        static::assertSame([12.5, true, null], [$row['ext']['n5-col']['spent'], $row['ext']['n5-col']['vip'], $row['ext']['n5-col']['born']]);
        static::assertSame((new DateTimeImmutable('2026-12-23 14:05:00'))->format(DATE_ATOM), $row['ext']['n5-col']['seen']);

        foreach (['customers' => 'id', 'orders' => 'id', 'articles' => 'articleId'] as $list => $field) {
            $rows = $this->call(200, 'GET', '/v1/' . $list . '?limit=50&with=' . self::ID)['data'];
            static::assertNotSame([], $rows);
            foreach ($rows as $row) {
                static::assertSame($row[$field], $row['ext']['n5-col']['id'], $list);
            }
            $without = $this->call(200, 'GET', '/v1/' . $list . '?limit=1');
            static::assertArrayNotHasKey('ext', $without['data'][0]);
            static::assertSame(['total', 'page', 'limit', 'next'], array_keys($without['meta']));
        }

        foreach (['firstname', 'ext.n5-col', self::ID . ',', implode(',', array_map(static fn (int $i): string => 'ext.a.c' . $i, range(1, 11)))] as $wrong) {
            $this->call(400, 'GET', '/v1/customers?with=' . $wrong);
        }
        $this->call(400, 'GET', '/v1/customers?with[]=' . self::ID);
        $this->call(400, 'GET', '/v1/manufacturers?with=' . self::ID);
    }

    public function testTheNumberOfQueriesDoesNotDependOnTheRows(): void
    {
        $this->loginAsAdministrator();
        $this->addCustomers(100);
        foreach (['customers' => [10, 10, 100], 'orders' => [1, 1, 5], 'articles' => [10, 10, 100]] as $list => $limits) {
            $counts = [];
            // The first request fills caches
            foreach ($limits as $limit) {
                $before = $this->questions();
                $answer = $this->call(200, 'GET', '/v1/' . $list . '?limit=' . $limit . '&with=' . self::ID);
                $counts[] = [$this->questions() - $before, \count($answer['data'])];
            }
            static::assertSame($counts[1][0], $counts[2][0], $list);
            static::assertGreaterThan($counts[1][1], $counts[2][1], $list);
        }
    }

    public function testAPluginWithAMistakeOnlyLosesItsValues(): void
    {
        $this->loginAsAdministrator();
        $answer = $this->call(200, 'GET', '/v1/customers?limit=2&with=' . self::ID . ',ext.n5-broken.throws,ext.n5-broken.type,ext.n5-broken.lazy');
        static::assertSame(['N5ColBroken'], $answer['meta']['extensionErrors']);
        static::assertEquals(['throws' => null, 'type' => null, 'lazy' => null], $answer['data'][0]['ext']['n5-broken']);
        static::assertSame($answer['data'][0]['id'], $answer['data'][0]['ext']['n5-col']['id']);
        static::assertArrayNotHasKey('extensionErrors', $this->call(200, 'GET', '/v1/customers?limit=2&with=ext.n5-broken.lazy')['meta']);
        static::assertArrayNotHasKey('extensionErrors', $this->call(200, 'GET', '/v1/customers?q=nobody-has-this-name&with=ext.n5-broken.throws')['meta'], 'an empty page asks nobody');

        $start = microtime(true);
        $answer = $this->call(200, 'GET', '/v1/customers?limit=2&with=ext.n5-broken.slow,' . self::ID);
        static::assertLessThan(4.5, microtime(true) - $start, 'stopped by the time limit');
        static::assertSame(['N5ColBroken'], $answer['meta']['extensionErrors']);
        static::assertSame($answer['data'][0]['id'], $answer['data'][0]['ext']['n5-col']['id']);
    }

    public function testExport(): void
    {
        $this->loginAsAdministrator();
        $row = $this->call(200, 'GET', '/v1/customers?limit=1&sort=id')['data'][0];
        $query = 'filter[id]=' . $row['id'] . '&with=' . self::ID . ',ext.n5-col.vip,ext.n5-col.seen,ext.n5-col.note';
        $columns = array_map(static fn (string $name): array => ['name' => $name, 'title' => $name], ['id', self::ID, 'ext.n5-col.vip', 'ext.n5-col.seen', 'ext.n5-col.note']);
        $export = $this->call(201, 'POST', '/v1/list-exports', ['list' => '/customers', 'query' => $query, 'columns' => $columns]);
        static::assertSame("\u{FEFF}id;" . self::ID . ";ext.n5-col.vip;ext.n5-col.seen;ext.n5-col.note\r\n" . $row['id'] . ';' . $row['id'] . ";ja;2026-12-23 14:05:00;'=1+1\r\n", $this->file($export['id']));
        $this->getContainer()->get(ListExportRuns::class)->delete((int) $export['id']);

        // Many rows: each has its own values, as in the list
        $this->addCustomers(120);
        $names = ['id', self::ID, 'ext.n5-col.name'];
        $export = $this->call(201, 'POST', '/v1/list-exports', ['list' => '/customers', 'query' => 'sort=id&with=' . self::ID . ',ext.n5-col.name', 'columns' => array_map(static fn (string $name): array => ['name' => $name], $names)]);
        $lines = \array_slice(explode("\r\n", trim($this->file($export['id']))), 1);
        $rows = $this->call(200, 'GET', '/v1/customers?limit=500&sort=id&with=' . self::ID . ',ext.n5-col.name')['data'];
        static::assertGreaterThan(120, \count($rows));
        static::assertSame(
            array_map(static fn (array $row): array => [(string) $row['id'], (string) $row['ext']['n5-col']['id'], $row['ext']['n5-col']['name']], $rows),
            array_map(static fn (string $line): array => str_getcsv($line, ';', '"', ''), $lines)
        );
        $this->getContainer()->get(ListExportRuns::class)->delete((int) $export['id']);

        // Without names every column of the list
        $export = $this->call(201, 'POST', '/v1/list-exports', ['list' => '/customers', 'query' => $query]);
        static::assertStringContainsString(';' . self::ID . ';', $this->file($export['id']));
        $this->getContainer()->get(ListExportRuns::class)->delete((int) $export['id']);

        $files = $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_list_exports');
        foreach (['ext.n5-broken.throws', 'ext.gone.x'] as $broken) {
            $problem = $this->call(409, 'POST', '/v1/list-exports', ['list' => '/customers', 'query' => 'with=' . $broken, 'columns' => [['name' => $broken]]]);
            static::assertSame('plugin_columns', $problem['code'], $broken);
        }
        $this->call(422, 'POST', '/v1/list-exports', ['list' => '/customers', 'query' => 'with=' . self::ID, 'columns' => [['name' => 'ext.n5-col.name']]]);
        static::assertSame($files, $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_list_exports'), 'nothing is left');
    }

    public function testCheckNamesMistakes(): void
    {
        $probe = $this->getContainer()->get(PluginProbe::class);
        $messages = static fn (string $plugin): string => implode("\n", array_column($probe->check($plugin), 'message'));
        static::assertSame('', $messages('N5ColGood'));
        static::assertStringContainsString('customers, orders, articles', $messages('N5ColBroken'));
        static::assertStringContainsString('The name of a column', $messages('N5ColBroken'));
        static::assertStringContainsString('The column "lazy" exists twice', $messages('N5ColBroken'));
    }

    private function addCustomers(int $count): void
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_user ORDER BY id LIMIT 1');
        static::assertIsArray($row);
        unset($row['id']);
        $columns = implode(', ', array_map(fn (string $column): string => $this->connection->quoteIdentifier($column), array_map(strval(...), array_keys($row))));
        for ($number = 1; $number <= $count; ++$number) {
            $values = array_values(array_merge($row, ['email' => 'n5col' . $number . '@example.com']));
            $this->connection->executeStatement('INSERT INTO s_user (' . $columns . ') VALUES (' . implode(', ', array_fill(0, \count($values), '?')) . ')', $values);
        }
    }

    private function file(int $export): string
    {
        $response = $this->send('GET', '/v1/list-exports/' . $export . '/download');
        static::assertInstanceOf(BinaryFileResponse::class, $response);

        return (string) file_get_contents($response->getFile()->getPathname());
    }

    /**
     * Queries of this connection so far.
     */
    private function questions(): int
    {
        return (int) ($this->connection->fetchNumeric("SHOW SESSION STATUS LIKE 'Questions'")[1] ?? 0);
    }

    /**
     * @param array<string, array{0: string, 1: string, 2: list<array{0: string, 1: string, 2?: bool}>, 3: string}> $services list, rights, columns and code of values() by class
     */
    private static function addPlugin(string $name, ?string $prefix, array $services): void
    {
        $xml = '';
        $files = $prefix !== null ? ['Resources/admin/extension.json' => json_encode(['sdk' => '1.0', 'prefix' => $prefix], JSON_THROW_ON_ERROR)] : [];
        foreach ($services as $class => [$list, $rights, $columns, $values]) {
            $xml .= '<service id="' . $name . '\\' . $class . '" class="' . $name . '\\' . $class . '"><argument type="service" id="dbal_connection"/><tag name="' . Tags::LIST_COLUMN . '"/></service>';
            $extra = '';
            foreach ($columns as $column) {
                $extra .= \sprintf("new \\Nuevo5\\PluginSdk\\Listing\\ExtraColumn('%s', '%s ' . \$language, '%s', %s), ", $column[0], $column[0], $column[1], ($column[2] ?? false) ? 'true' : 'false');
            }
            $files[$class . '.php'] = '<?php namespace ' . $name . '; final class ' . $class . ' implements \\' . ListColumnProvider::class . ' {
                public function __construct(private readonly \Doctrine\DBAL\Connection $connection) {}
                public function list(): string { return "' . $list . '"; }
                public function rights(): array { return ' . $rights . '; }
                public function columns(string $language): array { return [' . $extra . ']; }
                public function values(array $ids, array $columns, string $language): array { ' . $values . ' return $rows; }
            }';
        }
        self::$world->addPlugin('plugins/' . $name, $files + PluginWorld::files($name) + [
            'Resources/services.xml' => '<?xml version="1.0"?><container xmlns="http://symfony.com/schema/dic/services"><services>' . $xml . '</services></container>',
        ]);
    }

    private function createKernel(): TestKernel
    {
        return new class(self::$world->paths(), self::PLUGINS) extends TestKernel {
            /**
             * @param array<string, string> $pluginDirectories
             * @param list<string>          $switchedOn
             */
            public function __construct(private readonly array $pluginDirectories, private readonly array $switchedOn)
            {
                parent::__construct('testing', true);
            }

            protected function initializeConfig(): void
            {
                parent::initializeConfig();
                $this->config['plugin_directories'] = [
                    'ShopwarePlugins' => $this->pluginDirectories['ShopwarePlugins'],
                    'ProjectPlugins' => $this->pluginDirectories['ProjectPlugins'],
                ] + $this->config['plugin_directories'];
            }

            /**
             * @param array<string, string> $pluginDirectories
             */
            protected function createPluginInitializer(PDO $connection, array $pluginDirectories): PluginInitializer
            {
                return new CheckPluginInitializer($connection, $pluginDirectories, $this->switchedOn, [], []);
            }
        };
    }
}
