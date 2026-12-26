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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Enlight_Controller_Request_RequestHttp;
use Enlight_Event_EventArgs;
use Nuevo5\Components\Newsletter\NewsletterUnsubscribeLinks;
use Nuevo5\Components\Newsletter\OneClickUnsubscribe;
use PHPUnit\Framework\Attributes\TestWith;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Controllers_Backend_Newsletter;
use Smarty;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unsubscribing from the newsletter with the link in the mail and with one click in the mail program
 * (docs/backend/newsletters.md).
 */
class NewsletterUnsubscribeTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const EMAIL = 'n5-unsubscribe@example.org';

    private const ONE_CLICK = ['List-Unsubscribe' => 'One-Click'];

    private Connection $connection;

    private NewsletterUnsubscribeLinks $links;

    private int $addressId;

    /**
     * Addresses of the event for plugins
     *
     * @var list<string>
     */
    private array $notified = [];

    public function setUp(): void
    {
        parent::setUp();
        // Compiled templates of an earlier test run may be out of date
        $this->getContainer()->get('template')->setCompileCheck(Smarty::COMPILECHECK_ON);
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->links = $this->getContainer()->get(NewsletterUnsubscribeLinks::class);
        $this->addressId = $this->subscribe(self::EMAIL, 4711);
        $this->connection->executeStatement('UPDATE s_user SET email = ?, newsletter = 1 WHERE id = 1', [self::EMAIL]);
    }

    public function tearDown(): void
    {
        $this->getContainer()->get('template')->setCompileCheck(Smarty::COMPILECHECK_OFF);
        $this->reset();
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        parent::tearDown();
    }

    public function testLinkFillsInTheAddressAndChangesNothing(): void
    {
        $body = $this->open('/newsletter/index/sUnsubscribe/' . $this->reference());

        static::assertStringContainsString('value="' . self::EMAIL . '"', $body);
        static::assertMatchesRegularExpression('#<option value="-1"\s+selected#', $body);
        $headers = $this->Response()->headers;
        static::assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
        static::assertSame('same-origin', $headers->get('Referrer-Policy'));
        static::assertSame('noindex, nofollow', $headers->get('X-Robots-Tag'));
        static::assertTrue($this->isSubscribed());

        // With the mark for counting clicks
        static::assertStringContainsString('value="' . self::EMAIL . '"', $this->open('/newsletter/index/sUnsubscribe/' . $this->reference() . '?sPartner=sCampaign1'));
    }

    public function testInvalidAndOldLinksShowTheEmptyForm(): void
    {
        $references = [
            '1',
            substr($this->reference(), 0, -1) . 'g',
            $this->addressId . '-1-' . str_repeat('0', 64),
            '99999999-0-' . str_repeat('0', 64),
            $this->reference(NewsletterUnsubscribeLinks::ONE_CLICK),
        ];
        foreach ($references as $reference) {
            $body = $this->open('/newsletter/index/sUnsubscribe/' . $reference);
            static::assertSame(200, $this->Response()->getStatusCode());
            static::assertStringNotContainsString('@example.org', $body);
            static::assertMatchesRegularExpression('#<option value="-1"\s+selected#', $body);
        }
        static::assertDoesNotMatchRegularExpression('#<option value="-1"\s+selected#', $this->open('/newsletter'));
    }

    public function testAddressForOneClickAsksWhenOpened(): void
    {
        $body = $this->open('/newsletter/unsubscribe/sUnsubscribe/' . $this->reference(NewsletterUnsubscribeLinks::ONE_CLICK));
        static::assertStringContainsString('value="' . self::EMAIL . '"', $body);
        static::assertMatchesRegularExpression('#<option value="-1"\s+selected#', $body);
        static::assertStringContainsString('no-store', (string) $this->Response()->headers->get('Cache-Control'));
        static::assertTrue($this->isSubscribed());

        // The link of the mail is worthless here
        static::assertStringNotContainsString(self::EMAIL, $this->open('/newsletter/unsubscribe/sUnsubscribe/' . $this->reference()));
    }

    public function testFormUnsubscribesFromEveryGroupAndReportsSuccess(): void
    {
        $this->listen();
        // A name is not needed, so it is not checked either
        $body = $this->submit(['subscribeToNewsletter' => '-1', 'newsletter' => strtoupper(self::EMAIL), 'firstname' => 'www.example.org']);

        static::assertMatchesRegularExpression('#<div class="alert is--success[^"]*" role="status"#', $body);
        static::assertStringNotContainsString('alert is--error', $body);
        static::assertStringContainsString('Falls die Adresse eingetragen war, ist sie jetzt abgemeldet.', $body);
        static::assertFalse($this->isSubscribed());
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_campaigns_maildata WHERE email = ?', [self::EMAIL]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT newsletter FROM s_user WHERE id = 1'));
        static::assertSame([self::EMAIL], $this->notified);
    }

    public function testOneClickUnsubscribesWithoutSessionAndCookies(): void
    {
        $this->listen();
        $url = '/newsletter/unsubscribe/sUnsubscribe/' . $this->reference(NewsletterUnsubscribeLinks::ONE_CLICK);
        $this->getContainer()->reset('session');

        $answer = $this->oneClick($url, self::ONE_CLICK);
        static::assertFalse($this->getContainer()->initialized('session'));
        static::assertSame([200, 'OK'], [$answer->getStatusCode(), $answer->getContent()]);
        static::assertSame([], $answer->headers->getCookies());
        static::assertNull($answer->headers->get('Location'));
        static::assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
        static::assertFalse($this->isSubscribed());
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_campaigns_maildata WHERE email = ?', [self::EMAIL]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT newsletter FROM s_user WHERE id = 1'));
        static::assertSame([self::EMAIL], $this->notified);

        // Again, and without anybody behind it: the same answer
        foreach ([$url, '/newsletter/unsubscribe/sUnsubscribe/99999999-0-' . str_repeat('0', 64), '/en/newsletter/unsubscribe/sUnsubscribe/x'] as $path) {
            $again = $this->oneClick($path, self::ONE_CLICK);
            static::assertSame([$answer->getStatusCode(), $answer->getContent()], [$again->getStatusCode(), $again->getContent()]);
        }
    }

    public function testOneClickNeedsItsContentAndItsReference(): void
    {
        $url = '/newsletter/unsubscribe/sUnsubscribe/' . $this->reference(NewsletterUnsubscribeLinks::ONE_CLICK);
        foreach ([[], ['List-Unsubscribe' => 'one-click'], ['List-Unsubscribe' => ['One-Click']], self::ONE_CLICK + ['x' => '1'], ['newsletter' => self::EMAIL]] as $content) {
            static::assertSame(400, $this->oneClick($url, $content)->getStatusCode());
        }
        static::assertSame(200, $this->oneClick('/newsletter/unsubscribe/sUnsubscribe/' . $this->reference(), self::ONE_CLICK)->getStatusCode());
        static::assertTrue($this->isSubscribed());
    }

    /**
     * The whole way of the request through the kernel.
     */
    public function testKernelAnswersOneClick(): void
    {
        $globals = [$_GET, $_POST, $_COOKIE, $_SERVER, $_REQUEST];
        try {
            $this->getContainer()->reset('front');
            $this->getContainer()->load('front');
            static::assertNull($this->getContainer()->get('front')->Request());
            $answer = $this->getContainer()->get('kernel')->handle(
                Request::create('https://' . $this->host() . '/newsletter/unsubscribe/sUnsubscribe/' . $this->reference(NewsletterUnsubscribeLinks::ONE_CLICK), 'POST', self::ONE_CLICK)
            );
        } finally {
            [$_GET, $_POST, $_COOKIE, $_SERVER, $_REQUEST] = $globals;
        }
        static::assertSame([200, 'OK'], [$answer->getStatusCode(), $answer->getContent()]);
        static::assertSame([], $answer->headers->getCookies());
        static::assertFalse($this->isSubscribed());
    }

    /**
     * Only the link in the mail leads to a valid link in the browser.
     */
    public function testNewsletterInTheBrowserKeepsTheLink(): void
    {
        $sql = file_get_contents(__DIR__ . '/../Backend/_fixtures/newsletter/mail.sql');
        static::assertIsString($sql);
        $this->connection->executeStatement($sql);
        $this->addressId = $this->subscribe(self::EMAIL, 4711);
        $controller = $this->getContainer()->get('shopware_controllers_backend_newsletter');
        static::assertInstanceOf(Shopware_Controllers_Backend_Newsletter::class, $controller);
        $controller->setContainer($this->getContainer());
        $url = '/backend/newsletter?campaign=1&mailaddress=' . $this->addressId . '&hash=' . $controller->createHash($this->addressId, 1);

        $body = $this->inBrowser($url . '&sUnsubscribe=' . $this->reference());
        static::assertMatchesRegularExpression('#href="[^"]*sUnsubscribe[=/]' . $this->reference() . '["?]#', $body);
        static::assertStringContainsString('no-store', (string) $this->Response()->headers->get('Cache-Control'));
        static::assertSame('same-origin', $this->Response()->headers->get('Referrer-Policy'));

        foreach (['', '&sUnsubscribe=' . $this->addressId . '-1-' . str_repeat('0', 64)] as $parameter) {
            $body = $this->inBrowser($url . $parameter);
            static::assertMatchesRegularExpression('#href="[^"]*sUnsubscribe[=/]1["?]#', $body);
            static::assertDoesNotMatchRegularExpression('#sUnsubscribe[=/]\d+-#', $body);
        }
    }

    #[TestWith([self::EMAIL])]
    #[TestWith(['n5-other-address@example.org'])]
    public function testFormAnswersTheSameForEveryAddress(string $email): void
    {
        $body = $this->submit(['newsletter' => $email, 'subscribeToNewsletter' => '-1']);
        static::assertStringContainsString('Falls die Adresse eingetragen war, ist sie jetzt abgemeldet.', $body);
        static::assertStringNotContainsString('alert is--error', $body);
        static::assertMatchesRegularExpression('#<div class="alert is--success[^"]*" role="status"#', $body);
    }

    public function testFormAsksForACorrectAddress(): void
    {
        $body = $this->submit(['newsletter' => 'n5', 'subscribeToNewsletter' => '-1']);
        static::assertStringContainsString('Bitte geben Sie eine gültige E-Mail-Adresse ein', $body);
        static::assertStringNotContainsString('Falls die Adresse eingetragen war', $body);
    }

    private function reference(string $purpose = NewsletterUnsubscribeLinks::FORM): string
    {
        static::assertContains($purpose, [NewsletterUnsubscribeLinks::FORM, NewsletterUnsubscribeLinks::ONE_CLICK]);

        return $this->links->reference($purpose, self::EMAIL, $this->addressId, 1);
    }

    private function subscribe(string $email, int $group): int
    {
        $this->connection->insert('s_campaigns_mailaddresses', ['customer' => 0, 'groupID' => $group, 'email' => $email, 'lastmailing' => 0, 'lastread' => 0]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->executeStatement('REPLACE INTO s_campaigns_maildata (email, groupID, firstname, added) VALUES (?, ?, ?, ?)', [$email, $group, 'Max', date('Y-m-d H:i:s')]);

        return $id;
    }

    private function isSubscribed(): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_campaigns_mailaddresses WHERE email = ?', [self::EMAIL]) !== false;
    }

    private function listen(): void
    {
        $this->getContainer()->get('events')->addListener('Shopware_Modules_Admin_Newsletter_Unsubscribe', function (Enlight_Event_EventArgs $args): void {
            $this->notified[] = (string) $args->get('email');
        });
    }

    private function open(string $url): string
    {
        $this->reset();
        $this->dispatch($url);

        return $this->body();
    }

    /**
     * @param array<string, string> $post
     */
    private function submit(array $post): string
    {
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($post);
        $this->dispatch('/newsletter');

        return $this->body();
    }

    private function inBrowser(string $url): string
    {
        $this->reset();
        $this->Front()->setParam('noViewRenderer', false);
        ob_start();
        try {
            $this->dispatch($url);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output . $this->body();
    }

    private function body(): string
    {
        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return $body;
    }

    /**
     * @param array<string, mixed> $content
     */
    private function oneClick(string $path, array $content): Response
    {
        $request = Enlight_Controller_Request_RequestHttp::create('https://' . $this->host() . $path, 'POST', $content);
        static::assertTrue(OneClickUnsubscribe::isCall($request));

        return $this->getContainer()->get(OneClickUnsubscribe::class)->handle($request);
    }

    private function host(): string
    {
        return (string) $this->connection->fetchOne('SELECT host FROM s_core_shops WHERE id = 1');
    }
}
