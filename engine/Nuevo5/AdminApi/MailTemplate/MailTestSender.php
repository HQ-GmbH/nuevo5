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

namespace Nuevo5\AdminApi\MailTemplate;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MailBundle\Service\Filter\AdministrativeMailFilter;
use Shopware\Components\Privacy\IpAnonymizerInterface;
use Symfony\Component\HttpFoundation\Request;
use Throwable;
use Zend_Mail_Transport_Abstract;

/**
 * Sends test mails to one address, a limited number per user and hour. Every test mail is an entry of the backend log
 * (without the address), which is also what is counted.
 */
class MailTestSender
{
    public const MAX_PER_HOUR = 20;

    private const LOG_KEY = 'E-Mail-Vorlagen: Testmail';

    /**
     * Used instead of the transport of the shop, for tests.
     */
    public ?Zend_Mail_Transport_Abstract $transport = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly IpAnonymizerInterface $ipAnonymizer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Counts the test mail before it is sent, so that failed attempts count as well.
     *
     * @return int how many the user may still send within the hour
     */
    public function reserve(string $template, AdminApiContext $context, Request $request): int
    {
        $owner = self::owner($context);
        $lock = 'nuevo5_test_mail_' . substr(sha1($owner), 0, 12);
        if (!ShopLock::acquire($this->connection, $lock, 5)) {
            throw self::tooMany(5);
        }
        try {
            $now = new DateTimeImmutable();
            $sent = $this->connection->fetchFirstColumn(
                "SELECT date FROM s_core_log WHERE type = 'backend' AND `key` = ? AND value4 = ? AND date > ? ORDER BY date DESC LIMIT " . self::MAX_PER_HOUR,
                [self::LOG_KEY, $owner, $now->modify('-1 hour')->format('Y-m-d H:i:s')]
            );
            if (\count($sent) >= self::MAX_PER_HOUR) {
                $oldest = new DateTimeImmutable((string) end($sent));
                throw self::tooMany(max(1, $oldest->getTimestamp() + 3600 - $now->getTimestamp()));
            }
            $identity = $context->getIdentity();
            $ip = $request->getClientIp();
            $this->connection->insert('s_core_log', [
                'type' => 'backend',
                '`key`' => self::LOG_KEY,
                'text' => 'Test mail of the template ' . $template,
                'date' => $now->format('Y-m-d H:i:s'),
                'user' => mb_substr((string) ($identity->name ?? $identity->username ?? ''), 0, 255),
                'ip_address' => $ip !== null ? $this->ipAnonymizer->anonymize($ip) : '',
                'user_agent' => mb_substr((string) $request->headers->get('User-Agent', ''), 0, 255),
                'value4' => $owner,
            ]);

            return self::MAX_PER_HOUR - \count($sent) - 1;
        } finally {
            ShopLock::release($this->connection, $lock);
        }
    }

    public function send(RenderedMail $rendered, string $recipient): void
    {
        $mail = $rendered->mail;
        if ($mail === null) {
            throw ProblemException::badRequest('The mail could not be created.');
        }
        $subject = (string) $mail->getPlainSubject();
        $mail->clearSubject();
        // The mail contains an order that does not exist
        $mail->setSubject('[Test] ' . $subject);
        $mail->addTo($recipient);
        // Keeps the test mail out of the mail log, which is for mails to customers
        $mail->setAssociation(AdministrativeMailFilter::ADMINISTRATIVE_MAIL, true);
        try {
            $mail->send($this->transport);
        } catch (Throwable $exception) {
            // The reason may contain names and answers of the mail server
            $this->logger->error('Sending a test mail failed: ' . $exception->getMessage(), ['template' => $mail->getTemplateName()]);
            throw new ProblemException(502, 'Bad Gateway', 'The mail server did not accept the test mail. The log of the shop has the reason.', 'about:blank', [], $exception, ['code' => 'send_failed']);
        }
    }

    private static function owner(AdminApiContext $context): string
    {
        return $context->getIntegrationTokenId() !== null
            ? 'token:' . $context->getIntegrationTokenId()
            : 'user:' . (int) ($context->getIdentity()->id ?? 0);
    }

    private static function tooMany(int $seconds): ProblemException
    {
        return new ProblemException(
            429,
            'Too Many Requests',
            \sprintf('At most %d test mails per hour.', self::MAX_PER_HOUR),
            'about:blank',
            ['Retry-After' => (string) $seconds],
            null,
            ['code' => 'rate_limit', 'retryAfter' => $seconds]
        );
    }
}
