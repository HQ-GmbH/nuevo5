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
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\MailBundle\Service\LogEntryBuilder;
use Shopware\Bundle\MailBundle\Service\LogEntryBuilderInterface;
use Shopware\Bundle\MailBundle\Service\LogService;
use Shopware\Bundle\MailBundle\Service\LogServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Mail\Contact;
use Shopware\Models\Mail\Log;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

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
}
