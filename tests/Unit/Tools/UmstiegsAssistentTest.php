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

namespace Shopware\Tests\Unit\Tools;

use Nuevo5\AdminApi\Migration\KeyFigures;
use Nuevo5\AdminApi\Migration\MigrationState;
use Nuevo5\Components\Update\PackageContents;
use Nuevo5\Umstieg\Assistant;
use Nuevo5\Umstieg\Console;
use Nuevo5\Umstieg\Figures;
use Nuevo5\Umstieg\Files;
use Nuevo5\Umstieg\Package;
use Nuevo5\Umstieg\PackedFile;
use Nuevo5\Umstieg\Problem;
use Nuevo5\Umstieg\State;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use ReflectionMethod;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

// The script only runs when it is executed directly.
require_once __DIR__ . '/../../../tools/umstieg/nuevo5-umstieg.php';

/**
 * Parts of the stand-alone migration assistant tools/umstieg/nuevo5-umstieg.php that work without a database, above all
 * the backup of the files and the way back, plus guards for PHP 7.4 and against network calls.
 */
class UmstiegsAssistentTest extends TestCase
{
    private const SCRIPT = __DIR__ . '/../../../tools/umstieg/nuevo5-umstieg.php';

    private string $root;

    private string $memoryLimit;

    protected function setUp(): void
    {
        $this->memoryLimit = (string) \ini_get('memory_limit');
        $this->root = sys_get_temp_dir() . '/n5_umstieg_' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        // The assistant sets its own limit; the tests that follow in this process need theirs
        ini_set('memory_limit', $this->memoryLimit);
        (new Filesystem())->remove($this->root);
    }

    public function testBackupBringsBackEveryFile(): void
    {
        $long = 'custom/plugins/Example/' . str_repeat('long-directory-name/', 6) . 'file.txt';
        $large = random_bytes(9000000);
        $files = [
            'shopware.php' => ['<?php // old', 0644],
            'bin/console' => ['#!/usr/bin/env php', 0750],
            'config.php' => ['<?php return [];', 0600],
            'engine/a.php' => ['old', 0644],
            'engine/empty.txt' => ['', 0644],
            $long => ['long', 0644],
            'custom/large.bin' => [$large, 0640],
            'custom/Ümläut 100%.txt' => ['name', 0644],
            'var/cache/x/y.php' => ['cache', 0644],
            'media/image/a.jpg' => ['image', 0644],
        ];
        foreach ($files as $path => [$content, $mode]) {
            $this->write($path, $content, $mode);
        }
        mkdir($this->root . '/themes/empty', 0755, true);
        symlink('../engine/a.php', $this->root . '/custom/link.php');

        $assistant = $this->assistant(['engine/a.php', 'engine/new/b.php', 'themes/empty/c.txt', 'shopware.php']);
        $this->call($assistant, 'close');
        static::assertStringContainsString('nuevo5-umstieg: closed', (string) file_get_contents($this->root . '/shopware.php'));
        $this->repeat($assistant, 'files');
        $list = $this->file($assistant, 'dateien.txt');
        static::assertStringNotContainsString('var/cache', $list);
        static::assertStringNotContainsString('media/', $list, 'Media only on request');

        // The migration: changed, new and deleted files
        $this->write('engine/a.php', 'new', 0600);
        $this->write('engine/new/b.php', 'new', 0644);
        $this->write('themes/empty/c.txt', 'new', 0644);
        $this->write('config_secrets.php', 'secret', 0600);
        unlink($this->root . '/custom/large.bin');
        unlink($this->root . '/custom/link.php');
        (new Filesystem())->remove($this->root . '/custom/plugins');

        $this->repeat($assistant, 'backFiles');
        $this->call($assistant, 'backNewFiles', \INF);
        $this->call($assistant, 'open');
        foreach ($files as $path => [$content, $mode]) {
            static::assertTrue($content === file_get_contents($this->root . '/' . $path), $path);
            static::assertSame(sprintf('%o', $mode), sprintf('%o', (int) fileperms($this->root . '/' . $path) & 0777), $path);
        }
        static::assertSame('../engine/a.php', readlink($this->root . '/custom/link.php'));
        static::assertDirectoryExists($this->root . '/themes/empty');
        static::assertDirectoryDoesNotExist($this->root . '/engine/new');
        static::assertFileDoesNotExist($this->root . '/themes/empty/c.txt');
        static::assertFileDoesNotExist($this->root . '/config_secrets.php');
        static::assertSame('secret', $this->file($assistant, 'config_secrets.php'), 'Kept with the backup');
    }

