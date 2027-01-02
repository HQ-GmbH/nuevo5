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

namespace Nuevo5\PluginSdk\Internal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Enlight_Components_Session_Namespace;
use Nuevo5\PluginSdk\Event\ChangeListener;
use Nuevo5\PluginSdk\Event\ChangeOriginInfo;
use Nuevo5\PluginSdk\Event\ChangeOriginKind;
use Nuevo5\PluginSdk\Event\EntityChange;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Delivers the collected changes to the listeners: after the answer was sent (Shopware\Kernel::terminate()), after each
 * step of a background run, at the end of a command, else when PHP ends. Never within the commit, because Doctrine
 * commits in the middle of flush().
 *
 * Nothing a listener does reaches the caller: exceptions are logged with the plugin and the class, a transaction it
 * left open is rolled back.
 */
final class ChangeDispatcher
{
    /**
     * Rounds for changes the listeners make themselves
     */
    private const MAX_ROUNDS = 3;

    /**
     * Exceptions of one listener after which it gets no further changes of this delivery
     */
    private const MAX_ERRORS = 3;

    private const SLOW_SECONDS = 2.0;

    private bool $running = false;

    private int $round = 0;

    /**
     * Changes of this round still to be delivered, by id of the service of the listener.
     *
     * @var array<string, list<EntityChange>>
     */
    private array $waiting = [];

    /**
     * @param PluginServices<ChangeListener> $listeners a listener that cannot be created only loses itself
     */
    public function __construct(
        private readonly ChangeCollector $collector,
        private readonly PluginServices $listeners,
        private readonly ServiceClasses $classes,
        private readonly OriginStack $origins,
        private readonly CancelledOrders $cancelledOrders,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly ContainerInterface $container,
    ) {
    }

    public function isRunning(): bool
    {
        return $this->running;
    }

    /**
     * Delivers everything collected so far. Does nothing if a listener calls it. If somebody left a transaction open,
     * what the listeners save would be lost with it: the changes then wait for the end of PHP.
     */
    public function deliver(): void
    {
        if (!$this->running && !$this->connection->isTransactionActive()) {
            $this->run(false);
        }
    }

    /**
     * The rest at the end of PHP; if a listener ended PHP, the other listeners still get their changes.
     */
    public function deliverAtShutdown(): void
    {
        $id = array_key_first($this->waiting);
        if ($this->running && $id !== null) {
            $this->logger->error('Plugin SDK: a change listener ended PHP. It gets no further changes of this delivery.', $this->describe($id));
            unset($this->waiting[$id]);
        }
        // Nobody commits it any more, but what the listeners save would be part of it
        $this->rollBackOpen();
        $this->run(true);
    }

    private function run(bool $shutdown): void
    {
        $this->running = true;
        try {
            if ($this->waiting === []) {
                $this->round = 0;
                if (!$this->nextRound($shutdown)) {
                    return;
                }
            }
            $this->closeSession();
            if ($shutdown) {
                self::finishResponse();
            }
            do {
                while (($id = array_key_first($this->waiting)) !== null) {
                    $this->deliverTo($id);
                    unset($this->waiting[$id]);
                }
            } while ($this->nextRound($shutdown));
        } catch (Throwable $exception) {
            $this->waiting = [];
            $this->logger->error('Plugin SDK: changes could not be delivered.', ['exception' => $exception]);
        } finally {
            $this->running = false;
        }
    }

    private function nextRound(bool $shutdown): bool
    {
        $set = $this->collector->take($shutdown);
        if ($set === null) {
            return false;
        }
        if (++$this->round > self::MAX_ROUNDS) {
            $this->logger->error('Plugin SDK: change listeners keep reacting to the changes of each other. Further changes are not delivered.', [
                'plugins' => array_values(array_unique(array_map(static fn (EntityChange $change): string => $change->origin->name, $set->changes(new DateTimeImmutable())))),
            ]);

            return false;
        }
        $this->cancelledOrders->removeFrom($set);
        $changes = $set->changes(new DateTimeImmutable());
        if ($changes !== []) {
            $this->waiting = array_fill_keys($this->listeners->ids(), $changes);
        }

        return true;
    }

