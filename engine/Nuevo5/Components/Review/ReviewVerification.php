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

namespace Nuevo5\Components\Review;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nuevo5\Components\Security\InstallationSecret;
use Psr\Log\LoggerInterface;
use Shopware_Components_Config;

/**
 * Verified purchases for product reviews (docs/ROADMAP.md, phase R8b, section 5b (3) UWG).
 *
 * A review is marked as "verified purchase" if
 * - a logged-in customer has an order of the article (any variant) that is neither cancelled nor aborted, or
 * - it is written via the link of the rating reminder mail (sARTICLECOMMENT), which carries a signed, one-time token
 *   bound to an order and an article (also for guest orders).
 *
 * The order is always determined on the server: from the customer of the session or from the signed token, never
 * from request parameters. Existing reviews are not matched (decision of 2026-12-18).
 *
 * Which orders count as a purchase: every order with an order number except status -1 (aborted, e.g. payment not
 * completed) and 4 (cancelled/rejected), and only positions of the article that are not cancelled (position status
 * 2). Orders that are open or in process count: the purchase contract is concluded with the order, and waiting for
 * the delivery would exclude customers who received the goods while the operator did not update the status.
 */
final class ReviewVerification
{
    public const CONFIG_RESTRICTION = 'nuevo5VoteRestriction';

    public const RESTRICTION_ALL = 'all';

    public const RESTRICTION_CUSTOMERS = 'customers';

    public const RESTRICTION_BUYERS = 'buyers';

    /**
     * Order states that do not count as a purchase: -1 aborted, 4 cancelled/rejected.
     */
    public const EXCLUDED_ORDER_STATES = [-1, 4];

    /**
     * Position state "cancelled" (s_core_detail_states).
     */
    public const CANCELLED_POSITION_STATE = 2;

    /**
     * Validity of a token in the reminder mail: 30 days.
     */
    public const TOKEN_LIFETIME = 2592000;

    /**
     * Session key: review tokens of the reminder mail by article id.
     */
    public const SESSION_TOKENS = 'nuevo5ReviewTokens';

    /**
     * Session key: article to return to after the login.
     */
    public const SESSION_RETURN = 'nuevo5ReviewReturn';

    /**
     * Used tokens are kept this long after their expiry: "expires_at" has the local time, in which the hour before the
     * change to winter time comes twice, and the time zone of the shop may have changed since.
     */
    private const KEEP_EXPIRED = 172800;

    private const SECRET_NAME = 'review_token';

    private const TOKEN_PATTERN = '/^([1-9]\d{0,9})\.([1-9]\d{0,9})\.([1-9]\d{0,11})\.([A-Za-z0-9_-]{43})$/';

