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

namespace Nuevo5\AdminApi\Plugin;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseException;
use Exception;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Theme\ThemeFileManager;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadException;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadResult;
use PDOException;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Plugin\Context\InstallContext;
use Shopware\Models\Plugin\Plugin;
use Shopware\Models\Plugin\Plugin as PluginModel;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Runs the actions of the plugin installer of the shop, with its events, and protects the request against the code of
 * the plugin: one action at a time, output is dropped, open transactions are closed, and if the plugin ends the
 * request itself, the client still gets an answer that names the plugin (code "plugin_aborted").
 *
 * @phpstan-import-type Record from PluginRecords
 *
 * @phpstan-type Result array{plugin: string, installed: bool, active: bool, message: string|null, caches: list<string>, themes: 'after_activation'|'failed'|'registered'|null, loadCheck: PluginLoadResult::PASSED|PluginLoadResult::SKIPPED|null}
 */
final class PluginActions
{
    private const LOCK = 'admin_api_plugins';

    /**
     * Opening the plugin list reads the directories under the same lock, so a short wait avoids needless refusals.
     */
    private const LOCK_SECONDS = 3;

    private const SECONDS = 300;

    /**
     * Names plugins with Bootstrap.php use for the caches, as in the Ext JS plugin manager.
     */
    private const CACHES = [
        'frontend' => [CacheCleaner::TEMPLATE, CacheCleaner::HTTP],
        'backend' => [CacheCleaner::CONFIG, CacheCleaner::TEMPLATE],
    ];

    /**
     * The installer is only created when an action needs it: it loads the plugins.
     *
     * @param Closure(): ThemeFileManager $themeFiles
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly PluginRecords $records,
        private readonly PluginDirectories $directories,
        private readonly Closure $themeFiles,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Reads the plugin directories again.
     */
    public function refresh(): void
    {
        $this->guard(null, fn () => $this->installer()->refreshPluginList());
    }

    /**
     * @return Result
     */
    public function install(string $name): array
    {
        return $this->run($name, fn (Plugin $plugin): InstallContext => $this->installer()->installPlugin($plugin), true);
    }

    /**
     * @return Result
     */
    public function uninstall(string $name, bool $keepData): array
    {
        return $this->run($name, function (Plugin $plugin) use ($keepData): InstallContext {
            $id = (int) $plugin->getId();
            $context = $this->installer()->uninstallPlugin($plugin, !$keepData);
            // Otherwise the end of the safe mode would switch it on after a later installation
            $this->records->setSafeMode($id, false);

            return $context;
        });
    }

    /**
     * @return Result
     */
    public function activate(string $name): array
    {
        return $this->run($name, function (Plugin $plugin): InstallContext {
            $context = $this->installer()->activatePlugin($plugin);
            $this->records->setSafeMode((int) $plugin->getId(), false);

            return $context;
        }, true);
    }

    /**
     * @return Result
     */
    public function deactivate(string $name): array
    {
        return $this->run($name, fn (Plugin $plugin): InstallContext => $this->installer()->deactivatePlugin($plugin));
    }

    /**
     * Switches a plugin off whose files are missing: there is no code to run.
     *
     * @return Result
     */
    public function deactivateWithoutFiles(string $name): array
    {
        return $this->guard($name, function () use ($name): array {
            $record = $this->records->find($name);
            if ($record !== null) {
                $this->records->forceInactive($record['id']);
            }

            return [
                'plugin' => $name,
                'installed' => $record['installed'] ?? false,
                'active' => false,
                'message' => null,
                'caches' => [CacheCleaner::CONFIG, CacheCleaner::TEMPLATE, CacheCleaner::HTTP, CacheCleaner::PROXY],
                'themes' => null,
                'loadCheck' => null,
            ];
        });
    }

    /**
     * False after an error in the database closed the entity manager: no further action works in this request.
     */
    public function isUsable(): bool
    {
        return $this->models()->isOpen();
    }

