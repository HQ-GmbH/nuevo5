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

namespace Nuevo5\Components\CustomerLogin;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Privacy\IpAnonymizerInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Models\User\Role;
use Shopware_Components_Acl;
use Symfony\Component\HttpFoundation\Request;

/**
 * "Log in as customer" (step C3a8, docs/BACKEND-ARCHITEKTUR.md): a backend user with the privilege
 * customer/perform_order opens the shop signed in as a customer, like "Perform order" of the Ext JS backend.
 *
 * The Admin API issues a one-time link token; the shop redeems it ({@see \Nuevo5\Frontend\LoginAsCustomerController}).
 * A token is "nv5cl_" followed by 43 characters (32 random bytes, base64url). Only its SHA-256 hash is stored, in
 * s_core_optin with the type {@see self::OPTIN_TYPE}, together with the backend user, the customer and the shop.
 * It expires after {@see self::TTL} seconds and is deleted at the first attempt to redeem it, valid or not.
 * The password of the customer is neither read nor changed.
 *
 * Every step is written to the backend log (s_core_log, "Log" module) and the core log: backend user, customer,
 * shop, time. Tokens never appear in logs.
 */
class LoginAsCustomerService
{
    public const TTL = 60;
    public const OPTIN_TYPE = 'nuevo5LoginAsCustomer';
    public const TOKEN_PREFIX = 'nv5cl_';
    public const ACL_RESOURCE = 'customer';
    public const ACL_PRIVILEGE = 'perform_order';

