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

namespace Nuevo5\AdminApi\Webhook;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\Components\Dbal\ShopLock;

/**
 * Sends webhooks with the background worker. Each webhook is a run that never ends; its id is that of the webhook.
 *
 * A step counts attempts, not successes: otherwise the worker would take a webhook with a broken receiver for a run
 * that stands still.
 */
final class WebhookRuns implements OwnTableRunHandler
{
    public const TYPE = 'webhooks';

    public const LOCK = 'nuevo5_webhook_';

    private const ACTIVE = 'active';

    private const STEP = 10;

    /**
     * No further message begins after this time. With the time limit of a message a step takes about 15 seconds at most,
     * plus the time the system needs to resolve the name, so that a slow receiver does not hold up imports and other runs.
     */
    private const STEP_SECONDS = 5.0;

    /**
     * Pause after an unexpected error, in seconds
     */
    private const PAUSE = 300;

    public function __construct(
        private readonly Connection $connection,
        private readonly WebhookSettings $settings,
        private readonly Webhooks $webhooks,
        private readonly WebhookSender $sender,
    ) {
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return [self::ACTIVE];
    }

    public function workStep(int $runId, string $status): int
    {
        if (!ShopLock::acquire($this->connection, self::LOCK . $runId)) {
            throw self::busy('The webhook is being sent by another process.');
        }
        try {
            $deadline = microtime(true) + self::STEP_SECONDS;
            for ($sent = 0; $sent < self::STEP && microtime(true) < $deadline && $this->sender->sendNext($runId); ++$sent) {
            }
        } finally {
            ShopLock::release($this->connection, self::LOCK . $runId);
        }
        if ($sent === 0) {
            throw self::busy('Nothing to send at the moment.');
        }

        return $sent;
    }

    public function pendingRuns(int $limit): array
    {
        if (!$this->settings->isOn()) {
            return [];
        }

        return array_map(
            static fn (mixed $id): array => ['id' => (int) $id, 'status' => self::ACTIVE],
            $this->connection->fetchFirstColumn('SELECT w.id FROM s_nuevo5_webhook w WHERE ' . WebhookDeliveries::due() . ' ORDER BY w.id LIMIT ' . max(1, $limit), ['now' => $this->now()])
        );
    }

    public function pendingCount(): int
    {
        return $this->settings->isOn() ? (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_webhook w WHERE ' . WebhookDeliveries::due(), ['now' => $this->now()]) : 0;
    }

    public function runStatus(int $runId): ?string
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_nuevo5_webhook WHERE id = ?', [$runId]) !== false ? self::ACTIVE : null;
    }

    /**
     * Only a pause: the next changes are as important as before.
     */
    public function stopRun(int $runId, string $reason): void
    {
        $this->webhooks->pause($runId, self::PAUSE, $this->sender->now());
    }

    private function now(): string
    {
        return $this->sender->now()->format('Y-m-d H:i:s');
    }

    private static function busy(string $detail): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => 'busy']);
    }
}
