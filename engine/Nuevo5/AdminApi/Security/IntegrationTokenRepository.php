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

namespace Nuevo5\AdminApi\Security;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Connection;

/**
 * Access tokens of integrations (docs/BACKEND-ARCHITEKTUR.md, C1d), table s_nuevo5_admin_api_token.
 *
 * A token is "nv5at_" followed by 43 characters (32 random bytes, base64url). Only its SHA-256 hash is
 * stored; the prefix (first 14 characters) identifies it in lists. Tokens never appear in logs.
 */
final class IntegrationTokenRepository
{
    public const TOKEN_PREFIX = 'nv5at_';

    private const DISPLAY_PREFIX_LENGTH = 14;

    /**
     * last_used_at is written at most once per this many seconds per token
     */
    private const TOUCH_INTERVAL = 60;

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function looksLikeToken(string $token): bool
    {
        return preg_match('/^' . self::TOKEN_PREFIX . '[A-Za-z0-9_-]{43}$/', $token) === 1;
    }

    /**
     * @return array{id: int, token: string}
     */
    public function create(string $name, int $roleId, ?DateTimeInterface $expiresAt, ?int $createdBy): array
    {
        $token = self::TOKEN_PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->connection->executeStatement(
            'INSERT INTO s_nuevo5_admin_api_token (name, token_prefix, token_hash, role_id, created_by, created_at, expires_at)
             VALUES (:name, :prefix, :hash, :role, :createdBy, NOW(), :expiresAt)',
            [
                'name' => $name,
                'prefix' => substr($token, 0, self::DISPLAY_PREFIX_LENGTH),
                'hash' => self::hash($token),
                'role' => $roleId,
                'createdBy' => $createdBy,
                'expiresAt' => $expiresAt?->format('Y-m-d H:i:s'),
            ]
        );

        return ['id' => (int) $this->connection->lastInsertId(), 'token' => $token];
    }

    /**
     * Token that may be used now: known, not revoked, not expired.
     *
     * @return array{id: int, name: string, roleId: int}|null
     */
    public function findUsable(string $token): ?array
    {
        if (!self::looksLikeToken($token)) {
            return null;
        }

        /** @var array<string, mixed>|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT id, name, role_id FROM s_nuevo5_admin_api_token
             WHERE token_hash = :hash AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())',
            ['hash' => self::hash($token)]
        );
        if ($row === false) {
            return null;
        }

        // Only writes when the last use is older than TOUCH_INTERVAL seconds
        $this->connection->executeStatement(
            'UPDATE s_nuevo5_admin_api_token SET last_used_at = NOW()
             WHERE id = :id AND (last_used_at IS NULL OR last_used_at < NOW() - INTERVAL ' . self::TOUCH_INTERVAL . ' SECOND)',
            ['id' => (int) $row['id']]
        );

        return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'roleId' => (int) $row['role_id']];
    }

    /**
     * Token that may be used now by its id, for work in the background that a request with this token started.
     *
     * @return array{id: int, name: string, roleId: int}|null
     */
    public function findUsableById(int $id): ?array
    {
        /** @var array<string, mixed>|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT id, name, role_id FROM s_nuevo5_admin_api_token
             WHERE id = :id AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())',
            ['id' => $id]
        );

        return $row === false ? null : ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'roleId' => (int) $row['role_id']];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT t.id, t.name, t.token_prefix, t.role_id, r.name AS role_name, t.created_by, t.created_at,
                    t.expires_at, t.revoked_at, t.last_used_at
             FROM s_nuevo5_admin_api_token t
             LEFT JOIN s_core_auth_roles r ON r.id = t.role_id
             ORDER BY t.revoked_at IS NOT NULL, t.created_at DESC, t.id DESC'
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'prefix' => (string) $row['token_prefix'],
            'role' => ['id' => (int) $row['role_id'], 'name' => $row['role_name'] !== null ? (string) $row['role_name'] : null],
            'createdBy' => $row['created_by'] !== null ? (int) $row['created_by'] : null,
            'createdAt' => self::date($row['created_at']),
            'expiresAt' => self::date($row['expires_at']),
            'revokedAt' => self::date($row['revoked_at']),
            'lastUsedAt' => self::date($row['last_used_at']),
        ], $rows);
    }

    /**
     * @return bool false if the token does not exist or was already revoked
     */
    public function revoke(int $id): bool
    {
        return $this->connection->executeStatement(
            'UPDATE s_nuevo5_admin_api_token SET revoked_at = NOW() WHERE id = :id AND revoked_at IS NULL',
            ['id' => $id]
        ) > 0;
    }

    private static function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (new DateTimeImmutable((string) $value))->format(DateTimeInterface::ATOM);
    }
}
