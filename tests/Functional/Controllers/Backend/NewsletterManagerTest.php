<?php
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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use DateTime;
use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Plugin_TestCase;
use PHPUnit\Framework\Attributes\Ticket;
use Shopware\Models\Newsletter\Newsletter;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class NewsletterManagerTest extends Enlight_Components_Test_Plugin_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function setUp(): void
    {
        parent::setUp();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();

        /** @var string $sql */
        $sql = file_get_contents(__DIR__ . '/_fixtures/newsletter/mail.sql');
        static::assertIsString($sql);
        Shopware()->Models()->getConnection()->executeStatement($sql);
    }

    #[Ticket('SW-23211')]
    public function testNewsletterGroup(): void
    {
        $this->dispatch('/backend/NewsletterManager/getGroups');

        static::assertTrue($this->View()->getAssign('success'));
    }

    public function testRecipientsAreChecked(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_campaigns_groups', ['name' => 'Testgruppe']);
        $groupId = $connection->lastInsertId();
        $recipient = ['email' => ' neu@example.com ', 'groupId' => $groupId];

        $created = $this->callBackend('NewsletterManager/createRecipient', $recipient);
        static::assertTrue($created['success']);
        static::assertSame('neu@example.com', $created['data']['email']);
        static::assertFalse($this->callBackend('NewsletterManager/createRecipient', $recipient)['success']);
        static::assertFalse($this->callBackend('NewsletterManager/createRecipient', ['email' => 'keine Adresse'] + $recipient)['success']);
        static::assertFalse($this->callBackend('NewsletterManager/createRecipient', ['email' => 'zwei@example.com', 'groupId' => 999999])['success']);

        $id = $created['data']['id'];
        static::assertTrue($this->callBackend('NewsletterManager/updateRecipient', ['id' => $id] + $recipient)['success']);
        static::assertFalse($this->callBackend('NewsletterManager/updateRecipient', ['id' => $id, 'email' => 'keine Adresse', 'groupId' => $groupId])['success']);
        static::assertSame('neu@example.com', $connection->fetchOne('SELECT email FROM s_campaigns_mailaddresses WHERE id = ?', [$id]));
    }

    public function testListKeepsNewPreviews(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $ids = [];
        foreach (['today', '-3 days'] as $date) {
            $newsletter = new Newsletter();
            $newsletter->fromArray([
                'subject' => 'Vorschau', 'senderMail' => 'test@example.com', 'senderName' => 'Test', 'plaintext' => 0, 'templateId' => 1, 'languageId' => 1, 'status' => -1,
                'recipients' => 0, 'read' => 0, 'clicked' => 0, 'customerGroup' => 'EK', 'publish' => 1, 'groups' => '', 'date' => new DateTime($date),
            ]);
            Shopware()->Models()->persist($newsletter);
            Shopware()->Models()->flush();
            $ids[] = (int) $newsletter->getId();
        }

        $list = $this->callBackend('NewsletterManager/listNewsletters', ['limit' => 100]);

        static::assertTrue($list['success']);
        static::assertSame([], array_intersect($ids, array_column($list['data'], 'id')));
        static::assertSame([$ids[0]], array_map('intval', $connection->fetchFirstColumn('SELECT id FROM s_campaigns_mailings WHERE status = -1 AND id >= ?', [$ids[0]])));
    }

    /**
     * The Ext JS backend does not know the setting: new newsletters get the default, saving keeps the value.
     */
    public function testConfirmedOnlyIsNotOverwritten(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $values = [
            'subject' => 'Neu', 'senderMail' => 'test@example.com', 'senderName' => 'Test', 'plaintext' => 0, 'templateId' => 1, 'languageId' => 1, 'status' => 0, 'recipients' => 0, 'read' => 0,
            'clicked' => 0, 'customerGroup' => 'EK', 'publish' => 0, 'groups' => [], 'nuevo5_confirmed_only' => 0, 'confirmedOnly' => 0,
            'containers' => [['value' => '', 'type' => 'ctText', 'description' => '', 'position' => 1, 'text' => [['headline' => '', 'content' => 'Text', 'image' => '', 'link' => '', 'alignment' => 'left']]]],
        ];
        $created = $this->callBackend('NewsletterManager/createNewsletter', $values);
        static::assertTrue($created['success']);
        $id = (int) $created['data']['id'];
        $stored = static fn (): int => (int) $connection->fetchOne('SELECT nuevo5_confirmed_only FROM s_campaigns_mailings WHERE id = ?', [$id]);
        static::assertSame(1, $stored());

        foreach ([0, 1] as $value) {
            $connection->update('s_campaigns_mailings', ['nuevo5_confirmed_only' => $value], ['id' => $id]);
            $values['nuevo5_confirmed_only'] = $values['confirmedOnly'] = 1 - $value;
            static::assertTrue($this->callBackend('NewsletterManager/updateNewsletter', ['id' => $id, 'subject' => 'Neu ' . $value] + $values)['success']);
            static::assertSame('Neu ' . $value, $connection->fetchOne('SELECT subject FROM s_campaigns_mailings WHERE id = ?', [$id]));
            static::assertSame($value, $stored());
        }
    }

    /**
     * Without confirmed addresses sending would end at once and the newsletter would count as sent.
     */
    public function testReleaseNeedsRecipients(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_campaigns_groups', ['name' => 'Testgruppe']);
        $group = (int) $connection->lastInsertId();
        foreach (['n5-eins@example.com', 'n5-zwei@example.com'] as $email) {
            $connection->insert('s_campaigns_mailaddresses', ['customer' => 0, 'groupID' => $group, 'email' => $email, 'lastmailing' => 0, 'lastread' => 0]);
        }
        $values = [
            'subject' => 'Neu', 'senderMail' => 'test@example.com', 'senderName' => 'Test', 'plaintext' => 0, 'templateId' => 1, 'languageId' => 1, 'status' => 0, 'recipients' => 2, 'read' => 0,
            'clicked' => 0, 'customerGroup' => 'EK', 'publish' => 0, 'groups' => [['internalId' => $group, 'number' => 2, 'streamId' => null, 'groupkey' => false, 'isCustomerGroup' => false]],
            'containers' => [['value' => '', 'type' => 'ctText', 'description' => '', 'position' => 1, 'text' => [['headline' => '', 'content' => 'Text', 'image' => '', 'link' => '', 'alignment' => 'left']]]],
        ];
        $number = static fn (): int => (int) $connection->fetchOne('SELECT COUNT(*) FROM s_campaigns_mailings');
        $before = $number();
        $refused = $this->callBackend('NewsletterManager/createNewsletter', ['status' => 1] + $values);
        static::assertFalse($refused['success']);
        static::assertNotEmpty($refused['message']);
        static::assertSame($before, $number());

        // A draft can be saved; the server counts, not the client
        $created = $this->callBackend('NewsletterManager/createNewsletter', $values);
        static::assertTrue($created['success']);
        $id = (int) $created['data']['id'];
        $stored = static fn (): array => array_map(intval(...), $connection->fetchNumeric('SELECT status, recipients FROM s_campaigns_mailings WHERE id = ?', [$id]) ?: []);
        static::assertSame([0, 0], $stored());
        static::assertSame($refused['message'], $this->callBackend('NewsletterManager/releaseNewsletter', ['id' => $id, 'status' => 1])['message']);
        static::assertFalse($this->callBackend('NewsletterManager/updateNewsletter', ['id' => $id, 'status' => 1, 'subject' => 'Anders'] + $values)['success']);
        static::assertSame([0, 0], $stored());
        static::assertSame('Neu', $connection->fetchOne('SELECT subject FROM s_campaigns_mailings WHERE id = ?', [$id]));

        $connection->update('s_campaigns_mailaddresses', ['double_optin_confirmed' => '2026-01-01 10:05:00'], ['email' => 'n5-eins@example.com']);
        static::assertTrue($this->callBackend('NewsletterManager/releaseNewsletter', ['id' => $id, 'status' => 1])['success']);
        static::assertSame([1, 1], $stored());
        static::assertTrue($this->callBackend('NewsletterManager/updateNewsletter', ['id' => $id, 'status' => 1] + $values)['success']);
        static::assertSame([1, 1], $stored());

        // Sent: the number stays as it was
        $connection->update('s_campaigns_mailings', ['status' => 2], ['id' => $id]);
        $connection->delete('s_campaigns_mailaddresses', ['groupID' => $group]);
        static::assertTrue($this->callBackend('NewsletterManager/updateNewsletter', ['id' => $id, 'status' => 2] + $values)['success']);
        static::assertSame([2, 1], $stored());

        // Nobody in the group at all: another reason, also with the setting off
        $connection->update('s_campaigns_mailings', ['status' => 0, 'nuevo5_confirmed_only' => 0], ['id' => $id]);
        $empty = $this->callBackend('NewsletterManager/releaseNewsletter', ['id' => $id, 'status' => 1]);
        static::assertFalse($empty['success']);
        static::assertNotSame($refused['message'], $empty['message']);
    }

    /**
     * Nobody knows any more who has it. Everything else can still be done with it.
     */
    public function testNewsletterWithoutDeliveriesIsNotSentAgain(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->executeStatement('UPDATE s_campaigns_mailings SET status = 2, nuevo5_confirmed_only = 0 WHERE id = 1');
        $connection->insert('s_nuevo5_newsletter_delivery_sums', ['newsletter_id' => 1, 'sent' => 3, 'failed' => 0, 'skipped' => 0, 'unclear' => 0, 'created_at' => '2026-12-31 08:00:00']);
        $status = static fn (): int => (int) $connection->fetchOne('SELECT status FROM s_campaigns_mailings WHERE id = 1');

        $answer = $this->callBackend('NewsletterManager/releaseNewsletter', ['id' => 1, 'status' => 1]);
        static::assertSame([false, 2], [$answer['success'], $status()]);
        static::assertStringContainsString('Dupliziere', $answer['message']);
        static::assertSame([true, 0], [$this->callBackend('NewsletterManager/releaseNewsletter', ['id' => 1, 'status' => 0])['success'], $status()]);
        static::assertSame([false, 0], [$this->callBackend('NewsletterManager/releaseNewsletter', ['id' => 1, 'status' => 1])['success'], $status()]);
    }

    /**
     * The editor of the classic module only has the text: articles and a voucher of the new backend stay.
     */
    public function testOtherContentsStay(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $add = static function (string $type, int $position, string $value = '') use ($connection): int {
            $connection->insert('s_campaigns_containers', ['promotionID' => 1, 'value' => $value, 'type' => $type, 'description' => 'N5', 'position' => $position]);

            return (int) $connection->lastInsertId();
        };
        $articles = $add('ctArticles', 1);
        $text = $add('ctText', 2);
        $voucher = $add('ctVoucher', 3, '5');
        foreach ([$text => 'Text', $voucher => 'Code'] as $container => $html) {
            $connection->insert('s_campaigns_html', ['parentID' => $container, 'headline' => '', 'html' => $html, 'image' => '', 'link' => '', 'alignment' => 'left']);
        }
        $connection->insert('s_campaigns_articles', ['parentID' => $articles, 'articleordernumber' => 'SW10178', 'name' => 'Tuch', 'type' => 'fix', 'position' => 1]);
        $connection->update('s_campaigns_mailings', ['status' => 0], ['id' => 1]);

        $listed = array_column($this->callBackend('NewsletterManager/listNewsletters', ['limit' => 20])['data'], null, 'id')[1];
        static::assertSame(['ctText', 'ctArticles', 'ctVoucher'], array_column($listed['containers'], 'type'));
        static::assertSame('Text', $listed['containers'][0]['text']['content']);

        $containers = [['value' => '', 'type' => 'ctText', 'description' => '', 'position' => 1, 'text' => [['headline' => '', 'content' => 'Neu', 'image' => '', 'link' => '', 'alignment' => 'left']]]];
        $values = ['id' => 1, 'subject' => 'Neu', 'senderMail' => 'test@example.com', 'senderName' => 'Test', 'plaintext' => 0, 'templateId' => 1, 'languageId' => 1, 'status' => 0, 'recipients' => 2, 'read' => 0, 'clicked' => 0, 'customerGroup' => 'EK', 'publish' => 0, 'groups' => []];
        static::assertTrue($this->callBackend('NewsletterManager/updateNewsletter', $values + ['containers' => $containers])['success']);
        static::assertSame(
            [[$articles, 'ctArticles', 1, null], [$text, 'ctText', 2, 'Neu'], [$voucher, 'ctVoucher', 3, 'Code']],
            array_map(static fn (array $row): array => [(int) $row[0], $row[1], (int) $row[2], $row[3]], $connection->fetchAllNumeric('SELECT c.id, c.type, c.position, h.html FROM s_campaigns_containers c LEFT JOIN s_campaigns_html h ON h.parentID = c.id WHERE c.promotionID = 1 ORDER BY c.position'))
        );
        static::assertSame('5', $connection->fetchOne('SELECT value FROM s_campaigns_containers WHERE id = ?', [$voucher]));
    }

    public function testReleaseNeedsVoucherCodes(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_emarketing_vouchers', ['description' => 'N5', 'vouchercode' => '', 'modus' => 1, 'numberofunits' => 9, 'value' => 5, 'minimumcharge' => 0, 'shippingfree' => 0, 'ordercode' => 'N5-V', 'percental' => 0, 'numorder' => 1, 'restrictarticles' => '', 'strict' => 0, 'taxconfig' => 'default']);
        $voucher = (int) $connection->lastInsertId();
        $connection->insert('s_campaigns_containers', ['promotionID' => 1, 'value' => (string) $voucher, 'type' => 'ctVoucher', 'description' => '', 'position' => 9]);
        $connection->update('s_campaigns_mailings', ['status' => 0], ['id' => 1]);
        $release = fn (): array => $this->callBackend('NewsletterManager/releaseNewsletter', ['id' => 1, 'status' => 1]);
        $status = static fn (): int => (int) $connection->fetchOne('SELECT status FROM s_campaigns_mailings WHERE id = 1');

        $refused = $release();
        static::assertSame([false, 0], [$refused['success'], $status()]);
        static::assertStringContainsString('freie Codes', $refused['message']);
        for ($number = 0; $number < 50; ++$number) {
            $connection->insert('s_emarketing_voucher_codes', ['voucherID' => $voucher, 'code' => 'N5-' . $number, 'cashed' => 0]);
        }
        $connection->update('s_emarketing_vouchers', ['valid_to' => '2026-01-01'], ['id' => $voucher]);
        static::assertStringContainsString('nicht gültig', $release()['message']);
        $connection->update('s_emarketing_vouchers', ['valid_to' => null], ['id' => $voucher]);

        // Halted while sending: the list says why, and a new release goes on
        $connection->insert('s_nuevo5_newsletter_runs', ['newsletter_id' => 1, 'status' => 'sending', 'background' => 0, 'background_error' => 'voucher_codes', 'total' => 5, 'created_at' => '2027-01-01 08:00:00']);
        $problem = fn (): string => array_column($this->callBackend('NewsletterManager/listNewsletters', ['limit' => 20])['data'], 'problem', 'id')[1];
        static::assertSame('', $problem());
        $connection->update('s_campaigns_mailings', ['status' => 1], ['id' => 1]);
        static::assertStringContainsString('keine freien Codes', $problem());
        static::assertTrue($release()['success']);
        static::assertSame(['', 1], [$problem(), $status()]);
        static::assertEquals([1, null], $connection->fetchNumeric('SELECT background, background_error FROM s_nuevo5_newsletter_runs WHERE newsletter_id = 1'));
    }

    /**
     * From before the setting: goes to unconfirmed addresses, too, and keeps the number of the client.
     */
    public function testExistingNewslettersAreReleasedAsBefore(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->update('s_campaigns_mailings', ['status' => 0], ['id' => 1]);
        static::assertTrue($this->callBackend('NewsletterManager/releaseNewsletter', ['id' => 1, 'status' => 1])['success']);
        static::assertEquals([1, 5], $connection->fetchNumeric('SELECT status, recipients FROM s_campaigns_mailings WHERE id = 1'));
        static::assertTrue($this->callBackend('NewsletterManager/releaseNewsletter', ['id' => 1, 'status' => 0])['success']);
    }
}