    public function testBackupIsAnUsualArchive(): void
    {
        $this->write('shopware.php', '<?php // old', 0644);
        $this->write('engine/' . str_repeat('directory/', 12) . 'a.txt', 'content', 0644);
        $assistant = $this->assistant([]);
        $this->repeat($assistant, 'files');

        $target = $this->root . '/unpacked';
        mkdir($target);
        exec(sprintf('tar -xzf %s -C %s 2>&1', escapeshellarg((string) $assistant->state?->directory . '/dateien.tar.gz'), escapeshellarg($target)), $output, $code);
        static::assertSame(0, $code, implode("\n", $output));
        static::assertStringEqualsFile($target . '/engine/' . str_repeat('directory/', 12) . 'a.txt', 'content');
    }

    public function testPiecesAreRepeatedAfterAnInterruption(): void
    {
        $file = $this->root . '/backup.gz';
        $archive = new PackedFile($file);
        $archive->truncate(0);
        $archive->append('one', 1);
        $archive->append('two', 2);
        // Cut off in the middle of the third piece
        file_put_contents($file, 'half', \FILE_APPEND);

        $archive = new PackedFile($file);
        $archive->truncate(1);
        $archive->append('TWO', ['x']);
        static::assertSame(2, $archive->count());
        static::assertSame(['one', 'TWO'], [$archive->read(0), $archive->read(1)]);
        static::assertSame(['x'], $archive->mark(1));
        static::assertSame('oneTWO', implode('', gzfile($file) ?: []));
        static::assertSame('600', sprintf('%o', (int) fileperms($file) & 0777));

        $content = (string) file_get_contents($file);
        file_put_contents($file, substr_replace($content, "\xff\xff\xff", -12, 3));
        $this->expectException(Problem::class);
        (new PackedFile($file))->read(1);
    }

    public function testDamagedBackupLeavesTheShopAlone(): void
    {
        $assistant = $this->prepared();
        static::assertNotNull($assistant->state);
        $file = $assistant->state->directory . '/dateien.tar.gz';
        $content = (string) file_get_contents($file);
        file_put_contents($file, substr_replace($content, "\0\0\0\0", 40, 4));
        $assistant->state->data['step'] = 2;
        $assistant->state->data['progress'] = ['plugins' => 3];
        $assistant->state->data['notes'] = ['a note'];
        $assistant->state->save();

        $assistant->startBack();
        try {
            $assistant->run(\INF);
            static::fail('A damaged backup must be refused');
        } catch (Problem $e) {
            static::assertStringContainsString('nichts geändert', $e->getMessage());
        }

        static::assertStringEqualsFile($this->root . '/shopware.php', '<?php // new');
        $state = State::find($this->root);
        static::assertNotNull($state);
        static::assertSame(['updating', 2, ['plugins' => 3], ['a note']], [$state->data['phase'], $state->data['step'], $state->data['progress'], $state->data['notes']]);
        file_put_contents($file, $content);
        $assistant->startBack();
        static::assertSame('back', State::find($this->root)?->data['phase'], 'Possible again with a complete copy');
    }

    public function testNoNewCheckBeforeTheOldShopIsOpen(): void
    {
        $assistant = $this->prepared();
        static::assertNotNull($assistant->state);
        $assistant->state->data['phase'] = 'restored';

        $this->expectException(Problem::class);
        $this->expectExceptionMessage('zurueck');
        $assistant->check();
    }

