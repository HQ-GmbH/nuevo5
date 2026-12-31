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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use LogicException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\ListExport\ExportableLists;
use Nuevo5\AdminApi\ListExport\ListExportAccess;
use Nuevo5\AdminApi\ListExport\ListExportFiles;
use Nuevo5\AdminApi\ListExport\ListExportLog;
use Nuevo5\AdminApi\ListExport\ListExportOwner;
use Nuevo5\AdminApi\ListExport\ListExportRuns;
use Nuevo5\AdminApi\ListExport\ListExportStore;
use Nuevo5\AdminApi\ListExport\ListExportValues;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Routing\RouteLoader;
use Nuevo5\AdminApi\Security\AdminApiContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Models\User\Role;
use Shopware_Components_Acl;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Export of the lists as CSV and XLSX: every list has it, rows and privileges are those of the list, formulas are
 * defused, large lists go on in the background.
 */
class ListExportTest extends TestCase
{
    private string $directory;

    private ListExportStoreFake $store;

    private ListExportListFixture $list;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/nuevo5-list-export-' . bin2hex(random_bytes(6));
        $this->store = new ListExportStoreFake(static::createStub(Connection::class));
        $this->list = new ListExportListFixture();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    /**
     * A new list with a list definition must decide on its export (personal data, further privilege).
     */
    public function testEveryListHasAnExport(): void
    {
        $missing = [];
        $fileNames = [];
        $routes = RouteLoader::load(AdminApiModules::controllers());
        foreach ($routes->all() as $name => $route) {
            $export = ExportableLists::exportOf((string) $route->getDefault(RouteLoader::ATTR_CONTROLLER), (string) $route->getDefault(RouteLoader::ATTR_METHOD));
            if (\in_array('after', RouteLoader::query($route), true)) {
                if ($export === null) {
                    $missing[] = $name;
                    continue;
                }
                $fileNames[] = $export->fileName;
            } else {
                static::assertNull($export, $name . ' is not a list with a list definition');
            }
        }
        static::assertSame([], $missing, 'Lists without #[ListExport]');
        static::assertGreaterThan(8, \count($fileNames));
        static::assertSame($fileNames, array_unique($fileNames));
    }

    public function testListsOfPersonsAreMarked(): void
    {
        foreach (['customers.list', 'orders.list', 'orders.cancelled', 'orders.unassigned_withdrawals.list'] as $name) {
            $route = RouteLoader::load(AdminApiModules::controllers())->get($name);
            static::assertNotNull($route);
            $export = ExportableLists::exportOf((string) $route->getDefault(RouteLoader::ATTR_CONTROLLER), (string) $route->getDefault(RouteLoader::ATTR_METHOD));
            static::assertTrue($export?->personalData, $name);
        }
    }

    public function testListsAreFoundByTheirPath(): void
    {
        $lists = new ExportableLists([$this->list]);

        static::assertSame('test.list', $lists->find('/things')?->route);
        static::assertSame('test.children', $lists->find('/things/12/children')?->route);
        foreach (['/things/x/children', '/other', '/things/schema', 'things', '/things?q=a', "/things\n", '/v1/things', '/../things', ''] as $path) {
            static::assertNull($lists->find($path), $path);
        }
    }

    public function testInvalidAttributeIsRejected(): void
    {
        foreach ([['Kunden', null], ['a/b', null], ['', null], ['kunden', 'customer']] as [$name, $acl]) {
            try {
                new ListExport($name, false, $acl);
                static::fail('An exception was expected.');
            } catch (InvalidArgumentException $exception) {
                static::assertStringStartsWith('List export', $exception->getMessage());
            }
        }
    }

