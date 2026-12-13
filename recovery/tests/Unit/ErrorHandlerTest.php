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

namespace Shopware\Recovery\Tests\Unit;

use ErrorException;
use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Common\ErrorHandler;

/**
 * Error handler of the command line installer and updater: deprecations and messages suppressed with the @ operator
 * do not abort the run, reported errors and warnings do. The entry points are started as separate PHP processes
 * with the PHP version running the tests (CI: 8.3, 8.4 and 8.5); no database is needed.
 */
class ErrorHandlerTest extends TestCase
{
    private int $errorReporting;

    protected function setUp(): void
    {
        $this->errorReporting = error_reporting();
    }

    protected function tearDown(): void
    {
        error_reporting($this->errorReporting);
    }

    public function testDeprecationsAreNotConvertedIntoExceptions(): void
    {
        error_reporting(E_ALL);

        static::assertFalse(ErrorHandler::handle(E_DEPRECATED, 'Implicitly marking parameter $mode as nullable is deprecated', __FILE__, __LINE__));
        static::assertFalse(ErrorHandler::handle(E_USER_DEPRECATED, 'Deprecated since 4.4', __FILE__, __LINE__));
    }

    public function testWarningBecomesException(): void
    {
        error_reporting(E_ALL);

        try {
            ErrorHandler::handle(E_WARNING, 'file_get_contents(missing): Failed to open stream', '/path/file.php', 42);
            static::fail('Expected an ErrorException');
        } catch (ErrorException $exception) {
            static::assertSame(E_WARNING, $exception->getSeverity());
            static::assertSame('file_get_contents(missing): Failed to open stream', $exception->getMessage());
            static::assertSame('/path/file.php', $exception->getFile());
            static::assertSame(42, $exception->getLine());
        }
    }

    public function testTriggeredWarningBecomesException(): void
    {
        error_reporting(E_ALL);
        ErrorHandler::register();

        try {
            $this->expectException(ErrorException::class);
            $this->expectExceptionMessage('real warning');
            trigger_error('real warning', E_USER_WARNING);
        } finally {
            restore_error_handler();
        }
    }

    public function testWarningSuppressedWithAtOperatorIsNotConverted(): void
    {
        error_reporting(E_ALL);
        ErrorHandler::register();

        try {
            // Since PHP 8.0, error_reporting() is not 0 inside the handler for suppressed messages.
            $result = @trigger_error('suppressed warning', E_USER_WARNING);
        } finally {
            restore_error_handler();
        }

        static::assertTrue($result);
    }

    public function testLevelsExcludedFromErrorReportingAreNotConverted(): void
    {
        // As set by recovery/install/index.php and recovery/update/index.php
        error_reporting(E_ERROR | E_WARNING | E_PARSE | E_NOTICE);

        static::assertFalse(ErrorHandler::handle(E_USER_NOTICE, 'not reported', __FILE__, __LINE__));
    }

    public function testUpdaterCommandLineStarts(): void
    {
        [$exitCode, $output] = $this->runPhp([__DIR__ . '/../../update/index.php', '--help']);

        static::assertSame(0, $exitCode, $output);
        static::assertStringContainsString('Usage:', $output);
        static::assertStringNotContainsString('ErrorException', $output);
    }

    public function testUpdaterCommandLineRejectsCommandArgument(): void
    {
        // The command line updater is started without argument; an argument "update" is rejected.
        [$exitCode, $output] = $this->runPhp([__DIR__ . '/../../update/index.php', 'update']);

        static::assertSame(1, $exitCode, $output);
        static::assertStringContainsString('No arguments expected, got "update".', $output);
    }

    public function testInstallerCommandLineApplicationStarts(): void
    {
        // recovery/install/index.php stops early when the shop is installed (install.lock), therefore the console
        // application is started directly, with all error levels reported.
        $code = 'error_reporting(E_ALL);'
            . 'require ' . var_export(__DIR__ . '/../../common/autoload.php', true) . ';'
            . '$application = new Shopware\Recovery\Install\Console\Application("production");'
            . 'exit($application->run(new Symfony\Component\Console\Input\ArgvInput(["index.php", "--help"])));';

        [$exitCode, $output] = $this->runPhp(['-r', $code]);

        static::assertSame(0, $exitCode, $output);
        static::assertStringContainsString('Usage:', $output);
        static::assertStringNotContainsString('ErrorException', $output);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{0: int, 1: string} exit code and combined output
     */
    private function runPhp(array $arguments): array
    {
        $command = array_merge([PHP_BINARY, '-d', 'display_errors=stderr'], $arguments);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        static::assertIsResource($process);

        $output = (string) stream_get_contents($pipes[1]);
        $output .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output];
    }
}
