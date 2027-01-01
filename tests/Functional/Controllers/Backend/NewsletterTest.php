<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Plugin_TestCase;
use PHPUnit\Framework\Attributes\Ticket;
use ReflectionMethod;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class NewsletterTest extends Enlight_Components_Test_Plugin_TestCase
{
    use DatabaseTransactionBehaviour;
    use ContainerTrait;

    public function setUp(): void
    {
        parent::setUp();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();

        $sql = file_get_contents(__DIR__ . '/_fixtures/newsletter/mail.sql');
        static::assertIsString($sql);
        $this->getContainer()->get(Connection::class)->executeStatement($sql);
    }

    #[Ticket('SW-4747')]
    public function testNewsletterLock(): void
    {
        $this->Front()->setParam('noViewRenderer', false);
        $this->setConfig('MailCampaignsPerCall', 1);

        $this->dispatch('/backend/newsletter/cron');
        $responseBody = $this->Response()->getBody();
        static::assertIsString($responseBody);
        static::assertMatchesRegularExpression('#\d+ Recipients fetched#', $responseBody);
        $this->reset();

        $this->dispatch('/backend/newsletter/cron');
        $responseBody = $this->Response()->getBody();
        static::assertIsString($responseBody);
        static::assertMatchesRegularExpression('#Wait \d+ seconds ...#', $responseBody);
        $this->reset();
    }

    public function testGetMailsWithoutGroups(): void
    {
        $newsletterController = $this->getContainer()->get('shopware_controllers_backend_newsletter');
        $emails = $newsletterController->getMailingEmails(2);

        static::assertSame([], $emails);
    }

    public function testViewInTheBrowserNeedsTheAddressOfTheMail(): void
    {
        $this->Front()->setParam('noViewRenderer', false);
        $controller = $this->getContainer()->get('shopware_controllers_backend_newsletter');
        $controller->setContainer($this->getContainer());
        $hash = (new ReflectionMethod($controller, 'createHash'))->invoke($controller, 35, 1);
        static::assertMatchesRegularExpression('#^[0-9a-f]{64}$#', $hash);
        static::assertSame($hash, (new ReflectionMethod($controller, 'createHash'))->invoke($controller, 35, 1));

        foreach ([$hash => true, strrev($hash) => false, substr($hash, 0, 32) => false] as $value => $isShown) {
            $this->reset();
            $this->dispatch('/backend/newsletter/view?campaign=1&mailaddress=35&hash=' . $value);
            $body = $this->Response()->getBody();
            static::assertIsString($body);
            static::assertSame($isShown, trim($body) !== '');
        }
    }

    public function testArchiveOfTheShopShowsTheNewsletterToGuests(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->executeStatement("UPDATE s_campaigns_mailings SET datum = '2026-01-02' WHERE id = 1");

        $this->dispatch('/newsletter/detail?sID=1');
        static::assertSame(1, preg_match('#<iframe src="https?://[^/"]+(/backend/newsletter[^"]*?)([0-9a-f]{32,64})"#', $this->body(), $link));

        foreach ([$link[2] => true, md5('1|') => false, 'a' => false] as $hash => $isShown) {
            $this->reset();
            $auth = $this->getContainer()->get('plugins')->Backend()->Auth();
            $auth->setNoAuth(false);
            $auth->setNoAcl(false);
            $this->Front()->setParam('noViewRenderer', false);
            $this->dispatch($link[1] . $hash);
            static::assertSame($isShown, trim($this->body()) !== '', 'hash ' . $hash);
        }

        // Not published any more: the page of the shop has no link
        $connection->executeStatement('UPDATE s_campaigns_mailings SET publish = 0 WHERE id = 1');
        $this->reset();
        $this->dispatch('/newsletter/detail?sID=1');
        static::assertStringNotContainsString($link[2], $this->body());
        static::assertStringNotContainsString('newsletter-detail--iframe', $this->body());
    }

    private function body(): string
    {
        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return $body;
    }
}
