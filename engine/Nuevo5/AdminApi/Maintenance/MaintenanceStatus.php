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

namespace Nuevo5\AdminApi\Maintenance;

use Doctrine\DBAL\Connection;

/**
 * When the data were calculated last, no matter whether by a run, the cron job or a page view.
 */
class MaintenanceStatus
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return string|null "YYYY-MM-DD HH:MM:SS"; null: never or not known
     */
    public function lastUpdate(string $kind): ?string
    {
        return match ($kind) {
            // Every shop has its own time: the oldest one counts
            MaintenanceKind::SEO => $this->setting('routerlastupdate', false),
            MaintenanceKind::SEARCH => $this->setting('fuzzysearchlastupdate', true),
            MaintenanceKind::SITEMAP => $this->setting('sitemapLastRefresh', true),
            // The oldest value: every order and every visit write single new ones
            MaintenanceKind::TOPSELLER => self::time($this->connection->fetchOne('SELECT MIN(t.last_cleared) FROM s_articles_top_seller_ro t JOIN s_articles a ON a.id = t.article_id')),
            MaintenanceKind::SIMILAR => self::time($this->connection->fetchOne('SELECT MIN(init_date) FROM s_articles_similar_shown_ro')),
            MaintenanceKind::IMAGES => self::time($this->connection->fetchOne('SELECT MAX(finished_at) FROM ' . MaintenanceRuns::TABLE . ' WHERE kind = ? AND status = ?', [$kind, MaintenanceRuns::DONE])),
            default => null,
        };
    }

    private function setting(string $name, bool $latest): ?string
    {
        $values = $this->connection->fetchFirstColumn(
            'SELECT v.value
               FROM s_core_config_values v
               JOIN s_core_config_elements e ON e.id = v.element_id
               JOIN s_core_shops s ON s.id = v.shop_id AND s.active = 1
              WHERE e.name = ?',
            [$name]
        );
        $times = array_filter(array_map(static fn (mixed $value): ?string => self::time(@unserialize((string) $value, ['allowed_classes' => false])), $values));

        return match (true) {
            $times === [] => null,
            $latest => max($times),
            default => min($times),
        };
    }

    private static function time(mixed $value): ?string
    {
        if (is_numeric($value)) {
            return (int) $value > 0 ? date('Y-m-d H:i:s', (int) $value) : null;
        }

        return \is_string($value) && preg_match('/^[1-9]\d{3}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $value) === 1 ? $value : null;
    }
}