    public function testChangeStartsWithTheClosedShopNotWithTheCheck(): void
    {
        $assistant = $this->assistant([]);
        static::assertNotNull($assistant->state);
        $assistant->state->data['space'] = ['free' => 2, 'needed' => 1];
        $assistant->state->data['started'] = gmdate('Y-m-d\TH:i:s\Z', time() - 7200);
        $assistant->state->save();
        $assistant->start([], false);
        static::assertNotNull($assistant->state);
        static::assertEqualsWithDelta(time(), strtotime($assistant->state->data['started']), 60);

        $assistant->state->data['phase'] = 'checked';
        $assistant->state->data['started'] = gmdate('Y-m-d\TH:i:s\Z', time() - 100000);
        $assistant->state->save();
        $this->expectException(Problem::class);
        $this->expectExceptionMessage('älter als einen Tag');
        $assistant->start([], false);
    }

    public function testCancelWaitsForAStepThatIsStillAtWork(): void
    {
        $assistant = $this->assistant([]);
        static::assertNotNull($assistant->state);
        $directory = $assistant->state->directory;
        // The step of an interrupted page: it holds the lock and saves its state at the end
        $code = '$l = fopen($argv[1] . "/sperre", "cb"); flock($l, LOCK_EX); echo "x"; usleep(700000);'
            . '$s = json_decode(file_get_contents($argv[1] . "/stand.json"), true); $s["phase"] = "forward"; file_put_contents($argv[1] . "/stand.json", json_encode($s));';
        $step = proc_open([\PHP_BINARY, '-r', $code, $directory], [1 => ['pipe', 'w']], $pipes);
        static::assertIsResource($step);
        fread($pipes[1], 1);

        $assistant->cancel();
        proc_close($step);
        static::assertSame('cancelled', State::find($this->root)?->data['phase']);
    }

    public function testAClosedShopIsOnlyOpenedWithItsOwnFiles(): void
    {
        $this->write('shopware.php', '<?php // old', 0640);
        $this->write('bin/console', 'console', 0755);
        $assistant = $this->assistant([]);
        $this->call($assistant, 'close');
        $this->call($assistant, 'close');
        static::assertTrue($assistant->state !== null);
        $assistant->state->save();
        $assistant->cancel();
        static::assertStringEqualsFile($this->root . '/shopware.php', '<?php // old');
        static::assertSame('640', sprintf('%o', (int) fileperms($this->root . '/shopware.php') & 0777));
        static::assertSame('cancelled', State::find($this->root)?->data['phase']);
        static::assertFalse($assistant->isPrepared());
    }

    /**
     * A cache plugin does that: config.php loads its class, which needs an interface of Symfony.
     */
    public function testConfigMayLoadAClassOfAPlugin(): void
    {
        $name = 'N5Test' . bin2hex(random_bytes(6));
        $this->write('config.php', "<?php require_once __DIR__ . '/Store.php'; return ['db' => ['dbname' => 'x']];", 0600);
        $this->write('Store.php', '<?php class ' . $name . 'Store implements ' . $name . '\\Listed, ' . $name . '\\Sub\\Found {}', 0600);
        $this->write('vendor/a.php', '<?php namespace ' . $name . '; interface Listed {}', 0600);
        $this->write('vendor/b/Sub/Found.php', '<?php namespace ' . $name . '\\Sub; interface Found {}', 0600);
        $this->write('vendor/composer/autoload_classmap.php', '<?php return ' . var_export([$name . '\\Listed' => $this->root . '/vendor/a.php'], true) . ';', 0600);
        $this->write('vendor/composer/autoload_psr4.php', '<?php return ' . var_export([$name . '\\' => [$this->root . '/vendor/b']], true) . ';', 0600);
        $functions = \count(spl_autoload_functions());
        static::assertSame(['db' => ['dbname' => 'x']], (new Assistant($this->root))->config());
        static::assertCount($functions, spl_autoload_functions());

        $this->write('config.php', '<?php throw new RuntimeException("broken");', 0600);
        $this->expectException(Problem::class);
        $this->expectExceptionMessage('config.php enthält einen Fehler (broken)');
        (new Assistant($this->root))->config();
    }

