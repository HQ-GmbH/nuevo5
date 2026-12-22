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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cronjob\CronjobRepository;
use Nuevo5\AdminApi\Cronjob\CronjobSummary;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Shopware\Bundle\MailBundle\Controllers\Backend\MailLog;
use Shopware\Bundle\MailBundle\Service\Filter\MailFilterInterface;
use Shopware\Components\CacheManager;
use Shopware\Components\ConfigWriter;

/**
 * Whether mails are logged, which are left out and how long they are kept. The cron job "MailLogCleanup" deletes old
 * entries, so it is switched here as well.
 *
 * @phpstan-import-type CronjobSummaryData from CronjobSummary
 *
 * @phpstan-type MailLogSettingsData array{active: bool, skipped: list<string>, kinds: list<string>, maximumAgeInDays: int, cleanup: CronjobSummaryData|null, entries: int, oldest: string|null, changed: string}
 */
final class MailLogSettings
{
    public const CLEANUP_ACTION = 'MailLogCleanup';

    private const MAX_AGE = 36500;

    private const FIELDS = ['active', 'skipped', 'maximumAgeInDays', 'cleanupActive'];

    /**
     * @param iterable<MailFilterInterface> $filters
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ConfigWriter $config,
        private readonly CacheManager $cacheManager,
        private readonly CronjobRepository $cronjobs,
        private readonly iterable $filters,
    ) {
    }

    /**
     * @return MailLogSettingsData
     */
    public function load(): array
    {
        $values = $this->values();
        $cronjob = $this->cronjob();
        $stock = $this->connection->fetchAssociative('SELECT COUNT(*) AS entries, MIN(sent_at) AS oldest FROM s_mail_log') ?: ['entries' => 0, 'oldest' => null];

        return $values + [
            'kinds' => array_values(array_unique(array_merge($this->kinds(), $values['skipped']))),
            'cleanup' => $cronjob,
            'entries' => (int) $stock['entries'],
            'oldest' => $stock['oldest'] !== null ? (new DateTimeImmutable((string) $stock['oldest']))->format(\DATE_ATOM) : null,
            'changed' => self::fingerprint($values, $cronjob['active'] ?? null),
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    public function save(array $body): void
    {
        $cronjob = $this->cronjob();
        $toggled = $cronjob !== null && \is_bool($body['cleanupActive'] ?? null) && $body['cleanupActive'] !== $cronjob['active'];
        if ($toggled) {
            // Not while the clean-up runs: it writes back its row at the end
            $this->cronjobs->change($cronjob['id'], fn (): bool => $this->write($body));
        } else {
            $this->connection->transactional(fn (): bool => $this->write($body));
        }
        $this->cacheManager->clearConfigCache();
    }

    /**
     * @param array<string, mixed> $body
     */
    private function write(array $body): bool
    {
        $this->connection->fetchFirstColumn(
            'SELECT id FROM s_core_config_elements WHERE name IN (?, ?, ?) FOR UPDATE',
            [MailLog::CONFIG_KEY_MAILLOG_ACTIVE, MailLog::CONFIG_KEY_MAILLOG_ACTIVE_FILTERS, MailLog::CONFIG_KEY_MAILLOG_MAX_AGE]
        );
        $values = $this->values();
        $cronjob = $this->cronjob();
        $body = ChangeGuard::check(self::fingerprint($values, $cronjob['active'] ?? null), $body);
        $fields = new BodyFields($body, self::FIELDS);
        $active = $fields->flag('active');
        $age = $fields->integer('maximumAgeInDays', 1, self::MAX_AGE);
        $skipped = $body['skipped'] ?? null;
        // Kinds of a plugin that is switched off at the moment stay chosen
        if (!\is_array($skipped) || array_diff(array_map(static fn (mixed $name): string => \is_string($name) ? $name : '', $skipped), $this->kinds(), $values['skipped']) !== []) {
            $fields->error('skipped', $skipped === null ? 'required' : 'invalid');
        }
        $cleanup = $body['cleanupActive'] ?? null;
        if ($cronjob !== null || $cleanup !== null) {
            $cleanup = $fields->flag('cleanupActive');
            if ($cronjob === null) {
                $fields->error('cleanupActive', 'unavailable');
            }
        }
        $fields->assertValid();

        $this->config->save(MailLog::CONFIG_KEY_MAILLOG_ACTIVE, $active);
        $this->config->save(MailLog::CONFIG_KEY_MAILLOG_ACTIVE_FILTERS, array_values(array_unique((array) $skipped)));
        $this->config->save(MailLog::CONFIG_KEY_MAILLOG_MAX_AGE, $age);
        if ($cronjob !== null && $cleanup !== $cronjob['active']) {
            // Without a next time the cron manager would never start it
            $this->connection->executeStatement(
                'UPDATE s_crontab SET active = :active, `next` = IF(:active = 1, COALESCE(`next`, NOW()), `next`) WHERE id = :id',
                ['active' => $cleanup === true ? 1 : 0, 'id' => $cronjob['id']]
            );
        }

        return true;
    }

    /**
     * @return array{active: bool, skipped: list<string>, maximumAgeInDays: int}
     */
    private function values(): array
    {
        $skipped = $this->config->get(MailLog::CONFIG_KEY_MAILLOG_ACTIVE_FILTERS);

        return [
            'active' => (bool) $this->config->get(MailLog::CONFIG_KEY_MAILLOG_ACTIVE),
            'skipped' => \is_array($skipped) ? array_values(array_filter($skipped, \is_string(...))) : [],
            'maximumAgeInDays' => (int) $this->config->get(MailLog::CONFIG_KEY_MAILLOG_MAX_AGE),
        ];
    }

    /**
     * @return list<string>
     */
    private function kinds(): array
    {
        $names = [];
        foreach ($this->filters as $filter) {
            $names[] = $filter->getName();
        }

        return $names;
    }

    /**
     * @return CronjobSummaryData|null
     */
    private function cronjob(): ?array
    {
        return CronjobSummary::of($this->cronjobs, self::CLEANUP_ACTION);
    }

    /**
     * @param array{active: bool, skipped: list<string>, maximumAgeInDays: int} $values
     */
    private static function fingerprint(array $values, ?bool $cleanup): string
    {
        return ChangeGuard::fingerprint($values + ['cleanup' => $cleanup]);
    }
}
