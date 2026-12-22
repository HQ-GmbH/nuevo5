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

use Doctrine\DBAL\Connection;
use LogicException;
use Nuevo5\AdminApi\Dashboard\BackendLink;
use Nuevo5\AdminApi\Dashboard\DashboardRegistry;
use Nuevo5\AdminApi\Dashboard\DashboardTask;
use Nuevo5\AdminApi\Dashboard\DashboardTile;
use Nuevo5\AdminApi\Dashboard\HomeSettings;
use Nuevo5\AdminApi\Dashboard\QueryTimeLimit;
use Nuevo5\AdminApi\Dashboard\QueryTooSlowException;
use Nuevo5\AdminApi\Dashboard\TaskResult;
use Nuevo5\AdminApi\Dashboard\TileContent;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\GlobalSearch\SearchText;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\UserSettings\SettingSchema;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Start page and global search: what works without a database.
 */
class DashboardTest extends TestCase
{
    public function testRegistryLeavesOutFaultyTiles(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        // Capital letter, no right, name used twice
        $logger->expects(static::exactly(3))->method('error');
        $registry = new DashboardRegistry([
            self::tile('acme-returns', [['order', 'read']]),
            self::tile('Acme', [['order', 'read']]),
            self::tile('acme-open', []),
            self::tile('acme-returns', [['order', 'read']]),
        ], [], $logger);

        static::assertSame(['acme-returns'], array_keys($registry->tiles()));
    }

    public function testRegistryLeavesOutATileThatThrows(): void
    {
        $broken = static::createStub(DashboardTile::class);
        $broken->method('name')->willThrowException(new RuntimeException('broken'));

        static::assertSame(['acme-returns'], array_keys((new DashboardRegistry([$broken, self::tile('acme-returns', [['order', 'read']])], [], new NullLogger()))->tiles()));
    }

    public function testTasksAreSortedByPosition(): void
    {
        $registry = new DashboardRegistry([], [self::task('late', 100), self::task('early', 10)], new NullLogger());

        static::assertSame(['early', 'late'], array_keys($registry->tasks()));
    }

    public function testPluginIsTheFirstPartOfTheClassName(): void
    {
        static::assertNull(DashboardRegistry::plugin(BackendLink::page('orders')));
        static::assertSame('Psr', DashboardRegistry::plugin(new NullLogger()));
    }

    public function testTileContentIsLimited(): void
    {
        $content = (new TileContent(array_fill(0, 12, ['label' => str_repeat('ä', 300), 'value' => '1']), 'leer', 'Öffnen', BackendLink::menu('AcmeReturns')))->toArray();

        static::assertCount(TileContent::MAX_ROWS, $content['rows']);
        static::assertSame(255, mb_strlen($content['rows'][0]['label']));
        static::assertSame('AcmeReturns', $content['link']['controller'] ?? null);
        static::assertSame('Index', $content['link']['action'] ?? null);
        static::assertNull((new TileContent([]))->toArray()['link']);
    }

    public function testSchemaOfTheHomeSettingsFitsTheTileNames(): void
    {
        $setting = (new HomeSettings())->getUserSettings()[0];
        $check = static fn (string $name): array => SettingSchema::check(['tiles' => [['name' => $name, 'visible' => true]]], $setting->schema);

        static::assertSame([], $check('hq-empty-searches'));
        static::assertSame([['field' => 'value.tiles.0.name', 'code' => 'format']], $check("todo\n"));
    }

    public function testNamesAreFoundInBothOrders(): void
    {
        static::assertSame([['last' => 'Beispiel%', 'first' => '%']], SearchText::names('Beispiel'));
        static::assertSame([
            ['last' => 'Beispiel%', 'first' => 'Miriam%'],
            ['last' => 'Miriam%', 'first' => 'Beispiel%'],
            ['last' => 'Miriam Beispiel%', 'first' => '%'],
        ], SearchText::names('Miriam Beispiel'));
        static::assertContains(['last' => 'van Beispiel%', 'first' => 'Miriam%'], SearchText::names('Miriam van Beispiel'));
        static::assertContains(['last' => 'Beispiel%', 'first' => 'Miriam%'], SearchText::names('Beispiel, Miriam'));
        static::assertSame([], SearchText::names(' , '));
    }

    public function testPlaceholdersOfLikeAreText(): void
    {
        static::assertSame('100\%\_%', SearchText::prefix('100%_'));
        static::assertSame('%a\\\\b%', SearchText::contains('a\\b'));
    }

    public function testMariaDbLimitIsRestored(): void
    {
        $statements = [];
        $connection = static::createStub(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(static fn (string $sql): string => str_contains($sql, 'VERSION') ? '10.11.6-MariaDB' : '0.500000');
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql) use (&$statements): int {
            $statements[] = $sql;

            return 0;
        });

        static::assertSame('done', (new QueryTimeLimit($connection))->run(2000, static fn (): string => 'done'));
        static::assertSame(['SET SESSION max_statement_time = 2.000', 'SET SESSION max_statement_time = 0.500000'], $statements);
    }

    public function testMySqlMeasuresTheTimeItself(): void
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(static fn (string $sql): string => str_contains($sql, 'VERSION') ? '8.0.40' : '0');

        $this->expectException(QueryTooSlowException::class);
        (new QueryTimeLimit($connection))->run(1, static function (): bool {
            usleep(5000);

            return true;
        });
    }

    public function testLimitIsRestoredAfterAnError(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(static fn (string $sql): string => str_contains($sql, 'VERSION') ? '8.4.3' : '1000');
        $connection->expects(static::exactly(2))->method('executeStatement');

        $this->expectException(LogicException::class);
        (new QueryTimeLimit($connection))->run(1000, static fn (): never => throw new LogicException('broken'));
    }

    /**
     * @param list<array{0: string, 1: string}> $rights
     */
    private static function tile(string $name, array $rights): DashboardTile
    {
        return new class($name, $rights) implements DashboardTile {
            /**
             * @param list<array{0: string, 1: string}> $rights
             */
            public function __construct(private readonly string $name, private readonly array $rights)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function rights(): array
            {
                return $this->rights;
            }

            public function info(string $language): TileInfo
            {
                return new TileInfo(100, label: $this->name);
            }

            public function load(AdminApiContext $context, string $language): array
            {
                return (new TileContent([]))->toArray();
            }
        };
    }

    private static function task(string $name, int $position): DashboardTask
    {
        return new class($name, $position) implements DashboardTask {
            public function __construct(private readonly string $name, private readonly int $position)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function position(): int
            {
                return $this->position;
            }

            public function rights(): array
            {
                return [['order', 'read']];
            }

            public function load(AdminApiContext $context, string $language): TaskResult
            {
                return new TaskResult(1);
            }
        };
    }
}
