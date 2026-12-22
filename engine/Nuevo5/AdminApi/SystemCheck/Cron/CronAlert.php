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

namespace Nuevo5\AdminApi\SystemCheck\Cron;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Remembers problems of the cron jobs and warns by e-mail: collected in one mail, at most one an hour, with up to three
 * reminders and a note when everything runs again (docs/backend/system-check.md, "E-Mail-Warnung").
 *
 * @phpstan-import-type Problem from CronWatch
 * @phpstan-import-type Settings from CronAlertSettings
 *
 * @phpstan-type StoredProblem array{firstSeenAt: string, notifiedAt: string|null, reminders: int}
 */
class CronAlert
{
    public const TABLE = 's_nuevo5_cron_alert_problems';

    public const VIA_CRON = 'cron';
    public const VIA_CONSOLE = 'console';

    private const LOCK = 'nuevo5_cron_alert';

    /**
     * After a restart of the server every job is late for a moment: "nothing starts" needs a second look.
     */
    private const CONFIRMED_SECONDS = 600;

    private const MAIL_INTERVAL = 3600;

    private const REMINDER_INTERVAL = 86400;

    private const MAX_REMINDERS = 3;

    /**
     * Minutes until the next attempt after the first, second and any further failure.
     */
    private const RETRY_MINUTES = [15, 60, 360];

