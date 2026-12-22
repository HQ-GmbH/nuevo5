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

use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Starts the shop once with a plugin before it is switched on or updated, in a PHP process of its own. A plugin that
 * ends every request with an error thus never gets into the running shop (docs/backend/plugin-management.md).
 *
 * If the start fails, a second one without the plugin shows whether the plugin is the reason. If the shop does not start
 * then either, the process differs from the web server (other PHP version, missing extension), and nothing is refused.
 *
 * @phpstan-import-type Report from CheckProcess
 */
final class PluginLoadCheck
{
    private const SCRIPT = __DIR__ . '/check-plugins.php';

    private const SECONDS = 60;

    /**
     * Smaller limits of the web server are raised: the first start builds the container.
     */
    private const MEMORY = 512 * 1024 * 1024;

    /**
     * Extensions only one of web server and console has, without a meaning for plugins.
     */
    private const SERVER_EXTENSIONS = ['apache2handler', 'blackfire', 'cgi-fcgi', 'cli_server', 'litespeed', 'newrelic', 'pcov', 'xdebug', 'zend opcache'];

    /**
     * Left by a request that was ended during a check.
     */
    private const LEFTOVER_SECONDS = 3600;

    /**
     * Plugins a start in this request has shown to work.
     *
     * @var array<string, true>
     */
    private array $passed = [];

    /**
     * Set as soon as this request knows that no start can be judged.
     */
    private ?PluginLoadResult $impossible = null;