    public function testTimesAreReadable(): void
    {
        static::assertMatchesRegularExpression('/^\d{2}\.\d{2}\.2026, \d{2}:33 Uhr \(.+\)$/', State::localTime('2026-12-26T09:33:17Z'));
        static::assertSame('?', State::localTime('?'));
    }

    public function testCompletePackageIsAccepted(): void
    {
        $file = $this->package([]);
        static::assertSame(['nuevo5-1.0.0.zip'], Package::find($this->root));
        $package = Package::check($file);
        static::assertSame('1.0.0', $package['version']);
        static::assertSame(hash_file('sha256', $file), $package['sha256']);
    }

    /**
     * @param array<string, string|null> $changes
     */
    #[DataProvider('wrongPackages')]
    public function testWrongPackagesAreRefused(array $changes, string $message): void
    {
        $file = $this->package($changes);
        $this->expectException(Problem::class);
        $this->expectExceptionMessage($message);
        Package::check($file);
    }

    /**
     * @return iterable<string, array{0: array<string, string|null>, 1: string}>
     */
    public static function wrongPackages(): iterable
    {
        yield 'outside of the shop' => [['../x.php' => ''], '../x.php'];
        yield 'settings of the shop' => [['config.php' => ''], 'config.php'];
        yield 'plugin' => [['custom/plugins/Example/plugin.xml' => ''], 'custom/plugins/Example'];
        yield 'without libraries' => [['vendor/autoload.php' => null], 'vendor/autoload.php'];
        yield 'without migrations' => [['update-assets/migrations/3000-a.php' => null], 'keine Änderungen für die Datenbank'];
    }

    public function testPackageIsUnpackedCompletely(): void
    {
        $large = str_repeat('0123456789abcdef', 1100000);
        $file = $this->package(['media/large.bin' => $large, 'media/small.txt' => 'content']);
        $assistant = $this->assistant(Package::names($file));
        static::assertNotNull($assistant->state);
        $assistant->state->data['package']['sha256'] = hash_file('sha256', $file);
        $this->repeat($assistant, 'unpack');

        $target = $this->root . '/files/update/';
        static::assertSame(hash('sha256', $large), hash_file('sha256', $target . 'files/media/large.bin'));
        static::assertStringEqualsFile($target . 'files/media/small.txt', 'content');
        static::assertStringEqualsFile($target . 'files/shopware.php', '');
        static::assertStringEqualsFile($target . 'update-assets/version', "1.0.0\n");
    }

    public function testRulesAreTheSameAsInNuevo5(): void
    {
        static::assertSame(
            (new ReflectionClassConstant(PackageContents::class, 'FOREIGN'))->getValue(),
            (new ReflectionClassConstant(Package::class, 'FOREIGN'))->getValue()
        );
        static::assertSame(KeyFigures::QUERIES, array_map(static fn (array $figure): string => $figure[1], Figures::QUERIES));
        static::assertSame([], array_merge(array_diff(KeyFigures::GROWING, Figures::GROWING), array_diff(Figures::GROWING, KeyFigures::GROWING)));
    }

    public function testNuevo5ReadsTheStateOfTheAssistant(): void
    {
        $assistant = $this->assistant([]);
        static::assertNotNull($assistant->state);
        $checked = (new MigrationState($this->root))->read();
        $state = $assistant->state();
        $state->data['phase'] = 'updating';
        $state->save();
        $updating = (new MigrationState($this->root))->read();
        static::assertNull($checked, 'Only checked, not migrated');
        static::assertSame($state->data['started'], $updating['started'] ?? null);
    }