    public function __construct(
        private readonly Connection $connection,
        private readonly CronWatch $watch,
        private readonly CronAlertSettings $settings,
        private readonly CronAlertMailer $mailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{problems: list<Problem>, mail: string|null} mail: null, "warning", "resolved" or "failed"
     */
    public function run(string $via, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $settings = $this->settings->read();
        $found = $this->watch->read($settings['thresholdMinutes'], $now);
        if (!ShopLock::acquire($this->connection, self::LOCK)) {
            return ['problems' => $found['problems'], 'mail' => null];
        }
        try {
            // Another process may have sent a mail before the lock was free
            $settings = $this->settings->read();
            $this->settings->update([($via === self::VIA_CONSOLE ? 'seen_console_at' : 'seen_cron_at') => self::format($now)]);
            $this->remember($found['problems'], $now);

            return ['problems' => $found['problems'], 'mail' => $this->notify($found, $settings, $now)];
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
    }

    /**
     * Problems that exist when the warning is switched on are known to whoever does it: no mail right away.
     */
    public function acceptExisting(DateTimeImmutable $now): void
    {
        $this->connection->executeStatement('DELETE FROM ' . self::TABLE);
        $this->remember($this->watch->read($this->settings->read()['thresholdMinutes'], $now)['problems'], $now);
        $this->connection->executeStatement('UPDATE ' . self::TABLE . ' SET notified_at = ?', [self::format($now)]);
    }

    /**
     * @return array<string, StoredProblem> by key
     */
    public function stored(): array
    {
        $stored = [];
        foreach ($this->connection->fetchAllAssociative('SELECT * FROM ' . self::TABLE) as $row) {
            $stored[(string) $row['problem_key']] = [
                'firstSeenAt' => (string) $row['first_seen_at'],
                'notifiedAt' => $row['notified_at'] !== null ? (string) $row['notified_at'] : null,
                'reminders' => (int) $row['reminders'],
            ];
        }

        return $stored;
    }

    /**
     * @param list<Problem> $problems
     */
    private function remember(array $problems, DateTimeImmutable $now): void
    {
        foreach ($problems as $problem) {
            $this->connection->executeStatement(
                'INSERT INTO ' . self::TABLE . ' (problem_key, first_seen_at, last_seen_at) VALUES (:key, :now, :now) ON DUPLICATE KEY UPDATE last_seen_at = :now',
                ['key' => $problem['key'], 'now' => self::format($now)]
            );
        }
    }

    /**
     * @param array{problems: list<Problem>, working: list<int>} $found
     * @param Settings                                           $settings
     */
    private function notify(array $found, array $settings, DateTimeImmutable $now): ?string
    {
        $stored = $this->stored();
        $current = array_column($found['problems'], null, 'key');
        $gone = $this->gone($stored, $current, $found['working']);
        $host = $this->settings->currentHost();
        if (!$settings['active'] || $settings['recipients'] === [] || $host === null || $settings['host'] !== $host) {
            $this->forget(array_keys($gone));

            return null;
        }
        if ($settings['nextAttemptAt'] !== null && $settings['nextAttemptAt'] > self::format($now)) {
            return null;
        }

        $new = $reminders = [];
        foreach ($current as $key => $problem) {
            $state = $stored[$key];
            if ($state['notifiedAt'] === null) {
                if ($this->isDue($problem, $state, $settings['thresholdMinutes'] * 60, $now)) {
                    $new[$key] = $problem;
                }
            } elseif ($state['reminders'] < self::MAX_REMINDERS && self::age($state['notifiedAt'], $now) >= self::REMINDER_INTERVAL) {
                $reminders[$key] = $problem;
            }
        }
        if ($new !== [] || $reminders !== []) {
            if ($settings['lastMailAt'] !== null && self::age($settings['lastMailAt'], $now) < self::MAIL_INTERVAL) {
                return null;
            }

            return $this->warn($new, $reminders, $stored, $gone, $settings, $now);
        }

        $openAndReported = array_filter(array_diff_key($stored, $gone), static fn (array $state): bool => $state['notifiedAt'] !== null);
        if ($gone !== [] && $openAndReported === []) {
            if (!$this->send(fn () => $this->mailer->resolved($settings['recipients'], $now), $settings, $now)) {
                return 'failed';
            }
            $this->forget(array_keys($gone));

            return 'resolved';
        }
        $this->forget(array_keys($gone));

        return null;
    }

    /**
     * Reported problems that are over. Those nobody was told about are forgotten at once.
     *
     * @param array<string, StoredProblem> $stored
     * @param array<string, Problem>       $current
     * @param list<int>                    $working
     *
     * @return array<string, StoredProblem>
     */
    private function gone(array $stored, array $current, array $working): array
    {
        $gone = $unreported = [];
        foreach (array_diff_key($stored, $current) as $key => $state) {
            $separator = strrpos((string) $key, '-');
            // While a job works nobody knows whether it will fail again: otherwise the waiting time would start again
            // with every run
            if ($separator !== false && \in_array((int) substr((string) $key, $separator + 1), $working, true)) {
                continue;
            }
            if ($state['notifiedAt'] === null) {
                $unreported[] = (string) $key;
            } else {
                $gone[$key] = $state;
            }
        }
        $this->forget($unreported);

        return $gone;
    }

    /**
     * @param Problem       $problem
     * @param StoredProblem $state
     */
    private function isDue(array $problem, array $state, int $threshold, DateTimeImmutable $now): bool
    {
        $age = self::age($state['firstSeenAt'], $now);

        return match ($problem['type']) {
            CronWatch::CRON => $age >= self::CONFIRMED_SECONDS,
            // Six hours have already passed
            CronWatch::LONG => true,
            default => $age >= $threshold,
        };
    }

    /**
     * Notes the mail before sending it: if the process ends in between, one mail is missing instead of one being sent
     * every few minutes.
     *
     * @param array<string, Problem>       $new
     * @param array<string, Problem>       $reminders
     * @param array<string, StoredProblem> $stored
     * @param array<string, StoredProblem> $gone
     * @param Settings                     $settings
     */
    private function warn(array $new, array $reminders, array $stored, array $gone, array $settings, DateTimeImmutable $now): string
    {
        foreach ($new + $reminders as $key => $problem) {
            $this->mark($key, self::format($now), isset($reminders[$key]) ? $stored[$key]['reminders'] + 1 : 0);
        }
        $this->settings->update(['last_mail_at' => self::format($now)]);
        $problems = array_map(
            static fn (array $problem): array => $problem + ['firstSeenAt' => $stored[$problem['key']]['firstSeenAt']],
            array_values($new + $reminders)
        );
        if ($this->send(fn () => $this->mailer->warning($settings['recipients'], $problems, $new === [], $now), $settings, $now)) {
            $this->forget(array_keys($gone));

            return 'warning';
        }
        $this->settings->update(['last_mail_at' => $settings['lastMailAt']]);
        foreach ($new + $reminders as $key => $problem) {
            $this->mark($key, $stored[$key]['notifiedAt'], $stored[$key]['reminders']);
        }

        return 'failed';
    }

    /**
     * @param callable(): void $send
     * @param Settings         $settings
     */
    private function send(callable $send, array $settings, DateTimeImmutable $now): bool
    {
        try {
            $send();
        } catch (Throwable $exception) {
            $this->logger->error('The warning about the cron jobs could not be sent: ' . $exception->getMessage());
            $minutes = self::RETRY_MINUTES[min($settings['failedAttempts'], \count(self::RETRY_MINUTES) - 1)];
            $this->settings->update([
                'failed_attempts' => $settings['failedAttempts'] + 1,
                'last_error_at' => self::format($now),
                'next_attempt_at' => self::format($now->modify('+' . $minutes . ' minutes')),
            ]);

            return false;
        }
        $this->settings->update(['failed_attempts' => 0, 'last_error_at' => null, 'next_attempt_at' => null]);

        return true;
    }

    private function mark(string $key, ?string $notifiedAt, int $reminders): void
    {
        $this->connection->update(self::TABLE, ['notified_at' => $notifiedAt, 'reminders' => $reminders], ['problem_key' => $key]);
    }

    /**
     * @param list<string> $keys
     */
    private function forget(array $keys): void
    {
        foreach ($keys as $key) {
            $this->connection->delete(self::TABLE, ['problem_key' => $key]);
        }
    }

    private static function age(string $time, DateTimeImmutable $now): int
    {
        return $now->getTimestamp() - (new DateTimeImmutable($time))->getTimestamp();
    }

    private static function format(DateTimeImmutable $time): string
    {
        return $time->format('Y-m-d H:i:s');
    }
}
