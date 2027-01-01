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

namespace Nuevo5\Components\Newsletter;

use Doctrine\DBAL\Connection;
use Enlight_Components_Mail;
use Enlight_Template_Manager;
use Nuevo5\AdminApi\Newsletter\NewsletterRuns;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MailBundle\Service\Filter\NewsletterMailFilter;
use Shopware\Components\Routing\RouterInterface;
use Shopware\Components\Validator\EmailValidatorInterface;
use Shopware\Models\Shop\Shop;
use Shopware_Controllers_Backend_Newsletter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;
use Zend_Mail_Transport_Abstract;

/**
 * Sends a batch of a newsletter, for the cron address and for the background worker. The mails are made with the public
 * methods of the controller, because plugins hook into them. The caller holds the lock {@see NewsletterDeliveries::LOCK}
 * and has called initMailing() of the controller.
 */
class NewsletterSender
{
    /**
     * After so many failures in a row the mail server is the reason and not the addresses: the others wait.
     */
    public const MAX_FAILURES = 5;

    /**
     * How long the cron address waits after that. Every try costs addresses, because refused mails are not repeated.
     */
    private const REFUSED_SECONDS = 900;

    /**
     * Used instead of the transport of the shop, for tests.
     */
    public ?Zend_Mail_Transport_Abstract $transport = null;

