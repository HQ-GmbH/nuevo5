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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use ArrayObject;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Enlight_Event_Handler_Default;
use Nuevo5\Components\Review\ReviewVerification;
use RuntimeException;
use Shopware\Components\Captcha\DefaultCaptcha;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Throwable;
use TypeError;

/**
 * Server-side checks of the rating action (R8b): restriction for guests and the link of the reminder mail. The
 * verification of logged-in buyers is tested in ReviewVerificationTest. The configuration is changed through the config writer and restored in tearDown.
 */
class DetailReviewTest extends ControllerTestCase
{
    private const ARTICLE = 2;

    private const HEADLINE = 'nuevo5-r8b-test';

    private const EXPIRED_TOKEN = 'nuevo5-r8b-expired';

    private Connection $connection;

    private string $captchaMethod;

    private bool $voteUnlock;

    /**
     * @var list<int>
     */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Shopware()->Container()->get(Connection::class);
        $this->captchaMethod = (string) Shopware()->Config()->get('captchaMethod');
        $this->voteUnlock = (bool) Shopware()->Config()->get('voteunlock');
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DELETE FROM s_articles_vote WHERE headline = ?', [self::HEADLINE]);
        $this->connection->delete('s_core_optin', ['hash' => 'n5review0123456789abcdef01234567']);
        $this->connection->delete('s_nuevo5_review_token_used', ['token_hash' => self::EXPIRED_TOKEN]);
        Shopware()->Session()->remove('sArticleCommentInserts');
        foreach ($this->orderIds as $orderId) {
            $this->connection->delete('s_order', ['id' => $orderId]);
        }
        Shopware()->Session()->offsetUnset(ReviewVerification::SESSION_TOKENS);
        Shopware()->Session()->offsetUnset('sUserId');
        $this->setConfig(ReviewVerification::CONFIG_RESTRICTION, ReviewVerification::RESTRICTION_ALL);
        $this->setConfig('captchaMethod', $this->captchaMethod);
        $this->setConfig('voteunlock', $this->voteUnlock);
        parent::tearDown();
    }

    public function testGuestIsRejectedWhenRestricted(): void
    {
        $this->setConfig(ReviewVerification::CONFIG_RESTRICTION, ReviewVerification::RESTRICTION_CUSTOMERS);
        Shopware()->Session()->offsetUnset('sUserId');

        $this->postReview();

        $errors = $this->View()->getAssign('sErrorFlag');
        static::assertIsArray($errors);
        static::assertArrayHasKey('nuevo5ReviewLogin', $errors);
        static::assertSame(0, $this->countVotes());
    }

    public function testReminderLinkStoresTokenAndRedirects(): void
    {
        $orderId = $this->createOrder(1);
        $token = Shopware()->Container()->get(ReviewVerification::class)->createToken($orderId, self::ARTICLE);

        $this->dispatch('/detail/reviewToken?token=' . rawurlencode($token));

        static::assertTrue($this->Response()->isRedirect());
        $tokens = Shopware()->Session()->get(ReviewVerification::SESSION_TOKENS);
        static::assertIsArray($tokens);
        static::assertSame($token, $tokens[self::ARTICLE] ?? null);
    }

    /**
     * A review confirmed by mail, in the browser in which the link of the reminder mail was opened.
     */
    public function testTokenStaysUntilTheReviewIsSaved(): void
    {
        $hash = 'n5review0123456789abcdef01234567';
        $verification = Shopware()->Container()->get(ReviewVerification::class);
        $token = $verification->createToken($this->createOrder(1), self::ARTICLE);
        Shopware()->Session()->set(ReviewVerification::SESSION_TOKENS, [self::ARTICLE => $token]);
        $form = ['sVoteSummary' => self::HEADLINE, 'sVoteComment' => 'Gut', 'sVoteStars' => '10', 'sVoteMail' => 'test@example.com'];

        $this->connection->insert('s_core_optin', ['type' => 'swProductVote', 'datum' => date('Y-m-d H:i:s'), 'hash' => $hash, 'data' => serialize($form + ['sVoteName' => ['no text']])]);
        $level = ob_get_level();
        try {
            $this->dispatch('/detail/rating?sArticle=' . self::ARTICLE . '&sConfirmation=' . $hash);
            static::fail('The review was saved.');
        } catch (TypeError) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
        static::assertSame([self::ARTICLE => $token], Shopware()->Session()->get(ReviewVerification::SESSION_TOKENS));
        static::assertSame(0, $this->countVotes());

        $this->connection->update('s_core_optin', ['data' => serialize($form + ['sVoteName' => 'Max'])], ['hash' => $hash]);
        $this->reset();
        $this->dispatch('/detail/rating?sArticle=' . self::ARTICLE . '&sConfirmation=' . $hash);
        static::assertSame([], Shopware()->Session()->get(ReviewVerification::SESSION_TOKENS));
        static::assertSame(1, $this->countVotes());
        static::assertEquals(1, $this->connection->fetchOne('SELECT verified_purchase FROM s_articles_vote WHERE headline = ?', [self::HEADLINE]));
    }

    /**
     * The same without a confirmation by mail, and the attempt fails when the review is inserted already.
     */
    public function testTokenIsNotUsedUpIfSavingFails(): void
    {
        $this->setConfig('captchaMethod', 'nocaptcha');
        $session = Shopware()->Session();
        $verification = Shopware()->Container()->get(ReviewVerification::class);
        $token = $verification->createToken($this->createOrder(1), self::ARTICLE);
        $session->set(ReviewVerification::SESSION_TOKENS, [self::ARTICLE => $token]);
        $inserts = new class() extends ArrayObject {
            public int $votes = 0;

            public function offsetSet(mixed $key, mixed $value): void
            {
                $this->votes = (int) Shopware()->Container()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM s_articles_vote WHERE id = ?', [$value]);

                throw new RuntimeException('after the INSERT');
            }
        };
        $session->set('sArticleCommentInserts', $inserts);
        $this->failToPostReview(RuntimeException::class);
        $session->remove('sArticleCommentInserts');
        static::assertSame(1, $inserts->votes);
        static::assertNotNull($verification->checkToken($token));
        static::assertSame(0, $this->countVotes());

        $this->insertExpiredToken();
        $this->reset();
        $this->postReview();
        static::assertNull($verification->checkToken($token));
        static::assertFalse($this->hasExpiredToken());
        static::assertEquals(1, $this->connection->fetchOne('SELECT verified_purchase FROM s_articles_vote WHERE headline = ?', [self::HEADLINE]));
    }

    /**
     * Another request holds the row: the review is saved, the visitor must not see an error.
     */
    public function testReviewIsSavedIfExpiredTokensCannotBeRemoved(): void
    {
        $this->setConfig('captchaMethod', 'nocaptcha');
        $verification = Shopware()->Container()->get(ReviewVerification::class);
        $token = $verification->createToken($this->createOrder(1), self::ARTICLE);
        Shopware()->Session()->set(ReviewVerification::SESSION_TOKENS, [self::ARTICLE => $token]);
        $this->insertExpiredToken();

        $timeout = (int) $this->connection->fetchOne('SELECT @@session.innodb_lock_wait_timeout');
        $other = Db::createPDO(Shopware()->Container()->getParameter('shopware.db'));
        $other->beginTransaction();
        try {
            $other->query("SELECT * FROM s_nuevo5_review_token_used WHERE token_hash = '" . self::EXPIRED_TOKEN . "' FOR UPDATE")->fetchAll();
            $this->connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
            $this->postReview();
        } finally {
            $other->rollBack();
            $this->connection->executeStatement('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
        }

        static::assertSame(1, $this->countVotes());
        static::assertSame([], Shopware()->Session()->get(ReviewVerification::SESSION_TOKENS));
        static::assertNull($verification->checkToken($token));
        static::assertTrue($this->hasExpiredToken());
    }

    /**
     * A review replaces the one written before in the same session. If that fails, the session must still know the old
     * one: the database may give the id of the new one to somebody else.
     */
    public function testSessionKnowsTheSavedReviewAfterAFailure(): void
    {
        $this->setConfig('captchaMethod', 'nocaptcha');
        $session = Shopware()->Session();

        // A customer deleted in the meantime: the review is inserted, but cannot be linked
        $session->offsetSet('sUserId', 999999999);
        $this->failToPostReview(ForeignKeyConstraintViolationException::class);
        static::assertSame(0, $this->countVotes());
        static::assertEmpty($session->get('sArticleCommentInserts')[self::ARTICLE] ?? null);

        $session->offsetUnset('sUserId');
        $this->reset();
        $this->postReview();
        $saved = (int) $session->get('sArticleCommentInserts')[self::ARTICLE];
        static::assertSame([$saved], $this->voteIds());

        $session->offsetSet('sUserId', 999999999);
        $this->reset();
        $this->failToPostReview(ForeignKeyConstraintViolationException::class);
        static::assertSame([$saved], $this->voteIds());
        static::assertSame($saved, (int) $session->get('sArticleCommentInserts')[self::ARTICLE]);

        $session->offsetUnset('sUserId');
        $this->reset();
        $this->postReview();
        static::assertSame([(int) $session->get('sArticleCommentInserts')[self::ARTICLE]], $this->voteIds());
        static::assertNotSame([$saved], $this->voteIds());
    }

    /**
     * Listeners for changed pages run after the commit: if one fails, the new review is saved and the old one is gone.
     */
    public function testSessionKnowsTheNewReviewAfterAFailureBehindTheCommit(): void
    {
        $this->setConfig('captchaMethod', 'nocaptcha');
        $this->setConfig('voteunlock', false);
        $session = Shopware()->Session();
        $this->postReview();
        $first = $this->voteIds();
        static::assertCount(1, $first);

        $event = 'Shopware_Plugins_HttpCache_InvalidateCacheId';
        $calls = 0;
        $listener = static function () use (&$calls): void {
            ++$calls;
            throw new RuntimeException('after the commit');
        };
        $this->reset();
        Shopware()->Events()->addListener($event, $listener);
        try {
            $this->failToPostReview(Throwable::class);
        } finally {
            Shopware()->Events()->removeListener(new Enlight_Event_Handler_Default($event, $listener));
        }
        static::assertSame(1, $calls);
        $second = $this->voteIds();
        static::assertCount(1, $second);
        static::assertNotSame($first, $second);
        static::assertSame($second, [(int) $session->get('sArticleCommentInserts')[self::ARTICLE]]);

        $this->reset();
        $this->postReview();
        static::assertCount(1, $this->voteIds());
        static::assertNotSame($second, $this->voteIds());
    }

    public function testInvalidReminderLinkStoresNothing(): void
    {
        $this->dispatch('/detail/reviewToken?token=1.2.3.invalid');

        static::assertTrue($this->Response()->isRedirect());
        static::assertEmpty(Shopware()->Session()->get(ReviewVerification::SESSION_TOKENS));
    }

    private function postReview(): void
    {
        // valid answer for the default captcha (see RegisterWithCaptchaTest::testDefault)
        $random = md5(uniqid('', true));
        Shopware()->Session()->offsetSet(DefaultCaptcha::SESSION_KEY, ['sCaptcha' => $random, $random => true]);

        $this->Request()->setMethod('POST');
        $this->Request()->setHeader('X-Requested-With', 'XMLHttpRequest');
        $this->Request()->setPost([
            'sVoteName' => 'Max',
            'sVoteSummary' => self::HEADLINE,
            'sVoteComment' => 'Gut',
            'sVoteStars' => '10',
            'sVoteMail' => 'test@example.com',
            'sCaptcha' => $random,
        ]);

        $this->dispatch('/detail/rating/sArticle/' . self::ARTICLE);
    }

    /**
     * @param class-string<Throwable> $expected
     */
    private function failToPostReview(string $expected): void
    {
        $level = ob_get_level();
        try {
            $this->postReview();
        } catch (Throwable $exception) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            static::assertInstanceOf($expected, $exception, $exception->getMessage());

            return;
        }
        static::fail('The review was saved.');
    }

    private function insertExpiredToken(): void
    {
        $this->connection->insert('s_nuevo5_review_token_used', ['token_hash' => self::EXPIRED_TOKEN, 'expires_at' => '2020-01-01 00:00:00', 'used_at' => '2020-01-01 00:00:00']);
    }

    private function hasExpiredToken(): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_nuevo5_review_token_used WHERE token_hash = ?', [self::EXPIRED_TOKEN]) !== false;
    }

    private function countVotes(): int
    {
        return \count($this->voteIds());
    }

    /**
     * @return list<int>
     */
    private function voteIds(): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_articles_vote WHERE headline = ?', [self::HEADLINE]));
    }

    private function createOrder(int $customerId): int
    {
        $this->connection->insert('s_order', [
            'ordernumber' => uniqid('r8b', false),
            'userID' => $customerId,
            'ordertime' => date('Y-m-d H:i:s'),
            'status' => 0,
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
            'articleID' => self::ARTICLE,
            'articleordernumber' => 'SW10002.3',
            'price' => 10,
            'quantity' => 1,
            'name' => 'Test',
            'status' => 0,
            'modus' => 0,
            'esdarticle' => 0,
            'tax_rate' => 19,
            'config' => '',
        ]);
        $this->orderIds[] = $orderId;

        return $orderId;
    }
}
