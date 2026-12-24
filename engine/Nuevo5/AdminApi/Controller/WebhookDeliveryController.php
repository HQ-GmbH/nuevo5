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

namespace Nuevo5\AdminApi\Controller;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Webhook\WebhookDeliveries;
use Nuevo5\AdminApi\Webhook\Webhooks;
use Symfony\Component\HttpFoundation\Request;

/**
 * Log of the webhooks: messages that wait, were accepted or failed, and sending them again (docs/backend/webhooks.md).
 */
final class WebhookDeliveryController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly WebhookDeliveries $deliveries,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'd.id', ListColumn::TYPE_INTEGER),
            new ListColumn('webhookId', 'd.webhook_id', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('webhook', 'w.name', sortable: false, searchable: true),
            new ListColumn('type', 'e.type', sortable: false, searchable: true),
            new ListColumn('messageId', 'd.message_id', sortable: false, searchable: true),
            new ListColumn('status', 'd.status', sortable: false),
            new ListColumn('attempts', 'd.attempts', ListColumn::TYPE_INTEGER, slowSort: true),
            new ListColumn('responseStatus', 'd.response_status', ListColumn::TYPE_INTEGER, slowSort: true),
            new ListColumn('error', 'd.error', sortable: false),
            new ListColumn('createdAt', 'd.created_at', ListColumn::TYPE_DATETIME),
            new ListColumn('finishedAt', 'd.finished_at', ListColumn::TYPE_DATETIME, slowSort: true),
        ], '-createdAt', 'd.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/webhook-deliveries/schema', methods: ['GET'], name: 'webhook_deliveries.schema', acl: 'webhooks:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/webhook-deliveries', methods: ['GET'], name: 'webhook_deliveries.list', acl: 'webhooks:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('webhook-protokoll', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('d.id', 'd.webhook_id', 'w.name', 'e.type', 'e.payload', 'd.message_id', 'd.status', 'd.attempts', 'd.next_attempt_at', 'd.response_status', 'd.duration_ms', 'd.error', 'd.created_at', 'd.finished_at')
            ->from('s_nuevo5_webhook_delivery', 'd')
            ->innerJoin('d', 's_nuevo5_webhook', 'w', 'w.id = d.webhook_id')
            ->innerJoin('d', 's_nuevo5_webhook_event', 'e', 'e.id = d.event_id');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(self::entry(...), $rows), $total, $query, $rows);
    }

    /**
     * @return array{count: int}
     */
    #[AdminRoute(path: '/webhook-deliveries/resend', methods: ['POST'], name: 'webhook_deliveries.resend', acl: 'webhooks:update')]
    public function resend(Request $request, AdminApiContext $context): array
    {
        WebhookController::requireSession($context);

        return ['count' => $this->deliveries->resend(JsonBody::ids(JsonBody::decode($request), WebhookDeliveries::MAX_RESEND), new DateTimeImmutable())];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function entry(array $row): array
    {
        $payload = json_decode((string) $row['payload'], true);
        $data = \is_array($payload) && \is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $open = $row['status'] === WebhookDeliveries::OPEN;

        return [
            'id' => (int) $row['id'],
            'webhookId' => (int) $row['webhook_id'],
            'webhook' => (string) $row['name'],
            'type' => (string) $row['type'],
            'recordIds' => \is_array($data['ids'] ?? null) ? array_values($data['ids']) : [],
            'fields' => \is_array($data['fields'] ?? null) ? array_values($data['fields']) : [],
            'messageId' => $row['message_id'] !== null ? (string) $row['message_id'] : null,
            'status' => (string) $row['status'],
            'attempts' => (int) $row['attempts'],
            'nextAttemptAt' => $open ? Webhooks::time($row['next_attempt_at']) : null,
            'responseStatus' => $row['response_status'] !== null ? (int) $row['response_status'] : null,
            'durationMs' => $row['duration_ms'] !== null ? (int) $row['duration_ms'] : null,
            'error' => $row['error'] !== null ? (string) $row['error'] : null,
            'createdAt' => Webhooks::time($row['created_at']),
            'finishedAt' => Webhooks::time($row['finished_at']),
        ];
    }
}
