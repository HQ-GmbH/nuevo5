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
use Enlight_Components_Test_Controller_TestCase;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Components\ConfigWriter;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * A confirmation counts only for what it was made for.
 */
class ConfirmationTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const HASH = 'n5confirmation0123456789abcdef01';

    public function tearDown(): void
    {
        $this->getContainer()->get('cache')->clean('matchingTag', ['Shopware_Config']);
        parent::tearDown();
    }

    #[DataProvider('addresses')]
    public function testOtherConfirmationsStayUnused(string $address, string $type): void
    {
        $data = ['newsletter' => 'n5@example.org', 'subscribeToNewsletter' => 1, 'sVoteSummary' => 'n5', 'sVoteStars' => 10, 'sVoteName' => 'n5', 'sVoteComment' => 'n5', 'name' => 'n5', 'eMail' => 'n5@example.org', 'headline' => 'n5', 'comment' => 'n5', 'points' => 10];
        foreach (['n5Other' => 1, $type => 0] as $stored => $remaining) {
            $connection = $this->getContainer()->get(Connection::class);
            $connection->insert('s_core_optin', ['type' => $stored, 'datum' => date('Y-m-d H:i:s'), 'hash' => self::HASH, 'data' => serialize($data)]);
            $this->reset();
            $this->dispatch($address . self::HASH);
            static::assertSame($remaining, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE hash = ?', [self::HASH]), $stored);
            $connection->delete('s_core_optin', ['hash' => self::HASH]);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function addresses(): iterable
    {
        yield 'newsletter' => ['/newsletter/index?sConfirmation=', 'swNewsletter'];
        yield 'review' => ['/detail/rating?sArticle=2&sConfirmation=', 'swProductVote'];
        yield 'blog' => ['/blog/rating?blogArticle=3&sConfirmation=', 'swComment'];
    }

    /**
     * @param array<string, string> $form
     */
    #[DataProvider('forms')]
    public function testFormWithAnEmojiIsSaved(string $address, string $link, string $type, array $form, string $entries): void
    {
        foreach (['optinvote' => true, 'optinnewsletter' => true, 'captchaMethod' => 'nocaptcha', 'newsletterCaptcha' => 'nocaptcha'] as $name => $value) {
            $this->setting($name, $value);
        }
        $connection = $this->getContainer()->get(Connection::class);
        $connection->executeStatement('DELETE FROM s_core_optin WHERE type = ?', [$type]);

        $this->reset();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($form);
        $this->dispatch($address);
        static::assertSame([], $connection->fetchFirstColumn($entries));
        $waiting = $connection->fetchAllKeyValue('SELECT hash, data FROM s_core_optin WHERE type = ?', [$type]);
        static::assertCount(1, $waiting);
        $hash = array_key_first($waiting);

        // A damaged form, as it was stored before, cannot be saved
        $connection->update('s_core_optin', ['data' => str_replace('😀', '?', serialize($form))], ['hash' => $hash]);
        $this->confirm($link . $hash);
        static::assertSame([], $connection->fetchFirstColumn($entries));
        static::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE hash = ?', [$hash]));

        $connection->update('s_core_optin', ['data' => $waiting[$hash]], ['hash' => $hash]);
        $this->confirm($link . $hash);
        static::assertCount(1, $saved = $connection->fetchFirstColumn($entries));
        static::assertMatchesRegularExpression('/^n5 .* gut$/u', $saved[0]);
        static::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE hash = ?', [$hash]));
    }

    /**
     * @return iterable<string, array{string, string, string, array<string, string>, string}>
     */
    public static function forms(): iterable
    {
        $text = 'n5 😀 gut';
        yield 'newsletter' => [
            '/newsletter', '/newsletter/index?sConfirmation=', 'swNewsletter',
            ['newsletter' => 'n5-emoji@example.org', 'subscribeToNewsletter' => '1', 'firstname' => $text],
            "SELECT d.firstname FROM s_campaigns_maildata d JOIN s_campaigns_mailaddresses a ON a.email = d.email WHERE a.email = 'n5-emoji@example.org' AND a.double_optin_confirmed IS NOT NULL",
        ];
        yield 'review' => [
            '/detail/rating?sArticle=2', '/detail/rating?sArticle=2&sConfirmation=', 'swProductVote',
            ['sVoteSummary' => $text, 'sVoteStars' => '10', 'sVoteName' => 'n5', 'sVoteComment' => $text, 'sVoteMail' => 'n5-emoji@example.org'],
            "SELECT headline FROM s_articles_vote WHERE articleID = 2 AND email = 'n5-emoji@example.org'",
        ];
        yield 'blog' => [
            '/blog/rating?blogArticle=3', '/blog/rating?blogArticle=3&sConfirmation=', 'swComment',
            ['name' => 'n5', 'eMail' => 'n5-emoji@example.org', 'headline' => $text, 'comment' => $text, 'points' => '10'],
            "SELECT headline FROM s_blog_comments WHERE blog_id = 3 AND email = 'n5-emoji@example.org'",
        ];
    }

    /**
     * Another request uses the link after this one has read it.
     */
    public function testNewsletterLinkUsedAtTheSameTimeCountsOnce(): void
    {
        $email = 'n5-twice@example.org';
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_optin', ['type' => 'swNewsletter', 'datum' => date('Y-m-d H:i:s'), 'hash' => self::HASH, 'data' => serialize(['newsletter' => $email, 'subscribeToNewsletter' => 1])]);
        $reported = 0;
        $status = null;
        $handlers = [
            new Enlight_Event_Handler_Default('Shopware_Modules_Admin_CheckUser_Start', static function () use ($connection, $email): void {
                if ((Shopware()->System()->_POST['newsletter'] ?? null) === $email && $connection->delete('s_core_optin', ['hash' => self::HASH]) > 0) {
                    $connection->insert('s_campaigns_mailaddresses', ['customer' => 0, 'groupID' => 1, 'email' => $email, 'added' => date('Y-m-d H:i:s')]);
                }
            }),
            new Enlight_Event_Handler_Default('Shopware_Modules_Admin_Newsletter_Registration_Success', static function () use (&$reported): void {
                ++$reported;
            }),
            // The widgets of the page replace the view of the test
            new Enlight_Event_Handler_Default('Enlight_Controller_Action_PostDispatch_Frontend_Newsletter', static function (Enlight_Event_EventArgs $args) use (&$status): void {
                $status = $args->get('subject')->View()->getAssign('sStatus');
            }),
        ];
        $events = $this->getContainer()->get('events');
        array_walk($handlers, static fn (Enlight_Event_Handler_Default $handler) => $events->registerListener($handler));
        try {
            $this->dispatch('/newsletter/index?sConfirmation=' . self::HASH);
        } finally {
            array_walk($handlers, static fn (Enlight_Event_Handler_Default $handler) => $events->removeListener($handler));
        }

        static::assertSame(0, $reported);
        static::assertIsArray($status);
        static::assertSame([3, false], [$status['code'], $status['isNewRegistration']]);
        static::assertNotEmpty($status['message']);
        static::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_campaigns_mailaddresses WHERE email = ?', [$email]));
    }

    public function testFormOfACustomerIsFilledFromTheSession(): void
    {
        $session = $this->getContainer()->get('session');
        $this->dispatch('/widgets/blog/form?customerData=1&sArticleId=3');
        static::assertNull($this->View()->getAssign('sFormData'));

        $this->reset();
        $session->offsetSet('sUserId', 1);
        $session->offsetSet('sUserMail', $this->getContainer()->get(Connection::class)->fetchOne('SELECT email FROM s_user WHERE id = 1'));
        try {
            $this->dispatch('/widgets/blog/form?customerData=1&sArticleId=3');
            $data = $this->View()->getAssign('sFormData');
        } finally {
            $session->offsetUnset('sUserId');
            $session->offsetUnset('sUserMail');
        }
        static::assertStringContainsString('@', $data['eMail']);
        static::assertNotSame('', $data['name']);
    }

    private function confirm(string $link): void
    {
        $this->Template()->clearAllAssign();
        $this->reset();
        $this->dispatch($link);
    }

    private function setting(string $name, bool|string $value): void
    {
        $this->getContainer()->get(ConfigWriter::class)->save($name, $value);
        $this->getContainer()->get('cache')->clean('matchingTag', ['Shopware_Config']);
        $this->getContainer()->get('config')->setShop($this->getContainer()->get('shop'));
    }
}
