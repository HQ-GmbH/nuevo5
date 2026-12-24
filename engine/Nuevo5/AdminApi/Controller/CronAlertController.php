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

namespace Nuevo5\AdminApi\Controller;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Cronjob\CronStatus;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\MailTemplate\MailTestSender;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlert;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlertMailer;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlertSettings;
use Nuevo5\AdminApi\SystemCheck\Cron\CronWatch;
use Psr\Log\LoggerInterface;
use Shopware_Components_Config;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * E-mail warning if the cron jobs stop (docs/backend/system-check.md, "E-Mail-Warnung").
 */
final class CronAlertController
{
    /**
     * Entry of the backend log, which is also what limits the number of mails.
     */
    private const LOG_NAME = 'cron job warning';

    private const CONFLICT = 'The settings of the warning were changed in the meantime.';

    public function __construct(
        private readonly Connection $connection,
        private readonly CronAlertSettings $settings,
        private readonly CronAlert $alert,
        private readonly CronWatch $watch,
        private readonly CronAlertMailer $mailer,
        private readonly MailTestSender $limit,
        private readonly Shopware_Components_Config $config,
        private readonly LoggerInterface $logger,
        private readonly string $rootDir,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system-checks/cron-alert', methods: ['GET'], name: 'system_checks.cron_alert', acl: 'config:read')]
    public function read(Request $request, AdminApiContext $context): array
    {
        return $this->state(DashboardController::language($context));
    }

    /**
     * Switching on and changing the addresses sends a mail first: if the mail server refuses it, nothing is stored.
     * Otherwise the warning would seem to work until it is needed.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system-checks/cron-alert', methods: ['PUT'], name: 'system_checks.cron_alert.update', acl: 'config:update')]
    public function update(Request $request, AdminApiContext $context): array
    {
        $stored = $this->settings->read();
        $body = ChangeGuard::check(CronAlertSettings::fingerprint($stored), JsonBody::decode($request), self::CONFLICT);
        $recipients = $body['recipients'] ?? null;
        unset($body['recipients']);
        $fields = new BodyFields($body, ['active', 'thresholdMinutes']);
        $active = $fields->flag('active');
        $threshold = $fields->integer('thresholdMinutes', CronAlertSettings::MIN_THRESHOLD, CronAlertSettings::MAX_THRESHOLD);
        $recipients = $this->recipients($recipients, $active, $fields);
        $fields->assertValid();

        $now = new DateTimeImmutable();
        $host = $this->settings->currentHost();
        $isNew = $active && (!$stored['active'] || $stored['host'] !== $host);
        if ($active && ($isNew || $stored['recipients'] !== $recipients)) {
            if ($host === null) {
                throw new ProblemException(422, 'Unprocessable Content', 'The main shop has no domain.', 'about:blank', [], null, ['code' => 'no_host']);
            }
            $this->confirm($recipients, $context, $request, $now);
        }
        $this->connection->transactional(function () use ($stored, $active, $recipients, $threshold, $host, $now, $isNew): void {
            // Sending the mail takes a while: whatever someone else saved in the meantime stays, even with "force"
            $changed = CronAlertSettings::fingerprint($stored);
            ChangeGuard::check(CronAlertSettings::fingerprint($this->settings->read(true)), ['changed' => $changed], self::CONFLICT);
            $this->settings->save($active, $recipients, $threshold, $active ? $host : null, $now);
            if ($isNew) {
                $this->alert->acceptExisting($now);
            }
        });

        return $this->state(DashboardController::language($context));
    }

    /**
     * Test mail to the stored addresses.
     *
     * @return array{recipients: int, remaining: int}
     */
    #[AdminRoute(path: '/system-checks/cron-alert/test', methods: ['POST'], name: 'system_checks.cron_alert.test_mail', acl: 'config:update')]
    public function test(Request $request, AdminApiContext $context): array
    {
        $recipients = $this->settings->read()['recipients'];
        if ($recipients === []) {
            throw ProblemException::invalidFields([['field' => 'recipients', 'code' => 'required']]);
        }

        return ['recipients' => \count($recipients), 'remaining' => $this->confirm($recipients, $context, $request, new DateTimeImmutable())];
    }

    /**
     * @param list<string> $recipients
     */
    private function confirm(array $recipients, AdminApiContext $context, Request $request, DateTimeImmutable $now): int
    {
        $remaining = $this->limit->reserve(self::LOG_NAME, $context, $request);
        try {
            $this->mailer->confirmation($recipients, $now);
        } catch (Throwable $exception) {
            // The reason may contain names and answers of the mail server
            $this->logger->error('The test of the warning about the cron jobs could not be sent: ' . $exception->getMessage());
            throw new ProblemException(502, 'Bad Gateway', 'The mail server did not accept the mail. The log of the shop has the reason.', 'about:blank', [], $exception, ['code' => 'send_failed']);
        }

        return $remaining;
    }

    /**
     * @return list<string>
     */
    private function recipients(mixed $value, bool $required, BodyFields $fields): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            $fields->error('recipients', 'type');

            return [];
        }
        $recipients = [];
        foreach ($value as $index => $address) {
            $address = \is_string($address) ? trim($address) : '';
            if (filter_var($address, \FILTER_VALIDATE_EMAIL) === false) {
                $fields->error('recipients.' . $index, 'email');
            } elseif (!\in_array($address, $recipients, true)) {
                $recipients[] = $address;
            }
        }
        if (\count($recipients) > CronAlertSettings::MAX_RECIPIENTS) {
            $fields->error('recipients', 'too_many');
        }
        if ($required && $value === []) {
            $fields->error('recipients', 'required');
        }

        return $recipients;
    }

    /**
     * @return array<string, mixed>
     */
    private function state(string $language): array
    {
        $settings = $this->settings->read();
        $host = $this->settings->currentHost();
        $stored = $this->alert->stored();
        $problems = [];
        foreach ($this->watch->read($settings['thresholdMinutes'], new DateTimeImmutable())['problems'] as $problem) {
            $problems[] = [
                'type' => $problem['type'],
                'jobId' => $problem['jobId'] > 0 ? $problem['jobId'] : null,
                'jobName' => $problem['jobName'][$language] ?? null,
                'firstSeenAt' => CronStatus::time($stored[$problem['key']]['firstSeenAt'] ?? null),
                'notifiedAt' => CronStatus::time($stored[$problem['key']]['notifiedAt'] ?? null),
            ];
        }

        return [
            'active' => $settings['active'],
            'recipients' => $settings['recipients'],
            'thresholdMinutes' => $settings['thresholdMinutes'],
            'changed' => CronAlertSettings::fingerprint($settings),
            'suggestion' => CronAlertSettings::suggestion($this->config->get('mail')),
            'copied' => $settings['active'] && $settings['host'] !== $host,
            'lastMailAt' => CronStatus::time($settings['lastMailAt']),
            'lastErrorAt' => CronStatus::time($settings['lastErrorAt']),
            'nextAttemptAt' => CronStatus::time($settings['nextAttemptAt']),
            'seenByCronAt' => CronStatus::time($settings['seenCronAt']),
            'seenByCommandAt' => CronStatus::time($settings['seenConsoleAt']),
            'command' => '*/15 * * * * cd ' . escapeshellarg($this->rootDir) . ' && php bin/console nuevo5:cron:check --notify',
            'problems' => $problems,
        ];
    }
}
