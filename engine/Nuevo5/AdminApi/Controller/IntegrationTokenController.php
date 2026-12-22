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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AccessActor;
use Nuevo5\AdminApi\Security\AccessGuard;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Access tokens of integrations (C1d): list, create, revoke.
 *
 * Privileges of the user management ("usermanager"), because a token acts with the privileges of a role
 * just like a user. Only signed-in users with a session may manage tokens; a token cannot create or revoke
 * tokens, so a leaked token cannot make itself permanent.
 *
 * Creating needs the confirmed password and all rights of the role: a token must not have more rights than its
 * creator. Revoking works without both, so that it is quick in an emergency.
 */
final class IntegrationTokenController
{
    /**
     * Longest validity: about two years
     */
    private const MAX_DAYS = 731;

    public function __construct(
        private readonly IntegrationTokenRepository $tokens,
        private readonly Connection $connection,
        private readonly AccessGuard $guard,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/integration-tokens', methods: ['GET'], name: 'integration_tokens.list', acl: 'usermanager:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        self::requireSession($context);

        return ['items' => $this->tokens->list()];
    }

    #[AdminRoute(path: '/integration-tokens', methods: ['POST'], name: 'integration_tokens.create', acl: 'usermanager:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        self::requireSession($context);
        $body = JsonBody::decode($request);
        $name = trim(JsonBody::string($body, 'name', 100));
        if ($name === '') {
            throw ProblemException::badRequest('"name" must not be empty.');
        }
        $roleId = $body['roleId'] ?? null;
        $expiresAt = self::expiresAt($body['expiresAt'] ?? null);

        $created = $this->guard->change($context, function (AccessActor $actor) use ($name, $roleId, $expiresAt): array {
            if (!\is_int($roleId) || $this->connection->fetchOne('SELECT id FROM s_core_auth_roles WHERE id = ? AND enabled = 1', [$roleId]) === false) {
                throw ProblemException::badRequest('"roleId" must be the id of an active role.');
            }
            $actor->assertCovers($roleId);

            return $this->tokens->create($name, $roleId, $expiresAt, $actor->userId);
        });

        return ResponseFactory::json([
            'id' => $created['id'],
            'token' => $created['token'],
            'expiresAt' => $expiresAt?->format(DATE_ATOM),
        ], 201);
    }

    #[AdminRoute(path: '/integration-tokens/{id}', methods: ['DELETE'], name: 'integration_tokens.revoke', acl: 'usermanager:delete')]
    public function revoke(Request $request, AdminApiContext $context): Response
    {
        self::requireSession($context);
        $id = (string) $request->attributes->get('id');
        if (!ctype_digit($id) || !$this->tokens->revoke((int) $id)) {
            throw ProblemException::notFound('No active access token with this id.');
        }

        return ResponseFactory::noContent();
    }

    private static function requireSession(AdminApiContext $context): void
    {
        if ($context->getIntegrationTokenId() !== null) {
            throw ProblemException::forbidden('Access tokens can only be managed by signed-in users, not with an access token.');
        }
    }

    private static function expiresAt(mixed $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        if (!\is_string($value)) {
            throw ProblemException::badRequest('"expiresAt" must be a date (YYYY-MM-DD) or null.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw ProblemException::badRequest('"expiresAt" must be a date (YYYY-MM-DD) or null.');
        }
        $today = new DateTimeImmutable('today');
        if ($date <= $today || $date > $today->modify('+' . self::MAX_DAYS . ' days')) {
            throw ProblemException::badRequest('"expiresAt" must be in the future and at most ' . self::MAX_DAYS . ' days ahead.');
        }

        // Valid up to and including this day
        return $date->setTime(23, 59, 59);
    }
}