    /**
     * @param array<string, string>                           $pluginDirectories
     * @param array{enabled?: bool, php_binary?: string|null} $options           shopware.plugin_management.load_check
     * @param string                                          $directory         for the generated files, not reachable over HTTP
     */
    public function __construct(
        private readonly array $pluginDirectories,
        private readonly array $options,
        private readonly string $directory,
        private readonly string $environment,
        private readonly string $rootDirectory,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param PluginLoadException::* $action
     *
     * @throws PluginLoadException if the shop does not start with the plugin
     */
    public function assertLoads(string $plugin, string $action): PluginLoadResult
    {
        return $this->accept($this->check([$plugin]), $plugin, $action);
    }

    /**
     * Tries new files of a plugin from another directory, before they replace the present ones: the shop loads the main
     * file of every plugin, and with an active one the next request already runs the new code.
     *
     * @throws PluginLoadException if the shop does not start with the files
     */
    public function assertFilesLoad(string $plugin, string $directory, bool $active): PluginLoadResult
    {
        return $this->accept($this->judge($active ? [$plugin] : [], $active ? [$plugin] : [], [$plugin => $directory]), $plugin, PluginLoadException::REPLACE);
    }

    /**
     * Starts the shop with all these plugins switched on.
     *
     * @param list<string> $plugins
     */
    public function check(array $plugins): PluginLoadResult
    {
        $plugins = array_values(array_filter($plugins, fn (string $plugin): bool => !isset($this->passed[$plugin])));
        if ($plugins === []) {
            return new PluginLoadResult(PluginLoadResult::PASSED);
        }
        $result = $this->judge($plugins, $plugins, []);
        if ($result->status === PluginLoadResult::PASSED) {
            $this->passed += array_fill_keys($plugins, true);
        }

        return $result;
    }

    /**
     * @param PluginLoadException::* $action
     */
    private function accept(PluginLoadResult $result, string $plugin, string $action): PluginLoadResult
    {
        if ($result->isDatabase && $action === PluginLoadException::UPDATE) {
            // The new version may read what only its update() creates; the plugin is tried again after that
            $result = new PluginLoadResult(PluginLoadResult::SKIPPED, 'Loading the new version needs changes to the database that the update makes.');
        }
        if ($result->status === PluginLoadResult::FAILED) {
            $this->logger->error('The shop does not start with a plugin, so nothing was changed.', ['plugin' => $plugin, 'action' => $action, 'reason' => $result->reason]);
            $hint = $result->isDatabase && $action === PluginLoadException::REPLACE
                ? ' If it needs its update first: switch it off, put the files in place, update it and switch it on again.'
                : '';
            throw new PluginLoadException($plugin, $action, $result->reason . $hint);
        }
        if ($result->status === PluginLoadResult::SKIPPED) {
            $this->logger->warning('A plugin was not tried before it was changed.', ['plugin' => $plugin, 'action' => $action, 'reason' => $result->reason]);
        }

        return $result;
    }

    /**
     * @param list<string>          $active  switched on in the first start
     * @param list<string>          $without switched off in the second one, which shows whether the plugins are the reason
     * @param array<string, string> $files   see CheckPluginInitializer
     */
    private function judge(array $active, array $without, array $files): PluginLoadResult
    {
        if ($this->impossible !== null) {
            return $this->impossible;
        }
        if (($this->options['enabled'] ?? true) === false) {
            return new PluginLoadResult(PluginLoadResult::SKIPPED, 'The check is switched off in config.php.');
        }
        $php = \function_exists('proc_open') ? $this->findPhp() : null;
        $report = $php !== null ? $this->start($php, $active, [], $files) : null;
        if ($report === null || !$this->isComparable($report)) {
            return $this->impossible = new PluginLoadResult(PluginLoadResult::SKIPPED, 'The shop cannot start a PHP process of the same version and with the same extensions.');
        }
        if ($report['state'] === 'passed') {
            return new PluginLoadResult(PluginLoadResult::PASSED);
        }
        if (($this->start((string) $php, [], $without, [])['state'] ?? null) !== 'passed') {
            return $this->impossible = new PluginLoadResult(PluginLoadResult::SKIPPED, 'The shop does not start in a PHP process of its own, even without the plugin.');
        }

        return new PluginLoadResult(PluginLoadResult::FAILED, $this->describe($report), $report['database'] ?? false);
    }

    /**
     * @param list<string>          $active
     * @param list<string>          $inactive
     * @param array<string, string> $files
     *
     * @return Report|null null: the process did not start
     */
    private function start(string $php, array $active, array $inactive, array $files): ?array
    {
        $filesystem = new Filesystem();
        $directory = $this->directory . '/' . bin2hex(random_bytes(8));
        try {
            $this->removeLeftovers($filesystem);
            $filesystem->mkdir($directory, 0700);
            $filesystem->dumpFile($directory . '/' . CheckProcess::INPUT, json_encode([
                'environment' => $this->environment,
                'pluginDirectories' => array_intersect_key($this->pluginDirectories, ['ShopwarePlugins' => 1, 'ProjectPlugins' => 1]),
                'active' => $active,
                'inactive' => $inactive,
                'files' => $files,
            ], \JSON_THROW_ON_ERROR));

            $process = new Process(
                [$php, '-d', 'memory_limit=' . self::memoryLimit(), '-d', 'display_errors=0', '-d', 'log_errors=0', self::SCRIPT, $directory],
                $this->rootDirectory,
                self::withoutRequest(),
                null,
                self::SECONDS
            );
            // The plugin may print anything
            $process->disableOutput();
            $process->run();

            return self::read($directory);
        } catch (ProcessTimedOutException) {
            $report = self::read($directory);

            return $report === null ? null : ['state' => 'failed', 'message' => sprintf('Loading it takes longer than %d seconds.', self::SECONDS)] + $report;
        } catch (ProcessException|IOException $exception) {
            $this->logger->warning('A PHP process to try a plugin could not be started.', ['exception' => $exception]);

            return null;
        } finally {
            try {
                $filesystem->remove($directory);
            } catch (IOException $exception) {
                $this->logger->warning('Files of a plugin check could not be removed.', ['exception' => $exception]);
            }
        }
    }

    /**
     * @return Report|null
     */
    private static function read(string $directory): ?array
    {
        $file = $directory . '/' . CheckProcess::REPORT;
        /** @var Report|null $report */
        $report = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return $report;
    }

    /**
     * Only a process like the one of the web server says something about the shop.
     *
     * @param Report $report
     */
    private function isComparable(array $report): bool
    {
        $missing = array_diff(
            array_map(strtolower(...), get_loaded_extensions()),
            array_map(strtolower(...), $report['extensions']),
            self::SERVER_EXTENSIONS
        );

        return $report['php'] === \PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION && ($report['state'] === 'passed' || $missing === []);
    }

    /**
     * @param Report $report
     */
    private function describe(array $report): string
    {
        if ($report['database'] ?? false) {
            return 'A query to the database fails while the plugin is loaded.';
        }
        $message = $report['message'] ?? null;
        if ($message === null) {
            return 'The code of the plugin ends the process.';
        }
        // Messages of uncaught errors go on with the stack trace
        $message = trim(preg_split('/\R(?:Stack trace:|#0 )/', $message)[0] ?? '');
        $place = isset($report['file'], $report['line']) ? sprintf(' (%s:%d)', $report['file'], $report['line']) : '';

        return mb_strimwidth(str_replace(rtrim($this->rootDirectory, '/') . '/', '', $message), 0, 1000, '…') . str_replace(rtrim($this->rootDirectory, '/') . '/', '', $place);
    }

    private function findPhp(): ?string
    {
        $configured = $this->options['php_binary'] ?? null;
        if ($configured !== null && $configured !== '') {
            return $configured;
        }
        if (!\in_array(\PHP_SAPI, ['cli', 'cli-server'], true)) {
            // Servers with several PHP versions: the finder may return another one than the web server uses
            $versioned = \PHP_BINDIR . '/php' . \PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION;
            if (@is_executable($versioned)) {
                return $versioned;
            }
        }

        return (new PhpExecutableFinder())->find(false) ?: null;
    }

    private static function memoryLimit(): string
    {
        $limit = ini_parse_quantity((string) \ini_get('memory_limit'));

        return (string) ($limit < 0 ? -1 : max($limit, self::MEMORY));
    }

    /**
     * PHP-FPM keeps the request in the environment, with cookies and passwords; the process needs none of it. Apache
     * passes the values on with the prefix "REDIRECT_" after a rewrite.
     *
     * @return array<string, false>
     */
    private static function withoutRequest(): array
    {
        $names = array_filter(array_keys(getenv()), static fn (string $name): bool => preg_match('/^(?:REDIRECT_)*(?:HTTP_|PHP_AUTH_|REQUEST_|REMOTE_|AUTH_TYPE$|QUERY_STRING$|CONTENT_)/', $name) === 1);

        return array_fill_keys($names, false);
    }

    private function removeLeftovers(Filesystem $filesystem): void
    {
        foreach (glob($this->directory . '/*', \GLOB_ONLYDIR) ?: [] as $directory) {
            if ((int) @filemtime($directory) < time() - self::LEFTOVER_SECONDS) {
                $filesystem->remove($directory);
            }
        }
    }
}
