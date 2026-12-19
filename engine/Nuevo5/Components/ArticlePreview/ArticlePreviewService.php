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

namespace Nuevo5\Components\ArticlePreview;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\User\Role;
use Shopware_Components_Acl;

/**
 * Preview of an article in the shop (step C3c10, docs/BACKEND-ARCHITEKTUR.md), like "Preview" of the Ext JS article
 * module, but through a one-time link as "Log in as customer" (C3a8) instead of the backend session.
 *
 * The Admin API issues the link token; the shop redeems it ({@see \Nuevo5\Frontend\ArticlePreviewController}). A token
 * is "nv5ap_" followed by 43 characters (32 random bytes, base64url). Only its SHA-256 hash is stored, in s_core_optin
 * with the type {@see self::OPTIN_TYPE}, together with the backend user, the article and the shop. It expires after
 * {@see self::TTL} seconds and is deleted at the first attempt to redeem it, valid or not. The link grants nothing but
 * showing this article in this shop once, also if it is inactive; it signs nobody in.
 */
class ArticlePreviewService
{
    public const TTL = 60;
    public const OPTIN_TYPE = 'nuevo5ArticlePreview';
    public const TOKEN_PREFIX = 'nv5ap_';
    public const ACL_RESOURCE = 'article';
    public const ACL_PRIVILEGE = 'read';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Shopware_Components_Acl $acl,
        private readonly LoggerInterface $logger,
    ) {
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
     * Whether the article exists and is active; null for an unknown article.
     */
    public function isActive(int $articleId): ?bool
    {
        $active = $this->connection->fetchOne('SELECT active FROM s_articles WHERE id = ?', [$articleId]);

        return $active === false ? null : (int) $active === 1;
    }

    /**
     * Whether the backend user is active and his role (enabled) has the privilege article/read.
     */
    public function isAllowed(int $backendUserId): bool
    {
        $row = $this->connection->fetchAssociative('SELECT active, roleID FROM s_core_auth WHERE id = ?', [$backendUserId]);
        if ($row === false || (int) $row['active'] !== 1) {
            return false;
        }
        $role = $this->models->find(Role::class, (int) $row['roleID']);
        if (!$role instanceof Role || !$role->getEnabled() || !$this->acl->hasRole($role) || !$this->acl->has(self::ACL_RESOURCE)) {
            return false;
        }

        return $this->acl->isAllowed($role, self::ACL_RESOURCE, self::ACL_PRIVILEGE);
    }

    /**
     * Stores a new one-time token for the backend user, the article and the shop and returns it.
     */
    public function issue(int $backendUserId, int $articleId, int $shopId): string
    {
        // Expired tokens of earlier calls are removed here; redeemed ones are deleted when used
        $this->connection->executeStatement('DELETE FROM s_core_optin WHERE type = ? AND datum < NOW()', [self::OPTIN_TYPE]);

        $token = self::TOKEN_PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->connection->executeStatement(
            'INSERT INTO s_core_optin (type, datum, hash, data) VALUES (:type, NOW() + INTERVAL ' . self::TTL . ' SECOND, :hash, :data)',
            [
                'type' => self::OPTIN_TYPE,
                'hash' => self::hash($token),
                'data' => json_encode(['userId' => $backendUserId, 'articleId' => $articleId, 'shopId' => $shopId], JSON_THROW_ON_ERROR),
            ]
        );
        $this->logger->info('Article preview: link issued', ['backendUserId' => $backendUserId, 'articleId' => $articleId, 'shopId' => $shopId]);

        return $token;
    }

    /**
     * Redeems a token. The token is deleted at the first attempt, so it works once at most, even if the attempt
     * fails (expired, other article, other shop).
     *
     * @throws ArticlePreviewException with the reason if the token cannot be used
     *
     * @return array{userId: int, articleId: int, shopId: int}
     */
    public function redeem(string $token, int $articleId, int $shopId): array
    {
        if (!self::looksLikeToken($token)) {
            throw new ArticlePreviewException(ArticlePreviewException::UNKNOWN);
        }

        $row = $this->connection->fetchAssociative(
            'SELECT id, data, (datum >= NOW()) AS valid FROM s_core_optin WHERE type = ? AND hash = ?',
            [self::OPTIN_TYPE, self::hash($token)]
        );
        if ($row === false) {
            throw new ArticlePreviewException(ArticlePreviewException::UNKNOWN);
        }

        // Only the request that deletes the row may use it (two requests with the same token at the same time)
        if ($this->connection->executeStatement('DELETE FROM s_core_optin WHERE id = ?', [(int) $row['id']]) !== 1) {
            throw new ArticlePreviewException(ArticlePreviewException::UNKNOWN);
        }

        $data = json_decode((string) $row['data'], true);
        if (!\is_array($data) || !\is_int($data['userId'] ?? null) || !\is_int($data['articleId'] ?? null) || !\is_int($data['shopId'] ?? null)) {
            throw new ArticlePreviewException(ArticlePreviewException::UNKNOWN);
        }
        $grant = ['userId' => $data['userId'], 'articleId' => $data['articleId'], 'shopId' => $data['shopId']];

        if ((int) $row['valid'] !== 1) {
            throw new ArticlePreviewException(ArticlePreviewException::EXPIRED, $grant);
        }
        if ($grant['articleId'] !== $articleId) {
            throw new ArticlePreviewException(ArticlePreviewException::OTHER_ARTICLE, $grant);
        }
        if ($grant['shopId'] !== $shopId) {
            throw new ArticlePreviewException(ArticlePreviewException::OTHER_SHOP, $grant);
        }

        return $grant;
    }

    /**
     * Writes a step to the core log: backend user, article, shop; never the token.
     *
     * @param array{userId: int, articleId: int, shopId: int}|null $grant
     */
    public function log(string $event, ?array $grant, int $shopId): void
    {
        $this->logger->info('Article preview: ' . $event, [
            'backendUserId' => $grant['userId'] ?? null,
            'articleId' => $grant['articleId'] ?? null,
            'shopId' => $shopId,
        ]);
    }
}