    private const LOG_KEY = 'Login as customer';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Shopware_Components_Acl $acl,
        private readonly IpAnonymizerInterface $ipAnonymizer,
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
     * Customer data needed for the sign-in, without the password. Null for an unknown customer.
     *
     * @return array{id: int, number: string, email: string, active: bool, locked: bool, languageShopId: int, passwordChangeDate: string}|null
     */
    public function findCustomer(int $customerId): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, customernumber, email, active, language, password_change_date,
                    (lockeduntil IS NOT NULL AND lockeduntil > NOW()) AS locked
             FROM s_user WHERE id = ?',
            [$customerId]
        );
        if ($row === false) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'number' => (string) $row['customernumber'],
            'email' => (string) $row['email'],
            'active' => (int) $row['active'] === 1,
            'locked' => (int) $row['locked'] === 1,
            'languageShopId' => (int) $row['language'],
            'passwordChangeDate' => (string) $row['password_change_date'],
        ];
    }

    /**
     * Whether the backend user is active and his role (enabled) has the privilege customer/perform_order.
     */
    public function isAllowed(int $backendUserId): bool
    {
        $row = $this->connection->fetchAssociative(
            'SELECT a.active, a.roleID FROM s_core_auth a WHERE a.id = ?',
            [$backendUserId]
        );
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
     * Stores a new one-time token for the backend user, the customer and the shop and returns it.
     */
    public function issue(int $backendUserId, int $customerId, int $shopId): string
    {
        // Expired tokens of earlier calls are removed here; redeemed ones are deleted when used
        $this->connection->executeStatement('DELETE FROM s_core_optin WHERE type = ? AND datum < NOW()', [self::OPTIN_TYPE]);

        $token = self::TOKEN_PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->connection->executeStatement(
            'INSERT INTO s_core_optin (type, datum, hash, data) VALUES (:type, NOW() + INTERVAL ' . self::TTL . ' SECOND, :hash, :data)',
            [
                'type' => self::OPTIN_TYPE,
                'hash' => self::hash($token),
                'data' => json_encode(['userId' => $backendUserId, 'customerId' => $customerId, 'shopId' => $shopId], JSON_THROW_ON_ERROR),
            ]
        );

        return $token;
    }

    /**
     * Base URL of the shop or language shop without trailing slash; the host of the request if the shop has none.
     */
    public static function shopUrl(Shop $shop, Request $request): string
    {
        $host = (string) $shop->getHost();
        $origin = $host !== ''
            ? ($shop->getSecure() ? 'https://' : 'http://') . $host
            : $request->getSchemeAndHttpHost();

        return $origin . rtrim((string) $shop->getBaseUrl(), '/');
    }

    /**
     * Issues a token, logs it and returns the address in the shop that redeems it.
     */
    public function issueLink(int $backendUserId, int $customerId, Shop $shop, Request $request): string
    {
        $shopId = (int) $shop->getId();
        $token = $this->issue($backendUserId, $customerId, $shopId);
        $this->log('link issued', $backendUserId, $customerId, $shopId, $request);

        return self::shopUrl($shop, $request) . '/loginascustomer?' . http_build_query(['customerId' => $customerId, 'token' => $token]);
    }

    /**
     * Redeems a token. The token is deleted at the first attempt, so it works once at most, even if the attempt
     * fails (expired, other customer, other shop).
     *
     * @throws LoginAsCustomerException with the reason if the token cannot be used
     *
     * @return array{userId: int, customerId: int, shopId: int}
     */
    public function redeem(string $token, int $customerId, int $shopId): array
    {
        if (!self::looksLikeToken($token)) {
            throw new LoginAsCustomerException(LoginAsCustomerException::UNKNOWN);
        }

        $row = $this->connection->fetchAssociative(
            'SELECT id, data, (datum >= NOW()) AS valid FROM s_core_optin WHERE type = ? AND hash = ?',
            [self::OPTIN_TYPE, self::hash($token)]
        );
        if ($row === false) {
            throw new LoginAsCustomerException(LoginAsCustomerException::UNKNOWN);
        }

        // Only the request that deletes the row may use it (two requests with the same token at the same time)
        if ($this->connection->executeStatement('DELETE FROM s_core_optin WHERE id = ?', [(int) $row['id']]) !== 1) {
            throw new LoginAsCustomerException(LoginAsCustomerException::UNKNOWN);
        }

        $data = json_decode((string) $row['data'], true);
        if (!\is_array($data) || !\is_int($data['userId'] ?? null) || !\is_int($data['customerId'] ?? null) || !\is_int($data['shopId'] ?? null)) {
            throw new LoginAsCustomerException(LoginAsCustomerException::UNKNOWN);
        }
        $grant = ['userId' => $data['userId'], 'customerId' => $data['customerId'], 'shopId' => $data['shopId']];

        if ((int) $row['valid'] !== 1) {
            throw new LoginAsCustomerException(LoginAsCustomerException::EXPIRED, $grant);
        }
        if ($grant['customerId'] !== $customerId) {
            throw new LoginAsCustomerException(LoginAsCustomerException::OTHER_CUSTOMER, $grant);
        }
        if ($grant['shopId'] !== $shopId) {
            throw new LoginAsCustomerException(LoginAsCustomerException::OTHER_SHOP, $grant);
        }

        return $grant;
    }

    /**
     * Writes a step to the backend log and the core log: who (backend user), which customer, which shop, when.
     *
     * @param string $event e.g. "link issued", "signed in", "rejected: expired"
     */
    public function log(string $event, ?int $backendUserId, ?int $customerId, ?int $shopId, ?Request $request): void
    {
        $user = null;
        if ($backendUserId !== null) {
            $user = $this->connection->fetchAssociative('SELECT username, name FROM s_core_auth WHERE id = ?', [$backendUserId]) ?: null;
        }
        $customerNumber = $customerId !== null ? $this->connection->fetchOne('SELECT customernumber FROM s_user WHERE id = ?', [$customerId]) : false;

        $text = sprintf(
            '%s: customer %s%s, shop %s, backend user %s',
            $event,
            $customerId ?? '-',
            \is_string($customerNumber) && $customerNumber !== '' ? ' (' . $customerNumber . ')' : '',
            $shopId ?? '-',
            $backendUserId !== null ? $backendUserId . ($user !== null ? ' (' . $user['username'] . ')' : '') : '-'
        );

        $context = ['backendUserId' => $backendUserId, 'customerId' => $customerId, 'shopId' => $shopId];
        $this->logger->notice('Login as customer: ' . $event, $context);

        $ip = $request?->getClientIp();
        $this->connection->insert('s_core_log', [
            'type' => 'backend',
            '`key`' => self::LOG_KEY,
            'text' => $text,
            'date' => date('Y-m-d H:i:s'),
            'user' => $user !== null ? (string) ($user['name'] ?: $user['username']) : '',
            'ip_address' => $ip !== null ? $this->ipAnonymizer->anonymize($ip) : '',
            'user_agent' => mb_substr((string) ($request?->headers->get('User-Agent') ?? ''), 0, 255),
            'value4' => '',
        ]);
    }
}
