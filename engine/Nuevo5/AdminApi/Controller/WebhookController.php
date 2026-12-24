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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Nuevo5\AdminApi\Webhook\WebhookOutbox;
use Nuevo5\AdminApi\Webhook\Webhooks;
use Nuevo5\AdminApi\Webhook\WebhookSender;
use Nuevo5\AdminApi\Webhook\WebhookSettings;
use Nuevo5\AdminApi\Webhook\WebhookTypes;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Webhooks: receivers of saved changes and the switch for all of them (docs/backend/webhooks.md). Privileges of the
 * resource "webhooks".
 *
 * An access token may read, but change nothing: whoever has got hold of one must not be able to send the changes of the
 * shop to an address of their own.
 */
final class WebhookController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly Webhooks $webhooks,
        private readonly WebhookSettings $settings,
        private readonly WebhookSender $sender,
        private readonly WebhookOutbox $outbox,
        private readonly PasswordConfirmation $password,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'w.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'w.name', searchable: true),
            new ListColumn('active', 'w.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('disabledReason', 'w.disabled_reason', sortable: false),
            new ListColumn('failures', 'w.failures', ListColumn::TYPE_INTEGER),
            new ListColumn('failingSince', 'w.failing_since', ListColumn::TYPE_DATETIME),
            new ListColumn('createdAt', 'w.created_at', ListColumn::TYPE_DATETIME),
            new ListColumn('changedAt', 'w.changed_at', ListColumn::TYPE_DATETIME),
        ], 'name', 'w.id');
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/webhooks', methods: ['GET'], name: 'webhooks.list', acl: 'webhooks:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('webhooks', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('w.id', 'w.name', 'w.url', 'w.events', 'w.ignore_token_id', 'w.active', 'w.disabled_reason', 'w.failures', 'w.failing_since', 'w.paused_until', 'w.created_at', 'w.changed_at')
            ->from('s_nuevo5_webhook', 'w');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result($this->webhooks->entries($rows), $total, $query, $rows);
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/webhooks/schema', methods: ['GET'], name: 'webhooks.schema', acl: 'webhooks:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array{type: string, entity: string, label: string}>}
     */
    #[AdminRoute(path: '/webhooks/event-types', methods: ['GET'], name: 'webhooks.event_types', acl: 'webhooks:read')]
    public function eventTypes(Request $request, AdminApiContext $context): array
    {
        return ['data' => WebhookTypes::describe(DashboardController::language($context))];
    }

    /**
     * @return array{enabled: bool, allowed: bool, changed: string}
     */
    #[AdminRoute(path: '/webhooks/settings', methods: ['GET'], name: 'webhooks.settings', acl: 'webhooks:read')]
    public function settings(Request $request, AdminApiContext $context): array
    {
        return $this->settings->load();
    }

    /**
     * Switching on needs the confirmed password, switching off does not.
     *
     * @return array{enabled: bool, allowed: bool, changed: string}
     */
    #[AdminRoute(path: '/webhooks/settings', methods: ['PUT'], name: 'webhooks.update_settings', acl: 'webhooks:update')]
    public function updateSettings(Request $request, AdminApiContext $context): array
    {
        self::requireSession($context);
        $body = JsonBody::decode($request);
        if (($body['enabled'] ?? null) !== false) {
            $this->password->require($context);
        }
        $this->settings->save($body);
        $this->outbox->reset();

        return $this->settings->load();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/webhooks/{id}', methods: ['GET'], name: 'webhooks.detail', acl: 'webhooks:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->webhooks->detail(self::id($request));
    }

    /**
     * The answer is the only one with the secret. The password is asked for only once the fields are valid.
     */
    #[AdminRoute(path: '/webhooks', methods: ['POST'], name: 'webhooks.create', acl: 'webhooks:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        self::requireSession($context);

        return ResponseFactory::json($this->webhooks->create(JsonBody::decode($request), fn () => $this->password->require($context)), 201);
    }

    /**
     * A new address needs the confirmed password.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/webhooks/{id}', methods: ['PUT'], name: 'webhooks.update', acl: 'webhooks:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        self::requireSession($context);
        $this->webhooks->update(self::id($request), JsonBody::decode($request), fn () => $this->password->require($context));

        return $this->webhooks->detail(self::id($request));
    }

    #[AdminRoute(path: '/webhooks/{id}', methods: ['DELETE'], name: 'webhooks.delete', acl: 'webhooks:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        self::requireSession($context);
        $this->webhooks->delete(self::id($request));

        return ResponseFactory::noContent();
    }

    /**
     * @return array{secret: string, previousSecretUntil: string|null}
     */
    #[AdminRoute(path: '/webhooks/{id}/secret', methods: ['POST'], name: 'webhooks.renew_secret', acl: 'webhooks:update', requirements: self::ID)]
    public function renewSecret(Request $request, AdminApiContext $context): array
    {
        $this->password->require($context);

        return $this->webhooks->renewSecret(self::id($request));
    }

    /**
     * @return array{delivered: bool, status: int|null, durationMs: int, error: string|null}
     */
    #[AdminRoute(path: '/webhooks/{id}/test', methods: ['POST'], name: 'webhooks.test', acl: 'webhooks:update', requirements: self::ID)]
    public function test(Request $request, AdminApiContext $context): array
    {
        self::requireSession($context);
        if (!$this->settings->isOn()) {
            throw new ProblemException(409, 'Conflict', 'Webhooks are switched off in this shop.', extensions: ['code' => 'off']);
        }

        return $this->sender->test(self::id($request)) ?? throw ProblemException::notFound('No webhook with this id.');
    }

    /**
     * @internal also for the messages
     */
    public static function requireSession(AdminApiContext $context): void
    {
        if ($context->getIntegrationTokenId() !== null) {
            throw new ProblemException(403, 'Forbidden', 'Webhooks can only be changed by signed-in users, not with an access token.', extensions: ['code' => 'session_required']);
        }
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }
}
