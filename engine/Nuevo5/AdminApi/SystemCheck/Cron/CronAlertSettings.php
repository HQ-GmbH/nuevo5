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
use Nuevo5\AdminApi\Form\ChangeGuard;

/**
 * The one row of the settings and the state of the e-mail warning. A table of its own instead of basic settings: these
 * could be switched on without the confirmation mail.
 *
 * @phpstan-type Settings array{active: bool, recipients: list<string>, thresholdMinutes: int, host: string|null, lastMailAt: string|null, nextAttemptAt: string|null, lastErrorAt: string|null, failedAttempts: int, seenCronAt: string|null, seenConsoleAt: string|null}
 */
class CronAlertSettings
{
    public const TABLE = 's_nuevo5_cron_alert';

    public const DEFAULT_THRESHOLD = 60;
    public const MIN_THRESHOLD = 15;
    public const MAX_THRESHOLD = 1440;
    public const MAX_RECIPIENTS = 5;

    /**
     * Address of the installation: nobody reads it.
     */
    private const EXAMPLE = 'info@example.com';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param bool $lock keeps others from changing the settings until the transaction ends
     *
     * @return Settings
     */
    public function read(bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = 1' . ($lock ? ' FOR UPDATE' : '')) ?: [];
        $recipients = json_decode((string) ($row['recipients'] ?? ''), true);

        return [
            'active' => (int) ($row['active'] ?? 0) === 1,
            'recipients' => \is_array($recipients) ? array_values(array_filter($recipients, is_string(...))) : [],
            'thresholdMinutes' => (int) ($row['threshold_minutes'] ?? self::DEFAULT_THRESHOLD),
            'host' => self::text($row['host'] ?? null),
            'lastMailAt' => self::text($row['last_mail_at'] ?? null),
            'nextAttemptAt' => self::text($row['next_attempt_at'] ?? null),
            'lastErrorAt' => self::text($row['last_error_at'] ?? null),
            'failedAttempts' => (int) ($row['failed_attempts'] ?? 0),
            'seenCronAt' => self::text($row['seen_cron_at'] ?? null),
            'seenConsoleAt' => self::text($row['seen_console_at'] ?? null),
        ];
    }

    /**
     * @param Settings $settings
     */
    public static function fingerprint(array $settings): string
    {
        return ChangeGuard::fingerprint(array_intersect_key($settings, ['active' => 0, 'recipients' => 0, 'thresholdMinutes' => 0]));
    }

    /**
     * @param list<string> $recipients
     */
    public function save(bool $active, array $recipients, int $thresholdMinutes, ?string $host, DateTimeImmutable $now): void
    {
        $this->update([
            'active' => (int) $active,
            'recipients' => json_encode($recipients, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'threshold_minutes' => $thresholdMinutes,
            'host' => $host,
            'next_attempt_at' => null,
            'last_error_at' => null,
            'failed_attempts' => 0,
            'changed_at' => $now->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string, int|string|null> $values
     */
    public function update(array $values): void
    {
        $this->connection->executeStatement('INSERT IGNORE INTO ' . self::TABLE . ' (id) VALUES (1)');
        $query = $this->connection->createQueryBuilder()->update(self::TABLE)->where('id = 1');
        foreach ($values as $column => $value) {
            $query->set($column, ':' . $column)->setParameter($column, $value);
        }
        $query->executeStatement();
    }

    /**
     * Copies of a shop, e.g. for tests, have another address: they must not send warnings in the name of the original.
     */
    public function currentHost(): ?string
    {
        $host = $this->connection->fetchOne('SELECT host FROM s_core_shops WHERE `default` = 1 AND main_id IS NULL ORDER BY id LIMIT 1');

        return \is_string($host) && trim($host) !== '' ? mb_strtolower(trim($host)) : null;
    }

    /**
     * Address of the operator, only as a proposal.
     */
    public static function suggestion(mixed $shopMail): ?string
    {
        return \is_string($shopMail) && $shopMail !== self::EXAMPLE && filter_var($shopMail, \FILTER_VALIDATE_EMAIL) !== false ? $shopMail : null;
    }

    private static function text(mixed $value): ?string
    {
        return $value !== null ? (string) $value : null;
    }
}