    public function testCells(): void
    {
        $row = [
            'id' => 5,
            'price' => 1.5,
            'active' => true,
            'created' => '2026-12-21T14:05:00+01:00',
            'day' => '2026-12-21',
            'payment' => ['id' => 3, 'name' => 'Vorkasse'],
            'customer' => ['id' => 9, 'deleted' => false, 'number' => '20001', 'company' => null, 'lastname' => 'Muster'],
            'shop' => null,
            'missing' => ['name', 'address'],
            'options' => [['group' => 'Farbe', 'option' => 'rot']],
            'empty' => [],
            'attributes' => ['attr1' => 'x'],
        ];
        $names = ['id', 'price', 'active', 'created', 'day', 'payment', 'payment.id', 'customer', 'customer.lastname', 'shop', 'shop.name', 'missing', 'options', 'empty', 'attributes.attr1', 'attributes.gone'];

        static::assertSame(
            [5, 1.5, 'ja', '2026-12-21 14:05:00', '2026-12-21', 'Vorkasse', 3, '20001, Muster', 'Muster', null, null, 'name, address', 'Farbe, rot', null, 'x', null],
            ListExportValues::cells($row, $names, 'de')
        );
        static::assertSame('yes', ListExportValues::cell(true, 'en'));
        static::assertSame(
            ['id', 'payment', 'customer.id', 'customer.name2'],
            ListExportValues::defaultColumns(['id' => 1, 'payment' => ['id' => 1, 'name' => 'x'], 'customer' => ['id' => 1, 'name2' => 'x']])
        );
    }

    public function testSmallExportIsFinishedAtOnce(): void
    {
        $this->list->rows = [
            ['id' => 1, 'name' => 'Müller; "Nord"', 'active' => true, 'price' => 19.9],
            ['id' => 2, 'name' => '=HYPERLINK("http://example.org")', 'active' => false, 'price' => null],
            ['id' => 3, 'name' => '+49 40 123', 'active' => false, 'price' => -5.0],
        ];
        $runs = $this->runs();
        $id = $runs->create(['list' => '/things', 'columns' => [['name' => 'name', 'title' => 'Name'], ['name' => 'active', 'title' => '@Aktiv'], ['name' => 'price', 'title' => 'Preis']]], self::context());
        $runs->start($id, self::context());

        $export = $runs->present($runs->row($id));
        static::assertSame(['done', 3, 3, true, false], [$export['status'], $export['total'], $export['done'], $export['fileReady'], $export['background']]);
        $file = $runs->file($runs->row($id));
        static::assertSame('dinge-' . date('Y-m-d') . '.csv', $file['name']);
        static::assertSame(
            "\u{FEFF}Name;'@Aktiv;Preis\r\n"
            . '"Müller; ""Nord""";ja;19,90' . "\r\n"
            . '"\'=HYPERLINK(""http://example.org"")";nein;' . "\r\n"
            . "'+49 40 123;nein;-5,00\r\n",
            (string) file_get_contents($file['path'])
        );
        static::assertSame([$file['path']], glob($this->directory . '/*'), 'the collected rows are deleted');
        static::assertSame('0600', substr(\sprintf('%o', fileperms($file['path'])), -4));
    }

    public function testXlsxKeepsFormulasAsText(): void
    {
        $this->list->rows = [['id' => 1, 'name' => '=1+1', 'active' => true, 'price' => 2.5]];
        $runs = $this->runs();
        $id = $runs->create(['list' => '/things', 'format' => 'xlsx'], self::context());
        $runs->start($id, self::context());

        $zip = new ZipArchive();
        static::assertTrue($zip->open($runs->file($runs->row($id))['path']));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();
        static::assertStringContainsString("<t>'=1+1</t>", html_entity_decode($sheet, ENT_QUOTES));
        static::assertStringNotContainsString('<f', $sheet);
        static::assertStringContainsString('<v>2.5</v>', $sheet);
        static::assertStringContainsString('name="Export"', $workbook);
    }

    /**
     * Every row once and in the order of the list, over many pages and with an interrupted step in between.
     */
    public function testLargeExportGoesOnInTheBackground(): void
    {
        $this->list->rows = array_map(static fn (int $i): array => ['id' => $i, 'name' => 'n' . $i, 'active' => true, 'price' => 1.0], range(1, ListExportRuns::DIRECT_ROWS + 7));
        $runs = $this->runs();
        $id = $runs->create(['list' => '/things', 'query' => 'sort=name&filter[active]=true', 'columns' => [['name' => 'id']]], self::context());
        $runs->start($id, self::context());

        $row = $runs->row($id);
        static::assertSame(['open', 1, 0], [$row['status'], $row['background'], $row['done']]);
        static::assertSame([['id' => $id, 'status' => 'open']], $runs->pendingRuns(5));
        static::assertSame(1, $runs->pendingCount());

        static::assertSame(ListExportRuns::STEP, $runs->workStep($id, 'open'));
        // A step that wrote rows but was not recorded
        file_put_contents($this->directory . '/' . $id . '.jsonl', "[99999]\n", FILE_APPEND);
        $steps = 1;
        while ($runs->runStatus($id) === 'open') {
            $runs->workStep($id, 'open');
            static::assertLessThan(20, ++$steps);
        }

        $lines = explode("\r\n", trim((string) file_get_contents($runs->file($runs->row($id))['path'])));
        static::assertSame("\u{FEFF}id", array_shift($lines));
        static::assertSame(array_map('strval', range(1, ListExportRuns::DIRECT_ROWS + 7)), $lines);
        static::assertSame(0, $runs->row($id)['background']);
        static::assertSame([true] + array_fill(1, $steps, false), $this->list->counted, 'the hits are counted once');
        static::assertSame(['active' => 'true'], $this->list->filters);
    }

