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
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Bundle\MailBundle;

use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Enlight_Event_EventArgs;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\MailBundle\DependencyInjection\EventListener\MailSubscriber;
use Shopware\Bundle\MailBundle\DependencyInjection\EventListener\TerminationSubscriber;
use Shopware\Bundle\MailBundle\Service\Filter\NewsletterMailFilter;
use Shopware\Bundle\MailBundle\Service\LogEntryBuilder;
use Shopware\Bundle\MailBundle\Service\LogEntryBuilderInterface;
use Shopware\Bundle\MailBundle\Service\LogService;
use Shopware\Bundle\MailBundle\Service\LogServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Mail\Contact;
use Shopware\Models\Mail\Log;
use Shopware\Models\Order\Order;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Config;

class LogServiceTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MailBundleTestTrait;

    private ModelManager $entityManager;

    private LogServiceInterface $logService;

    protected function setUp(): void
    {
        parent::setUp();

        $entityManager = $this->getContainer()->get(ModelManager::class);

        $this->entityManager = $entityManager;
        $this->logService = new LogService(
            $entityManager->getConnection(),
            new LogEntryBuilder($entityManager),
            []
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->entityManager->getRepository(Log::class)->findAll() as $entry) {
            $this->entityManager->remove($entry);
        }

        $this->entityManager->flush();

        parent::tearDown();
    }

    public function testLog(): void
    {
        $repo = $this->entityManager->getRepository(Log::class);
        $count = $repo->count([]);

        $this->logService->log($this->createSimpleMail());
        $this->logService->flush();

        static::assertSame($count + 1, $repo->count([]));

        // Long running processes flush after each mail
        $this->logService->flush();
        static::assertSame($count + 1, $repo->count([]));
    }

    public function testRecipientIsFoundWhoIsKnownAlready(): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->insert('s_mail_log_contact', ['mail_address' => 'n5known@example.org']);
        $known = (int) $connection->lastInsertId();
        $entry = new Log();
        $entry->setSubject('N5');
        $entry->setSender('shop@example.org');
        $entry->setSentAt(new DateTime());
        $entry->setRecipients(new ArrayCollection(array_map(static function (string $address): Contact {
            $contact = new Contact();
            $contact->setMailAddress($address);

            return $contact;
        }, ['N5known@example.org', 'n5new@example.org'])));
        $builder = static::createStub(LogEntryBuilderInterface::class);
        $builder->method('build')->willReturn($entry);
        $service = new LogService($connection, $builder, []);

        $service->log($this->createSimpleMail());
        $service->flush();

        $ids = $connection->fetchFirstColumn('SELECT contact_id FROM s_mail_log_recipient WHERE log_id = (SELECT MAX(id) FROM s_mail_log) ORDER BY contact_id');
        static::assertCount(2, $ids);
        static::assertSame($known, (int) $ids[0]);
    }

    /**
     * The order of the first mail was deleted between sending and logging: its entry is kept without the order, and
     * the mails after it are logged as well.
     */
    public function testEntryThatCannotBeLinkedDoesNotHoldBackTheOthers(): void
    {
        $connection = $this->entityManager->getConnection();
        $before = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM s_mail_log');
        $missing = 1 + (int) $connection->fetchOne('SELECT MAX(id) FROM s_order');
        foreach (['N5 first' => $missing, 'N5 second' => null, 'N5 third' => null] as $subject => $orderId) {
            $mail = $this->createSimpleMail();
            $mail->clearSubject();
            $mail->setSubject($subject);
            if ($orderId !== null) {
                $order = $this->entityManager->getReference(Order::class, $orderId);
                static::assertInstanceOf(Order::class, $order);
                $mail->setAssociation(LogEntryBuilder::ORDER_ASSOCIATION, $order);
                $mail->setAssociation(LogEntryBuilder::SHOP_ID_ASSOCIATION, 1);
            }
            $this->logService->log($mail);
        }

        $this->logService->flush();

        $rows = $connection->fetchAllKeyValue('SELECT subject, order_id FROM s_mail_log WHERE id > ? ORDER BY id', [$before]);
        static::assertSame(['N5 first' => null, 'N5 second' => null, 'N5 third' => null], $rows);
        static::assertSame(9, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_mail_log_recipient WHERE log_id > ?', [$before]));
    }

    /**
     * Workers run for an hour; the setting is changed meanwhile.
     */
    public function testLogIsSwitchedWhileTheProcessRuns(): void
    {
        $config = static::createStub(Shopware_Components_Config::class);
        $active = false;
        $config->method('get')->willReturnCallback(static function () use (&$active): bool {
            return $active;
        });
        $service = $this->createMock(LogServiceInterface::class);
        $service->expects(static::once())->method('log');
        $subscriber = new MailSubscriber($service, false, $config);
        $event = new Enlight_Event_EventArgs(['mail' => $this->createSimpleMail()]);

        $subscriber->onSendMail($event);
        $active = true;
        $subscriber->onSendMail($event);
    }

    /**
     * The log was off when the process started and switched on later: what was logged is written at the end.
     */
    public function testEntriesAreWrittenAtTheEndOfTheProcess(): void
    {
        $connection = $this->entityManager->getConnection();
        $before = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM s_mail_log');
        $this->logService->log($this->createSimpleMail());

        (new TerminationSubscriber($this->logService))->onTermination();

        static::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_mail_log WHERE id > ?', [$before]));
    }

    public function testKindsLeftOutAreSwitchedWhileTheProcessRuns(): void
    {
        $config = static::createStub(Shopware_Components_Config::class);
        $skipped = null;
        $config->method('get')->willReturnCallback(static function () use (&$skipped): ?array {
            return $skipped;
        });
        $filter = new NewsletterMailFilter(true, $config);
        $mail = $this->createSimpleMail();
        $mail->setAssociation(NewsletterMailFilter::NEWSLETTER_MAIL, true);

        static::assertSame($mail, $filter->filter($mail));
        $skipped = [NewsletterMailFilter::NAME];
        static::assertNull($filter->filter($mail));
    }

    public function testUpperAndLowerCaseDoNotMakeAnotherRecipient(): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->insert('s_mail_log_contact', ['mail_address' => 'n5case@example.org']);
        $mail = $this->createSimpleMail();
        $mail->clearRecipients();
        $mail->addTo('N5case@example.org');

        $this->logService->log($mail);
        $this->logService->flush();

        static::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_mail_log_recipient WHERE log_id = (SELECT MAX(id) FROM s_mail_log)'));
        static::assertSame(1, (int) $connection->fetchOne("SELECT COUNT(*) FROM s_mail_log_contact WHERE mail_address = 'n5case@example.org'"));
    }

    /**
     * The collation of the column takes both addresses for the same; they are different recipients.
     */
    public function testAccentsMakeAnotherRecipient(): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->insert('s_mail_log_contact', ['mail_address' => 'n5muller@example.org']);
        $entry = new Log();
        $entry->setSubject('N5 accent');
        $entry->setSender('info@example.org');
        $entry->setSentAt(new DateTime());
        $contact = new Contact();
        $contact->setMailAddress('n5müller@example.org');
        $entry->setRecipients(new ArrayCollection([$contact]));
        $builder = static::createStub(LogEntryBuilderInterface::class);
        $builder->method('build')->willReturn($entry);
        $service = new LogService($connection, $builder, []);

        $service->log($this->createSimpleMail());
        $service->flush();

        static::assertSame('n5müller@example.org', $connection->fetchOne(
            'SELECT c.mail_address FROM s_mail_log_contact c JOIN s_mail_log_recipient r ON r.contact_id = c.id WHERE r.log_id = (SELECT MAX(id) FROM s_mail_log)'
        ));
    }
}
