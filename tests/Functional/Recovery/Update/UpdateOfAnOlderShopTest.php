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

namespace Shopware\Tests\Functional\Recovery\Update;

use Nuevo5\Components\Dbal\SessionTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Kernel;
use Shopware\Recovery\Update\AccessCodeFile;
use Shopware\Recovery\Update\AccessGuard;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * The backend copies recovery/ of the package into the shop and starts the updater: everything else there is still of
 * the older version. Runs the updater until it would start the new shop; no table is changed.
 */
class UpdateOfAnOlderShopTest extends TestCase
{
    use ContainerTrait;

    private const ROOT = __DIR__ . '/../../../..';
    private const ZONE = '/engine/Nuevo5/Components/Dbal/SessionTimeZone.php';
    private const CONFIG = '/engine/Nuevo5/Components/Update/ConfigFile.php';
    private const MIGRATIONS = '/engine/Shopware/Components/Migrations/Manager.php';
    private const PACKAGE = '/files/update/files';
    private const CODE = 'ABCD-EFGH-JKLM-NPQR';
    private const OLDER = [
        self::ZONE => '<?php namespace Nuevo5\Components\Dbal; class SessionTimeZone {}',
        self::CONFIG => '<?php namespace Nuevo5\Components\Update; class ConfigFile {}',
        self::MIGRATIONS => '<?php namespace Shopware\Components\Migrations; class Manager {}',
    ];

    private Filesystem $filesystem;

    private string $shop;

    private ?Process $server = null;

    private string $session = '';

    private string $location = '';