    private readonly InstallationSecret $secret;

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Config $config,
        private readonly LoggerInterface $logger,
    ) {
        $this->secret = new InstallationSecret($connection);
    }

    /**
     * Setting "who may write reviews" of the current shop: one of the RESTRICTION_* constants.
     */
    public function restriction(): string
    {
        $value = $this->config->get(self::CONFIG_RESTRICTION, self::RESTRICTION_ALL);

        return match ($value) {
            self::RESTRICTION_CUSTOMERS => self::RESTRICTION_CUSTOMERS,
            self::RESTRICTION_BUYERS => self::RESTRICTION_BUYERS,
            default => self::RESTRICTION_ALL,
        };
    }

    /**
     * Decides whether a review of the article may be written and how it is linked. A valid token links the review
     * to the order of the token and its customer, also if another customer is logged in.
     *
     * $customerId is the logged-in customer of the session, $token the token of the reminder mail stored in the
     * session; without $restriction the setting of the current shop applies.
     */
    public function decide(int $articleId, ?int $customerId, ?string $token, ?string $restriction = null): ReviewDecision
    {
        $restriction ??= $this->restriction();

        if ($token !== null) {
            $purchase = $this->checkToken($token);
            if ($purchase !== null && $purchase['articleId'] === $articleId) {
                return new ReviewDecision(null, $purchase['customerId'], $purchase['orderId'], $token);
            }
        }

        if ($customerId !== null) {
            $orderId = $this->findPurchase($customerId, $articleId);
            if ($orderId === null && $restriction === self::RESTRICTION_BUYERS) {
                return new ReviewDecision(ReviewDecision::ERROR_PURCHASE, $customerId, null);
            }

            return new ReviewDecision(null, $customerId, $orderId);
        }

        if ($restriction !== self::RESTRICTION_ALL) {
            return new ReviewDecision(ReviewDecision::ERROR_LOGIN, null, null);
        }

        return new ReviewDecision(null, null, null);
    }

    /**
     * Latest order of the customer that contains the article (any variant) and counts as a purchase.
     */
    public function findPurchase(int $customerId, int $articleId): ?int
    {
        $id = $this->connection->fetchOne(
            'SELECT o.id FROM s_order o
             INNER JOIN s_order_details d ON d.orderID = o.id
             WHERE o.userID = :customerId AND ' . self::purchaseCondition() . '
             ORDER BY o.ordertime DESC, o.id DESC
             LIMIT 1',
            ['customerId' => $customerId, 'articleId' => $articleId]
        );

        return $id === false ? null : (int) $id;
    }

    /**
     * Signed token for the link in the reminder mail: order id, article id, expiry and an HMAC-SHA256 of these
     * values with the secret of the installation.
     */
    public function createToken(int $orderId, int $articleId, ?int $now = null): string
    {
        $payload = sprintf('%d.%d.%d', $orderId, $articleId, ($now ?? time()) + self::TOKEN_LIFETIME);

        return $payload . '.' . $this->sign($payload);
    }

    /**
     * Checks signature, expiry and one-time use of a token and whether the order still counts as a purchase of the
     * article. Never logs the token.
     *
     * @return array{orderId: int, articleId: int, customerId: int|null}|null
     */
    public function checkToken(string $token, ?int $now = null): ?array
    {
        if (preg_match(self::TOKEN_PATTERN, $token, $match) !== 1) {
            return null;
        }
        $payload = $match[1] . '.' . $match[2] . '.' . $match[3];
        if (!hash_equals($this->sign($payload), $match[4])) {
            return null;
        }
        if ((int) $match[3] < ($now ?? time())) {
            return null;
        }
        if ($this->connection->fetchOne('SELECT 1 FROM s_nuevo5_review_token_used WHERE token_hash = ?', [self::hash($token)]) !== false) {
            return null;
        }

        $order = $this->connection->fetchAssociative(
            'SELECT o.id, u.id AS customerId FROM s_order o
             INNER JOIN s_order_details d ON d.orderID = o.id
             LEFT JOIN s_user u ON u.id = o.userID
             WHERE o.id = :orderId AND ' . self::purchaseCondition() . '
             LIMIT 1',
            ['orderId' => (int) $match[1], 'articleId' => (int) $match[2]]
        );
        if ($order === false) {
            return null;
        }

        return [
            'orderId' => (int) $order['id'],
            'articleId' => (int) $match[2],
            'customerId' => $order['customerId'] === null ? null : (int) $order['customerId'],
        ];
    }

    /**
     * Marks the token as used. False if it was used before (e.g. by a parallel request).
     */
    public function consumeToken(string $token): bool
    {
        if (preg_match(self::TOKEN_PATTERN, $token, $match) !== 1) {
            return false;
        }
        try {
            $this->connection->insert('s_nuevo5_review_token_used', [
                'token_hash' => self::hash($token),
                'expires_at' => date('Y-m-d H:i:s', (int) $match[3]),
                'used_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * Not in the transaction that saves a review: it locks a range, and two reviews at the same time would block each other.
     * The review is saved by then, so a failure is only logged; the next review with a token tries again.
     */
    public function removeExpiredTokens(?int $now = null): void
    {
        try {
            $this->connection->executeStatement(
                'DELETE FROM s_nuevo5_review_token_used WHERE expires_at < ?',
                [date('Y-m-d H:i:s', ($now ?? time()) - self::KEEP_EXPIRED)]
            );
        } catch (DbalException $exception) {
            if ($this->connection->isTransactionActive()) {
                // The database may have given up the transaction of the caller, which must not go on then
                throw $exception;
            }
            $this->logger->error('Reviews: expired tokens could not be removed.', ['exception' => $exception]);
        }
    }

    /**
     * Stores the links of a saved review. The public storefront only shows the flag, never the links.
     */
    public function apply(int $voteId, ReviewDecision $decision): void
    {
        $this->connection->update('s_articles_vote', [
            'customer_id' => $decision->customerId,
            'order_id' => $decision->isVerified() ? $decision->orderId : null,
            'verified_purchase' => $decision->isVerified() ? 1 : 0,
        ], ['id' => $voteId]);
    }

    /**
     * SQL condition for an order (alias o) with a position (alias d) of the article :articleId that counts as a
     * purchase.
     */
    private static function purchaseCondition(): string
    {
        return sprintf(
            "d.articleID = :articleId AND d.modus = 0 AND d.status <> %d AND o.status NOT IN (%s) AND o.ordernumber IS NOT NULL AND o.ordernumber <> '0'",
            self::CANCELLED_POSITION_STATE,
            implode(', ', self::EXCLUDED_ORDER_STATES)
        );
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function sign(string $payload): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'nuevo5-review|' . $payload, $this->secret->get(self::SECRET_NAME), true)), '+/', '-_'), '=');
    }
}
