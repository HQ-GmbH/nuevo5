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

namespace Shopware\Tests\Functional\AdminApi;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_Controller_Response_ResponseTestCase;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\MailTemplate\MailTestSender;
use Nuevo5\AdminApi\Newsletter\NewsletterRuns;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Newsletter\NewsletterDeliveries;
use Nuevo5\Components\Newsletter\NewsletterDeliveryRetention;
use Nuevo5\Components\Newsletter\NewsletterRecipients;
use Nuevo5\Components\Newsletter\NewsletterSender;
use Nuevo5\Components\Newsletter\NewsletterTracking;
use Nuevo5\Components\Newsletter\NewsletterUnsubscribeLinks;
use PHPUnit\Framework\TestCase;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware_Controllers_Backend_Newsletter;
use Smarty;
use Throwable;
use Zend_Mail_Transport_Abstract;
use Zend_Mail_Transport_Exception;

/**
 * Newsletters in the Admin API and their sending (docs/backend/newsletters.md). No test sends a mail: the transport is
 * replaced.
 */
class NewsletterApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PIXEL = '/backend/newsletter/log';

    private Connection $connection;

    private NewsletterTestTransport $transport;

    protected function setUp(): void
    {
        // Compiled templates of an earlier test run may be out of date
        $this->getContainer()->get('template')->setCompileCheck(Smarty::COMPILECHECK_ON);
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->transport = new NewsletterTestTransport();
        $this->getContainer()->get(NewsletterSender::class)->transport = $this->transport;
        $this->getContainer()->get(MailTestSender::class)->transport = $this->transport;
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get('template')->setCompileCheck(Smarty::COMPILECHECK_OFF);
        $this->getContainer()->get(NewsletterSender::class)->transport = null;
        $this->getContainer()->get(MailTestSender::class)->transport = null;
        $this->getContainer()->get('cache')->clean('matchingTag', ['Shopware_Config']);
        $this->getContainer()->get('models')->clear();
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('newsletters');
    }

    public function testCreatesReadsAndChangesANewsletter(): void
    {
        $this->signIn();
        $content = '<p>Hallo {$sUser.firstname}{if $sUser.lastname} {$sUser.lastname}{/if}, <img src="{media path=\'media/image/a.jpg\'}" alt=""></p>';
        $created = $this->create(['content' => $content, 'customerGroups' => ['EK'], 'recipientGroups' => [1], 'scheduledAt' => '2030-05-01 08:30', 'published' => true]);
        $id = (int) $created['id'];

        static::assertSame([$content, 'draft', ['EK'], [1], [], '2030-05-01 08:30:00', true], [$created['content'], $created['status'], $created['customerGroups'], $created['recipientGroups'], $created['customerStreams'], $created['scheduledAt'], $created['published']]);
        // As the shop and the Ext JS backend read it
        $row = $this->connection->fetchAssociative('SELECT `groups`, status, templateID, languageID, customergroup FROM s_campaigns_mailings WHERE id = ?', [$id]);
        static::assertIsArray($row);
        $groups = unserialize((string) $row['groups'], ['allowed_classes' => false]);
        static::assertIsArray($groups);
        static::assertSame([['EK'], [1], []], array_map(array_keys(...), $groups));
        static::assertIsArray($groups[0]['EK']);
        $details = $this->getContainer()->get('modules')->Marketing()->sMailCampaignsGetDetail($id);
        static::assertIsArray($details);
        static::assertSame([['ctText', $content]], array_map(static fn (array $container): array => [$container['type'], $container['data']['html']], $details['containers']));

        // Contents of plugins stay
        $this->connection->insert('s_campaigns_containers', ['promotionID' => $id, 'value' => '', 'type' => 'ctLinks', 'description' => 'More', 'position' => 2]);
        $container = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_campaigns_links', ['parentID' => $container, 'description' => 'Shop', 'link' => 'https://shop.example.org/', 'target' => '', 'position' => 1]);
        $changed = $this->requestJson(200, 'PUT', '/v1/newsletters/' . $id, ['changed' => $created['changed'], 'subject' => 'N5 neu', 'headline' => 'Aktuell', 'recipientGroups' => [], 'scheduledAt' => null]);
        static::assertSame(['N5 neu', 'Aktuell', $content, ['EK'], [], null, ['ctLinks']], [$changed['subject'], $changed['headline'], $changed['content'], $changed['customerGroups'], $changed['recipientGroups'], $changed['scheduledAt'], $changed['otherContents']]);

        $preview = $this->requestJson(200, 'GET', '/v1/newsletters/' . $id . '/preview');
        static::assertNull($preview['error']);
        static::assertStringContainsString('Hallo Max Mustermann', $preview['html']);
        static::assertStringContainsString('https://shop.example.org/', $preview['html']);
        static::assertStringNotContainsString(self::PIXEL, $preview['html']);

        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/newsletters/' . $id, ['changed' => $created['changed'], 'subject' => 'x'])['code']);
        $this->requestJson(404, 'PUT', '/v1/newsletters/987654321', ['changed' => null]);

        $copy = $this->requestJson(201, 'POST', '/v1/newsletters/' . $id . '/duplicate');
        static::assertNotSame($id, $copy['id']);
        static::assertSame([$content, ['ctLinks'], ['EK'], 'draft'], [$copy['content'], $copy['otherContents'], $copy['customerGroups'], $copy['status']]);
        static::assertSame(2, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_campaigns_links WHERE description = 'Shop'"));

        $list = array_column($this->requestJson(200, 'GET', '/v1/newsletters?q=N5&filter[status]=draft&sort=status,-id')['data'], 'subject', 'id');
        static::assertSame([(int) $copy['id'] => 'N5 neu', $id => 'N5 neu'], $list);
        $this->requestJson(204, 'DELETE', '/v1/newsletters/' . $id);
        $this->requestJson(404, 'DELETE', '/v1/newsletters/' . $id);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_campaigns_containers WHERE promotionID = ? AND type = ?', [$id, 'ctText']));
    }

    public function testInvalidFieldsAreNamed(): void
    {
        $this->signIn();
        $problem = $this->requestJson(422, 'POST', '/v1/newsletters', ['subject' => ' ', 'templateId' => 987654, 'shopId' => 987654, 'customerGroups' => ['N5NO'], 'recipientGroups' => [987654], 'scheduledAt' => '2026-02-31 10:00', 'other' => 1]);
        static::assertEquals([
            'subject' => 'required', 'senderMail' => 'required', 'templateId' => 'not_found', 'shopId' => 'not_found', 'customerGroups' => 'not_found', 'recipientGroups' => 'not_found', 'scheduledAt' => 'invalid', 'other' => 'unknown',
        ], array_column($problem['errors'], 'code', 'field'));
        $problem = $this->requestJson(422, 'POST', '/v1/newsletters', ['subject' => "a\nb", 'senderMail' => 'nobody', 'content' => "\u{1F600}"]);
        static::assertEquals(['subject' => 'invalid', 'senderMail' => 'invalid', 'content' => 'characters'], array_column($problem['errors'], 'code', 'field'));

        $problem = $this->requestJson(409, 'POST', '/v1/newsletters', ['subject' => 'N5', 'senderMail' => 'shop@example.org', 'content' => '{if $sUser}']);
        static::assertSame(['template_error', 'content'], [$problem['code'], $problem['templateErrors'][0]['field']]);
        $this->create(['content' => '{if $sUser}', 'ignoreTemplateErrors' => true]);
    }

    public function testPreviewAndTestMailSaveNothing(): void
    {
        $this->signIn();
        $before = $this->connection->fetchOne('SELECT COUNT(*) FROM s_campaigns_mailings');
        $values = ['subject' => 'Hallo {$sUser.firstname}', 'headline' => 'Neues', 'content' => '<p>Text für {$sUser.lastname}</p>', 'senderMail' => 'shop@example.org', 'senderName' => 'Shop'];
        $preview = $this->requestJson(200, 'POST', '/v1/newsletters/preview', ['values' => $values]);

        static::assertNull($preview['error']);
        static::assertSame(['Hallo Max', 'shop@example.org', 'Shop'], [$preview['subject'], $preview['fromMail'], $preview['fromName']]);
        static::assertStringContainsString('<p>Text für Mustermann</p>', $preview['html']);
        static::assertStringContainsString('Neues', $preview['html']);
        static::assertStringNotContainsString(self::PIXEL, $preview['html']);
        static::assertStringContainsString('Text für Mustermann', $preview['text']);
        static::assertNull($this->requestJson(200, 'POST', '/v1/newsletters/preview', ['values' => ['subject' => '', 'plainText' => true]])['html']);
        $error = $this->requestJson(200, 'POST', '/v1/newsletters/preview', ['values' => ['content' => "a\n{foreach}"] + $values])['error'];
        static::assertSame(['content', 'syntax', 2], [$error['field'], $error['code'], $error['line']]);
        $this->requestJson(404, 'POST', '/v1/newsletters/preview', ['id' => 987654321]);

        static::assertSame('test@example.org', $this->requestJson(200, 'POST', '/v1/newsletters/test-mail', ['recipient' => 'test@example.org', 'values' => $values])['recipient']);
        static::assertSame(['test@example.org'], $this->recipients());
        // Whoever gets a test mail must not unsubscribe somebody with it
        static::assertStringNotContainsString('List-Unsubscribe', $this->transport->headers[0]);
        foreach ([$preview['html'], $preview['text'], $this->transport->bodies[0]] as $body) {
            static::assertMatchesRegularExpression('#sUnsubscribe[=/]1\s*("|$)#m', $body);
            static::assertDoesNotMatchRegularExpression('#sUnsubscribe[=/]\d+-#', $body);
        }
        static::assertSame($before, $this->connection->fetchOne('SELECT COUNT(*) FROM s_campaigns_mailings'));
        $this->requestJson(422, 'POST', '/v1/newsletters/test-mail', ['recipient' => 'nobody', 'values' => $values]);
        $this->requestJson(409, 'POST', '/v1/newsletters/test-mail', ['recipient' => 'test@example.org', 'values' => ['content' => '{foreach}'] + $values]);
        static::assertCount(1, $this->recipients());
    }

    /**
     * The preview registers a shop and a customer group; the own visit to the shop must not notice it.
     */
    public function testPreviewLeavesTheSessionAsItWas(): void
    {
        $this->signIn();
        $session = $this->getContainer()->get('session');
        $session->offsetSet('sUserGroup', 'H');
        $this->requestJson(200, 'POST', '/v1/newsletters/preview', ['values' => ['customerGroup' => 'EK', 'content' => 'x']]);
        static::assertSame('H', $session->offsetGet('sUserGroup'));
        $session->offsetUnset('sUserGroup');
        $this->requestJson(200, 'POST', '/v1/newsletters/preview', ['values' => ['customerGroup' => 'EK', 'content' => 'x']]);
        static::assertFalse($session->offsetExists('sUserGroup') && $session->offsetGet('sUserGroup'));
    }

    public function testReleaseNeedsTextAndRecipients(): void
    {
        $this->signIn();
        $newsletter = $this->create(['recipientGroups' => []]);
        $problem = $this->requestJson(422, 'POST', '/v1/newsletters/' . $newsletter['id'] . '/release', ['changed' => $newsletter['changed']]);
        static::assertSame(['content' => 'required', 'recipients' => 'no_recipients'], array_column($problem['errors'], 'code', 'field'));

        [$id, $changed] = $this->createForGroup(['n5-a@example.org', 'n5-b@example.org'], ['scheduledAt' => '2099-01-01 00:00']);
        static::assertSame('changed', $this->requestJson(409, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => 'h:0'])['code']);
        $released = $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed]);
        static::assertSame(['scheduled', 2, 'sending', 2], [$released['status'], $released['statistics']['recipients'], $released['run']['status'], $released['run']['total']]);
        // Waits for the term
        static::assertNotContains($released['run']['id'], array_column($this->runs()->pendingRuns(100), 'id'));
        static::assertSame('released', $this->requestJson(409, 'PUT', '/v1/newsletters/' . $id, ['changed' => $changed, 'subject' => 'x'])['code']);
        static::assertSame('released', $this->requestJson(409, 'DELETE', '/v1/newsletters/' . $id)['code']);
        $withdrawn = $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/withdraw');
        static::assertSame(['draft', 'cancelled'], [$withdrawn['status'], $withdrawn['run']['status']]);
        static::assertSame([], $this->recipients());
    }

    public function testEveryAddressGetsTheNewsletterOnce(): void
    {
        $this->signIn();
        [$id, $changed] = $this->createForGroup(['n5-a@example.org', 'n5-b@example.org', 'N5-B@example.org', 'n5-c@example.org', 'invalid'], ['content' => '<p>Für {$sUser.email}</p>']);
        // Interrupted earlier at this address: unclear, and never sent again
        static::assertTrue($this->deliveries()->claim($id, 'N5-C@example.org'));
        static::assertFalse($this->deliveries()->claim($id, 'n5-c@example.org'));

        $runId = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
        static::assertContains($runId, array_column($this->runs()->pendingRuns(100), 'id'));
        static::assertSame(3, $this->runs()->workStep($runId, NewsletterRuns::SENDING));
        static::assertEqualsCanonicalizing(['n5-a@example.org', 'n5-b@example.org'], array_map(strtolower(...), $this->recipients()));
        static::assertSame([$id], array_values(array_unique(array_map(intval(...), $this->connection->fetchFirstColumn("SELECT lastmailing FROM s_campaigns_mailaddresses WHERE email = 'n5-a@example.org'")))));

        // Another newsletter in between changes the last newsletter of the address, which counted until now
        $this->connection->executeStatement("UPDATE s_campaigns_mailaddresses SET lastmailing = 0 WHERE email LIKE 'n5-%'");
        static::assertSame(0, $this->runs()->workStep($runId, NewsletterRuns::SENDING));
        static::assertCount(2, $this->recipients());

        $newsletter = $this->requestJson(200, 'GET', '/v1/newsletters/' . $id);
        static::assertSame(['sent', ['sent' => 2, 'failed' => 0, 'skipped' => 1, 'unclear' => 1], true], [$newsletter['status'], $newsletter['statistics']['deliveries'], $newsletter['run']['finished']]);
        static::assertSame('sent', $this->requestJson(409, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $newsletter['changed']])['code']);
        static::assertSame('sent', $this->requestJson(409, 'PUT', '/v1/newsletters/' . $id, ['changed' => $newsletter['changed'], 'subject' => 'x'])['code']);
        static::assertTrue($this->requestJson(200, 'PUT', '/v1/newsletters/' . $id, ['changed' => $newsletter['changed'], 'published' => true])['published']);
        $this->requestJson(204, 'DELETE', '/v1/newsletters/' . $id);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM ' . NewsletterDeliveries::TABLE . ' WHERE newsletter_id = ?', [$id]));
    }

    public function testDeliveriesOfSentNewslettersBecomeSums(): void
    {
        $this->signIn();
        $this->connection->executeStatement('UPDATE s_campaigns_mailings SET status = 0 WHERE status = 1');
        $old = date('Y-m-d H:i:s', time() - 40 * 86400);
        $newsletters = [];
        foreach (['sent', 'recent', 'sending', 'interrupted', 'withdrawn', 'cron'] as $name) {
            [$id] = $this->createForGroup(['n5-' . $name . '@example.org']);
            $newsletters[$name] = $id;
            $this->connection->update('s_campaigns_mailings', ['status' => ['sending' => 1, 'interrupted' => 1, 'withdrawn' => 0][$name] ?? 2, 'recipients' => 4], ['id' => $id]);
            foreach (['sent', 'sent', 'failed', 'sending'] as $number => $status) {
                static::assertTrue($this->deliveries()->claim($id, $number . '@example.org'));
                if ($status !== 'sending') {
                    $this->deliveries()->finish($id, $number . '@example.org', $status);
                }
            }
            $this->connection->update(NewsletterDeliveries::TABLE, ['claimed_at' => $old], ['newsletter_id' => $id]);
            if ($name !== 'cron') {
                $open = \in_array($name, ['sending', 'interrupted'], true);
                $this->connection->insert(NewsletterRuns::TABLE, [
                    'newsletter_id' => $id, 'status' => $open ? NewsletterRuns::SENDING : ($name === 'withdrawn' ? NewsletterRuns::CANCELLED : NewsletterRuns::DONE), 'background' => (int) ($name === 'sending'),
                    'background_error' => $name === 'interrupted' ? 'send_failed' : null, 'total' => 4, 'created_at' => $old, 'finished_at' => $open ? null : ($name === 'recent' ? date('Y-m-d H:i:s') : $old),
                ]);
            }
        }
        $state = fn (string $name): array => $this->requestJson(200, 'GET', '/v1/newsletters/' . $newsletters[$name]);
        $before = array_map($state, array_combine(array_keys($newsletters), array_keys($newsletters)));
        $retention = $this->getContainer()->get(NewsletterDeliveryRetention::class);

        $this->setting(NewsletterDeliveryRetention::SETTING, 0);
        static::assertSame(0, $retention->cleanup());
        $this->setting(NewsletterDeliveryRetention::SETTING, 41);
        static::assertSame(0, $retention->cleanup());
        $this->setting(NewsletterDeliveryRetention::SETTING, 39);
        // As the daily cron job does it
        $this->getContainer()->get('events')->notify(NewsletterDeliveryRetention::EVENT);
        static::assertSame(0, $retention->cleanup());

        foreach ($newsletters as $name => $id) {
            $summed = \in_array($name, ['sent', 'cron'], true);
            static::assertSame($summed ? 0 : 4, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . NewsletterDeliveries::TABLE . ' WHERE newsletter_id = ?', [$id]), $name);
            $after = $state($name);
            static::assertSame($summed, $after['statistics']['summedAt'] !== null, $name);
            unset($before[$name]['statistics']['summedAt'], $after['statistics']['summedAt']);
            static::assertSame($before[$name], $after, $name);
        }
        static::assertSame(['sent' => 2, 'failed' => 1, 'skipped' => 0, 'unclear' => 1], $before['sent']['statistics']['deliveries']);

        // Not even if it became a draft again; a copy can be sent
        $id = $newsletters['sent'];
        $this->connection->update('s_campaigns_mailings', ['status' => 0], ['id' => $id]);
        static::assertSame('deliveries_summed', $this->requestJson(409, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $before['sent']['changed']])['code']);
        $copy = $this->requestJson(201, 'POST', '/v1/newsletters/' . $id . '/duplicate');
        static::assertNull($copy['statistics']['summedAt']);
        $copy = $this->requestJson(200, 'PUT', '/v1/newsletters/' . $copy['id'], ['changed' => $copy['changed'], 'confirmedOnly' => false]);
        static::assertSame('sending', $this->requestJson(200, 'POST', '/v1/newsletters/' . $copy['id'] . '/release', ['changed' => $copy['changed']])['status']);
        $this->requestJson(200, 'POST', '/v1/newsletters/' . $copy['id'] . '/withdraw');

        // Released by a plugin: ends without a mail
        $this->connection->update('s_campaigns_mailings', ['status' => 0], ['status' => 1]);
        $this->connection->update('s_campaigns_mailings', ['status' => 1], ['id' => $id]);
        static::assertStringContainsString('Mailing completed', $this->cron());
        static::assertSame([], $this->recipients());
        static::assertSame('sent', $state('sent')['status']);

        $this->requestJson(204, 'DELETE', '/v1/newsletters/' . $id);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM ' . NewsletterDeliveries::SUMS . ' WHERE newsletter_id = ?', [$id]));
    }

    public function testCronAddressAndRunShareTheWork(): void
    {
        $this->signIn();
        $this->connection->executeStatement('UPDATE s_campaigns_mailings SET status = 0 WHERE status = 1');
        [$id, $changed] = $this->createForGroup(['n5-a@example.org', 'n5-b@example.org', 'n5-c@example.org']);
        $runId = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
        $this->setting('MailCampaignsPerCall', 1);
        static::assertStringContainsString('1 out of 1 Mails sent successfully', $this->cron());
        static::assertStringContainsString('seconds ...', $this->cron());
        // The limit holds for both together
        static::assertSame('busy', $this->problemOfStep($runId));
        static::assertCount(1, $this->recipients());
        $this->setting('MailCampaignsPerCall', 1000);
        static::assertSame(2, $this->runs()->workStep($runId, NewsletterRuns::SENDING));
        static::assertEqualsCanonicalizing(['n5-a@example.org', 'n5-b@example.org', 'n5-c@example.org'], $this->recipients());

        $this->connection->executeStatement('UPDATE s_campaigns_mailings SET locked = NULL WHERE id = ?', [$id]);
        static::assertStringContainsString('Mailing completed', $this->cron());
        static::assertStringContainsString('Nothing to do', $this->cron());
        // The cron address has finished the run, too
        static::assertSame(NewsletterRuns::DONE, $this->runs()->runStatus($runId));
        static::assertSame('closed', $this->problemOfStep($runId));
        static::assertCount(3, $this->recipients());
    }

    /**
     * Withdrawn, changed and released again while a mail is being sent: the batch must not go on with the old text.
     */
    public function testNewReleaseEndsTheBatchWithTheOldText(): void
    {
        $this->signIn();
        [$id, $changed] = $this->createForGroup(['n5-a@example.org', 'n5-b@example.org'], ['content' => '<p>Alt</p>']);
        $first = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
        $second = 0;
        $this->transport->onSend = function () use ($id, &$second): void {
            $this->transport->onSend = null;
            $withdrawn = $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/withdraw');
            $saved = $this->requestJson(200, 'PUT', '/v1/newsletters/' . $id, ['changed' => $withdrawn['changed'], 'content' => '<p>Neu</p>']);
            $second = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $saved['changed']])['run']['id'];
        };
        static::assertSame(1, $this->runs()->workStep($first, NewsletterRuns::SENDING));
        static::assertCount(1, $this->recipients());
        static::assertSame(1, $this->runs()->workStep($second, NewsletterRuns::SENDING));
        static::assertEqualsCanonicalizing(['n5-a@example.org', 'n5-b@example.org'], $this->recipients());
        static::assertStringContainsString('Alt', $this->transport->bodies[0]);
        static::assertStringContainsString('Neu', $this->transport->bodies[1]);
    }

    public function testUnsubscribedWhileSendingAndLinkToUnsubscribe(): void
    {
        $this->signIn();
        [$id, $changed] = $this->createForGroup(['n5-a@example.org', 'n5-b@example.org']);
        $runId = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
        $this->transport->onSend = function (): void {
            $this->connection->executeStatement("DELETE FROM s_campaigns_mailaddresses WHERE email LIKE 'n5-%'");
        };
        $this->runs()->workStep($runId, NewsletterRuns::SENDING);
        static::assertCount(1, $this->recipients());
        static::assertSame(['sent' => 1, 'failed' => 0, 'skipped' => 1, 'unclear' => 0], $this->deliveries()->counts($id));
        $host = preg_quote((string) $this->connection->fetchOne('SELECT host FROM s_core_shops WHERE id = 1'), '#');
        static::assertMatchesRegularExpression('#href="https?://' . $host . '[^"]*sUnsubscribe[=/]\d+-\d+-[0-9a-f]{64}#', $this->transport->bodies[0]);
    }

    /**
     * Link and headers to unsubscribe, sent by the background worker and by the cron address.
     */
    public function testEveryRecipientGetsTheOwnLinkAndHeadersToUnsubscribe(): void
    {
        $this->signIn();
        $this->setting(NewsletterTracking::SETTING, true);
        $links = $this->getContainer()->get(NewsletterUnsubscribeLinks::class);
        foreach (['n5-run@example.org' => 1, 'n5-cron@example.org' => 1, 'n5-http@example.org' => 0] as $name => $secure) {
            $this->connection->executeStatement('UPDATE s_core_shops SET secure = ? WHERE id = 1', [$secure]);
            $this->getContainer()->get('models')->clear();
            // The cron address takes the first released newsletter
            $this->connection->executeStatement('UPDATE s_campaigns_mailings SET status = 0 WHERE status = 1');
            $emails = [$name, 'second-' . $name];
            [$id, $changed] = $this->createForGroup($emails);
            $runId = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
            $this->transport->forget();
            if ($name === 'n5-cron@example.org') {
                $this->cron();
            } else {
                $this->runs()->workStep($runId, NewsletterRuns::SENDING);
            }
            static::assertEqualsCanonicalizing($emails, $this->recipients());

            foreach ($this->recipients() as $index => $email) {
                $body = $this->transport->bodies[$index];
                static::assertStringNotContainsString($email, $body);
                static::assertSame(1, preg_match('#href="[^"]*sUnsubscribe[=/]([\d-]+-[0-9a-f]{64})\?sPartner=sCampaign' . $id . '"#', $body, $link), $body);
                static::assertSame($email, $links->resolve(NewsletterUnsubscribeLinks::FORM, $link[1]));
                // Text version: the link stands alone at the end of its line
                static::assertMatchesRegularExpression('#\shttps?://\S+/sUnsubscribe/' . $link[1] . '\s#', $body);

                $header = $this->transport->headers[$index];
                if ($secure === 0) {
                    static::assertStringNotContainsString('List-Unsubscribe', $header);
                    continue;
                }
                static::assertSame(1, preg_match_all('#^List-Unsubscribe: <(https://[!-~]+/newsletter/unsubscribe/sUnsubscribe/([\d-]+-[0-9a-f]{64}))>\r?$#m', $header, $match), $header);
                static::assertSame(1, preg_match_all('#^List-Unsubscribe-Post: List-Unsubscribe=One-Click\r?$#m', $header));
                static::assertStringNotContainsString($email, $match[1][0]);
                static::assertSame($email, $links->resolve(NewsletterUnsubscribeLinks::ONE_CLICK, $match[2][0]));
                static::assertNull($links->resolve(NewsletterUnsubscribeLinks::FORM, $match[2][0]));
            }
        }
    }

    /**
     * The term is entered in the time of PHP; the database may run in another time zone.
     */
    public function testTermDoesNotDependOnTheClockOfTheDatabase(): void
    {
        $this->signIn();
        $this->connection->executeStatement('UPDATE s_campaigns_mailings SET status = 0 WHERE status = 1');
        $zone = (string) $this->connection->fetchOne('SELECT @@session.time_zone');
        try {
            foreach (['-12:00', '+12:00'] as $other) {
                $this->connection->executeStatement('SET time_zone = ?', [$other]);
                [$due, $changed] = $this->createForGroup(['n5-due@example.org'], ['scheduledAt' => date('Y-m-d H:i', time() - 3600)]);
                $released = $this->requestJson(200, 'POST', '/v1/newsletters/' . $due . '/release', ['changed' => $changed]);
                static::assertSame('sending', $released['status'], $other);
                static::assertContains($released['run']['id'], array_column($this->runs()->pendingRuns(100), 'id'));
                $this->requestJson(200, 'POST', '/v1/newsletters/' . $due . '/withdraw');

                [$later, $changed] = $this->createForGroup(['n5-later@example.org'], ['scheduledAt' => date('Y-m-d H:i', time() + 3600)]);
                $released = $this->requestJson(200, 'POST', '/v1/newsletters/' . $later . '/release', ['changed' => $changed]);
                static::assertSame('scheduled', $released['status'], $other);
                static::assertSame('busy', $this->problemOfStep((int) $released['run']['id']));
                static::assertStringContainsString('Nothing to do', $this->cron());
                $this->requestJson(200, 'POST', '/v1/newsletters/' . $later . '/withdraw');
            }
        } finally {
            $this->connection->executeStatement('SET time_zone = ?', [$zone]);
        }
        static::assertSame([], $this->recipients());
    }

    public function testCronAddressWaitsWhenTheMailServerRefuses(): void
    {
        $this->signIn();
        $this->connection->executeStatement('UPDATE s_campaigns_mailings SET status = 0 WHERE status = 1');
        [$id, $changed] = $this->createForGroup(array_map(static fn (int $number): string => 'n5-' . $number . '@example.org', range(1, 7)));
        $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed]);
        $this->transport->refuses = true;
        static::assertStringContainsString('0 out of 7 Mails sent successfully', $this->cron());
        $locked = strtotime((string) $this->connection->fetchOne('SELECT locked FROM s_campaigns_mailings WHERE id = ?', [$id]));
        static::assertGreaterThan(time() + 600, $locked);
        static::assertStringContainsString('Wait ', $this->cron());
        static::assertSame(NewsletterSender::MAX_FAILURES, $this->deliveries()->counts($id)['failed']);
    }

    /**
     * A second connection holds the lock, as another process would.
     */
    public function testWaitsWhileAnotherProcessSends(): void
    {
        $this->signIn();
        [$id, $changed] = $this->createForGroup(['n5-a@example.org']);
        $runId = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = DriverManager::getConnection(array_filter([
            'driver' => 'pdo_mysql',
            'host' => (string) $config['host'],
            'port' => (int) ($config['port'] ?? 0),
            'unix_socket' => (string) ($config['unix_socket'] ?? ''),
            'dbname' => (string) $config['dbname'],
            'user' => (string) $config['username'],
            'password' => (string) $config['password'],
        ]));
        static::assertTrue(ShopLock::acquire($other, NewsletterDeliveries::LOCK));
        try {
            static::assertStringContainsString('Lock condition detected', $this->cron());
            static::assertSame('busy', $this->problemOfStep($runId));
            static::assertSame([], $this->recipients());
        } finally {
            $other->close();
        }
    }

    public function testStopsWhenTheMailServerRefusesAndGoesOnLater(): void
    {
        $this->signIn();
        $emails = array_map(static fn (int $number): string => 'n5-' . $number . '@example.org', range(1, 8));
        [$id, $changed] = $this->createForGroup($emails);
        $runId = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
        $this->transport->refuses = true;
        static::assertSame('send_failed', $this->problemOfStep($runId));
        $this->runs()->stopRun($runId, 'send_failed');
        $stopped = $this->requestJson(200, 'GET', '/v1/newsletters/' . $id);
        static::assertSame(['sending', false, 'send_failed', NewsletterSender::MAX_FAILURES], [$stopped['status'], $stopped['run']['background'], $stopped['run']['backgroundError'], $stopped['statistics']['deliveries']['failed']]);

        $this->transport->refuses = false;
        $resumed = $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $stopped['changed']]);
        static::assertSame([$runId, true, null], [$resumed['run']['id'], $resumed['run']['background'], $resumed['run']['backgroundError']]);
        static::assertSame(3, $this->runs()->workStep($runId, NewsletterRuns::SENDING));
        static::assertCount(3, $this->recipients());

        // Withdrawn and released again: nobody is left
        static::assertSame('paused', $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/withdraw')['status']);
        $again = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => null, 'force' => true])['run']['id'];
        static::assertNotSame($runId, $again);
        $this->runs()->workStep($again, NewsletterRuns::SENDING);
        static::assertCount(3, $this->recipients());
        static::assertSame('sent', $this->requestJson(200, 'GET', '/v1/newsletters/' . $id)['status']);
    }

    public function testMistakeInTheTextLosesNoRecipient(): void
    {
        $this->signIn();
        [$id, $changed] = $this->createForGroup(['n5-a@example.org']);
        $runId = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
        $this->connection->executeStatement("UPDATE s_campaigns_html SET html = '{foreach}' WHERE parentID IN (SELECT id FROM s_campaigns_containers WHERE promotionID = ?)", [$id]);
        $failed = false;
        $level = ob_get_level();
        try {
            $this->runs()->workStep($runId, NewsletterRuns::SENDING);
        } catch (Throwable) {
            $failed = true;
        }
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        static::assertTrue($failed);
        static::assertSame(0, array_sum($this->deliveries()->counts($id)));
    }

    public function testTrackingIsOptional(): void
    {
        $this->signIn();
        foreach ([true, false] as $enabled) {
            $this->setting(NewsletterTracking::SETTING, $enabled);
            [$id, $changed] = $this->createForGroup([($enabled ? 'n5-on' : 'n5-off') . '@example.org'], ['content' => '<a href="{$sStart}/x">Link</a>']);
            $runId = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
            $this->runs()->workStep($runId, NewsletterRuns::SENDING);
            $bodies = $this->transport->bodies;
            $body = (string) end($bodies);
            static::assertSame($enabled, str_contains($body, self::PIXEL), $body);
            static::assertSame($enabled, str_contains($body, 'sPartner=sCampaign' . $id));
            static::assertSame($enabled, $this->requestJson(200, 'GET', '/v1/newsletters/form-options')['tracking']);
        }
    }

    public function testRecipientsGroupsAndSenders(): void
    {
        $this->signIn();
        $group = (int) $this->requestJson(201, 'POST', '/v1/newsletters/groups', ['name' => 'N5 Gruppe'])['id'];
        $this->requestJson(422, 'POST', '/v1/newsletters/groups', ['name' => 'n5 gruppe']);
        static::assertSame('N5 Test', $this->requestJson(200, 'PUT', '/v1/newsletters/groups/' . $group, ['name' => 'N5 Test'])['name']);
        $recipient = $this->requestJson(201, 'POST', '/v1/newsletters/recipients', ['email' => 'n5-hand@example.org', 'groupId' => $group]);
        static::assertSame(['n5-hand@example.org', false, false, 'N5 Test'], [$recipient['email'], $recipient['confirmed'], $recipient['isCustomer'], $recipient['group']]);
        static::assertSame('taken', $this->requestJson(422, 'POST', '/v1/newsletters/recipients', ['email' => 'N5-hand@example.org', 'groupId' => $group])['errors'][0]['code']);
        $problem = $this->requestJson(422, 'POST', '/v1/newsletters/recipients', ['email' => 'x', 'groupId' => 987654]);
        static::assertSame(['email' => 'invalid', 'groupId' => 'not_found'], array_column($problem['errors'], 'code', 'field'));

        $this->connection->insert('s_campaigns_mailaddresses', ['customer' => 0, 'groupID' => $group, 'email' => 'n5-optin@example.org', 'lastmailing' => 0, 'lastread' => 0, 'added' => '2026-01-01 10:00:00', 'double_optin_confirmed' => '2026-01-01 10:05:00']);
        $this->connection->insert('s_campaigns_maildata', ['email' => 'n5-optin@example.org', 'groupID' => $group, 'firstname' => 'Erika', 'lastname' => 'Beispiel', 'added' => '2026-01-01 10:00:00']);
        $confirmed = $this->requestJson(200, 'GET', '/v1/newsletters/recipients?filter[groupId]=' . $group . '&filter[confirmed]=true')['data'];
        static::assertSame([['n5-optin@example.org', 'Erika Beispiel']], array_map(static fn (array $row): array => [$row['email'], $row['name']], $confirmed));
        static::assertSame(['total' => 2, 'unconfirmed' => 1, 'excluded' => 0], $this->requestJson(200, 'POST', '/v1/newsletters/recipient-count', ['shopId' => 1, 'recipientGroups' => [$group]]));
        static::assertSame(['total' => 1, 'unconfirmed' => 0, 'excluded' => 1], $this->requestJson(200, 'POST', '/v1/newsletters/recipient-count', ['shopId' => 1, 'recipientGroups' => [$group], 'confirmedOnly' => true]));
        static::assertSame(['total' => 0, 'unconfirmed' => 0, 'excluded' => 0], $this->requestJson(200, 'POST', '/v1/newsletters/recipient-count', ['shopId' => 1]));

        $blocked = $this->requestJson(409, 'DELETE', '/v1/newsletters/groups/' . $group);
        static::assertSame(['in_use', 'newsletter-recipient', 2], [$blocked['code'], $blocked['usages'][0]['type'], $blocked['usages'][0]['count']]);
        $second = (int) $this->requestJson(201, 'POST', '/v1/newsletters/groups', ['name' => 'N5 Zwei'])['id'];
        $moved = $this->requestJson(200, 'POST', '/v1/newsletters/recipients/move', ['ids' => [$recipient['id'], $confirmed[0]['id'], 987654321], 'groupId' => $second]);
        static::assertEquals([[$recipient['id'], $confirmed[0]['id']], [987654321]], [$moved['moved'], $moved['skipped']]);
        static::assertSame($second, (int) $this->connection->fetchOne("SELECT groupID FROM s_campaigns_maildata WHERE email = 'n5-optin@example.org'"));
        $this->requestJson(204, 'DELETE', '/v1/newsletters/groups/' . $group);
        static::assertCount(2, $this->requestJson(200, 'POST', '/v1/newsletters/recipients/delete', ['ids' => $moved['moved']])['deleted']);
        static::assertFalse($this->connection->fetchOne("SELECT 1 FROM s_campaigns_maildata WHERE email = 'n5-optin@example.org'"));

        $sender = $this->requestJson(201, 'POST', '/v1/newsletters/senders', ['email' => 'n5@example.org', 'name' => 'N5']);
        static::assertContains($sender, $this->requestJson(200, 'GET', '/v1/newsletters/senders')['data']);
        static::assertSame('N5 Shop', $this->requestJson(200, 'PUT', '/v1/newsletters/senders/' . $sender['id'], ['email' => 'n5@example.org', 'name' => 'N5 Shop'])['name']);
        $this->requestJson(422, 'POST', '/v1/newsletters/senders', ['email' => 'x', 'name' => '']);
        $this->requestJson(204, 'DELETE', '/v1/newsletters/senders/' . $sender['id']);
    }

    /**
     * Sent by the background worker and by the cron address.
     */
    public function testConfirmedOnlyLeavesOutTheOtherAddresses(): void
    {
        $this->signIn();
        foreach (['run', 'cron'] as $way) {
            $this->connection->executeStatement('UPDATE s_campaigns_mailings SET status = 0 WHERE status = 1');
            $this->transport->forget();
            $confirmed = 'n5-' . $way . '-yes@example.org';
            [$id, $changed] = $this->createForGroup([$confirmed, 'n5-' . $way . '-no@example.org'], ['confirmedOnly' => true]);

            // Nobody has confirmed yet
            $problem = $this->requestJson(422, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed]);
            static::assertSame(['recipients' => 'no_recipients'], array_column($problem['errors'], 'code', 'field'));

            $this->connection->update('s_campaigns_mailaddresses', ['double_optin_confirmed' => '2026-01-01 10:05:00'], ['email' => $confirmed]);
            $released = $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed]);
            static::assertSame([true, 1, 1], [$released['confirmedOnly'], $released['statistics']['recipients'], $released['run']['total']]);
            if ($way === 'cron') {
                $this->cron();
            } else {
                $this->runs()->workStep((int) $released['run']['id'], NewsletterRuns::SENDING);
            }
            static::assertSame([$confirmed], $this->recipients(), $way);
        }
    }

    /**
     * Released by a plugin, or the last recipient unsubscribed since: nobody got it, so it is not "sent".
     */
    public function testWithoutAnyRecipientItBecomesADraftAgain(): void
    {
        $this->signIn();
        foreach (['run', 'cron'] as $way) {
            $this->connection->executeStatement('UPDATE s_campaigns_mailings SET status = 0 WHERE status = 1');
            [$id, $changed] = $this->createForGroup(['n5-' . $way . '@example.org']);
            $runId = (int) $this->requestJson(200, 'POST', '/v1/newsletters/' . $id . '/release', ['changed' => $changed])['run']['id'];
            $this->connection->update('s_campaigns_mailings', ['nuevo5_confirmed_only' => 1], ['id' => $id]);
            if ($way === 'cron') {
                static::assertStringContainsString('No recipients', $this->cron());
                static::assertStringContainsString('Nothing to do', $this->cron());
            } else {
                static::assertSame(0, $this->runs()->workStep($runId, NewsletterRuns::SENDING));
            }
            $newsletter = $this->requestJson(200, 'GET', '/v1/newsletters/' . $id);
            static::assertSame(['draft', 'cancelled'], [$newsletter['status'], $newsletter['run']['status']], $way);
        }
        static::assertSame([], $this->recipients());
    }

    public function testNewNewslettersAreForConfirmedAddressesAndExistingOnesStay(): void
    {
        $this->signIn();
        static::assertTrue($this->requestJson(200, 'GET', '/v1/newsletters/form-options')['defaults']['confirmedOnly']);
        $created = $this->create();
        static::assertTrue($created['confirmedOnly']);
        static::assertFalse($this->create(['confirmedOnly' => false])['confirmedOnly']);
        $this->requestJson(422, 'POST', '/v1/newsletters', ['subject' => 'N5', 'senderMail' => 'shop@example.org', 'confirmedOnly' => 1]);

        // From before the setting: stays, also when something else is saved
        $this->connection->update('s_campaigns_mailings', ['nuevo5_confirmed_only' => 0], ['id' => (int) $created['id']]);
        $old = $this->requestJson(200, 'GET', '/v1/newsletters/' . $created['id']);
        static::assertFalse($old['confirmedOnly']);
        $saved = $this->requestJson(200, 'PUT', '/v1/newsletters/' . $created['id'], ['changed' => $old['changed'], 'subject' => 'N5 neu']);
        static::assertFalse($saved['confirmedOnly']);
        static::assertTrue($this->requestJson(200, 'PUT', '/v1/newsletters/' . $created['id'], ['changed' => $saved['changed'], 'confirmedOnly' => true])['confirmedOnly']);

        // A copy is a new newsletter
        $this->connection->update('s_campaigns_mailings', ['nuevo5_confirmed_only' => 0], ['id' => (int) $created['id']]);
        static::assertTrue($this->requestJson(201, 'POST', '/v1/newsletters/' . $created['id'] . '/duplicate')['confirmedOnly']);
    }

    public function testSelectionKeepsTheStoredFormat(): void
    {
        $selection = ['customerGroups' => ['EK', 'H'], 'recipientGroups' => [1], 'customerStreams' => [3]];
        static::assertSame($selection, NewsletterRecipients::decode(NewsletterRecipients::encode($selection)));
        // As the Ext JS backend and older versions write it
        static::assertSame(['customerGroups' => ['EK'], 'recipientGroups' => [1], 'customerStreams' => []], NewsletterRecipients::decode(serialize([['EK' => ['5']], [1 => '3']])));
        foreach (['', null, 'a:1:{', serialize('x')] as $broken) {
            static::assertSame(['customerGroups' => [], 'recipientGroups' => [], 'customerStreams' => []], NewsletterRecipients::decode($broken));
        }
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function create(array $values = []): array
    {
        return $this->requestJson(201, 'POST', '/v1/newsletters', $values + ['subject' => 'N5 Newsletter', 'senderMail' => 'shop@example.org', 'senderName' => 'Shop']);
    }

    /**
     * Newsletter for a new group with the given addresses, which have not confirmed their subscription.
     *
     * @param list<string>         $emails
     * @param array<string, mixed> $values
     *
     * @return array{0: int, 1: string} id and "changed"
     */
    private function createForGroup(array $emails, array $values = []): array
    {
        $this->connection->insert('s_campaigns_groups', ['name' => 'N5 ' . bin2hex(random_bytes(4))]);
        $group = (int) $this->connection->lastInsertId();
        foreach ($emails as $email) {
            $this->connection->insert('s_campaigns_mailaddresses', ['customer' => 0, 'groupID' => $group, 'email' => $email, 'lastmailing' => 0, 'lastread' => 0]);
        }
        $newsletter = $this->create($values + ['confirmedOnly' => false, 'content' => '<p>Text</p>', 'recipientGroups' => [$group]]);

        return [(int) $newsletter['id'], (string) $newsletter['changed']];
    }

    /**
     * Stored, because sending registers the shop anew and reads the settings again.
     */
    private function setting(string $name, bool|int $value): void
    {
        $this->connection->executeStatement('DELETE FROM s_core_config_values WHERE element_id = (SELECT id FROM s_core_config_elements WHERE name = ?)', [$name]);
        $this->connection->executeStatement('INSERT INTO s_core_config_values (element_id, shop_id, value) SELECT id, 1, ? FROM s_core_config_elements WHERE name = ?', [serialize($value), $name]);
        $this->getContainer()->get('cache')->clean('matchingTag', ['Shopware_Config']);
        $this->getContainer()->get('config')->setShop($this->getContainer()->get('shop'));
    }

    /**
     * Code of the problem of a step in the background, null without one.
     */
    private function problemOfStep(int $runId): ?string
    {
        try {
            $this->runs()->workStep($runId, NewsletterRuns::SENDING);
        } catch (ProblemException $exception) {
            return (string) ($exception->toArray()['code'] ?? '');
        }

        return null;
    }

    private function runs(): NewsletterRuns
    {
        return $this->getContainer()->get(NewsletterRuns::class);
    }

    private function deliveries(): NewsletterDeliveries
    {
        return $this->getContainer()->get(NewsletterDeliveries::class);
    }

    /**
     * Output of a call of the cron address.
     */
    private function cron(): string
    {
        $controller = clone $this->getContainer()->get('shopware_controllers_backend_newsletter');
        static::assertInstanceOf(Shopware_Controllers_Backend_Newsletter::class, $controller);
        $controller->setContainer($this->getContainer());
        $controller->setRequest(new Enlight_Controller_Request_RequestTestCase())->setResponse(new Enlight_Controller_Response_ResponseTestCase());
        ob_start();
        try {
            $controller->mailAction();
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * @return list<string>
     */
    private function recipients(): array
    {
        return $this->transport->accepted;
    }
}

/**
 * Accepts or refuses mails without sending them.
 */
class NewsletterTestTransport extends Zend_Mail_Transport_Abstract
{
    public bool $refuses = false;

    /**
     * Called for each mail before it is accepted
     */
    public ?Closure $onSend = null;

    /**
     * @var list<string>
     */
    public array $accepted = [];

    /**
     * @var list<string>
     */
    public array $bodies = [];

    /**
     * @var list<string>
     */
    public array $headers = [];

    public function forget(): void
    {
        $this->accepted = [];
        $this->bodies = [];
        $this->headers = [];
    }

    protected function _sendMail(): void
    {
        if ($this->refuses) {
            throw new Zend_Mail_Transport_Exception('refused');
        }
        if ($this->onSend !== null) {
            ($this->onSend)();
        }
        $this->accepted[] = (string) $this->recipients;
        $this->headers[] = (string) $this->header;
        $this->bodies[] = quoted_printable_decode((string) $this->body);
    }
}