    public function testFiguresAreJudged(): void
    {
        foreach ([['orders', '5', '5', 'gleich', 'same'], ['orders', '5', '6', 'anders', 'different'], ['settings', '5', '7', 'mehr, von nuevo5 ergänzt', 'more'], ['settings', '5', '4', 'anders', 'different']] as [$key, $before, $after, $text, $code]) {
            static::assertSame($text, Figures::judge($key, $before, $after));
            static::assertSame($code, KeyFigures::judge($key, $before, $after));
        }
        static::assertSame('unknown', KeyFigures::judge('orders', null, '5'));
    }

    public function testConsoleHelpsWithoutAShop(): void
    {
        ob_start();
        try {
            $status = (new Console(new Assistant($this->root)))->run(['--help']);
        } finally {
            $output = (string) ob_get_clean();
        }
        static::assertSame(0, $status);
        static::assertStringContainsString('php nuevo5-umstieg.php umstieg', $output);

        $this->expectException(Problem::class);
        $this->expectExceptionMessage('Hier liegt kein Shop');
        (new ReflectionMethod(Console::class, 'assertOwner'))->invoke(new Console(new Assistant($this->root)));
    }

    public function testVersionOfTheUpdaterIsRemembered(): void
    {
        $assistant = $this->prepared();
        static::assertNotNull($assistant->state);
        $assistant->state->data['phase'] = 'ready';
        $assistant->state->data['shop'] = '';
        $assistant->handOver('code', '8.4.1');
        unlink($this->root . '/' . Assistant::UPDATE_FILE);
        $this->write('engine/Nuevo5/Components/Update/Nuevo5Version.php', '<?php', 0644);
        $this->write(Assistant::CHECK, (string) file_get_contents(__DIR__ . '/../../../tools/umstiegs-check/nuevo5-umstiegs-check.php'), 0644);

        $feedback = json_decode($assistant->feedback(), true, 512, \JSON_THROW_ON_ERROR);

        static::assertSame('8.4.1', $feedback['versionen']['php_neu']);
    }

    public function testNamesOutsideOfTheShopAreRefused(): void
    {
        foreach (['', '/etc/x', '../x', 'a/../b', 'a//b', 'a\\b', "a\0b", 'C:x', 'a/.'] as $name) {
            static::assertNull(Files::safeName($name), $name);
        }
        foreach (['a', 'a/b.php', '.htaccess', 'a..b/c'] as $name) {
            static::assertSame($name, Files::safeName($name));
        }
    }

    /**
     * The script runs in the old shop, so it must stay parseable and runnable on PHP 7.4.
     */
    public function testScriptUsesNothingNewerThanPhp74(): void
    {
        $code = (string) file_get_contents(self::SCRIPT);
        $tokens = token_get_all($code);
        foreach ($tokens as $index => $token) {
            if (!\is_array($token)) {
                continue;
            }
            static::assertNotContains(token_name($token[0]), ['T_MATCH', 'T_NULLSAFE_OBJECT_OPERATOR', 'T_ATTRIBUTE', 'T_ENUM', 'T_READONLY'], 'Line ' . $token[2]);
            if ($token[0] === \T_STRING) {
                static::assertNotContains(strtolower($token[1]), ['str_contains', 'str_starts_with', 'str_ends_with', 'get_debug_type', 'fdiv', 'array_is_list', 'array_find', 'array_any', 'array_all', 'json_validate', 'mixed', 'never', 'fsync'], 'Line ' . $token[2]);
            }
            if ($token[0] === \T_ELLIPSIS) {
                static::assertNotSame(')', $tokens[$index + 1] ?? null, 'Line ' . $token[2]);
            }
        }
        static::assertDoesNotMatchRegularExpression('/catch\s*\(\s*[\w\\\\|]+\s*\)/', $code, 'catch without variable needs PHP 8.0');
        static::assertDoesNotMatchRegularExpression('/function\s*\w*\s*\([^)]*\w\|\w[^)]*\$/', $code, 'union types need PHP 8.0');
        static::assertDoesNotMatchRegularExpression('/\)\s*:\s*\??(static|\w+\|\w+)\b/', $code, 'static or union return types need PHP 8.0');
        static::assertDoesNotMatchRegularExpression('/__construct\([^)]*(private|public|protected) /', $code, 'promoted properties need PHP 8.0');
    }

