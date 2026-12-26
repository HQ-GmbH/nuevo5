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

namespace Shopware\Tests\Unit\Components\Console;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Errors of PHP on the console, in a process of its own as with bin/console: a plugin with a broken Bootstrap.php used
 * to end every command with the code 255 and without a word.
 */
class ConsoleErrorsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5_console_' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenPlugins(): iterable
    {
        yield 'syntax error' => ['class Broken { public function }', 'syntax error'];
        yield 'missing class' => ['class Broken extends N5MissingBase {}', 'N5MissingBase'];
        yield 'error nobody can catch' => ['class Broken extends ArrayObject { public function count($a, $b): int { return 0; } }', 'must be compatible'];
        yield 'memory' => ['ini_set("memory_limit", "32M"); str_repeat("n5", 1 << 28);', 'memory size'];
    }

    #[DataProvider('brokenPlugins')]
    public function testBrokenPluginIsNamed(string $code, string $reason): void
    {
        $process = $this->runConsole('<?php ' . $code);

        static::assertNotSame(0, $process->getExitCode());
        static::assertSame('', $process->getOutput());
        static::assertStringContainsString($reason, $process->getErrorOutput());
        static::assertStringContainsString('The error comes from the plugin "N5Broken"', $process->getErrorOutput());
        static::assertStringContainsString('php bin/console nuevo5:plugin:rescue N5Broken', $process->getErrorOutput());

        $logs = (array) glob($this->directory . '/log/core_testing-*.log');
        static::assertCount(1, $logs);
        $log = (string) file_get_contents((string) $logs[0]);
        static::assertStringContainsString('error in the plugin "N5Broken"', $log);
        static::assertStringContainsString($reason, $log);
        static::assertSame(1, substr_count($log, 'CRITICAL'));
    }

    public function testErrorsOfTheShopNameNoPlugin(): void
    {
        $process = $this->runConsole('<?php n5_missing_function();', 'other.php');

        static::assertSame(1, $process->getExitCode());
        static::assertStringContainsString('n5_missing_function', $process->getErrorOutput());
        static::assertStringNotContainsString('comes from the plugin', $process->getErrorOutput());
    }

    private function runConsole(string $code, string $file = 'Community/Frontend/N5Broken/Bootstrap.php'): Process
    {
        $files = new Filesystem();
        $files->mkdir($this->directory . '/log');
        $files->dumpFile($this->directory . '/' . $file, $code);
        $files->dumpFile($this->directory . '/console.php', <<<'PHP'
            <?php
            [, $autoload, $directory, $broken] = $argv;
            require $autoload;
            ini_set('display_errors', '0');
            ini_set('log_errors', '0');
            $kernel = new class('testing', false, $directory, $broken) extends Shopware\Kernel {
                public function __construct(string $environment, bool $debug, private string $directory, private string $broken)
                {
                    $this->environment = $environment;
                    $this->debug = $debug;
                }

                public function boot($skipDatabase = false): void
                {
                    require $this->broken;
                }

                public function getRelease()
                {
                    return ['version' => '1'];
                }

                public function getConfig()
                {
                    return ['plugin_directories' => ['Community' => $this->directory . '/Community/']];
                }

                public function getLogDir(): string
                {
                    return $this->directory . '/log';
                }
            };
            $application = new Shopware\Components\Console\Application($kernel);
            $application->reportErrors();
            $application->run(new Symfony\Component\Console\Input\ArrayInput(['command' => 'list']));
            PHP);
        $process = new Process([
            (string) (new PhpExecutableFinder())->find(), $this->directory . '/console.php',
            __DIR__ . '/../../../../autoload.php', $this->directory, $this->directory . '/' . $file,
        ]);
        $process->run();

        return $process;
    }
}
