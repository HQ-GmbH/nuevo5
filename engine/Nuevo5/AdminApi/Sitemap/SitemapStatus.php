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

namespace Nuevo5\AdminApi\Sitemap;

use Doctrine\DBAL\Connection;
use Shopware\Bundle\SitemapBundle\SitemapListerInterface;

/**
 * Sitemap of every active shop: address for the search engines and the files generated so far.
 *
 * @phpstan-type ShopSitemap array{shopId: int, name: string, url: string|null, files: int, generatedAt: string|null}
 */
final class SitemapStatus
{
    public function __construct(private readonly Connection $connection, private readonly SitemapListerInterface $lister)
    {
    }

    /**
     * @return list<ShopSitemap>
     */
    public function shops(): array
    {
        // Language shops use the host of their main shop
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, s.base_url, COALESCE(m.host, s.host) AS host, COALESCE(m.base_path, s.base_path) AS base_path, COALESCE(m.secure, s.secure) AS secure
               FROM s_core_shops s
               LEFT JOIN s_core_shops m ON m.id = s.main_id
              WHERE s.active = 1
              ORDER BY COALESCE(m.`default`, s.`default`) DESC, COALESCE(s.main_id, s.id), s.main_id IS NOT NULL, s.position, s.id'
        );
        $shops = [];
        foreach ($rows as $row) {
            $latest = null;
            $files = $this->lister->getSitemaps((int) $row['id']);
            foreach ($files as $file) {
                $latest = max($latest ?? 0, $file->getCreated()->getTimestamp());
            }
            $host = (string) $row['host'];
            $path = trim((string) ($row['base_url'] ?? '') !== '' ? (string) $row['base_url'] : (string) $row['base_path'], '/');
            $shops[] = [
                'shopId' => (int) $row['id'],
                'name' => (string) $row['name'],
                'url' => $host === '' ? null : ((int) $row['secure'] === 1 ? 'https' : 'http') . '://' . $host . ($path === '' ? '' : '/' . $path) . '/sitemap_index.xml',
                'files' => \count($files),
                'generatedAt' => $latest === null ? null : date('Y-m-d H:i:s', $latest),
            ];
        }

        return $shops;
    }
}
