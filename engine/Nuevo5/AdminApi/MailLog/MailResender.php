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

namespace Nuevo5\AdminApi\MailLog;

use Closure;
use Nuevo5\AdminApi\Form\MailTemplateInput;
use Nuevo5\AdminApi\Http\ProblemException;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MailBundle\Service\LogEntryMailBuilder;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Mail\Log;
use Throwable;
use Zend_Mail_Transport_Abstract;

/**
 * Sends a logged mail again, to the addresses the user has named. If the mail log is switched on, the new mail becomes
 * an entry of its own.
 */
class MailResender
{
    public const MAX_RECIPIENTS = 10;

    /**
     * Used instead of the transport of the shop, for tests.
     */
    public ?Zend_Mail_Transport_Abstract $transport = null;

    /**
     * @param Closure(): LogEntryMailBuilder $builder needs the mail settings of the shop, which may be broken
     */
    public function __construct(
        private readonly ModelManager $models,
        private readonly Closure $builder,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<string> the recipients
     */
    public function send(int $id, mixed $recipients): array
    {
        $entry = $this->models->find(Log::class, $id);
        if (!$entry instanceof Log) {
            throw ProblemException::notFound('Unknown mail.');
        }
        $addresses = self::addresses($recipients);
        if (!self::mayBeSentTo($entry, $addresses)) {
            throw self::refused('The mail has personal links. It can only be sent to its original recipients.', 'secret_links');
        }
        // The builder would send it from an invented address
        if (!MailTemplateInput::isAddress((string) $entry->getSender())) {
            throw self::refused('The mail has no valid sender.', 'sender_missing');
        }

        $mail = ($this->builder)()->build($entry);
        $mail->clearRecipients();
        foreach ($addresses as $address) {
            $mail->addTo($address);
        }
        try {
            $mail->send($this->transport);
        } catch (Throwable $exception) {
            // The reason may contain addresses and answers of the mail server
            $this->logger->error('Sending a logged mail again failed: ' . $exception->getMessage(), ['mail' => $id]);
            throw new ProblemException(502, 'Bad Gateway', 'The mail server did not accept the mail. The log of the shop has the reason.', 'about:blank', [], $exception, ['code' => 'send_failed']);
        }

        return $addresses;
    }

    /**
     * A link to reset the password belongs to its recipient only. The classic module uses this rule as well.
     *
     * @param list<string> $addresses
     */
    public static function mayBeSentTo(Log $entry, array $addresses): bool
    {
        if (!MailContent::hasSecret($entry->getContentHtml(), $entry->getContentText())) {
            return true;
        }
        $original = [];
        foreach ($entry->getRecipients() as $contact) {
            $original[] = mb_strtolower((string) $contact->getMailAddress());
        }

        return array_diff(array_map(mb_strtolower(...), $addresses), $original) === [];
    }

    /**
     * Addresses a mail may be sent to again: at least one, so that nobody sends to all original recipients by mistake, and
     * at most MAX_RECIPIENTS different ones. The classic module uses this rule as well.
     *
     * @return list<string>
     */
    public static function addresses(mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value) || $value === []) {
            throw ProblemException::invalidFields([['field' => 'recipients', 'code' => 'required']]);
        }
        $addresses = [];
        $errors = [];
        foreach ($value as $index => $address) {
            $address = \is_string($address) ? trim($address) : '';
            if (!MailTemplateInput::isAddress($address)) {
                $errors[] = ['field' => 'recipients.' . $index, 'code' => 'address'];
            }
            $addresses[mb_strtolower($address)] = $address;
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        if (\count($addresses) > self::MAX_RECIPIENTS) {
            throw ProblemException::invalidFields([['field' => 'recipients', 'code' => 'too_many']]);
        }

        return array_values($addresses);
    }

    private static function refused(string $detail, string $code): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code]);
    }
}
