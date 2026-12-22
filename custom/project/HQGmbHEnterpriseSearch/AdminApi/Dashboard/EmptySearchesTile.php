<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Dashboard;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\AdminApi\AclResource;
use Nuevo5\AdminApi\Dashboard\BackendLink;
use Nuevo5\AdminApi\Dashboard\DashboardTile;
use Nuevo5\AdminApi\Dashboard\TileContent;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Tile of the start page: what visitors searched for most often in the last 30 days without finding anything. Synonyms
 * help with these terms.
 */
final class EmptySearchesTile implements DashboardTile
{
    public const NAME = 'hq-empty-searches';

    private const MAX = 5;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function rights(): array
    {
        return [[AclResource::NAME, AclResource::READ]];
    }

    public function info(string $language): TileInfo
    {
        return $language === 'de'
            ? new TileInfo(100, label: 'Suche ohne Treffer', hint: 'Liefert HQ Enterprise Suche')
            : new TileInfo(100, label: 'Searches without results', hint: 'Provided by HQ Enterprise Search');
    }

    public function load(AdminApiContext $context, string $language): array
    {
        $german = $language === 'de';
        $rows = $this->connection->fetchAllAssociative(
            'SELECT searchTerm, searchesCount FROM s_plugin_hq_enterprise_search_statistics
             WHERE resultsCount = 0 AND lastSearchDate >= NOW() - INTERVAL 30 DAY
             ORDER BY searchesCount DESC, searchTerm LIMIT ' . self::MAX
        );

        return (new TileContent(
            array_map(static fn (array $row): array => [
                'label' => $german ? '„' . $row['searchTerm'] . '“' : '“' . $row['searchTerm'] . '”',
                'value' => $row['searchesCount'] . ($german ? '-mal' : ' times'),
            ], $rows),
            $german ? 'Jede Suche der letzten 30 Tage hatte Treffer.' : 'Every search of the last 30 days had results.',
            $german ? 'Synonyme pflegen' : 'Edit synonyms',
            BackendLink::page('hq-enterprise-search')
        ))->toArray();
    }
}
