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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseException;
use Exception;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Dbal\ShopLock;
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
 * @phpstan-type Result array{plugin: string, installed: bool, active: bool, message: string|null, caches: list<string>}
 */
final class PluginActions
{
    private const LOCK = 'admin_api_plugins';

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
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly PluginRecords $records,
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
        return $this->run($name, fn (Plugin $plugin): InstallContext => $this->installer()->installPlugin($plugin));
    }

    /**
     * @return Result
     */
    public function uninstall(string $name, bool $keepData): array
    {
        return $this->run($name, fn (Plugin $plugin): InstallContext => $this->installer()->uninstallPlugin($plugin, !$keepData));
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
        });
    }

    /**
     * @return Result
     */
    public function deactivate(string $name): array
    {
        return $this->run($name, fn (Plugin $plugin): InstallContext => $this->installer()->deactivatePlugin($plugin));
    }

    /**
     * The plugin is switched off while its update runs, and stays off if the update fails.
     *
     * @return Result
     */
    public function update(string $name): array
    {
        return $this->run($name, function (Plugin $plugin): InstallContext {
            $active = $plugin->getActive();
            $plugin->setActive(false);
            $this->models()->flush();

            $context = $this->installer()->updatePlugin($plugin);

            $plugin->setActive($active);
            $this->models()->flush();

            return $context;
        });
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
        if (!ShopLock::acquire($this->connection, self::LOCK)) {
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
     *
     * @return Result
     */
    private function run(string $name, callable $action): array
    {
        return $this->guard($name, function () use ($name, $action): array {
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
            ];
        });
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

    private static function failed(?string $name, Throwable $exception): ProblemException
    {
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
