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

namespace Nuevo5\AdminApi\StockNotification;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cronjob\CronjobRepository;
use Nuevo5\AdminApi\Cronjob\CronjobSummary;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Rows of the lists of articles and registrations, and the overview.
 *
 * @phpstan-import-type CronjobSummaryData from CronjobSummary
 *
 * @phpstan-type NotificationOverview array{waiting: int, sent: int, articles: int, cronjob: CronjobSummaryData|null, retentionDays: int, changed: string}
 */
final class NotificationReader
{
    public const CRON_ACTION = 'notification';

    public function __construct(
        private readonly Connection $connection,
        private readonly CronjobRepository $cronjobs,
        private readonly NotificationRetention $retention,
    ) {
    }

    /**
     * @return NotificationOverview
     */
    public function overview(): array
    {
        $counts = $this->connection->fetchAssociative(
            'SELECT COALESCE(SUM(send = 0), 0) AS waiting, COALESCE(SUM(send <> 0), 0) AS sent, COUNT(DISTINCT IF(send = 0, ordernumber, NULL)) AS articles FROM s_articles_notification'
        ) ?: ['waiting' => 0, 'sent' => 0, 'articles' => 0];
        $days = $this->retention->days();

        return [
            'waiting' => (int) $counts['waiting'],
            'sent' => (int) $counts['sent'],
            'articles' => (int) $counts['articles'],
            'cronjob' => CronjobSummary::of($this->cronjobs, self::CRON_ACTION),
            'retentionDays' => $days,
            'changed' => ChangeGuard::fingerprint(['retentionDays' => $days]),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{articleNumber: string, articleId: int|null, article: string|null, variant: string|null, waiting: int, sent: int, lastRegistered: string|null, stock: int|null, state: string}
     */
    public static function article(array $row): array
    {
        return [
            'articleNumber' => (string) $row['ordernumber'],
            'articleId' => $row['article_id'] !== null ? (int) $row['article_id'] : null,
            'article' => $row['article'] !== null ? (string) $row['article'] : null,
            'variant' => trim((string) $row['additionaltext']) !== '' ? (string) $row['additionaltext'] : null,
            'waiting' => (int) $row['waiting'],
            'sent' => (int) $row['registered'] - (int) $row['waiting'],
            'lastRegistered' => self::date($row['last_registered']),
            'stock' => $row['article_id'] !== null ? (int) $row['instock'] : null,
            'state' => self::state($row),
        ];
    }

    /**
     * What happens next, with the conditions of the cron job: "done" (nobody waits), "missing" (no such article any
     * more), "inactive" (article or variant), "disabled" (notifications of the article), "waiting" (for stock), "ready" (mails go
     * out with the next run).
     *
     * @param array<string, mixed> $row
     */
    public static function state(array $row): string
    {
        return match (true) {
            (int) $row['waiting'] === 0 => 'done',
            $row['article_id'] === null => 'missing',
            (int) $row['active'] !== 1, (int) $row['variant_active'] !== 1 => 'inactive',
            (int) $row['notification'] !== 1 => 'disabled',
            (int) $row['instock'] <= 0, (int) $row['minpurchase'] > (int) $row['instock'] => 'waiting',
            default => 'ready',
        };
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array{id: int, date: string|null, email: string, articleNumber: string, articleId: int|null, article: string|null, sent: bool, sentAt: string|null, shopId: int|null, shop: string|null, customer: array{id: int, number: string, name: string}|null}>
     */
    public function registrations(array $rows, AdminApiContext $context): array
    {
        $customers = $context->isAllowed('customer', 'read') ? $this->customers(array_map(static fn (array $row): string => (string) $row['mail'], $rows)) : [];

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'date' => self::date($row['date']),
            'email' => (string) $row['mail'],
            'articleNumber' => (string) $row['ordernumber'],
            'articleId' => $row['article_id'] !== null ? (int) $row['article_id'] : null,
            'article' => $row['article'] !== null ? (string) $row['article'] : null,
            'sent' => (int) $row['send'] !== 0,
            'sentAt' => self::date($row['sent_at']),
            'shopId' => $row['shop'] !== null ? (int) $row['language'] : null,
            'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
            'customer' => $customers[mb_strtolower((string) $row['mail'])] ?? null,
        ], $rows);
    }

    /**
     * One customer per address: an account rather than an order as guest.
     *
     * @param list<string> $emails
     *
     * @return array<string, array{id: int, number: string, name: string}>
     */
    private function customers(array $emails): array
    {
        if ($emails === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, email, customernumber, firstname, lastname FROM s_user WHERE email IN (?) ORDER BY accountmode DESC, id DESC',
            [array_values(array_unique($emails))],
            [ArrayParameterType::STRING]
        );
        $customers = [];
        foreach ($rows as $row) {
            $customers[mb_strtolower((string) $row['email'])] = [
                'id' => (int) $row['id'],
                'number' => (string) $row['customernumber'],
                'name' => trim($row['firstname'] . ' ' . $row['lastname']),
            ];
        }

        return $customers;
    }

    private static function date(mixed $value): ?string
    {
        $date = \is_string($value) && !str_starts_with($value, '0000') ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value) : false;

        return $date !== false ? $date->format(\DATE_ATOM) : null;
    }
}
