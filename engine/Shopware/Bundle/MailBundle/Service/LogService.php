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

namespace Shopware\Bundle\MailBundle\Service;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityNotFoundException;
use Enlight_Components_Mail;
use Exception;
use Shopware\Bundle\MailBundle\Service\Filter\AdministrativeMailFilter;
use Shopware\Bundle\MailBundle\Service\Filter\MailFilterInterface;
use Shopware\Models\Mail\Log;

class LogService implements LogServiceInterface
{
    private Connection $connection;

    private LogEntryBuilderInterface $entryBuilder;

    /**
     * @var Log[]
     */
    private array $entries;

    /**
     * @var MailFilterInterface[]
     */
    private iterable $filters;

    private bool $flushError = false;

    public function __construct(Connection $connection, LogEntryBuilderInterface $entryBuilder, iterable $filters)
    {
        $this->connection = $connection;
        $this->entryBuilder = $entryBuilder;
        $this->filters = $filters;
        $this->entries = [];
    }

    /**
     * {@inheritdoc}
     */
    public function log(Enlight_Components_Mail $mail): void
    {
        foreach ($this->filters as $filter) {
            if ($filter->filter($mail) === null) {
                return;
            }
        }

        $this->entries[] = $this->entryBuilder->build($mail);
        // nuevo5: an error before does not keep a long running process from writing this one
        $this->flushError = false;
        $this->handleErrorMail($mail);
    }

    /**
     * {@inheritdoc}
     */
    public function flush(): void
    {
        if (empty($this->entries) || $this->flushError) {
            return;
        }

        // nuevo5: each entry on its own, so that one that cannot be written does not hold back the others
        $failed = [];
        $error = null;
        foreach ($this->entries as $entry) {
            try {
                $this->connection->transactional(fn () => $this->write($entry, true));
            } catch (Exception) {
                try {
                    // E.g. the order was deleted meanwhile: the mail was sent nevertheless
                    $this->connection->transactional(fn () => $this->write($entry, false));
                } catch (Exception $exception) {
                    $failed[] = $entry;
                    $error ??= $exception;
                }
            }
        }

        // Written entries are not written again by the next flush (long running processes flush repeatedly)
        $this->entries = $failed;
        if ($error !== null) {
            throw $error;
        }
    }

    /**
     * The error logger will in some cases try to send an e-mail when an uncaught exception occurs.
     * E-Mails are sent via register_shutdown_function in this case and therefore after the
     * KernelEvents::TERMINATE Event, so we have to make sure flush() is called anyway.
     */
    protected function handleErrorMail(Enlight_Components_Mail $mail): void
    {
        if ($mail->getAssociation(AdministrativeMailFilter::ADMINISTRATIVE_MAIL)) {
            try {
                $this->flush();
            } catch (Exception $exception) {
                /*
                 * flush() could throw exceptions, which would otherwise be caught by Monolog again.
                 * This is a precaution to prevent an infinite loop.
                 */
                $this->flushError = true;
            }
        }
    }

    /**
     * @param bool $linked false: without the records the entry refers to, which may be gone
     */
    private function write(Log $entry, bool $linked): void
    {
        $this->connection->insert('s_mail_log', [
            'type_id' => $linked && $entry->getType() ? $entry->getType()->getId() : null,
            'order_id' => $linked && $entry->getOrder() ? $entry->getOrder()->getId() : null,
            'shop_id' => $linked && $entry->getShop() ? $entry->getShop()->getId() : null,
            'subject' => $entry->getSubject(),
            'sender' => (string) $entry->getSender(),
            'sent_at' => $entry->getSentAt()->format('Y-m-d H:i:s'),
            'content_html' => $entry->getContentHtml(),
            'content_text' => $entry->getContentText(),
        ]);
        $mailLogId = (int) $this->connection->lastInsertId();

        foreach ($linked ? $entry->getDocuments() : [] as $document) {
            $this->connection->insert('s_mail_log_document', [
                'log_id' => $mailLogId,
                'document_id' => $document->getId(),
            ]);
        }

        foreach ($entry->getRecipients() as $recipient) {
            $contactId = $linked ? $recipient->getId() : null;
            try {
                $contactId = $contactId ?: $this->contactId($recipient->getMailAddress());
            } catch (EntityNotFoundException) {
                // The address was deleted from the log meanwhile
                continue;
            }
            $this->connection->insert('s_mail_log_recipient', ['log_id' => $mailLogId, 'contact_id' => $contactId]);
        }
    }

    private function contactId(string $address): int
    {
        $address = mb_strtolower(trim($address));
        // CAST: for the collation of the column "müller" and "muller" are the same
        $id = $this->connection->fetchOne('SELECT id FROM s_mail_log_contact WHERE mail_address = ? AND CAST(LOWER(mail_address) AS BINARY) = CAST(? AS BINARY) ORDER BY id LIMIT 1', [$address, $address]);
        if ($id !== false) {
            return (int) $id;
        }
        $this->connection->insert('s_mail_log_contact', ['mail_address' => $address]);

        return (int) $this->connection->lastInsertId();
    }
}
