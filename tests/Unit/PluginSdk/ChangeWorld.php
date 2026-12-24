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

namespace Shopware\Tests\Unit\PluginSdk;

use Closure;
use DateTimeImmutable;
use Nuevo5\Components\Dbal\Connection;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeListener;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Extension\PluginFolders;
use Nuevo5\PluginSdk\Internal\CancelledOrders;
use Nuevo5\PluginSdk\Internal\ChangeCollector;
use Nuevo5\PluginSdk\Internal\ChangeDispatcher;
use Nuevo5\PluginSdk\Internal\ChangeSink;
use Nuevo5\PluginSdk\Internal\OriginStack;
use Nuevo5\PluginSdk\Internal\PluginServices;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Throwable;

/**
 * The services behind the events of the plugin SDK with a connection that has transactions but no database. Also used
 * by the script _files/exit.php, which ends PHP in the middle.
 */
final class ChangeWorld
{
    public readonly ChangeCollector $collector;

    public ChangeDispatcher $dispatcher;

    public readonly OriginStack $origins;

    public readonly Connection $connection;

    public readonly SilentDriver $driver;

    /**
     * @var list<string>
     */
    public array $log = [];

    /**
     * @param array<string, (callable(EntityChange, self): void)|Throwable> $listeners by name of the plugin; an error: its service cannot be created
     * @param ChangeSink|null                                               $sink      the webhooks
     */
    public function __construct(array $listeners, ?ChangeSink $sink = null)
    {
        $services = [];
        $plugins = [];
        foreach ($listeners as $plugin => $listener) {
            $services[$plugin . '.listener'] = fn (): ChangeListener => $listener instanceof Throwable ? throw $listener : $this->listener($listener);
            $plugins[$plugin . '.listener'] = $plugin . '\\Listener';
        }
        $classes = new ServiceClasses($plugins);
        $logger = $this->logger();
        $locator = new ServiceLocator($services);
        $container = new Container();
        $this->origins = new OriginStack($container);
        $this->collector = new ChangeCollector($locator, $this->origins, fn (): ChangeDispatcher => $this->dispatcher, $sink !== null ? static fn (): ChangeSink => $sink : null);
        $this->driver = new SilentDriver();
        // @phpstan-ignore method.internal
        $this->connection = new Connection([], $this->driver);
        $this->connection->observeTransactions($this->collector);
        $this->collector->observe();
        $this->dispatcher = new ChangeDispatcher(
            $this->collector,
            new PluginServices($locator, $classes, new ExtensionRegistry(new PluginFolders([], [], [], '/'), $this->connection, $logger), $logger),
            $classes,
            $this->origins,
            new CancelledOrders($this->connection),
            $this->connection,
            $logger,
            $container
        );
    }

    /**
     * For example "article updated 1,2 name".
     */
    public static function line(EntityChange $change): string
    {
        $status = $change->status;

        return trim(implode(' ', [
            $change->entity->value,
            $change->type->value,
            implode(',', $change->ids),
            implode(',', $change->fields),
            $status !== null ? json_encode([$status->orderFrom, $status->orderTo, $status->paymentFrom, $status->paymentTo]) : '',
        ]));
    }

    /**
     * What a listener would hear of now, and forgets it.
     *
     * @return list<string>
     */
    public function accepted(): array
    {
        return array_map(self::line(...), $this->collector->take()?->changes(new DateTimeImmutable()) ?? []);
    }

    private function logger(): LoggerInterface
    {
        return new class($this) extends AbstractLogger {
            public function __construct(private readonly ChangeWorld $world)
            {
            }

            /**
             * @param array<mixed> $context
             */
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->world->log[] = trim(($context['plugin'] ?? '') . ' ' . $message);
            }
        };
    }

    /**
     * @param callable(EntityChange, self): void $work
     */
    private function listener(callable $work): ChangeListener
    {
        return new class($work(...), $this) implements ChangeListener {
            public function __construct(private readonly Closure $work, private readonly ChangeWorld $world)
            {
            }

            public function entities(): array
            {
                return ChangedEntity::cases();
            }

            public function onChange(EntityChange $change): void
            {
                ($this->work)($change, $this->world);
            }
        };
    }
}
