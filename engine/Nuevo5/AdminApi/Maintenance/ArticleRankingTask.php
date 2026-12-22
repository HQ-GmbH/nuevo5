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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Top sellers, "customers also viewed" and "customers also bought". The values are exchanged article by article, so the
 * shop shows them all the time; the classic module empties the table first.
 */
class ArticleRankingTask implements MaintenanceTask
{
    private const ARTICLES = 'article';
    private const CLEANUP = 'cleanup';

    private const TABLES = [
        MaintenanceKind::TOPSELLER => 's_articles_top_seller_ro',
        MaintenanceKind::SIMILAR => 's_articles_similar_shown_ro',
        MaintenanceKind::ALSO_BOUGHT => 's_articles_also_bought_ro',
    ];

    private const BATCH = 100;

    /**
     * The container gives the services of the plugin "MarketingAggregate".
     */
    public function __construct(private readonly ContainerInterface $container, private readonly Connection $connection)
    {
    }

    public function supports(string $kind): bool
    {
        return isset(self::TABLES[$kind]);
    }

    public function stages(MaintenanceJob $job): array
    {
        return [
            new MaintenanceStage(self::ARTICLES, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles')),
            new MaintenanceStage(self::CLEANUP, 1),
        ];
    }

    public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
    {
        if ($stage->name === self::CLEANUP) {
            $this->removeUnknownArticles($job->kind);

            return MaintenanceStep::complete();
        }
        $ids = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_articles WHERE id > ? ORDER BY id LIMIT ' . self::BATCH, [$position]));
        if ($ids !== []) {
            $this->connection->transactional(fn () => $this->refresh($job->kind, $ids));
        }

        return new MaintenanceStep($ids !== [] ? max($ids) : $position, \count($ids), \count($ids) < self::BATCH);
    }

    /**
     * @param list<int> $ids
     */
    private function refresh(string $kind, array $ids): void
    {
        if ($kind === MaintenanceKind::SIMILAR) {
            $this->container->get('similarshown')->refreshArticles($ids);
        } elseif ($kind === MaintenanceKind::ALSO_BOUGHT) {
            $this->container->get('alsobought')->refreshArticles($ids);
        } else {
            foreach ($ids as $id) {
                $this->container->get('topseller')->refreshTopSellerForArticleId($id);
            }
        }
    }

    private function removeUnknownArticles(string $kind): void
    {
        $table = self::TABLES[$kind];
        $this->removeInBatches($table, 'SELECT r.id FROM ' . $table . ' r LEFT JOIN s_articles a ON a.id = r.article_id WHERE a.id IS NULL LIMIT 1000');
        // The top sellers have no second article
        if ($kind === MaintenanceKind::SIMILAR) {
            $this->removeInBatches($table, 'SELECT r.id FROM s_articles_similar_shown_ro r LEFT JOIN s_articles a ON a.id = r.related_article_id WHERE a.id IS NULL LIMIT 1000');
        } elseif ($kind === MaintenanceKind::ALSO_BOUGHT) {
            $this->removeInBatches($table, 'SELECT r.id FROM s_articles_also_bought_ro r LEFT JOIN s_articles a ON a.id = r.related_article_id WHERE a.id IS NULL LIMIT 1000');
        }
    }

    private function removeInBatches(string $table, string $select): void
    {
        while (($ids = $this->connection->fetchFirstColumn($select)) !== []) {
            $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]);
        }
    }
}
