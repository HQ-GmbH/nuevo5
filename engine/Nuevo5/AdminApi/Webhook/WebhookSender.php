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

use Closure;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

/**
 * Sends messages and notes what came of them: repetition, pause, switching off (docs/backend/webhooks.md).
 */
final class WebhookSender
{
    /**
     * @param (Closure(): DateTimeImmutable)|null $clock for tests
     */
    public function __construct(
        private readonly Webhooks $webhooks,
        private readonly WebhookDeliveries $deliveries,
        private readonly WebhookClient $client,
        private readonly LoggerInterface $logger,
        private readonly ?Closure $clock = null,
    ) {
    }

    public function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable();
    }

    /**
     * Sends the next message of a webhook. Only one process at a time may do so for the same webhook.
     *
     * @return bool false if there was nothing to send
     */
    public function sendNext(int $webhookId): bool
    {
        $now = $this->now();
        $webhook = $this->webhooks->forSending($webhookId, $now);
        $message = $webhook !== null ? $this->deliveries->next($webhookId, $now) : null;
        if ($webhook === null || $message === null) {
            return false;
        }
        $result = $this->client->send($webhook['url'], $message['id'], $message['body'], $webhook['secrets']);
        $now = $this->now();
        $this->deliveries->finish($message, $result, $now);
        if ($result->error === null) {
            $this->webhooks->succeeded($webhookId);

            return true;
        }
        $reason = $this->webhooks->failed($webhookId, $result, $now);
        if ($reason !== null) {
            $this->logger->error('Webhooks: a webhook was switched off, its receiver does not accept messages any more.', ['webhook' => $webhookId, 'reason' => $reason, 'error' => $result->error, 'status' => $result->status]);
        }

        return true;
    }

    /**
     * Sends a test message at once, also to a webhook that is off. It changes nothing about the state of the webhook.
     *
     * @return array{delivered: bool, status: int|null, durationMs: int, error: string|null}|null null without such a webhook
     */
    public function test(int $webhookId): ?array
    {
        $now = $this->now();
        $webhook = $this->webhooks->forSending($webhookId, $now, true);
        if ($webhook === null) {
            return $this->webhooks->exists($webhookId) ? ['delivered' => false, 'status' => null, 'durationMs' => 0, 'error' => 'secret'] : null;
        }
        $id = WebhookDeliveries::newId();
        $payload = ['time' => $now->format(\DATE_ATOM), 'data' => ['entity' => 'webhook', 'ids' => [$webhookId], 'fields' => []], 'origin' => ['kind' => 'user']];
        $result = $this->client->send($webhook['url'], $id, WebhookDeliveries::body($id, WebhookTypes::TEST, $payload), $webhook['secrets']);
        $this->deliveries->noteTest($webhookId, $id, $payload, $result, $this->now());

        return ['delivered' => $result->error === null, 'status' => $result->status, 'durationMs' => $result->milliseconds, 'error' => $result->error];
    }
}
