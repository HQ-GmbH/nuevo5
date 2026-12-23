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

namespace Nuevo5\Components\Plugin\LoadCheck;

use Doctrine\DBAL\Exception as DatabaseException;
use Nuevo5\PluginSdk\Internal\PluginProbe;
use PDOException;
use Shopware\Components\Console\Application;
use Shopware\Components\Model\ModelManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Throwable;

/**
 * Runs in the PHP process of a trial start (check-plugins.php): starts the shop and its console as every request and
 * every command do, asks for everything the plugins add to the backend, and writes what happened to report.json. The
 * code of a plugin can end this process at any time.
 *
 * @phpstan-type Report array{state: 'failed'|'passed'|'started', php: string, extensions: list<string>, message?: string|null, file?: string, line?: int, database?: bool, notes?: list<string>, hints?: list<string>}
 */
final class CheckProcess
{
    public const INPUT = 'input.json';

    public const REPORT = 'report.json';

    private const FATAL = \E_ERROR | \E_PARSE | \E_CORE_ERROR | \E_COMPILE_ERROR | \E_USER_ERROR | \E_RECOVERABLE_ERROR;

    private bool $finished = false;

    private function __construct(private readonly string $directory)
    {
    }

    public static function run(string $directory): void
    {
        /** @var array{environment: string, pluginDirectories: array<string, string>, active: list<string>, inactive: list<string>, files: array<string, string>} $input */
        $input = json_decode((string) file_get_contents($directory . '/' . self::INPUT), true, 16, \JSON_THROW_ON_ERROR);
        $process = new self($directory);
        $process->report('started');
        // Released when the process ends, so that the report can be written after the memory ran out
        $reserve = str_repeat('-', 262144);
        register_shutdown_function(static function () use (&$reserve, $process): void {
            $reserve = null;
            $process->atEnd();
        });

        try {
            $kernel = new CheckKernel($input['environment'], $directory, $input['pluginDirectories'], $input['active'], $input['inactive'], $input['files']);
            $kernel->boot();
            // The console only warns if one of these fails, a page of the shop ends with it
            $container = $kernel->getContainer();
            $container->get(ModelManager::class);
            $container->load('plugins');

            $application = new Application($kernel);
            $application->setAutoExit(false);
            $application->setCatchExceptions(false);
            $application->run(new ArrayInput(['command' => 'list']), new NullOutput());
            $process->probe($container->get(PluginProbe::class), $input['active']);
        } catch (Throwable $exception) {
            $process->finish('failed', [
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'database' => self::isDatabaseError($exception),
            ]);
        }
    }

    /**
     * Texts of the database contain names of servers and users.
     */
    private static function isDatabaseError(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof PDOException || $current instanceof DatabaseException) {
                return true;
            }
        }

        return false;
    }

    /**
     * The running shop only leaves out what is wrong with an extension of the backend. Before a plugin is switched on or
     * updated, a mistake is a reason to refuse it.
     *
     * @param list<string> $plugins
     */
    private function probe(PluginProbe $probe, array $plugins): void
    {
        $notes = $hints = [];
        foreach ($plugins as $plugin) {
            foreach ($probe->check($plugin) as $fault) {
                if ($fault['level'] === 'error') {
                    $exception = $fault['exception'];
                    $this->finish('failed', ['message' => $fault['message'], 'database' => $exception !== null && self::isDatabaseError($exception)]
                        + ($exception !== null ? ['file' => $exception->getFile(), 'line' => $exception->getLine()] : []));

                    return;
                }
                $notes[] = $fault['message'];
            }
            array_push($hints, ...$probe->hints($plugin));
        }
        $this->finish('passed', array_filter(['notes' => $notes, 'hints' => $hints]));
    }

    private function atEnd(): void
    {
        if ($this->finished) {
            return;
        }
        $error = error_get_last();
        $this->finish('failed', $error !== null && ($error['type'] & self::FATAL) !== 0
            ? ['message' => $error['message'], 'file' => $error['file'], 'line' => $error['line']]
            : ['message' => null]);
    }

    /**
     * @param array{message?: string|null, file?: string, line?: int, database?: bool, notes?: list<string>, hints?: list<string>} $details
     */
    private function finish(string $state, array $details = []): void
    {
        $this->finished = true;
        $this->report($state, $details);
    }

    /**
     * @param array{message?: string|null, file?: string, line?: int, database?: bool, notes?: list<string>, hints?: list<string>} $details
     */
    private function report(string $state, array $details = []): void
    {
        file_put_contents($this->directory . '/' . self::REPORT, json_encode([
            'state' => $state,
            'php' => \PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION,
            'extensions' => get_loaded_extensions(),
        ] + $details, \JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