    /**
     * The plugin is switched off while its update runs. If the update fails, it is as active as before; only if the
     * plugin ends the request or the shop does not start with the new files, it stays off.
     *
     * @return Result
     */
    public function update(string $name): array
    {
        return $this->run($name, function (Plugin $plugin) use ($name): InstallContext {
            $level = $this->connection->getTransactionNestingLevel();
            $id = (int) $plugin->getId();
            $active = $plugin->getActive();
            $plugin->setActive(false);
            $this->models()->flush();

            try {
                $context = $this->installer()->updatePlugin($plugin);
            } catch (Throwable $exception) {
                $this->closeTransactions($level);
                if ($active && !$exception instanceof PluginLoadException) {
                    $this->records->setActive($id);
                }
                throw $exception;
            }

            // Read again: the update may have cleared the entity manager
            $plugin = $this->model($name);
            $plugin->setActive($active);
            $this->models()->flush();

            return $context;
        }, true);
    }

    /**
     * Removes the row of an uninstalled plugin with everything that belongs to it.
     */
    public function forget(string $name): void
    {
        $plugin = $this->model($name);
        $this->models()->remove($plugin);
        $this->models()->flush();
        $this->connection->delete('s_core_licenses', ['module' => $name]);
    }

    /**
     * Runs something that must not overlap with another action on plugins.
     *
     * @template T
     *
     * @param callable(): T $action
     *
     * @return T
     */
    public function guard(?string $name, callable $action): mixed
    {
        if (!ShopLock::acquire($this->connection, self::LOCK, self::LOCK_SECONDS)) {
            throw new ProblemException(409, 'Conflict', 'Another action on plugins is running.', extensions: ['code' => 'busy']);
        }
        @set_time_limit(self::SECONDS);
        ignore_user_abort(true);

        $watch = new class() {
            public bool $finished = false;
        };
        register_shutdown_function(static function () use ($watch, $name): void {
            if (!$watch->finished) {
                self::answerAborted($name);
            }
        });

        $level = $this->connection->getTransactionNestingLevel();
        $buffers = ob_get_level();
        ob_start();
        try {
            return $action();
        } catch (ProblemException $problem) {
            $this->closeTransactions($level);
            throw $problem;
        } catch (Throwable $exception) {
            $this->closeTransactions($level);
            $this->logger->error('An action on a plugin failed.', ['plugin' => $name, 'exception' => $exception]);
            throw self::failed($name, $exception);
        } finally {
            while (ob_get_level() > $buffers) {
                ob_end_clean();
            }
            ShopLock::release($this->connection, self::LOCK);
            $watch->finished = true;
        }
    }