    /**
     * The container gives the mail with the settings of the current shop.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly NewsletterDeliveries $deliveries,
        private readonly EmailValidatorInterface $validator,
        private readonly LoggerInterface $logger,
        private readonly NewsletterUnsubscribeLinks $links,
    ) {
    }

    /**
     * Stops early if the newsletter is withdrawn (even if it is released again at once: its text may be another one), the
     * limit is reached, the mail server refuses everything or the voucher has no code for the next recipient.
     *
     * @param array<string, mixed> $mailing row of the newsletter with its template, from initMailing()
     * @param list<string>         $emails
     * @param float|null           $seconds time limit, null for none
     * @param int|null             $limit   most addresses to claim, null for all
     *
     * @return array{claimed: int, sent: int, refused: bool, halted: string|null, complete: bool, messages: list<string>} claimed: addresses nobody else had; halted: reason from NewsletterVouchers; complete: none of the given addresses is left
     */
    public function send(Shopware_Controllers_Backend_Newsletter $controller, array $mailing, array $emails, ?float $seconds = null, ?int $limit = null): array
    {
        $id = (int) $mailing['id'];
        if ($this->deliveries->summedAt($id) !== null) {
            // Released past both backends: nobody knows any more who has it. The caller ends the newsletter.
            $this->logger->warning('A newsletter was released again after its deliveries were replaced by sums, nothing was sent.', ['newsletter' => $id]);

            return ['claimed' => 0, 'sent' => 0, 'refused' => false, 'halted' => null, 'complete' => true, 'messages' => []];
        }
        $release = $this->release($id);
        $template = $controller->initTemplate($mailing);
        $mail = clone $this->container->get('mail');
        \assert($mail instanceof Enlight_Components_Mail);
        $mail->setFrom($template->fetch('string:' . $mailing['sendermail'], $template), $template->fetch('string:' . $mailing['sendername'], $template));

        // Making the template may take long the first time and does not count
        $end = $seconds !== null ? microtime(true) + $seconds : null;
        $result = ['claimed' => 0, 'sent' => 0, 'refused' => false, 'halted' => null, 'complete' => false, 'messages' => []];
        $failures = 0;
        foreach ($emails as $email) {
            if (($end !== null && microtime(true) >= $end) || ($limit !== null && $result['claimed'] >= $limit)) {
                return $result;
            }
            if ($release === null || $this->release($id) !== $release) {
                return $result;
            }
            if (!$this->deliveries->claim($id, $email)) {
                $this->remember($id, $email);
                continue;
            }
            ++$result['claimed'];
            try {
                $user = $controller->getMailingUserByEmail($email);
                $deliverable = !empty($user['mailaddressID']) && $this->validator->isValid($user['email']);
                if ($deliverable) {
                    $this->addUnsubscribing($mail, $template, $user);
                    $controller->fillMail($mail, $template, $mailing, $user);
                }
            } catch (NewsletterVoucherException $exception) {
                $this->deliveries->release($id, $email);
                --$result['claimed'];
                $this->halt($mailing, $exception->reason);
                $result['halted'] = $exception->reason;
                $result['messages'][] = 'Sending is halted: ' . $exception->getMessage();

                return $result;
            } catch (Throwable $exception) {
                // Nothing was sent. The reason is the same for the next address, so the newsletter has to be changed
                $this->deliveries->release($id, $email);
                throw $exception;
            }
            if (!$deliverable) {
                $this->finish($id, $email, NewsletterDeliveries::SKIPPED);
                $result['messages'][] = 'Skipped invalid email';
                continue;
            }
            try {
                $mail->clearRecipients();
                $mail->addTo($user['email']);
                $mail->setAssociation(NewsletterMailFilter::NEWSLETTER_MAIL, true);
                $mail->send($this->transport);
            } catch (Throwable $exception) {
                $this->finish($id, $email, NewsletterDeliveries::FAILED);
                $this->logger->error('Sending a newsletter to one address failed: ' . $exception->getMessage(), ['newsletter' => $id]);
                $result['messages'][] = $exception->getMessage();
                if (++$failures >= self::MAX_FAILURES) {
                    $result['refused'] = true;
                    $this->connection->executeStatement('UPDATE s_campaigns_mailings SET locked = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + self::REFUSED_SECONDS), $id]);

                    return $result;
                }
                continue;
            }
            $failures = 0;
            $this->finish($id, $email, NewsletterDeliveries::SENT);
            if (++$result['sent'] === 1) {
                $this->goOn($id);
            }
        }
        $result['complete'] = true;

        return $result;
    }

    /**
     * Marks the newsletter as sent, with its run in the background, whoever sent the last mail. If there was no address at
     * all, it becomes a draft again: nobody got it, and a sent newsletter cannot be changed or released any more.
     *
     * @return bool false if it became a draft
     */
    public function complete(int $id): bool
    {
        $reached = array_sum($this->deliveries->counts($id)) > 0
            // Sent before the deliveries were stored
            || $this->connection->fetchOne('SELECT 1 FROM s_campaigns_mailaddresses WHERE lastmailing = ? LIMIT 1', [$id]) !== false;
        if ($this->connection->executeStatement('UPDATE s_campaigns_mailings SET status = ? WHERE id = ? AND status = 1', [$reached ? 2 : 0, $id]) === 0) {
            return $reached;
        }
        if (!$reached) {
            $this->logger->warning('A released newsletter has no recipients, its release was taken back.', ['newsletter' => $id]);
        }
        $this->connection->update(
            NewsletterRuns::TABLE,
            ['status' => $reached ? NewsletterRuns::DONE : NewsletterRuns::CANCELLED, 'background' => 0, 'background_error' => null, 'finished_at' => date('Y-m-d H:i:s')],
            ['newsletter_id' => $id, 'status' => NewsletterRuns::SENDING]
        );

        return $reached;
    }

    /**
     * Stores the reason in the run, where both backends find it; a newsletter released in the classic backend gets one.
     * The cron address tries again with every call and goes on by itself as soon as there are codes.
     *
     * @param array<string, mixed>                                     $mailing
     * @param NewsletterVouchers::INVALID|NewsletterVouchers::NO_CODES $reason
     */
    private function halt(array $mailing, string $reason): void
    {
        $id = (int) $mailing['id'];
        $now = date('Y-m-d H:i:s');
        // Other halted newsletters get their turn
        $this->connection->update('s_campaigns_mailings', ['locked' => $now], ['id' => $id]);
        $run = $this->connection->fetchAssociative('SELECT id, background, background_error FROM ' . NewsletterRuns::TABLE . ' WHERE newsletter_id = ? AND status = ? ORDER BY id DESC LIMIT 1', [$id, NewsletterRuns::SENDING]);
        if ($run !== false && (int) $run['background'] === 0 && $run['background_error'] === $reason) {
            return;
        }
        $values = ['background' => 0, 'background_error' => $reason];
        if ($run !== false) {
            $this->connection->update(NewsletterRuns::TABLE, $values, ['id' => (int) $run['id']]);
        } else {
            $this->connection->insert(NewsletterRuns::TABLE, $values + ['newsletter_id' => $id, 'status' => NewsletterRuns::SENDING, 'total' => (int) $mailing['recipients'], 'created_at' => $now]);
        }
        $this->logger->error('Sending a newsletter is halted, the remaining recipients wait: ' . NewsletterVouchers::MESSAGES[$reason], ['newsletter' => $id, 'subject' => $mailing['subject']]);
    }

    /**
     * There are codes again: the background worker may help, too.
     */
    private function goOn(int $id): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . NewsletterRuns::TABLE . ' SET background = 1, background_error = NULL WHERE newsletter_id = ? AND status = ? AND background_error IN (?, ?)',
            [$id, NewsletterRuns::SENDING, NewsletterVouchers::INVALID, NewsletterVouchers::NO_CODES]
        );
    }

    /**
     * Link for the templates and headers for one click in the mail program (RFC 2369 and RFC 8058). Only here: previews
     * and test mails go to somebody else than the recipient and get the form without an address.
     *
     * @param Enlight_Template_Manager $template
     * @param array<string, mixed>     $user
     */
    private function addUnsubscribing(Enlight_Components_Mail $mail, $template, array $user): void
    {
        $recipient = [(string) $user['email'], (int) $user['mailaddressID'], (int) ($user['userID'] ?? 0)];
        $reference = $this->links->reference(NewsletterUnsubscribeLinks::FORM, ...$recipient);
        $template->assign('sUnsubscribeReference', $reference, true);
        $template->assign('sUnsubscribeLink', $this->links->formUrl($this->container->get(RouterInterface::class), $reference), true);

        // The mail is used for all recipients
        $mail->clearHeader('List-Unsubscribe');
        $mail->clearHeader('List-Unsubscribe-Post');
        $shop = $this->container->get('shop');
        $url = $shop instanceof Shop ? $this->links->oneClickUrl($shop, $this->links->reference(NewsletterUnsubscribeLinks::ONE_CLICK, ...$recipient)) : null;
        if ($url !== null) {
            $mail->addHeader('List-Unsubscribe', '<' . $url . '>');
            $mail->addHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }
    }

    /**
     * Changes with every release after a withdrawal; null if the newsletter is not released.
     */
    private function release(int $id): ?int
    {
        $run = $this->connection->fetchOne(
            'SELECT COALESCE((SELECT MAX(r.id) FROM ' . NewsletterRuns::TABLE . ' r WHERE r.newsletter_id = m.id), 0) FROM s_campaigns_mailings m WHERE m.id = ? AND m.status = 1',
            [$id]
        );

        return $run !== false ? (int) $run : null;
    }

    /**
     * @param NewsletterDeliveries::SENT|NewsletterDeliveries::FAILED|NewsletterDeliveries::SKIPPED $status
     */
    private function finish(int $id, string $email, string $status): void
    {
        $this->deliveries->finish($id, $email, $status);
        $this->remember($id, $email);
    }

    /**
     * Last newsletter of the address, needed to count opened newsletters and read by plugins.
     */
    private function remember(int $id, string $email): void
    {
        $this->connection->executeStatement('UPDATE s_campaigns_mailaddresses SET lastmailing = ? WHERE email = ?', [$id, $email]);
    }
}