    public function testPrivilegesOfTheListAndOfTheExport(): void
    {
        $this->list->rows = [['id' => 1, 'name' => 'a', 'active' => true, 'price' => 1.0]];
        $runs = $this->runs();
        self::assertProblem(403, null, fn () => $runs->create(['list' => '/things'], self::context(['thing:export'])));
        self::assertProblem(403, null, fn () => $runs->create(['list' => '/things'], self::context(['thing:read'])));
        static::assertSame([], $this->list->counted, 'refused before the list is read');

        $id = $runs->create(['list' => '/things'], self::context());
        self::assertProblem(404, null, fn () => $runs->owned($id, self::context(userId: 8)));
        self::assertProblem(404, null, fn () => $runs->owned($id, self::context(tokenId: 7)));
        self::assertProblem(403, null, fn () => $runs->owned($id, self::context(['thing:read'])));
        static::assertSame($id, (int) $runs->owned($id, self::context())['id']);
        static::assertCount(1, $runs->ofCaller(self::context(), '/things'));
        static::assertSame([], $runs->ofCaller(self::context(['thing:read']), '/things'));
        static::assertSame([], $runs->ofCaller(self::context(userId: 8), null));

        // The worker acts with the rights the user has now
        self::assertProblem(409, 'forbidden', fn () => $this->runs(self::context(['thing:read']))->workStep($id, 'open'));
        self::assertProblem(409, 'forbidden', fn () => $this->runs(null)->workStep($id, 'open'));
    }

    public function testRefusedExports(): void
    {
        $runs = $this->runs();
        self::assertProblem(409, 'no_rows', fn () => $runs->create(['list' => '/things'], self::context()));
        $this->list->rows = [['id' => 1, 'name' => 'a', 'active' => true, 'price' => 1.0]];
        self::assertProblem(400, null, fn () => $runs->create(['list' => '/things', 'query' => 'search=a'], self::context()));
        self::assertProblem(400, null, fn () => $runs->create(['list' => '/things', 'query' => 'page=2'], self::context()));
        self::assertProblem(400, null, fn () => $runs->create(['list' => '/things', 'query' => 'filter[secret]=a'], self::context()));
        self::assertProblem(422, null, fn () => $runs->create(['list' => '/other'], self::context()));
        self::assertProblem(422, null, fn () => $runs->create(['list' => '/things', 'columns' => [['name' => 'secret']]], self::context()));
        $this->list->total = ListExportRuns::MAX_ROWS + 1;
        self::assertProblem(409, 'too_many', fn () => $runs->create(['list' => '/things'], self::context()));
        $this->list->total = null;
        for ($i = 0; $i < ListExportRuns::MAX_OPEN; ++$i) {
            $runs->create(['list' => '/things'], self::context());
        }
        self::assertProblem(409, 'too_many_open', fn () => $runs->create(['list' => '/things'], self::context()));
        static::assertGreaterThan(0, $runs->create(['list' => '/things'], self::context(userId: 8)));
    }

