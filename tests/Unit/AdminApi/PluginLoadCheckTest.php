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

use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadException;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadObstacle;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClassConstant;
use Symfony\Component\Process\Process;

/**
 * What the shop concludes from the trial start of a plugin. The start itself: tests/Functional/Components/Plugin.
 */
class PluginLoadCheckTest extends TestCase
{
    private PluginWorld $world;

    protected function setUp(): void
    {
        $this->world = new PluginWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testPluginThatStartsIsTriedOnce(): void
    {
        $check = $this->world->loadCheck(['state' => 'passed'], null);

        static::assertSame(PluginLoadResult::PASSED, $check->assertLoads('N5World', PluginLoadException::ACTIVATE)->status);
        static::assertSame(PluginLoadResult::PASSED, $check->check(['N5World'])->status);
        static::assertSame(1, $this->world->starts());
        static::assertSame([], glob($this->world->root . '/checks/*'), 'nothing is left behind');
    }

    /**
     * @param array<string, mixed> $report
     */
    #[DataProvider('failureProvider')]
    public function testPluginTheShopDoesNotStartWithIsRefused(array $report, string $reason): void
    {
        $report = array_map(fn (mixed $value): mixed => \is_string($value) ? str_replace('ROOT', $this->world->root, $value) : $value, $report);
        $check = $this->world->loadCheck($report + ['state' => 'failed']);

        try {
            $check->assertLoads('N5World', PluginLoadException::UPDATE);
            static::fail('The plugin was accepted');
        } catch (PluginLoadException $exception) {
            static::assertSame($reason, $exception->getReason());
            static::assertSame('The plugin "N5World" was not updated, because the shop would no longer start with it or would have to leave out parts of it. ' . $reason, $exception->getMessage());
        }
        static::assertSame(2, $this->world->starts(), 'once with and once without the plugin');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function failureProvider(): iterable
    {
        yield 'error' => [['message' => 'Class "X" not found', 'file' => 'ROOT/plugins/N5World/A.php', 'line' => 7], 'Class "X" not found (plugins/N5World/A.php:7)'];
        yield 'stack trace' => [['message' => "Uncaught Error: No\nStack trace:\n#0 ROOT/a.php(1): b()"], 'Uncaught Error: No'];
        yield 'exit' => [['message' => null], 'The code of the plugin ends the process.'];
        yield 'process ended without a word' => [['state' => 'started'], 'The code of the plugin ends the process.'];
    }

    /**
     * The new version may read a table that only its update() creates.
     */
    public function testFailingQueryRefusesThePluginButNotItsUpdate(): void
    {
        $check = $this->world->loadCheck(['state' => 'failed', 'message' => 'Access denied for user secret', 'database' => true]);

        static::assertSame(PluginLoadResult::SKIPPED, $check->assertLoads('N5World', PluginLoadException::UPDATE)->status);
        try {
            $check->assertFilesLoad('N5World', $this->world->root . '/new', true);
            static::fail('The files were accepted');
        } catch (PluginLoadException $exception) {
            static::assertStringContainsString('switch it off, put the files in place', $exception->getReason());
        }
        $this->expectException(PluginLoadException::class);
        $this->expectExceptionMessage('was not activated, because the shop would no longer start with it or would have to leave out parts of it. A query to the database fails while the plugin is loaded.');
        $check->assertLoads('N5World', PluginLoadException::ACTIVATE);
    }

    public function testProcessDoesNotGetTheRequest(): void
    {
        $names = ['HTTP_COOKIE', 'REDIRECT_HTTP_AUTHORIZATION', 'PHP_AUTH_PW', 'N5_KEEP'];
        $server = $_SERVER;
        foreach ($names as $name) {
            // Only what is in both places reaches a process
            putenv($name . '=n5-value');
            $_SERVER[$name] = 'n5-value';
        }
        try {
            $this->world->loadCheck(['state' => 'passed'])->check(['N5World']);
        } finally {
            array_map(putenv(...), $names);
            $_SERVER = $server;
        }

        static::assertSame("N5_KEEP=n5-value\n", file_get_contents($this->world->root . '/php-env'));
    }

    /**
     * @param array<string, mixed>|null $withPlugin
     * @param array<string, mixed>|null $without
     */
    #[DataProvider('impossibleProvider')]
    public function testNothingIsRefusedIfTheServerCannotJudge(?array $withPlugin, ?array $without): void
    {
        $check = $this->world->loadCheck($withPlugin, $without);

        static::assertSame(PluginLoadResult::SKIPPED, $check->assertLoads('N5World', PluginLoadException::ACTIVATE)->status);
        $starts = $this->world->starts();
        static::assertSame(PluginLoadResult::SKIPPED, $check->check(['N5Other'])->status);
        static::assertSame($starts, $this->world->starts(), 'not tried again');
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null, array<string, mixed>|null}>
     */
    public static function impossibleProvider(): iterable
    {
        yield 'no process' => [null, null];
        yield 'other PHP version' => [['state' => 'failed', 'message' => 'x', 'php' => '7.4'], ['state' => 'passed']];
        yield 'missing extension' => [['state' => 'failed', 'message' => 'x', 'extensions' => ['Core']], ['state' => 'passed']];
        yield 'fails without the plugin, too' => [['state' => 'failed', 'message' => 'x'], ['state' => 'failed', 'message' => 'x']];
    }

    /**
     * Web servers list themselves as an extension, which the console does not have.
     */
    public function testServerInterfaceIsNoMissingExtension(): void
    {
        $servers = (new ReflectionClassConstant(PluginLoadCheck::class, 'SERVER_EXTENSIONS'))->getValue();
        static::assertSame([], array_diff(['apache2handler', 'cgi-fcgi', 'cli_server', 'litespeed'], $servers));

        $extensions = array_values(array_udiff(get_loaded_extensions(), $servers, 'strcasecmp'));
        $check = $this->world->loadCheck(['state' => 'failed', 'message' => 'x', 'extensions' => $extensions]);
        static::assertSame(PluginLoadResult::FAILED, $check->check(['N5World'])->status);
    }

    public function testCheckCanBeSwitchedOffAndAWrongPhpBinaryRefusesNothing(): void
    {
        foreach ([['enabled' => false], ['php_binary' => $this->world->root . '/missing']] as $options) {
            $check = new PluginLoadCheck($this->world->paths(), $options, $this->world->root . '/checks', 'testing', $this->world->root, new NullLogger());
            static::assertSame(PluginLoadResult::SKIPPED, $check->check(['N5World'])->status);
        }
    }

    /**
     * Symfony Process breaks off with an error if only some of the functions exist.
     */
    #[DataProvider('functionProvider')]
    public function testBlockedFunctionMakesTheTrialImpossibleInsteadOfFailing(string $function): void
    {
        $code = 'require $argv[1]; $check = new \\' . PluginLoadCheck::class . '([], [], $argv[2], "testing", $argv[2], new \Psr\Log\NullLogger());'
            . ' $result = $check->check(["N5World"]); echo json_encode([$result->status, $result->reason, $check->knownObstacle(), $check->diagnose()?->code]);';
        $process = new Process([PHP_BINARY, '-d', 'disable_functions=' . $function, '-r', $code, '--', __DIR__ . '/../../../vendor/autoload.php', $this->world->root . '/checks']);
        $process->mustRun();

        static::assertSame([
            PluginLoadResult::SKIPPED,
            'PHP is not allowed to start processes here (disable_functions: ' . $function . ').',
            ['code' => PluginLoadObstacle::FUNCTIONS_BLOCKED, 'details' => ['functions' => $function]],
            PluginLoadObstacle::FUNCTIONS_BLOCKED,
        ], json_decode($process->getOutput(), true), $process->getOutput());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function functionProvider(): iterable
    {
        foreach (['proc_open', 'proc_get_status', 'proc_close', 'proc_terminate', 'getenv', 'stream_select', 'stream_set_blocking', 'usleep'] as $function) {
            yield $function => [$function];
        }
    }

    public function testQuestionBeforehandStartsNothingAndKnowsWhatTheLastTrialHasShown(): void
    {
        $check = $this->world->loadCheck(['state' => 'passed', 'php' => '7.4']);
        static::assertNull($check->knownObstacle());
        static::assertSame(0, $this->world->starts());

        $reason = $check->check(['N5World'])->reason;
        $shop = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        static::assertSame('The PHP process has version 7.4, but the shop runs with ' . $shop . '.', $reason);
        // The next request
        $check = $this->world->loadCheck(['state' => 'passed']);
        static::assertNull($check->obstacle());
        static::assertSame([PluginLoadObstacle::OTHER_VERSION, ['process' => '7.4', 'shop' => $shop]], [$check->knownObstacle()?->code, $check->knownObstacle()->details ?? null]);
        static::assertSame(0, $this->world->starts());

        static::assertSame(PluginLoadResult::PASSED, $check->check(['N5World'])->status);
        static::assertNull($check->knownObstacle(), 'a trial that works makes the former result worthless');
    }

    public function testMissingExtensionLeavesTheTrialUnreliable(): void
    {
        $check = $this->world->loadCheck(['state' => 'passed', 'extensions' => array_diff(get_loaded_extensions(), ['json'])]);
        static::assertSame(PluginLoadResult::PASSED, $check->check(['N5World'])->status);
        static::assertSame([PluginLoadObstacle::MISSING_EXTENSIONS, ['extensions' => 'json']], [$check->knownObstacle()?->code, $check->knownObstacle()->details ?? null]);
    }

    /**
     * @param array<string, mixed>|null $report
     */
    #[DataProvider('diagnosisProvider')]
    public function testDiagnosisStartsTheShopAsItIs(?array $report, ?string $code): void
    {
        $check = $this->world->loadCheck(null, $report);
        static::assertSame($code, $check->diagnose()?->code);
        static::assertSame(1, $this->world->starts());
        static::assertSame($code, $check->knownObstacle()?->code);
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null, string|null}>
     */
    public static function diagnosisProvider(): iterable
    {
        yield 'works' => [['state' => 'passed'], null];
        yield 'no process' => [null, PluginLoadObstacle::NOT_STARTED];
        yield 'other version' => [['state' => 'passed', 'php' => '7.4'], PluginLoadObstacle::OTHER_VERSION];
        yield 'missing extensions' => [['state' => 'failed', 'message' => 'x', 'extensions' => ['Core']], PluginLoadObstacle::MISSING_EXTENSIONS];
        yield 'shop does not start' => [['state' => 'failed', 'message' => 'x'], PluginLoadObstacle::SHOP_FAILS];
    }

    public function testWrongPathToPhpIsKnownBeforeTheFirstTrial(): void
    {
        $find = fn (string $php): ?string => (new PluginLoadCheck([], ['php_binary' => $php], $this->world->root . '/checks', 'testing', $this->world->root, new NullLogger()))->obstacle()?->code;
        $this->world->write('no-program', '');
        static::assertSame(PluginLoadObstacle::NO_PHP, $find($this->world->root . '/missing'));
        static::assertSame(PluginLoadObstacle::NO_PHP, $find($this->world->root . '/no-program'));
        static::assertSame(PluginLoadObstacle::NO_PHP, $find($this->world->root));
        static::assertNull($find(PHP_BINARY));
        static::assertNull($find('php'), 'the system looks for a name without a directory');
    }

    public function testSwitchedOffCheckIsNamed(): void
    {
        $check = new PluginLoadCheck($this->world->paths(), ['enabled' => false], $this->world->root . '/checks', 'testing', $this->world->root, new NullLogger());
        static::assertSame(PluginLoadObstacle::DISABLED, $check->obstacle()?->code);
        static::assertSame(PluginLoadObstacle::DISABLED, $check->diagnose()?->code);
    }

    public function testScriptAnswersNoRequestOfTheWebServer(): void
    {
        $code = (string) file_get_contents(__DIR__ . '/../../../engine/Nuevo5/Components/Plugin/LoadCheck/check-plugins.php');
        static::assertLessThan(strpos($code, 'require'), strpos($code, "\\PHP_SAPI !== 'cli'"));
    }
}
