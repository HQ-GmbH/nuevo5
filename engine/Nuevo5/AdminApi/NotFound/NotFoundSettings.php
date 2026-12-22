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

namespace Nuevo5\AdminApi\NotFound;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Shopware\Components\CacheManager;
use Shopware\Components\ConfigWriter;

/**
 * Whether pages that were not found are collected, and for how long. For all shops together.
 */
final class NotFoundSettings
{
    public const ACTIVE = 'nuevo5NotFoundLog';

    public const RETENTION = 'nuevo5NotFoundRetentionDays';

    public const MAX_DAYS = 365;

    public function __construct(
        private readonly Connection $connection,
        private readonly ConfigWriter $config,
        private readonly CacheManager $cacheManager,
    ) {
    }

    /**
     * @return array{active: bool, retentionDays: int}
     */
    public function values(): array
    {
        return ['active' => (bool) $this->config->get(self::ACTIVE), 'retentionDays' => $this->days()];
    }

    public function days(): int
    {
        return min(self::MAX_DAYS, max(1, (int) $this->config->get(self::RETENTION)));
    }

    public function changed(): string
    {
        return ChangeGuard::fingerprint($this->values());
    }

    /**
     * @param array<string, mixed> $body
     */
    public function save(array $body): void
    {
        $this->connection->transactional(function () use ($body): void {
            $this->connection->fetchFirstColumn('SELECT id FROM s_core_config_elements WHERE name IN (?, ?) FOR UPDATE', [self::ACTIVE, self::RETENTION]);
            $fields = new BodyFields(ChangeGuard::check($this->changed(), $body), ['active', 'retentionDays']);
            $active = $fields->flag('active');
            $days = $fields->integer('retentionDays', 1, self::MAX_DAYS);
            $fields->assertValid();
            $this->config->save(self::ACTIVE, $active);
            $this->config->save(self::RETENTION, $days);
        });
        $this->cacheManager->clearConfigCache();
    }
}
