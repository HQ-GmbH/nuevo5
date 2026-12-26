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
}
