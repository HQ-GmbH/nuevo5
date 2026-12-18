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

use Doctrine\DBAL\Connection;
use Enlight_Event_Handler_Default;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Nuevo5\Components\Review\ReviewVerification;
use Shopware\Components\Captcha\DefaultCaptcha;
use Shopware\Tests\Functional\Traits\CustomerLoginTrait;

/**
 * Server-side checks of the rating action (R8b): restriction for guests, verified purchase of a logged-in buyer,
 * link of the reminder mail. The configuration is changed through the config writer and restored in tearDown.
 */
class DetailReviewTest extends ControllerTestCase
{
    use CustomerLoginTrait;

    private const ARTICLE = 2;

    private const HEADLINE = 'nuevo5-r8b-test';

    private Connection $connection;

    private string $captchaMethod;

    /**
     * @var list<int>
     */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Shopware()->Container()->get(Connection::class);
        $this->captchaMethod = (string) Shopware()->Config()->get('captchaMethod');
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DELETE FROM s_articles_vote WHERE headline = ?', [self::HEADLINE]);
        foreach ($this->orderIds as $orderId) {
            $this->connection->delete('s_order', ['id' => $orderId]);
        }
        Shopware()->Session()->offsetUnset(ReviewVerification::SESSION_TOKENS);
        Shopware()->Session()->offsetUnset('sUserId');
        $this->setConfig(ReviewVerification::CONFIG_RESTRICTION, ReviewVerification::RESTRICTION_ALL);
        $this->setConfig('captchaMethod', $this->captchaMethod);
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

    public function testLoggedInBuyerIsVerified(): void
    {
        $this->setConfig(ReviewVerification::CONFIG_RESTRICTION, ReviewVerification::RESTRICTION_BUYERS);
        $this->setConfig('captchaMethod', 'default');
        $orderId = $this->createOrder(1);

        // The dispatch of the test case starts a new session, so the customer is logged in within the dispatch.
        // A full login (session id stored at the customer), otherwise sAdmin::sCheckUser() logs the customer out.
        $login = new Enlight_Event_Handler_Default('Enlight_Controller_Action_PreDispatch_Frontend_Detail', function (): void {
            $this->loginCustomer();
        });
        Shopware()->Events()->registerListener($login);
        try {
            $this->postReview();
        } finally {
            Shopware()->Events()->removeListener($login);
        }

        $errors = $this->View()->getAssign('sErrorFlag');
        static::assertSame([], $errors, (string) json_encode($errors));
        $row = $this->connection->fetchAssociative('SELECT customer_id, order_id, verified_purchase FROM s_articles_vote WHERE headline = ?', [self::HEADLINE]);
        static::assertIsArray($row);
        static::assertSame(1, (int) $row['customer_id']);
        static::assertSame($orderId, (int) $row['order_id']);
        static::assertSame(1, (int) $row['verified_purchase']);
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

    private function countVotes(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_vote WHERE headline = ?', [self::HEADLINE]);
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