    private function deliverTo(string $id): void
    {
        $started = microtime(true);
        $level = $this->connection->getTransactionNestingLevel();
        $errors = 0;
        $this->clearModels();
        try {
            $listener = $this->listeners->get($id);
            if ($listener === null) {
                // Named in the log by PluginServices
                return;
            }
            $plugin = $this->plugin($id, $listener);
            $entities = $listener->entities();
        } catch (Throwable $exception) {
            $this->logger->error('Plugin SDK: a change listener cannot be used.', $this->describe($id) + ['exception' => $exception]);

            return;
        }
        $origin = new ChangeOriginInfo(ChangeOriginKind::Plugin, $plugin);
        foreach ($this->waiting[$id] as $change) {
            if (!\in_array($change->entity, $entities, true)
                || ($change->origin->kind === ChangeOriginKind::Plugin && $change->origin->name === $plugin)) {
                continue;
            }
            try {
                $this->origins->during($origin, static fn () => $listener->onChange($change));
            } catch (Throwable $exception) {
                $this->logger->error('Plugin SDK: a change listener failed.', $this->describe($id) + [
                    'entity' => $change->entity->value,
                    'type' => $change->type->value,
                    'ids' => $change->ids,
                    'exception' => $exception,
                ]);
                ++$errors;
            }
            $this->rollBackTo($level, $id);
            if ($errors >= self::MAX_ERRORS) {
                $this->logger->error('Plugin SDK: a change listener failed several times. It gets no further changes of this delivery.', $this->describe($id));
                break;
            }
        }
        $seconds = microtime(true) - $started;
        if ($seconds > self::SLOW_SECONDS) {
            $this->logger->warning('Plugin SDK: a change listener is slow. Long work belongs in a background run.', $this->describe($id) + ['seconds' => round($seconds, 1)]);
        }
        $this->clearModels();
    }

    /**
     * An open transaction would swallow everything that is saved afterwards.
     */
    private function rollBackTo(int $level, string $id): void
    {
        if ($this->connection->getTransactionNestingLevel() <= $level) {
            return;
        }
        $this->logger->error('Plugin SDK: a change listener left a transaction open. It is rolled back.', $this->describe($id));
        try {
            while ($this->connection->getTransactionNestingLevel() > $level) {
                $this->connection->rollBack();
            }
        } catch (Throwable $exception) {
            $this->logger->error('Plugin SDK: the transaction could not be rolled back.', $this->describe($id) + ['exception' => $exception]);
        }
    }

    private function rollBackOpen(): void
    {
        try {
            while ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        } catch (Throwable $exception) {
            $this->logger->error('Plugin SDK: an open transaction could not be rolled back.', ['exception' => $exception]);
        }
    }

    /**
     * No listener saves what somebody before it changed and did not save.
     */
    private function clearModels(): void
    {
        $models = $this->container->initialized('models') ? $this->container->get('models') : null;
        if ($models instanceof EntityManagerInterface && $models->isOpen()) {
            $models->clear();
        }
    }

    /**
     * The next request of the visitor would otherwise wait for the listeners.
     */
    private function closeSession(): void
    {
        foreach (['session', 'backendsession'] as $name) {
            $session = $this->container->initialized($name) ? $this->container->get($name) : null;
            if ($session instanceof Enlight_Components_Session_Namespace && $session->isStarted()) {
                $session->save();
            }
        }
        if (session_status() === \PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    private static function finishResponse(): void
    {
        foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $function) {
            if (\function_exists($function)) {
                $function();
            }
        }
    }

    private function plugin(string $id, ChangeListener $listener): string
    {
        $plugin = (string) $this->classes->plugin($id);

        return $plugin !== '' ? $plugin : ServiceClasses::pluginOf($listener::class) ?? explode('\\', $listener::class)[0];
    }

    /**
     * @return array{plugin: string, listener: string}
     */
    private function describe(string $id): array
    {
        return ['plugin' => (string) $this->classes->plugin($id), 'listener' => $id];
    }
}
