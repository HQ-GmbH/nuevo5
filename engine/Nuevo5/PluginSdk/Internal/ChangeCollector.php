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

use Closure;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeListener;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\StatusChange;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Collects the changes of a request, a command or a step of a background run until {@see ChangeDispatcher} delivers
 * them. Changes within a transaction count once the outermost transaction is committed. The webhooks and the search get them right
 * before that commit, so that both are saved or neither ({@see ChangeSink}).
 *
 * Without listeners and sinks nothing is collected. Places of the core that need extra queries for a report ask
 * {@see self::isActive()} first.
 */
final class ChangeCollector implements TransactionObserver
{
    /**
     * Whether plugins listen
     */
    private bool $active;

    /**
     * Changes of open transactions by level; a level without changes is missing.
     *
     * @var array<int, ChangeSet>
     */
    private array $levels = [];

    private int $level = 0;

    private ?ChangeSet $committing = null;

    private int $committingLevel = 0;

    private ?ChangeSet $accepted = null;

    private int $groups = 0;

    private ?ChangeSet $grouped = null;

    private ?Closure $next = null;

    private bool $observing = false;

    private bool $shutdownRegistered = false;

    /**
     * @param ServiceProviderInterface<ChangeListener> $listeners  only their number counts: this service is created with
     *                                                             the database connection, which {@see PluginServices} needs
     * @param Closure(): ChangeDispatcher              $dispatcher delivers at the end of PHP what is left then
     * @param (Closure(): ChangeSink)|null             $sink       the webhooks and the search ({@see ChangeSinks})
     * @param bool                                     $sinkUsable false if it must not be created
     */
    public function __construct(
        ServiceProviderInterface $listeners,
        private readonly OriginStack $origins,
        private readonly Closure $dispatcher,
        private readonly ?Closure $sink = null,
        private readonly bool $sinkUsable = true,
    ) {
        $this->active = $listeners->getProvidedServices() !== [];
    }

    /**
     * Whether somebody may want to hear of changes. Asked when the connection is created and cannot be used yet; whether
     * a sink is in use shows with the first change.
     */
    public function mayBeActive(): bool
    {
        return $this->active || ($this->sink !== null && $this->sinkUsable);
    }

    /**
     * False if nobody wants to hear of changes.
     */
    public function isActive(): bool
    {
        return $this->active || $this->hasSink();
    }

    /**
     * The connection reports its transactions from now on. Without it (a shop with another connection class) changes
     * count at once.
     */
    public function observe(): void
    {
        $this->observing = true;
    }

    /**
     * @param array<int|string> $ids
     * @param list<string>      $fields empty if not known
     */
    public function record(ChangedEntity $entity, ChangeType $type, array $ids, array $fields = [], ?StatusChange $status = null): void
    {
        if ($ids === [] || !$this->isActive()) {
            return;
        }
        $origin = $this->origins->current();
        $names = $fields === [] ? null : array_fill_keys($fields, true);
        $set = $this->level > 0 ? $this->levels[$this->level] ??= new ChangeSet() : new ChangeSet();
        foreach ($ids as $id) {
            if ((int) $id > 0) {
                $set->add($entity, $type, (int) $id, $names, $origin, $status);
            }
        }
        if ($this->level === 0) {
            $this->write($set);
            $this->accept($set);
        }
    }

    /**
     * Runs $record right after the next transaction has begun, so that what it reports belongs to that transaction.
     * Another call before that replaces it.
     *
     * @param Closure(): void $record
     */
    public function forNextLevel(Closure $record): void
    {
        if (!$this->isActive()) {
            return;
        }
        if (!$this->observing) {
            $record();

            return;
        }
        $this->next = $record;
    }

    /**
     * Forgets the call of {@see self::forNextLevel()}: a flush() without changes begins no transaction.
     */
    public function noNextLevel(): void
    {
        $this->next = null;
    }

    /**
     * Holds back all changes until $work ends, also after an exception, so that they arrive together.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function group(callable $work): mixed
    {
        ++$this->groups;
        try {
            return $work();
        } finally {
            if (--$this->groups === 0 && $this->grouped !== null) {
                $set = $this->grouped;
                $this->grouped = null;
                $this->write($set);
                $this->accept($set);
            }
        }
    }

    /**
     * Takes out the changes that count, null if there are none.
     *
     * @param bool $all also those of an unfinished group, because PHP ends
     */
    public function take(bool $all = false): ?ChangeSet
    {
        if ($all && $this->grouped !== null) {
            $this->groups = 0;
            $this->write($this->grouped);
            $this->accepted ??= new ChangeSet();
            $this->accepted->append($this->grouped);
            $this->grouped = null;
        }
        $set = $this->accepted;
        $this->accepted = null;

        return $set;
    }

    public function transactionBegan(int $level): void
    {
        $this->level = $level;
        unset($this->levels[$level]);
        if ($this->next !== null) {
            $record = $this->next;
            $this->next = null;
            $record();
        }
    }

    /**
     * If writing to a sink fails, the level stays open: the caller rolls it back.
     */
    public function transactionCommitting(int $level): void
    {
        if ($level === 1 && isset($this->levels[1])) {
            $this->write($this->levels[1]);
        }
        $this->committing = $this->levels[$level] ?? null;
        $this->committingLevel = $level;
        $this->drop($level);
    }

    public function transactionCommitted(): void
    {
        $set = $this->committing;
        $this->committing = null;
        if ($set === null) {
            return;
        }
        $outer = $this->committingLevel - 1;
        if ($outer < 1) {
            $this->accept($set);
        } elseif (isset($this->levels[$outer])) {
            $this->levels[$outer]->append($set);
        } else {
            $this->levels[$outer] = $set;
        }
    }

    public function transactionLost(int $level): void
    {
        $this->committing = null;
        $this->next = null;
        $this->drop($level);
    }

    private function drop(int $level): void
    {
        foreach (array_keys($this->levels) as $key) {
            if ($key >= $level) {
                unset($this->levels[$key]);
            }
        }
        $this->level = max(0, $level - 1);
    }

    private function hasSink(): bool
    {
        return $this->sink !== null && $this->sinkUsable && ($this->sink)()->isActive();
    }

    /**
     * Changes of a group follow together at its end.
     */
    private function write(ChangeSet $set): void
    {
        if ($this->groups === 0 && $this->sink !== null && !$set->isEmpty() && $this->hasSink()) {
            ($this->sink)()->write(clone $set);
        }
    }

    private function accept(ChangeSet $set): void
    {
        if ($set->isEmpty()) {
            return;
        }
        if ($this->groups > 0) {
            $this->grouped ??= new ChangeSet();
            $this->grouped->append($set);
        } elseif (!$this->active) {
            // Only the sinks wanted to know
            return;
        } else {
            $this->accepted ??= new ChangeSet();
            $this->accepted->append($set);
        }
        if (!$this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            // Normally everything is delivered by then. Payment plugins, for example, end a request with "exit"
            register_shutdown_function(function (): void {
                if ($this->accepted !== null || $this->grouped !== null || ($this->dispatcher)()->isRunning()) {
                    // After the shutdown functions of others, which may still send output
                    register_shutdown_function(fn () => ($this->dispatcher)()->deliverAtShutdown());
                }
            });
        }
    }
}