    public static function setUpBeforeClass(): void
    {
        foreach (['AccessCodeFile', 'AccessGuard'] as $class) {
            require_once self::ROOT . '/recovery/update/src/' . $class . '.php';
        }
    }

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/nuevo5-older-shop-' . bin2hex(random_bytes(6));
        foreach (['Backend', 'Core', 'Frontend'] as $plugins) {
            $this->filesystem->mkdir($directory . '/engine/Shopware/Plugins/Default/' . $plugins);
        }
        $this->shop = (string) realpath($directory);
        $this->configure([]);
        foreach (['/recovery/common/autoload.php', '/recovery/update/index.php'] as $file) {
            $this->filesystem->copy(self::ROOT . $file, $this->shop . $file);
        }
        $this->filesystem->symlink((string) realpath(self::ROOT . '/recovery/common/vendor'), $this->shop . '/recovery/common/vendor');
    }

    protected function tearDown(): void
    {
        $this->server?->stop();
        $this->filesystem->remove($this->shop);
    }

    /**
     * @param array<string, string> $old    files of the shop
     * @param list<string>          $moved  new files that are in the shop already
     * @param string                $source directory from which the updater takes the class
     */
    #[DataProvider('shops')]
    public function testTheUpdaterUsesTheNewClasses(array $old, array $moved, string $source): void
    {
        foreach ($old as $file => $content) {
            $this->filesystem->dumpFile($this->shop . $file, $content);
        }
        $this->newFiles($this->shop . self::PACKAGE, $moved);
        $this->filesystem->dumpFile($this->shop . '/files/update/update-assets/version', '1.0.0');

        $this->runUpdater($source);
        static::assertFileDoesNotExist($this->shop . self::PACKAGE . self::ZONE);
        static::assertFileEquals(self::ROOT . self::ZONE, $this->shop . self::ZONE);
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>, string}>
     */
    public static function shops(): iterable
    {
        yield 'without the class' => [[self::MIGRATIONS => self::OLDER[self::MIGRATIONS]], [], self::PACKAGE];
        yield 'with an older class' => [self::OLDER, [], self::PACKAGE];
        yield 'interrupted after the class was replaced' => [[], [self::ZONE, self::CONFIG], ''];
        yield 'interrupted before the class was replaced' => [[], [self::MIGRATIONS], self::PACKAGE];
    }

    public function testAManualUpdateDoesNotUseWhatIsLeftOfAnotherOne(): void
    {
        $this->newFiles($this->shop, []);
        $this->filesystem->dumpFile($this->shop . '/update-assets/version', '1.0.0');
        foreach (self::OLDER as $file => $content) {
            $this->filesystem->dumpFile($this->shop . self::PACKAGE . $file, $content);
        }

        $this->runUpdater('');
    }

    /**
     * From its start until the shop starts, the updater has the time zone of the shop, as has its database connection.
     *
     * @param array<string, mixed> $db
     * @param array<string, mixed> $phpSettings
     */
    #[DataProvider('configurations')]
    public function testTheUpdaterHasTheTimeZoneOfTheShop(array $db, array $phpSettings, string $php, string $before = '', ?string $database = null): void
    {
        $this->newFiles($this->shop, []);
        $this->filesystem->dumpFile($this->shop . '/update-assets/version', '1.0.0');
        $this->configure(['db' => $db, 'phpsettings' => $phpSettings], $before);
        $this->filesystem->dumpFile($this->shop . '/autoload.php', '<?php
            $config = Shopware\Recovery\Update\Utils::getConfig(SW_PATH);
            $zones = static fn (PDO $connection): array => [
                date_default_timezone_get(),
                ...$connection->query("SELECT @@session.time_zone, ABS(TIMESTAMPDIFF(SECOND, NOW(), \'" . date("Y-m-d H:i:s") . "\')) < 5")->fetch(PDO::FETCH_NUM),
            ];
            $updater = $zones($me->get("db"));
            ini_set("date.timezone", "America/New_York");
            require ' . var_export(realpath(self::ROOT . '/autoload.php'), true) . ';
            $kernel = (new ReflectionClass(' . Kernel::class . '::class))->newInstanceWithoutConstructor();
            @$kernel->setPhpSettings(array_replace_recursive(["date.timezone" => "Europe/Berlin"], $config["phpsettings"]));
            exit("\nZones: " . json_encode([$updater, $zones(' . Db::class . '::createPDO($config["db"]))]) . "\n");');

        $output = $this->execute();
        static::assertSame(1, preg_match('/^Zones: (.+)$/m', $output, $match), $output);
        [$updater, $shop] = json_decode($match[1], true, 512, \JSON_THROW_ON_ERROR);
        static::assertEquals($shop, $updater);
        static::assertSame($php, $updater[0]);
        if ($database === null) {
            static::assertEquals(1, $updater[2], 'the database has the time of PHP');
        } else {
            static::assertSame($database, $updater[1]);
        }
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string, 3?: string, 4?: string}> sections "db" and "phpsettings", zone of PHP, code in config.php, zone of the database
     */
    public static function configurations(): iterable
    {
        yield 'nothing' => [[], [], 'Europe/Berlin'];
        yield 'zone of PHP' => [[], ['date.timezone' => 'Pacific/Pago_Pago'], 'Pacific/Pago_Pago'];
        yield 'zone of PHP, nested' => [[], ['date' => ['timezone' => 'Asia/Tokyo']], 'Asia/Tokyo'];
        yield 'zone of PHP, both spellings' => [[], ['date' => ['timezone' => 'Asia/Tokyo'], 'date.timezone' => 'Pacific/Pago_Pago'], 'Asia/Tokyo'];
        yield 'empty zone: php.ini' => [[], ['date.timezone' => null], 'America/New_York'];
        yield 'function in config.php' => [[], ['date.timezone' => 'Asia/Tokyo'], 'Pacific/Pago_Pago', "date_default_timezone_set('Pacific/Pago_Pago');"];
        yield 'zone of the database' => [['timezone' => '-09:30'], ['date.timezone' => 'Asia/Tokyo'], 'Asia/Tokyo', '', '-09:30'];
        yield 'session' => [['session' => ['time_zone' => '+03:00']], ['date.timezone' => 'Asia/Tokyo'], 'Asia/Tokyo', '', '+03:00'];
        yield 'session and zone of the database' => [['session' => ['time_zone' => '+03:00'], 'timezone' => '-09:30'], [], 'Europe/Berlin', '', '+03:00'];
    }

    /**
     * The kernel would stop at it, but only after the migrations.
     *
     * @param array<string, mixed> $phpSettings
     */
    #[DataProvider('unknownZones')]
    public function testAnUnknownTimeZoneStopsTheUpdateBeforeItStarts(array $phpSettings): void
    {
        $this->newFiles($this->shop . self::PACKAGE, []);
        $this->filesystem->dumpFile($this->shop . '/files/update/update-assets/version', '1.0.0');
        $this->configure(['phpsettings' => $phpSettings]);

        static::assertStringContainsString('Unknown time zone "Nowhere/City" in config.php', $this->execute(1));
        static::assertFileDoesNotExist($this->shop . self::ZONE);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unknownZones(): iterable
    {
        yield 'flat' => [['date.timezone' => 'Nowhere/City']];
        yield 'nested' => [['date' => ['timezone' => 'Nowhere/City']]];
        yield 'before a known one' => [['date.timezone' => 'Nowhere/City', 'date' => ['timezone' => 'Asia/Tokyo']]];
    }

    public function testAnEmptyTimeZoneIsExplained(): void
    {
        $this->shopWithDeclarations();
        $this->configure(['phpsettings' => ['date.timezone' => '']]);

        $output = $this->execute(1);
        static::assertStringContainsString('"date.timezone") is empty.', $output);
        static::assertStringNotContainsString('Unknown time zone', $output);
    }

    /**
     * The shop reads another file than the updater, or the kernel does at the end.
     *
     * @param list<string>          $files
     * @param array<string, string> $environment
     * @param list<string>          $arguments
     */
    #[DataProvider('configurationFiles')]
    public function testAnotherConfigurationFileStopsTheUpdateBeforeItStarts(array $files, array $environment, array $arguments, ?string $refused): void
    {
        $this->shopWithDeclarations();
        foreach ($files as $file) {
            $this->filesystem->copy($this->shop . '/config.php', $this->shop . '/' . $file);
        }

        $output = $this->execute($refused === null ? 0 : 1, $environment, $arguments);
        if ($refused === null) {
            static::assertStringContainsString('Kernel: Asia/Tokyo', $output);
        } else {
            static::assertStringContainsString('reads ' . $refused . ' instead', $output);
            static::assertStringNotContainsString('Apply database migrations', $output);
        }

        $this->startServer($environment);
        [$status, $body] = $this->request('/checks', true);
        if ($refused === null || $arguments !== []) {
            static::assertSame(302, $status, $body);
        } else {
            static::assertStringContainsString('reads ' . $refused . ' instead', $body);
        }
    }

    /**
     * @return iterable<string, array{list<string>, array<string, string>, list<string>, string|null}>
     */
    public static function configurationFiles(): iterable
    {
        yield 'only config.php, with an environment' => [[], ['SHOPWARE_ENV' => 'staging'], [], null];
        yield 'file of an unknown use' => [['config_staging.php', 'config_secrets.php'], [], [], null];
        yield 'production' => [['config_production.php'], [], [], 'config_production.php'];
        yield 'production, read only by the kernel' => [['config_production.php'], ['SHOPWARE_ENV' => 'staging'], [], 'config_production.php'];
        yield 'environment of the server' => [['config_staging.php'], ['SHOPWARE_ENV' => 'staging'], [], 'config_staging.php'];
        yield 'environment of the command' => [['config_staging.php'], [], ['--env=staging'], 'config_staging.php'];
    }

    /**
     * Constants and functions of config.php: it must not run a second time in the same process.
     */
    public function testConfigRunsOnceOnTheConsole(): void
    {
        $this->shopWithDeclarations();

        static::assertStringContainsString('Kernel: Asia/Tokyo', $this->execute());
    }

    public function testConfigRunsOncePerPage(): void
    {
        $this->shopWithDeclarations();
        $this->startServer();

        [$status, $body] = $this->request('/checks', true);
        static::assertSame(302, $status, $body);
        [$status, $body] = $this->request('/unpack', true);
        static::assertSame(200, $status, $body);
        static::assertTrue(json_decode($body, true)['success'] ?? null, $body);
        static::assertSame(200, $this->request('/importSnippets', true)[0]);
        static::assertSame(302, $this->request('/cleanup', true)[0]);
        static::assertSame([200, 'Kernel: Asia/Tokyo'], $this->request('/done', true));
    }

    /**
     * A browser without the scripts of the updater, or somebody who enters the address.
     */
    public function testNothingIsDeletedOrFinishedBeforeTheMigrationsAndTexts(): void
    {
        $this->shopWithDeclarations();
        $migration = $this->shop . '/update-assets/migrations/999999-future.php';
        $this->filesystem->dumpFile($migration, '<?php class Migrations_Migration999999 extends Shopware\Components\Migrations\AbstractMigration { public function up($modus) {} }');
        $this->filesystem->dumpFile($this->shop . '/var/cache/old/a.txt', '');
        $this->startServer();

        $this->assertSentBack('Die Datenbank ist noch nicht');
        static::assertSame(302, $this->request('/cleanup', true, 'POST')[0]);
        static::assertSame(409, $this->request('/clearCache', true, 'POST')[0]);
        static::assertFileExists($this->shop . '/var/cache/old/a.txt');
        static::assertSame(200, $this->request('/importSnippets', true)[0]);
        $this->assertSentBack('Die Datenbank ist noch nicht');

        $this->filesystem->remove($migration);
        $this->assertSentBack('Die Textbausteine sind noch nicht');

        static::assertSame(200, $this->request('/importSnippets', true)[0]);
        static::assertStringContainsString('var/cache/old', $this->request('/cleanup', true)[1]);
        foreach (['/checks', '/dbmigration', '/done'] as $page) {
            static::assertSame(302, $this->request($page, true)[0], $page);
            static::assertStringEndsWith('/cleanup', $this->location, $page);
        }

        static::assertSame(200, $this->request('/unpack', true)[0]);
        $this->assertSentBack('Die Textbausteine sind noch nicht');

        static::assertSame(200, $this->request('/importSnippets', true)[0]);
        $this->filesystem->remove($this->shop . '/var/cache/old');
        static::assertSame(302, $this->request('/cleanup', true)[0]);
        static::assertStringEndsWith('/done', $this->location);
        static::assertSame([200, 'Kernel: Asia/Tokyo'], $this->request('/done', true));
    }

    public function testAnUpdateFromTheBackendNeedsAllFilesFirst(): void
    {
        $this->shopWithDeclarations();
        $update = $this->shop . '/files/update';
        $this->filesystem->mkdir($update);
        $this->filesystem->rename($this->shop . '/update-assets', $update . '/update-assets');
        $this->filesystem->rename($update . '/update-assets/access-code.php', $update . '/access-code.php');
        $this->filesystem->dumpFile($update . '/update.json', '{"locale":"de_DE","run":"test"}');
        foreach ([$this->shop, $update . '/files'] as $directory) {
            $this->filesystem->dumpFile($directory . '/shopware.php', '');
        }
        $this->filesystem->dumpFile($update . '/files/engine/new.txt', 'new');
        $this->startServer();

        static::assertSame(200, $this->request('/importSnippets', true)[0]);
        $this->assertSentBack('Es sind noch nicht alle Dateien ersetzt');
        static::assertFileExists($update . '/update.json', 'the shop stays closed');

        [$status, $body] = $this->request('/unpack', true);
        static::assertSame(200, $status, $body);
        static::assertStringEqualsFile($this->shop . '/engine/new.txt', 'new');
        $this->assertSentBack('Die Textbausteine sind noch nicht');

        static::assertSame(200, $this->request('/importSnippets', true)[0]);
        static::assertSame(302, $this->request('/cleanup', true)[0]);
        static::assertStringEndsWith('/done', $this->location);
        static::assertSame(302, $this->request('/redirect/backend', true)[0]);
        static::assertStringEndsWith('/backend', $this->location);
        static::assertDirectoryDoesNotExist($update);
    }

    #[DataProvider('addressChecks')]
    public function testMessagesOfConfigNeedTheAccessCode(bool $checksAddress): void
    {
        $this->shopWithDeclarations('$value = $missing;');
        if ($checksAddress) {
            $file = $this->shop . '/recovery/update/config/config.php';
            $config = str_replace("'check.ip' => false", "'check.ip' => true", (string) file_get_contents($file), $count);
            static::assertSame(1, $count);
            $this->filesystem->dumpFile($file, $config);
        }
        $this->startServer();

        foreach (['', '/checks', '/done'] as $page) {
            [$status, $body] = $this->request($page, false);
            static::assertSame(403, $status, $body);
            static::assertStringStartsWith('<!DOCTYPE html>', $body);
            static::assertStringNotContainsString('config.php', $body);
        }
        // With the code the message appears, so the test has one
        static::assertStringContainsString('Undefined variable $missing', $this->request('/checks', true)[1]);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function addressChecks(): iterable
    {
        yield 'as delivered' => [false];
        yield 'with the list of addresses' => [true];
    }

    /**
     * Manual update until the real kernel has read its configuration
     */
    private function shopWithDeclarations(string $code = ''): void
    {
        $this->newFiles($this->shop, []);
        $this->filesystem->dumpFile($this->shop . '/update-assets/version', '1.0.0');
        $this->filesystem->dumpFile($this->shop . '/update-assets/access-code.php', AccessCodeFile::content(self::CODE));
        $this->configure(['phpsettings' => ['date.timezone' => 'Asia/Tokyo']], 'define("NUEVO5_TEST", 1); function nuevo5_test() {} ' . $code);

        foreach (['/engine/Shopware/Configs/Default.php', '/engine/Shopware/Configs/smarty_functions.php', '/engine/Shopware/Components/Check/Data/Path.xml'] as $file) {
            $this->filesystem->copy(self::ROOT . $file, $this->shop . $file);
        }
        $this->filesystem->mirror(self::ROOT . '/recovery/update', $this->shop . '/recovery/update');
        $kernel = str_replace('DeferredFiles::load();', 'exit("Kernel: " . date_default_timezone_get());', (string) file_get_contents(self::ROOT . '/engine/Shopware/Kernel.php'), $count);
        static::assertSame(1, $count);
        $this->filesystem->dumpFile($this->shop . '/engine/Shopware/Kernel.php', $kernel);
        $this->filesystem->dumpFile($this->shop . '/autoload.php', '<?php require ' . var_export(realpath(self::ROOT . '/autoload.php'), true) . '; require __DIR__ . "/engine/Shopware/Kernel.php";');
    }

    private function assertSentBack(string $message): void
    {
        foreach (['/cleanup', '/done', '/redirect/backend'] as $page) {
            [$status, $body] = $this->request($page, true);
            static::assertSame(302, $status, $page . $body);
            static::assertStringEndsWith('/dbmigration?open=1', $this->location, $page);
        }
        [$status, $body] = $this->request('/dbmigration?open=1', true);
        static::assertSame(200, $status, $body);
        static::assertStringContainsString($message, $body);
        static::assertStringContainsString('<body class="">', $body, 'nothing starts on its own');
    }

    /**
     * @param array<string, string> $environment
     */
    private function startServer(array $environment = []): void
    {
        $this->filesystem->mkdir($this->shop . '/sessions');
        $this->server = new Process([\PHP_BINARY, '-d', 'display_errors=0', '-d', 'date.timezone=America/New_York', '-d', 'session.save_path=' . $this->shop . '/sessions', '-S', '127.0.0.1:0', '-t', $this->shop], null, $environment);
        $this->server->start();
        $this->server->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'started'));
    }

    /**
     * @return array{int, string} status and content
     */
    private function request(string $page, bool $withCode, string $method = 'GET'): array
    {
        static::assertNotNull($this->server);
        static::assertSame(1, preg_match('#\((http://127\.0\.0\.1:\d+)\) started#', $this->server->getErrorOutput() . $this->server->getOutput(), $match));
        $context = stream_context_create(['http' => [
            'method' => $method,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
            'header' => 'Cookie: ' . implode('; ', array_filter([$withCode ? AccessGuard::COOKIE . '=' . self::CODE : '', $this->session])),
        ]]);
        $stream = fopen($match[1] . '/recovery/update/index.php' . $page, 'r', false, $context);
        static::assertIsResource($stream);
        $body = (string) stream_get_contents($stream);
        $headers = stream_get_meta_data($stream)['wrapper_data'];
        $status = explode(' ', $headers[0])[1];
        $this->location = '';
        foreach ($headers as $header) {
            if (preg_match('/^Location: (.+)$/iD', $header, $match) === 1) {
                $this->location = $match[1];
            } elseif (preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i', $header, $match) === 1) {
                $this->session = $match[1];
            }
        }

        return [(int) $status, $body];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function configure(array $config, string $before = ''): void
    {
        $config = array_replace_recursive(['db' => $this->getContainer()->getParameter('shopware.db')], $config);
        $this->filesystem->dumpFile($this->shop . '/config.php', '<?php ' . $before . ' return ' . var_export($config, true) . ';');
        $this->filesystem->chmod($this->shop . '/config.php', 0600);
    }

    /**
     * @param list<string> $moved
     */
    private function newFiles(string $directory, array $moved): void
    {
        foreach ([self::ZONE, self::CONFIG, self::MIGRATIONS, '/engine/Shopware/Components/Migrations/AbstractMigration.php', '/engine/Shopware/Components/Check/Data/System.xml'] as $file) {
            $this->filesystem->copy(self::ROOT . $file, (\in_array($file, $moved, true) ? $this->shop : $directory) . $file);
        }
        // Here the updater starts the new shop
        $this->filesystem->dumpFile($directory . '/autoload.php', '<?php echo "New shop, class from ", (new ReflectionClass(' . SessionTimeZone::class . '::class))->getFileName(), "\n"; exit(0);');
    }

    private function runUpdater(string $source): void
    {
        static::assertStringContainsString('New shop, class from ' . $this->shop . $source . self::ZONE . "\n", $this->execute());
    }

    /**
     * @param array<string, string> $environment
     * @param list<string>          $arguments
     */
    private function execute(int $exitCode = 0, array $environment = [], array $arguments = []): string
    {
        $process = new Process([\PHP_BINARY, '-d', 'display_errors=1', '-d', 'date.timezone=America/New_York', $this->shop . '/recovery/update/index.php', '--no-interaction', ...$arguments], null, $environment);
        $process->run();
        $output = $process->getOutput() . $process->getErrorOutput();
        static::assertSame($exitCode, $process->getExitCode(), $output);

        return $output;
    }
}
