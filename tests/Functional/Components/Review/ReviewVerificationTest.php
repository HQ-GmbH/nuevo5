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

namespace Shopware\Tests\Functional\Components\Review;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Review\ReviewDecision;
use Nuevo5\Components\Review\ReviewVerification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Verified purchases for reviews (R8b): restriction, purchase check, tokens of the reminder mail, deletion.
 */
class ReviewVerificationTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    private const ARTICLE = 202;

    private const OTHER_ARTICLE = 2;

    private Connection $connection;

    private ReviewVerification $verification;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Shopware()->Container()->get(Connection::class);
        $this->verification = Shopware()->Container()->get(ReviewVerification::class);
    }

    public function testRestrictionDefaultsToAll(): void
    {
        $value = $this->connection->fetchOne('SELECT `value` FROM s_core_config_elements WHERE `name` = ?', [ReviewVerification::CONFIG_RESTRICTION]);

        static::assertSame('s:3:"all";', $value);
    }

    public function testGuestIsAllowedWithoutRestriction(): void
    {
        $decision = $this->verification->decide(self::ARTICLE, null, null, ReviewVerification::RESTRICTION_ALL);

        static::assertTrue($decision->isAllowed());
        static::assertFalse($decision->isVerified());
        static::assertNull($decision->customerId);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function restrictionProvider(): iterable
    {
        yield 'customers' => [ReviewVerification::RESTRICTION_CUSTOMERS];
        yield 'buyers' => [ReviewVerification::RESTRICTION_BUYERS];
    }

    #[DataProvider('restrictionProvider')]
    public function testGuestIsRejectedWhenRestricted(string $restriction): void
    {
        $decision = $this->verification->decide(self::ARTICLE, null, null, $restriction);

        static::assertFalse($decision->isAllowed());
        static::assertSame(ReviewDecision::ERROR_LOGIN, $decision->error);
    }

    public function testLoggedInNonBuyer(): void
    {
        $customerId = $this->createCustomer();
        $this->createOrder($customerId, 2, self::OTHER_ARTICLE);

        $customers = $this->verification->decide(self::ARTICLE, $customerId, null, ReviewVerification::RESTRICTION_CUSTOMERS);
        static::assertTrue($customers->isAllowed());
        static::assertFalse($customers->isVerified());
        static::assertSame($customerId, $customers->customerId);

        $buyers = $this->verification->decide(self::ARTICLE, $customerId, null, ReviewVerification::RESTRICTION_BUYERS);
        static::assertFalse($buyers->isAllowed());
        static::assertSame(ReviewDecision::ERROR_PURCHASE, $buyers->error);
    }

    public function testLoggedInBuyerOfVariantIsVerified(): void
    {
        $customerId = $this->createCustomer();
        $orderId = $this->createOrder($customerId, 0, self::ARTICLE, 'SW10201.5');

        $decision = $this->verification->decide(self::ARTICLE, $customerId, null, ReviewVerification::RESTRICTION_BUYERS);

        static::assertTrue($decision->isAllowed());
        static::assertTrue($decision->isVerified());
        static::assertSame($orderId, $decision->orderId);

        $voteId = $this->createVote(self::ARTICLE);
        $this->verification->apply($voteId, $decision);

        $row = $this->vote($voteId);
        static::assertSame($customerId, (int) $row['customer_id']);
        static::assertSame($orderId, (int) $row['order_id']);
        static::assertSame(1, (int) $row['verified_purchase']);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function cancelledProvider(): iterable
    {
        yield 'order cancelled' => [4, 0];
        yield 'order aborted' => [-1, 0];
        yield 'position cancelled' => [0, ReviewVerification::CANCELLED_POSITION_STATE];
    }

    #[DataProvider('cancelledProvider')]
    public function testCancelledOrderDoesNotCount(int $orderStatus, int $positionStatus): void
    {
        $customerId = $this->createCustomer();
        $orderId = $this->createOrder($customerId, $orderStatus, self::ARTICLE, 'SW10201', $positionStatus);

        static::assertNull($this->verification->findPurchase($customerId, self::ARTICLE));
        static::assertNull($this->verification->checkToken($this->verification->createToken($orderId, self::ARTICLE)));

        $decision = $this->verification->decide(self::ARTICLE, $customerId, null, ReviewVerification::RESTRICTION_BUYERS);
        static::assertSame(ReviewDecision::ERROR_PURCHASE, $decision->error);
    }

    public function testValidTokenVerifiesGuestOrder(): void
    {
        $customerId = $this->createCustomer(1);
        $orderId = $this->createOrder($customerId, 2, self::ARTICLE);
        $token = $this->verification->createToken($orderId, self::ARTICLE);

        $decision = $this->verification->decide(self::ARTICLE, null, $token, ReviewVerification::RESTRICTION_BUYERS);

        static::assertTrue($decision->isAllowed());
        static::assertTrue($decision->isVerified());
        static::assertSame($orderId, $decision->orderId);
        static::assertSame($customerId, $decision->customerId);
        static::assertSame($token, $decision->token);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $orderId = $this->createOrder($this->createCustomer(), 2, self::ARTICLE);
        $token = $this->verification->createToken($orderId, self::ARTICLE, time() - ReviewVerification::TOKEN_LIFETIME - 10);

        static::assertNull($this->verification->checkToken($token));
        $decision = $this->verification->decide(self::ARTICLE, null, $token, ReviewVerification::RESTRICTION_BUYERS);
        static::assertSame(ReviewDecision::ERROR_LOGIN, $decision->error);

        // still valid one second before the expiry
        $now = time();
        $fresh = $this->verification->createToken($orderId, self::ARTICLE, $now);
        static::assertNotNull($this->verification->checkToken($fresh, $now + ReviewVerification::TOKEN_LIFETIME - 1));
        static::assertNull($this->verification->checkToken($fresh, $now + ReviewVerification::TOKEN_LIFETIME + 1));
    }

    public function testTokenCanBeUsedOnlyOnce(): void
    {
        $orderId = $this->createOrder($this->createCustomer(), 2, self::ARTICLE);
        $token = $this->verification->createToken($orderId, self::ARTICLE);

        static::assertNotNull($this->verification->checkToken($token));
        static::assertTrue($this->verification->consumeToken($token));
        static::assertFalse($this->verification->consumeToken($token));
        static::assertNull($this->verification->checkToken($token));

        $decision = $this->verification->decide(self::ARTICLE, null, $token, ReviewVerification::RESTRICTION_ALL);
        static::assertTrue($decision->isAllowed());
        static::assertFalse($decision->isVerified());

        // only the hash of the token is stored
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_nuevo5_review_token_used WHERE token_hash = ?', [$token]));
    }

    /**
     * On 2026-10-25 the hour from 02:00 to 03:00 comes twice in Berlin. A used token that expires in the second one must
     * still count as used in the first one.
     */
    public function testUsedTokenIsKeptDuringTheChangeToWinterTime(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        try {
            // 02:10 winter time
            $expiry = (new DateTimeImmutable('2026-10-25 01:10 UTC'))->getTimestamp();
            // 02:40 summer time, 30 minutes earlier
            $now = (new DateTimeImmutable('2026-10-25 00:40 UTC'))->getTimestamp();
            $orderId = $this->createOrder($this->createCustomer(), 2, self::ARTICLE);
            $token = $this->verification->createToken($orderId, self::ARTICLE, $expiry - ReviewVerification::TOKEN_LIFETIME);
            static::assertNotNull($this->verification->checkToken($token, $now));
            static::assertTrue($this->verification->consumeToken($token));

            $this->verification->removeExpiredTokens($now);
            static::assertNull($this->verification->checkToken($token, $now));

            $this->verification->removeExpiredTokens($expiry + 3 * 86400);
            static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_nuevo5_review_token_used WHERE token_hash = ?', [hash('sha256', $token)]));
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testTokenForAnotherArticleIsRejected(): void
    {
        $orderId = $this->createOrder($this->createCustomer(), 2, self::ARTICLE);
        $token = $this->verification->createToken($orderId, self::ARTICLE);

        // the token is bound to the article it was created for
        $decision = $this->verification->decide(self::OTHER_ARTICLE, null, $token, ReviewVerification::RESTRICTION_BUYERS);
        static::assertSame(ReviewDecision::ERROR_LOGIN, $decision->error);

        // the order does not contain the other article, so a token for it is invalid as well
        static::assertNull($this->verification->checkToken($this->verification->createToken($orderId, self::OTHER_ARTICLE)));
    }

    public function testManipulatedTokenIsRejected(): void
    {
        $orderId = $this->createOrder($this->createCustomer(), 2, self::ARTICLE);
        $token = $this->verification->createToken($orderId, self::ARTICLE);
        [$order, $article, $expires, $signature] = explode('.', $token);

        $otherOrderId = $this->createOrder($this->createCustomer(), 2, self::ARTICLE);
        static::assertNull($this->verification->checkToken(implode('.', [$otherOrderId, $article, $expires, $signature])));
        static::assertNull($this->verification->checkToken(implode('.', [$order, $article, (int) $expires + 86400, $signature])));
        static::assertNull($this->verification->checkToken(implode('.', [$order, $article, $expires, strrev($signature)])));
        static::assertNull($this->verification->checkToken('garbage'));
        static::assertNull($this->verification->checkToken(''));
    }

    public function testDeletingCustomerAndOrderRemovesLinksButKeepsFlag(): void
    {
        $customerId = $this->createCustomer();
        $orderId = $this->createOrder($customerId, 2, self::ARTICLE);
        $voteId = $this->createVote(self::ARTICLE);
        $this->verification->apply($voteId, $this->verification->decide(self::ARTICLE, $customerId, null, ReviewVerification::RESTRICTION_ALL));

        $this->connection->delete('s_user', ['id' => $customerId]);
        $row = $this->vote($voteId);
        static::assertNull($row['customer_id']);
        static::assertSame($orderId, (int) $row['order_id']);
        static::assertSame(1, (int) $row['verified_purchase']);

        $this->connection->delete('s_order', ['id' => $orderId]);
        $row = $this->vote($voteId);
        static::assertNull($row['order_id']);
        static::assertSame(1, (int) $row['verified_purchase']);
    }

    public function testStorefrontShowsOnlyTheFlag(): void
    {
        $fields = Shopware()->Container()->get('shopware_storefront.field_helper_dbal')->getVoteFields();

        static::assertContains('vote.verified_purchase as __vote_verified_purchase', $fields);
        foreach ($fields as $field) {
            static::assertStringNotContainsString('customer_id', $field);
            static::assertStringNotContainsString('order_id', $field);
        }
    }

    public function testSnippetKeysMatchBetweenLanguages(): void
    {
        $sections = parse_ini_file(__DIR__ . '/../../../../snippets/frontend/detail/verified_review.ini', true, INI_SCANNER_RAW);

        static::assertIsArray($sections);
        static::assertSame(array_keys($sections['de_DE']), array_keys($sections['en_GB']));
        static::assertArrayHasKey('VerifiedPurchase', $sections['de_DE']);
    }

    private function createCustomer(int $accountMode = 0): int
    {
        $this->connection->insert('s_user', [
            'password' => '',
            'encoder' => 'bcrypt',
            'email' => uniqid('r8b', true) . '@example.com',
            'accountmode' => $accountMode,
            'active' => 1,
            'firstlogin' => date('Y-m-d'),
            'lastlogin' => date('Y-m-d H:i:s'),
            'subshopID' => 1,
            'customergroup' => 'EK',
            'salutation' => 'mr',
            'firstname' => 'Max',
            'lastname' => 'Muster',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function createOrder(int $customerId, int $status, int $articleId, string $number = 'SW10201', int $positionStatus = 0): int
    {
        $this->connection->insert('s_order', [
            'ordernumber' => uniqid('r8b', false),
            'userID' => $customerId,
            'ordertime' => date('Y-m-d H:i:s'),
            'status' => $status,
            'invoice_amount_net' => 0,
            'invoice_shipping_net' => 0,
            'transactionID' => '',
            'comment' => '',
            'customercomment' => '',
            'internalcomment' => '',
            'net' => 0,
            'taxfree' => 0,
            'temporaryID' => '',
            'referer' => '',
            'trackingcode' => '',
            'language' => '1',
            'dispatchID' => 9,
            'currency' => 'EUR',
            'currencyFactor' => 1,
            'subshopID' => 1,
        ]);
        $orderId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_order_details', [
            'orderID' => $orderId,
            'articleID' => $articleId,
            'articleordernumber' => $number,
            'price' => 10,
            'quantity' => 1,
            'name' => 'Test',
            'status' => $positionStatus,
            'modus' => 0,
            'esdarticle' => 0,
            'tax_rate' => 19,
            'config' => '',
        ]);

        return $orderId;
    }

    private function createVote(int $articleId): int
    {
        $this->connection->insert('s_articles_vote', [
            'articleID' => $articleId,
            'name' => 'Max',
            'headline' => 'Gut',
            'comment' => 'Gut',
            'points' => 5,
            'datum' => date('Y-m-d H:i:s'),
            'active' => 1,
            'email' => '',
            'answer' => '',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return array<string, mixed>
     */
    private function vote(int $voteId): array
    {
        $row = $this->connection->fetchAssociative('SELECT customer_id, order_id, verified_purchase FROM s_articles_vote WHERE id = ?', [$voteId]);
        static::assertIsArray($row);

        return $row;
    }
}