    public function testListWithoutCursorIsNotCutOffSilently(): void
    {
        $this->list->rows = array_map(static fn (int $i): array => ['id' => $i, 'name' => 'n', 'active' => true, 'price' => 1.0], range(1, ListExportRuns::STEP + 1));
        $this->list->cursor = false;
        $runs = $this->runs();
        $id = $runs->create(['list' => '/things'], self::context());
        try {
            $runs->start($id, self::context());
            static::fail('An exception was expected.');
        } catch (LogicException) {
            static::assertNull($runs->runStatus($id), 'the export does not stay open');
        }
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'no list' => [[], 'list', 'required'];
        yield 'list no text' => [['list' => 5], 'list', 'type'];
        yield 'unknown field' => [['list' => '/things', 'limit' => 5], 'limit', 'unknown'];
        yield 'query no text' => [['list' => '/things', 'query' => ['q' => 'x']], 'query', 'type'];
        yield 'query too long' => [['list' => '/things', 'query' => str_repeat('a', ListExportRuns::MAX_QUERY + 1)], 'query', 'length'];
        yield 'too many parameters' => [['list' => '/things', 'query' => str_repeat('a&', 300)], 'query', 'length'];
        yield 'format' => [['list' => '/things', 'format' => 'pdf'], 'format', 'option'];
        yield 'language' => [['list' => '/things', 'language' => 'fr'], 'language', 'option'];
        yield 'delimiter' => [['list' => '/things', 'options' => ['delimiter' => 'x']], 'options.delimiter', 'option'];
        yield 'unknown option' => [['list' => '/things', 'options' => ['x' => 'x']], 'options.x', 'unknown'];
        yield 'columns empty' => [['list' => '/things', 'columns' => []], 'columns', 'type'];
        yield 'column without name' => [['list' => '/things', 'columns' => [['title' => 'x']]], 'columns.0.name', 'type'];
        yield 'column name' => [['list' => '/things', 'columns' => [['name' => 'a b']]], 'columns.0.name', 'type'];
        yield 'column title' => [['list' => '/things', 'columns' => [['name' => 'a', 'title' => str_repeat('a', 256)]]], 'columns.0.title', 'length'];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidBodies')]
    public function testInvalidBodies(array $body, string $field, string $code): void
    {
        try {
            ListExportRuns::input($body);
            static::fail('A ProblemException was expected.');
        } catch (ProblemException $problem) {
            static::assertSame(422, $problem->getStatus());
            static::assertSame([['field' => $field, 'code' => $code]], $problem->toArray()['errors']);
        }
    }

    public function testDecimalSeparatorFollowsTheLanguage(): void
    {
        static::assertSame(',', ListExportRuns::input(['list' => '/x'])['options']['decimal']);
        static::assertSame('.', ListExportRuns::input(['list' => '/x', 'language' => 'en'])['options']['decimal']);
        static::assertSame(',', ListExportRuns::input(['list' => '/x', 'language' => 'en', 'options' => ['decimal' => ',']])['options']['decimal']);
    }

    public function testCleanupDeletesAfterADay(): void
    {
        $this->list->rows = [['id' => 1, 'name' => 'a', 'active' => true, 'price' => 1.0]];
        $runs = $this->runs();
        $id = $runs->create(['list' => '/things'], self::context());
        $runs->start($id, self::context());

        static::assertSame(0, $runs->cleanup());
        static::assertCount(1, glob($this->directory . '/*') ?: []);
        static::assertSame(1, $runs->cleanup(new DateTimeImmutable('+25 hours')));
        static::assertSame([], glob($this->directory . '/*'));
        static::assertNull($runs->runStatus($id));
    }

    public function testLogNamesFiltersWithoutValues(): void
    {
        static::assertSame(['q', 'city', 'active', 'conditions'], ListExportLog::filterNames('q=Muster&filter[city][contains]=Hamburg&filter[active]=1&sort=-id&conditions={}'));
        static::assertSame([], ListExportLog::filterNames('sort=-id&q='));
    }

    /**
     * @param list<string> $rights
     */
    private static function context(array $rights = ['thing:read', 'thing:export'], int $userId = 7, ?int $tokenId = null): AdminApiContext
    {
        $acl = static::createStub(Shopware_Components_Acl::class);
        $acl->method('hasRole')->willReturn(true);
        $acl->method('has')->willReturn(true);
        $acl->method('isAllowed')->willReturnCallback(static fn (mixed $role, mixed $resource, mixed $privilege): bool => \in_array($resource . ':' . $privilege, $rights, true));
        $identity = new stdClass();
        $identity->id = $tokenId === null ? $userId : 0;
        $identity->name = 'Test';
        $identity->role = new Role();

        return new AdminApiContext($identity, null, $acl, $tokenId);
    }

    /**
     * @param callable(): mixed $call
     */
    private static function assertProblem(int $status, ?string $code, callable $call): void
    {
        try {
            $call();
        } catch (ProblemException $problem) {
            static::assertSame($status, $problem->getStatus(), (string) $problem->getMessage());
            static::assertSame($code, $problem->toArray()['code'] ?? null);

            return;
        }
        static::fail('A ProblemException was expected.');
    }

    private function runs(AdminApiContext|false|null $worker = false): ListExportRuns
    {
        $access = static::createStub(ListExportAccess::class);
        $access->method('contextOf')->willReturn($worker === false ? self::context() : $worker);

        return new ListExportRuns(new ExportableLists([$this->list]), $this->store, new ListExportFiles($this->directory), $access);
    }
}

/**
 * Two lists with a list definition, rows from memory instead of the database.
 */
final class ListExportListFixture
{
    /**
     * @var list<array<string, mixed>>
     */
    public array $rows = [];

