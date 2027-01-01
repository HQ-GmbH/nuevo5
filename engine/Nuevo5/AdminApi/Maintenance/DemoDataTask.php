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

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\DemoData\DemoDataInstaller;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchIndexerInterface;

/**
 * Creates or removes the demo data (option "action") and does afterwards what nuevo5:demodata:install leaves to the
 * console: caches, theme of the default shop, SEO URLs and search index. Those parts take the locks of their own runs.
 */
class DemoDataTask implements MaintenanceTask, MaintenanceCleanup
{
    public const INSTALL = 'install';
    public const REMOVE = 'remove';

    private const DATA = 'demo-data';
    private const CACHES = 'caches';
    private const THEME = 'theme';
    private const SEARCH = 'search';
    private const REFRESH = 'refresh';

    /**
     * Not those of generated classes: the worker goes on afterwards
     */
    private const CLEARED = [CacheCleaner::CONFIG, CacheCleaner::SEARCH, CacheCleaner::TEMPLATE, CacheCleaner::HTTP];

    /**
     * @param Closure(): DemoDataInstaller      $installer
     * @param Closure(): SearchIndexerInterface $indexer
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $installer,
        private readonly ThemeWarmUpTask $theme,
        private readonly SeoTask $seo,
        private readonly Closure $indexer,
        private readonly CacheCleaner $caches,
    ) {
    }

    public function supports(string $kind): bool
    {
        return $kind === MaintenanceKind::DEMO_DATA;
    }

    public function stages(MaintenanceJob $job): array
    {
        return [new MaintenanceStage(self::DATA, $this->steps($job)), ...$this->following($job)];
    }

    public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
    {
        return match ($stage->name) {
            self::DATA => $this->data($job, $position),
            self::CACHES => $this->clear(self::CLEARED),
            self::THEME => $this->theme->work(self::part(MaintenanceKind::THEME, $job, $stage->shopId), $stage, $position),
            self::SEARCH => $this->whileFree(MaintenanceKind::SEARCH, function (): MaintenanceStep {
                ($this->indexer)()->build();

                return MaintenanceStep::complete();
            }),
            self::REFRESH => $this->clear([CacheCleaner::HTTP]),
            default => $this->whileFree(MaintenanceKind::SEO, fn (): MaintenanceStep => $this->seo->work(self::part(MaintenanceKind::SEO, $job), $stage, $position)),
        };
    }

    public function cleanUp(): void
    {
        $this->caches->clear(self::CLEARED);
    }

    private function data(MaintenanceJob $job, int $step): MaintenanceStep
    {
        $installer = ($this->installer)();
        self::removes($job) ? $installer->removeStep($step) : $installer->installStep($step);
        $finished = $step + 1 >= $this->steps($job);

        // How many URLs there are depends on the articles and categories created or removed by now
        return new MaintenanceStep($step + 1, 1, $finished, following: $finished ? $this->following($job) : null, notes: $installer->kept());
    }

    /**
     * @return list<MaintenanceStage>
     */
    private function following(MaintenanceJob $job): array
    {
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $theme = array_filter(
            $this->theme->stages(self::part(MaintenanceKind::THEME, $job, $shopId)),
            static fn (MaintenanceStage $stage): bool => $stage->name === self::THEME
        );

        return [
            new MaintenanceStage(self::CACHES, 1),
            ...array_values($theme),
            ...$this->seo->stages(self::part(MaintenanceKind::SEO, $job)),
            new MaintenanceStage(self::SEARCH, 1),
            new MaintenanceStage(self::REFRESH, 1),
        ];
    }

    private function steps(MaintenanceJob $job): int
    {
        $installer = ($this->installer)();

        return self::removes($job) ? $installer->countRemoveSteps() : $installer->countInstallSteps();
    }

    /**
     * @param list<string> $names
     */
    private function clear(array $names): MaintenanceStep
    {
        PageCache::clear($this->caches, $names);

        return MaintenanceStep::complete();
    }

    /**
     * @param callable(): MaintenanceStep $work
     */
    private function whileFree(string $kind, callable $work): MaintenanceStep
    {
        $step = null;
        MaintenanceKind::whileFree($this->connection, $kind, static function () use ($work, &$step): void {
            $step = $work();
        });

        return $step ?? throw new ProblemException(409, 'Conflict', 'The same work is done elsewhere at the moment.', extensions: ['code' => 'busy']);
    }

    private static function removes(MaintenanceJob $job): bool
    {
        return ($job->options['action'] ?? null) === self::REMOVE;
    }

    private static function part(string $kind, MaintenanceJob $job, ?int $shopId = null): MaintenanceJob
    {
        return new MaintenanceJob($kind, $shopId, [], $job->startedAt);
    }
}
