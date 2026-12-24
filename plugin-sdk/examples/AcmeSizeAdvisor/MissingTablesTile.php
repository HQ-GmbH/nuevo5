<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Dashboard\BackendLink;
use Nuevo5\AdminApi\Dashboard\DashboardTile;
use Nuevo5\AdminApi\Dashboard\TileContent;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;

final class MissingTablesTile implements DashboardTile
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'acme-size-advisor-gaps';
    }

    public function rights(): array
    {
        return [['acme_size_advisor', 'read']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(100, label: $language === 'de' ? 'Artikel ohne Größentabelle' : 'Articles without size table');
    }

    public function load(AdminApiContext $context, string $language): array
    {
        $counts = $this->connection->fetchAssociative('SELECT COUNT(*) AS active, COUNT(t.article_id) AS done FROM s_articles a LEFT JOIN acme_size_table_article t ON t.article_id = a.id WHERE a.active = 1');
        $active = (int) ($counts['active'] ?? 0);
        $missing = $active - (int) ($counts['done'] ?? 0);

        // "missing" and "active" are for the own display (admin-src/GapsTile.vue), the rows appear without it
        return ['missing' => $missing, 'active' => $active] + (new TileContent(
            [['label' => $language === 'de' ? 'Aktive Artikel ohne Tabelle' : 'Active articles without table', 'value' => (string) $missing]],
            linkLabel: $language === 'de' ? 'Größentabellen öffnen' : 'Open size tables',
            link: BackendLink::page('ext.acme-size-advisor.tables')
        ))->toArray();
    }
}
