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

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\SystemLog\LogReader;
use Nuevo5\AdminApi\SystemLog\LogRedactor;
use Nuevo5\AdminApi\SystemLog\SystemLogFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which log files can be read, and reading them piece by piece.
 */
class SystemLogTest extends TestCase
{
    private const NAME = 'core_production-2026-12-22';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-system-log-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testListsOnlyDailyLogFiles(): void
    {
        foreach (['core_production-2026-12-21.log', self::NAME . '.log', 'my_plugin_production-2026-12-22.log', 'core.log', 'notes.txt', 'core_production-2026-12-22.log.gz'] as $name) {
            file_put_contents($this->directory . '/' . $name, 'x');
        }
        symlink('/etc/hosts', $this->directory . '/link_production-2026-12-22.log');
        $files = new SystemLogFiles($this->directory);

        static::assertSame([self::NAME, 'my_plugin_production-2026-12-22', 'core_production-2026-12-21'], array_column($files->all(), 'name'));
        static::assertSame(['core', 'my_plugin', 'core'], array_column($files->all(), 'channel'));
        static::assertSame($this->directory . '/' . self::NAME . '.log', $files->path($files->get(self::NAME)));
        static::assertSame([], (new SystemLogFiles($this->directory . '/missing'))->all());
    }

    #[DataProvider('otherNames')]
    public function testOtherNamesAreUnknown(string $name): void
    {
        file_put_contents($this->directory . '/' . self::NAME . '.log', 'x');
        $this->expectException(ProblemException::class);
        (new SystemLogFiles($this->directory))->get($name);
    }

    /**
     * @return iterable<array{0: string}>
     */
    public static function otherNames(): iterable
    {
        yield ['../' . self::NAME];
        yield [self::NAME . '.log'];
        yield ['./' . self::NAME];
        yield [self::NAME . "\0"];
        yield [''];
    }

    public function testPagesInBothDirections(): void
    {
        $path = $this->write(array_map(static fn (int $number): string => self::line('ERROR', 'Entry ' . $number), range(1, 25)));
        $reader = $this->reader();
        foreach ([true, false] as $newestFirst) {
            $messages = [];
            $position = null;
            $pages = 0;
            do {
                $page = $reader->page($path, $position, $newestFirst, 10);
                $messages = array_merge($messages, array_column($page['entries'], 'message'));
                $position = $page['next'];
                ++$pages;
            } while ($position !== null && $pages < 10);

            $expected = array_map(static fn (int $number): string => 'Entry ' . $number, range(1, 25));
            static::assertSame($newestFirst ? array_reverse($expected) : $expected, $messages);
            static::assertSame(3, $pages);
        }
    }

    public function testLinesAcrossTheBorderOfAPiece(): void
    {
        $lines = [];
        for ($number = 1; $number <= 40; ++$number) {
            $lines[] = self::line('INFO', 'Entry ' . $number . ' ' . str_repeat('ä-', $number * 700));
        }
        $path = $this->write($lines);
        $reader = $this->reader();
        $forwards = $reader->page($path, null, false, 100);
        $backwards = $reader->page($path, null, true, 100);

        static::assertCount(40, $forwards['entries']);
        static::assertSame($forwards['entries'], array_reverse($backwards['entries']));
        static::assertNull($forwards['next']);
        static::assertNull($backwards['next']);
        static::assertSame(\strlen($lines[0]) + 1, $forwards['entries'][1]['position']);
    }

    public function testOfAVeryLongLineTheBeginningIsKept(): void
    {
        $path = $this->write([self::line('INFO', 'first'), 'password=geheim ' . str_repeat('x', 3000000), self::line('INFO', 'last')]);
        foreach ([true, false] as $newestFirst) {
            $entries = $this->reader()->page($path, null, $newestFirst, 10)['entries'];
            static::assertCount(3, $entries);
            static::assertStringStartsWith('password=*** xxx', $entries[1]['message']);
            static::assertLessThanOrEqual(20000, mb_strlen($entries[1]['message']));
        }
    }

    public function testStopsAfterTheBudgetAndGoesOn(): void
    {
        $path = $this->write(array_merge([self::line('ERROR', 'needle')], array_fill(0, 2000, self::line('INFO', str_repeat('hay ', 50)))));
        $reader = new LogReader(new LogRedactor(''), 100000);
        $position = null;
        $found = [];
        $pages = 0;
        do {
            $page = $reader->page($path, $position, true, 10, null, 'NEEDLE');
            $found = array_merge($found, $page['entries']);
            $position = $page['next'];
            ++$pages;
        } while ($position !== null && $pages < 50);

        static::assertSame(['needle'], array_column($found, 'message'));
        static::assertGreaterThan(3, $pages);
        static::assertLessThan(10, $pages);
    }

    public function testLevelsAndContext(): void
    {
        $path = $this->write([
            self::line('DEBUG', 'small'),
            '[2026-12-22T10:00:00.123456+01:00] core.ERROR: Failed {a} {"exception":"[object] (Error(code: 0): x at /srv/shop/engine/X.php:12)\n[stacktrace]\n#0 a(\'geheim\')","password":"geheim","list":[1,2]} {"uid":"abc"}',
            'PHP Fatal error without a date',
            '',
        ]);
        $entries = $this->reader()->page($path, null, false, 10, 'error')['entries'];

        static::assertCount(2, $entries);
        static::assertSame('error', $entries[0]['level']);
        static::assertSame(strtotime('2026-12-22T10:00:00+01:00'), strtotime((string) $entries[0]['date']));
        static::assertSame('Failed {a}', $entries[0]['message']);
        static::assertSame(['exception', 'password', 'list', 'uid'], array_column($entries[0]['context'], 'name'));
        static::assertStringContainsString("engine/X.php:12)\n[stacktrace]", $entries[0]['context'][0]['value']);
        static::assertSame('***', $entries[0]['context'][1]['value']);
        static::assertStringNotContainsString('geheim', (string) json_encode($entries));
        static::assertNull($entries[1]['level']);
        static::assertSame('PHP Fatal error without a date', $entries[1]['message']);
    }

    /**
     * From the middle of a line a password could no longer be recognized.
     */
    public function testAPageStartsWithAWholeLine(): void
    {
        $path = $this->write(['{"password":"geheim"}', 'x']);
        foreach ([13, 9999] as $position) {
            foreach ([true, false] as $newestFirst) {
                try {
                    $this->reader()->page($path, $position, $newestFirst, 10);
                    static::fail('The position was accepted.');
                } catch (ProblemException $problem) {
                    static::assertSame(400, $problem->getStatus());
                }
            }
        }
    }

    public function testEmptyFileAndDownload(): void
    {
        $empty = $this->write([]);
        static::assertSame(['entries' => [], 'next' => null], $this->reader()->page($empty, null, true, 10));
        static::assertSame(['entries' => [], 'next' => null], $this->reader()->page($empty, null, false, 10));

        $path = $this->write(['token=geheim ok', 'zwei']);
        static::assertSame("token=*** ok\nzwei\n", implode('', iterator_to_array($this->reader()->redactedLines($path), false)));
    }

    private function reader(): LogReader
    {
        return new LogReader(new LogRedactor('/srv/shop'));
    }

    /**
     * @param list<string> $lines
     */
    private function write(array $lines): string
    {
        $path = $this->directory . '/' . self::NAME . '.log';
        file_put_contents($path, $lines === [] ? '' : implode("\n", $lines) . "\n");

        return $path;
    }

    private static function line(string $level, string $message): string
    {
        return '[2026-12-22 10:00:00] core.' . $level . ': ' . $message . ' [] []';
    }
}
