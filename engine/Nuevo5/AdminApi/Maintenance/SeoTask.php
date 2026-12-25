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

use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\Components\Template\StoredTemplates;
use RuntimeException;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;
use Shopware_Components_SeoIndex;
use Smarty_Data;
use sRewriteTable;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Writes the SEO URLs of all pages again with the functions of the core. Former URLs stay and redirect.
 *
 * Same events as before: the numbers pass "Shopware_Controllers_Seo_filterCounts", the articles
 * "Shopware_Controllers_Backend_Seo_seoArticle_filterArticles", and plugins write the URLs of their own pages with
 * "Shopware_CronJob_RefreshSeoIndex_CreateRewriteTable", as in the cron job.
 */
class SeoTask implements MaintenanceTask
{
    private const CLEANUP = 'cleanup';
    private const ARTICLE = 'article';
    private const PLUGINS = 'plugins';

    /**
     * Records per step; 0: everything in one step
     */
    private const STAGES = [
        self::ARTICLE => 100,
        'category' => 250,
        'blog' => 100,
        'emotion' => 100,
        'static' => 0,
        'content' => 100,
        'supplier' => 100,
        'contentType' => 0,
    ];

    /**
     * The container gives the services that depend on the current shop, after the shop is registered.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly MaintenanceShops $shops,
        private readonly Enlight_Event_EventManager $events,
    ) {
    }

    public function supports(string $kind): bool
    {
        return $kind === MaintenanceKind::SEO;
    }

    public function stages(MaintenanceJob $job): array
    {
        $stages = [];
        foreach ($this->shops->ids($job->shopId) as $shopId) {
            if ($stages === []) {
                $stages[] = new MaintenanceStage(self::CLEANUP, 1, $shopId);
            }
            $counts = $this->shops->in($shopId, fn (): array => $this->counts($shopId)) ?? [];
            foreach (array_keys(self::STAGES) as $name) {
                if (($counts[$name] ?? 0) > 0) {
                    $stages[] = new MaintenanceStage($name, $counts[$name], $shopId);
                }
            }
            $stages[] = new MaintenanceStage(self::PLUGINS, 1, $shopId);
        }

        return $stages;
    }

    public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
    {
        // A shop deleted in the meantime needs no URLs
        return $this->shops->in((int) $stage->shopId, function (Shop $shop) use ($job, $stage, $position): MaintenanceStep {
            $categories = $this->container->get('modules')->Categories();
            $base = $categories->baseId;
            $categories->baseId = $shop->getCategory()?->getId() ?? 0;
            try {
                return $this->batch($job, $stage, $position, $shop);
            } finally {
                $categories->baseId = $base;
            }
        }) ?? MaintenanceStep::complete($stage->total);
    }

    private function batch(MaintenanceJob $job, MaintenanceStage $stage, int $position, Shop $shop): MaintenanceStep
    {
        $table = $this->container->get('modules')->RewriteTable();
        // Registers the Smarty functions of the templates
        $table->baseSetup();

        if ($stage->name === self::CLEANUP) {
            $table->sCreateRewriteTableCleanup();
            // The queries of the core leave out articles without a time of change
            $this->connection->executeStatement("UPDATE s_articles SET changetime = NOW() WHERE CAST(changetime AS CHAR) = '0000-00-00 00:00:00'");

            return MaintenanceStep::complete();
        }
        if ($stage->name === self::ARTICLE) {
            return $this->articles($table, $shop, $position);
        }

        $context = $this->container->get(ContextServiceInterface::class)->createShopContext((int) $shop->getId());
        if ($stage->name === self::PLUGINS) {
            $this->events->notify('Shopware_CronJob_RefreshSeoIndex_CreateRewriteTable', [
                'shopContext' => $context,
                'cachedTime' => new DateTime($job->startedAt),
            ]);
            // Last, so that an aborted run does not count as done; articles changed since the start are still new
            $index = $this->seoIndex();
            [, $elementId, $shopId] = $index->getCachedTime();
            $index->setCachedTime((new DateTimeImmutable($job->startedAt))->format('Y-m-d H:i:s'), (int) $elementId, (int) $shopId);

            return MaintenanceStep::complete();
        }

        $limit = self::STAGES[$stage->name] ?? 0;
        match ($stage->name) {
            'category' => $table->sCreateRewriteTableCategories($position, $limit),
            'blog' => $table->sCreateRewriteTableBlog($position, $limit, $context),
            'emotion' => $table->sCreateRewriteTableCampaigns($position, $limit),
            'static' => $table->sCreateRewriteTableStatic(),
            'content' => $table->sCreateRewriteTableContent($position, $limit, $context),
            'supplier' => $table->createManufacturerUrls($context, $position, $limit),
            'contentType' => $table->createContentTypeUrls($context),
            default => null,
        };
        if ($limit === 0) {
            return MaintenanceStep::complete($stage->total);
        }
        $next = $position + $limit;

        return new MaintenanceStep($next, min($limit, max(0, $stage->total - $position)), $next >= $stage->total);
    }

    /**
     * Pages by the id and not by the offset: articles saved during the run change their place in the order of the core
     * query, and others would be left out.
     */
    private function articles(sRewriteTable $table, Shop $shop, int $after): MaintenanceStep
    {
        $limit = self::STAGES[self::ARTICLE];
        $categoryId = $shop->getCategory()?->getId() ?? 0;
        $ids = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT a.id
               FROM s_articles a
               JOIN s_articles_categories_ro ac ON ac.articleID = a.id AND ac.categoryID = ?
              WHERE a.active = 1 AND a.id > ?
              GROUP BY a.id
              ORDER BY a.id
              LIMIT ' . $limit,
            [$categoryId, $after]
        ));
        $template = (string) $this->config()->get('sRouterArticleTemplate');
        if ($ids === [] || $template === '') {
            return new MaintenanceStep($after, \count($ids), true);
        }

        $sql = preg_replace('/\ba\.changetime\s*>\s*\?/', '$0 AND a.id IN (' . implode(',', $ids) . ')', (string) $table->getSeoArticleQuery(), 1, $replaced);
        if ($sql === null || $replaced !== 1) {
            throw new RuntimeException('The query of the SEO articles has an unknown form, probably changed by a plugin.');
        }
        $articles = $this->container->get('db')->fetchAll($sql, [$categoryId, $shop->getId(), $shop->getFallback()?->getId(), '1900-01-01']);
        $articles = $this->events->filter(
            'Shopware_Controllers_Backend_Seo_seoArticle_filterArticles',
            $table->mapArticleTranslationObjectData($articles),
            ['shop' => $shop->getId()]
        );

        $engine = $this->container->get('template');
        $data = new Smarty_Data(null, $engine);
        $data->assign('sConfig', $this->config());
        $data->assign('sRouter', $table);
        $data->assign('sCategoryStart', $categoryId);
        foreach (\is_array($articles) ? $articles : [] as $article) {
            $data->assign('sArticle', $article);
            $table->sInsertUrl('sViewport=detail&sArticle=' . $article['id'], $table->sCleanupPath(StoredTemplates::fetch($engine, $template, $data)));
        }

        return new MaintenanceStep(max($ids), \count($ids), \count($ids) < $limit);
    }

    /**
     * @return array<string, int>
     */
    private function counts(int $shopId): array
    {
        $index = $this->seoIndex();
        $counts = $this->events->filter('Shopware_Controllers_Seo_filterCounts', [
            'category' => $index->countCategories($shopId),
            'article' => $index->countArticles($shopId),
            'blog' => $index->countBlogs($shopId),
            'emotion' => $index->countEmotions(),
            'static' => $index->countStatic($shopId),
            'content' => $index->countContent($shopId),
            'supplier' => $index->countSuppliers($shopId),
            'contentType' => $index->countContentTypes(),
        ], ['shopId' => $shopId]);

        return array_map(static fn (mixed $count): int => max(0, (int) $count), \is_array($counts) ? $counts : []);
    }

    private function seoIndex(): Shopware_Components_SeoIndex
    {
        return $this->container->get('seoindex');
    }

    private function config(): Shopware_Components_Config
    {
        return $this->container->get('config');
    }
}