    public function testScriptStaysOffline(): void
    {
        static::assertDoesNotMatchRegularExpression('/curl_init|fsockopen|stream_socket_client|<script|(?:file_get_contents|fopen|readfile|include|require)\s*\(?\s*[\'"]https?:/', (string) file_get_contents(self::SCRIPT));
    }

    /**
     * An assistant that has checked the shop.
     *
     * @param list<string> $package files of the package
     */
    private function assistant(array $package): Assistant
    {
        $assistant = new Assistant($this->root);
        $assistant->state = State::create($this->root);
        $assistant->state->data['package'] = ['file' => 'nuevo5-1.0.0.zip', 'version' => '1.0.0'];
        $assistant->state->save();
        file_put_contents($assistant->state->directory . '/paket.txt', implode("\n", $package) . "\n");

        return $assistant;
    }

    /**
     * An assistant with a complete backup, after the change.
     */
    private function prepared(): Assistant
    {
        $this->write('shopware.php', '<?php // old', 0644);
        $this->write('bin/console', '#!/usr/bin/env php', 0755);
        $assistant = $this->assistant([]);
        static::assertNotNull($assistant->state);
        $this->repeat($assistant, 'files');
        static::assertNotNull($assistant->state);
        $database = new PackedFile($assistant->state->directory . '/datenbank.sql.gz');
        $database->truncate(0);
        $database->append('SELECT 1;', 1);
        $assistant->state->data['backup'] = ['complete' => true, 'databasePieces' => 1, 'tables' => []] + $assistant->state->data['backup'];
        $assistant->state->data['phase'] = 'updating';
        $assistant->state->save();
        $this->write('shopware.php', '<?php // new', 0644);

        return $assistant;
    }

    private function call(Assistant $assistant, string $method, float ...$arguments): mixed
    {
        return (new ReflectionMethod($assistant, $method))->invoke($assistant, ...$arguments);
    }

    /**
     * Works in the shortest possible pieces and reads the state again every time, as after a new request.
     */
    private function repeat(Assistant $assistant, string $step): void
    {
        static::assertNotNull($assistant->state);
        $assistant->state->data['progress'] = [];
        for ($i = 0; !$this->call($assistant, $step, microtime(true) + 0.001); ++$i) {
            static::assertLessThan(1000, $i, 'No progress');
            $assistant->state->save();
            $assistant->state = State::find($this->root);
            static::assertNotNull($assistant->state);
        }
    }

    private function file(Assistant $assistant, string $name): string
    {
        return (string) file_get_contents((string) $assistant->state?->directory . '/' . $name);
    }

    private function write(string $path, string $content, int $mode): void
    {
        (new Filesystem())->mkdir(\dirname($this->root . '/' . $path));
        file_put_contents($this->root . '/' . $path, $content);
        chmod($this->root . '/' . $path, $mode);
    }

    /**
     * @param array<string, string|null> $changes files to add, null to leave out
     */
    private function package(array $changes): string
    {
        $file = $this->root . '/nuevo5-1.0.0.zip';
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE);
        foreach (array_filter($changes + [
            'shopware.php' => '', 'recovery/update/index.php' => '', 'vendor/autoload.php' => '', 'update-assets/version' => "1.0.0\n",
            'engine/Nuevo5/Components/Update/Nuevo5Version.php' => '', Assistant::CHECK => '', 'update-assets/migrations/3000-a.php' => '',
        ], is_string(...)) as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $file;
    }
}