    public ?int $total = null;

    public bool $cursor = true;

    /**
     * @var list<bool>
     */
    public array $counted = [];

    /**
     * @var array<string, mixed>
     */
    public array $filters = [];

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/things', methods: ['GET'], name: 'test.list', acl: 'thing:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('dinge', personalData: true, acl: 'thing:export')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = new ListDefinition([new ListColumn('name', 't.name', searchable: true), new ListColumn('active', 't.active', ListColumn::TYPE_BOOLEAN)], 'name', 't.id');
        $query = $definition->parse($request);
        $this->counted[] = $query->countTotal;
        $this->filters = $request->query->all('filter');
        $offset = (int) ($query->after[1] ?? 0);
        $rows = \array_slice($this->rows, $offset, $query->limit);
        $keys = array_map(static fn (array $row): array => ['nv5_key_0' => $row['name'], 'nv5_key_1' => $row['id']], $rows);

        return ListDefinition::result($rows, $query->countTotal ? $this->total ?? \count($this->rows) : 0, $query, $this->cursor ? $keys : null);
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/things/{id}/children', methods: ['GET'], name: 'test.children', acl: 'thing:read', requirements: ['id' => '[1-9][0-9]*'], query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('kinder', personalData: false)]
    public function children(Request $request, AdminApiContext $context): array
    {
        return $this->list($request, $context);
    }

    #[AdminRoute(path: '/other', methods: ['GET'], name: 'test.other', acl: 'public')]
    public function other(): Response
    {
        return new Response();
    }
}

/**
 * Records in memory.
 */
final class ListExportStoreFake extends ListExportStore
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private array $records = [];

    public function insert(array $values): int
    {
        $id = \count($this->records) + 1;
        $this->records[$id] = $values + ['id' => $id, 'background_error' => null, 'done' => 0, 'file_size' => 0, 'next_cursor' => null, 'finished_at' => null];

        return $id;
    }

    public function update(int $id, array $values): void
    {
        $this->records[$id] = $values + $this->records[$id];
    }

    public function delete(int $id): void
    {
        unset($this->records[$id]);
    }

    public function find(int $id): ?array
    {
        return $this->records[$id] ?? null;
    }

    public function ofOwner(ListExportOwner $owner, ?string $path): array
    {
        return array_values(array_filter($this->records, static fn (array $row): bool => $owner->owns($row) && ($path === null || $row['list_path'] === $path)));
    }

    public function openCount(ListExportOwner $owner): int
    {
        return \count(array_filter($this->ofOwner($owner, null), static fn (array $row): bool => $row['status'] === 'open'));
    }

    public function pending(int $limit): array
    {
        $pending = [];
        foreach ($this->records as $id => $row) {
            if ($row['background'] === 1 && $row['status'] === 'open') {
                $pending[] = ['id' => $id, 'status' => 'open'];
            }
        }

        return $pending;
    }

    public function pendingCount(): int
    {
        return \count($this->pending(100));
    }

    public function createdBefore(string $dateTime): array
    {
        return array_keys(array_filter($this->records, static fn (array $row): bool => $row['created_at'] < $dateTime));
    }

    public function locked(int $id, callable $work): mixed
    {
        return $work();
    }
}