    /**
     * Message of an exception a plugin raised on purpose; null for program and database errors, whose texts help
     * nobody and can contain paths and SQL. The log has them.
     */
    public static function reason(Throwable $exception): ?string
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if (!$current instanceof Exception || $current instanceof DatabaseException || $current instanceof PDOException) {
                return null;
            }
        }
        $text = PluginText::plain($exception->getMessage(), 1000);

        return $text !== null ? str_replace(realpath(__DIR__ . '/../../../..') . '/', '', $text) : null;
    }

    /**
     * @param callable(Plugin): InstallContext $action
     * @param bool                             $themes whether the action can bring themes the shop does not know yet
     *
     * @return Result
     */
    private function run(string $name, callable $action, bool $themes = false): array
    {
        return $this->guard($name, function () use ($name, $action, $themes): array {
            $context = $action($this->model($name));
            $record = $this->records->find($name);

            /** @var array{message?: mixed, cache?: mixed} $scheduled */
            $scheduled = $context->getScheduled();

            return [
                'plugin' => $name,
                'installed' => $record['installed'] ?? false,
                'active' => $record['active'] ?? false,
                'message' => PluginText::plain($scheduled['message'] ?? null, 5000),
                'caches' => self::caches($scheduled['cache'] ?? []),
                'themes' => $themes && $record !== null ? $this->registerThemes($record) : null,
                'loadCheck' => match ($context->getLoadCheck()) {
                    PluginLoadResult::PASSED => PluginLoadResult::PASSED,
                    PluginLoadResult::SKIPPED => PluginLoadResult::SKIPPED,
                    default => null,
                },
            ];
        });
    }

    /**
     * The shop only knows the themes of active plugins, and only after reading the theme directories. The action itself
     * is done, so a mistake in a theme is reported, not thrown.
     *
     * @param Record $plugin
     *
     * @return 'after_activation'|'failed'|'registered'|null null: the plugin has no themes
     */
    private function registerThemes(array $plugin): ?string
    {
        $path = $this->directories->path($plugin['namespace'], $plugin['source'], $plugin['name']);
        $pattern = PluginDirectories::isNewStyle($plugin['namespace']) ? '/Resources/Themes/Frontend/*/Theme.php' : '/Themes/Frontend/*/Theme.php';
        $files = $path !== null ? (glob($path . $pattern) ?: []) : [];
        if ($files === []) {
            return null;
        }
        if (!$plugin['active']) {
            return 'after_activation';
        }
        try {
            ($this->themeFiles)()->refresh();

            // The installer leaves out a theme with a mistake without a word
            $names = array_map(static fn (string $file): string => strtolower(basename(\dirname($file))), $files);
            $known = $this->connection->fetchFirstColumn('SELECT LOWER(template) FROM s_core_templates WHERE LOWER(template) IN (?)', [$names], [ArrayParameterType::STRING]);
            $missing = array_values(array_diff($names, $known));
            if ($missing === []) {
                return 'registered';
            }
            $this->logger->warning('The shop does not accept themes of a plugin; the class in Theme.php must fit the name of the directory.', ['plugin' => $plugin['name'], 'themes' => $missing]);

            return 'failed';
        } catch (Throwable $exception) {
            $this->logger->warning('The themes of a plugin could not be read in.', ['plugin' => $plugin['name'], 'exception' => $exception]);

            return 'failed';
        }
    }

    /**
     * @return list<string>
     */
    private static function caches(mixed $names): array
    {
        $caches = [];
        foreach (\is_array($names) ? $names : [$names] as $name) {
            if (\is_string($name)) {
                array_push($caches, ...(self::CACHES[$name] ?? [$name]));
            }
        }

        return array_values(array_intersect(CacheCleaner::ALL, $caches));
    }

    public static function loadFailed(string $name, PluginLoadException $exception): ProblemException
    {
        return new ProblemException(422, 'Unprocessable Content', $exception->getMessage(), previous: $exception, extensions: [
            'code' => 'plugin_load_failed',
            'plugin' => $name,
            'reason' => $exception->getReason(),
        ]);
    }

    private static function failed(?string $name, Throwable $exception): ProblemException
    {
        if ($exception instanceof PluginLoadException) {
            return self::loadFailed((string) $name, $exception);
        }
        $reason = self::reason($exception);

        return new ProblemException(422, 'Unprocessable Content', $reason ?? 'The code of the plugin caused an error. The log of the shop has the details.', previous: $exception, extensions: [
            'code' => 'plugin_failed',
            'plugin' => $name,
            'reason' => $reason,
        ]);
    }

    /**
     * Last answer of a request that the code of a plugin ended with exit() or a fatal error.
     */
    private static function answerAborted(?string $name): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (headers_sent()) {
            return;
        }
        http_response_code(500);
        header('Content-Type: application/problem+json');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo json_encode([
            'type' => 'about:blank',
            'title' => 'Internal Server Error',
            'status' => 500,
            'detail' => 'The code of the plugin ended the request.',
            'code' => 'plugin_aborted',
            'plugin' => $name,
        ], JSON_UNESCAPED_SLASHES);
    }

    /**
     * A plugin that fails can leave a transaction open; the following queries would be lost with it.
     */
    private function closeTransactions(int $level): void
    {
        try {
            while ($this->connection->getTransactionNestingLevel() > $level) {
                $this->connection->rollBack();
            }
        } catch (Throwable $exception) {
            // MySQL ends a transaction on its own when a table is created
            $this->logger->warning('A transaction of a plugin was already closed.', ['exception' => $exception::class]);
        }
    }

    private function model(string $name): PluginModel
    {
        return $this->installer()->getPluginByName($name);
    }

    private function installer(): InstallerService
    {
        $installer = $this->container->get(InstallerService::class);
        \assert($installer instanceof InstallerService);

        return $installer;
    }

    private function models(): ModelManager
    {
        $models = $this->container->get('models');
        \assert($models instanceof ModelManager);

        return $models;
    }
}
