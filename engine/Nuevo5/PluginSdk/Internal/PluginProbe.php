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

namespace Nuevo5\PluginSdk\Internal;

use Nuevo5\AdminApi\Dashboard\DashboardRegistry;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\GlobalSearch\GlobalSearch;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\ListExport\ExportableLists;
use Nuevo5\AdminApi\Listing\ExtraColumns;
use Nuevo5\AdminApi\Report\ReportRegistry;
use Nuevo5\AdminApi\Routing\PluginRouteGuard;
use Nuevo5\AdminApi\Routing\RouteLoader;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\SystemCheck\SystemCheckRegistry;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Throwable;

/**
 * Asks everything a plugin adds to the backend once: names, rights and descriptions, never data. What the running shop
 * would only leave out becomes visible before the plugin is switched on.
 *
 * @phpstan-import-type Fault from PluginFaults
 */
final class PluginProbe
{
    /**
     * @param iterable<iterable<object>> $others registers and services that report their mistakes when they are read
     */
    public function __construct(
        private readonly PluginFaults $faults,
        private readonly ExtensionRegistry $extensions,
        private readonly AdminApiHandler $handler,
        private readonly PluginRouteGuard $guard,
        private readonly ExportableLists $lists,
        private readonly DashboardRegistry $dashboard,
        private readonly ReportRegistry $reports,
        private readonly GlobalSearch $search,
        private readonly EntityTypeRegistry $entityTypes,
        private readonly TranslationTypeRegistry $translationTypes,
        private readonly UsageCheck $usages,
        private readonly SystemCheckRegistry $systemChecks,
        private readonly BackgroundRuns $runs,
        private readonly ExtraColumns $extraColumns,
        private readonly iterable $others,
    ) {
    }

    /**
     * Mistakes and hints of one plugin that is switched on.
     *
     * @return list<Fault>
     */
    public function check(string $plugin): array
    {
        $problem = $this->extensions->serverProblem($plugin);
        if ($problem !== null) {
            $outdated = \in_array($problem->status, [SdkStatus::TOO_OLD, SdkStatus::TOO_NEW], true);
            $this->faults->log($outdated ? 'warning' : 'error', \sprintf('Plugin %s: its extension of the backend stays off. %s', $plugin, $problem->reason('en')), ['plugin' => $plugin]);
        }
        foreach ($this->extensions->sharingPrefix($plugin) as $other) {
            // Also if this plugin was installed first: the other one would lose its extension
            $this->faults->error(\sprintf('Plugin %s: its prefix "%s" already belongs to the active plugin %s.', $plugin, $this->extensions->manifest($plugin)?->prefix, $other), ['plugin' => $plugin]);
        }

        foreach ($this->handler->getRoutes()->all() as $name => $route) {
            if (ServiceClasses::pluginOf((string) $route->getDefault(RouteLoader::ATTR_CONTROLLER)) === $plugin) {
                $this->guard->hintAtUnknownRight($plugin, $name, (string) $route->getDefault(RouteLoader::ATTR_ACL), true);
            }
        }
        $this->lists->names();
        foreach ([...$this->dashboard->tiles(), ...$this->reports->reports()] as $entry) {
            if (ServiceClasses::pluginOf($entry::class) !== $plugin) {
                continue;
            }
            foreach (['de', 'en'] as $language) {
                try {
                    $entry->info($language);
                } catch (Throwable $exception) {
                    $this->faults->error(\sprintf('Plugin %s: %s has no description. %s', $plugin, $entry::class, $exception->getMessage()), ['plugin' => $plugin, 'exception' => $exception]);
                    break;
                }
            }
        }
        $this->dashboard->tasks();
        $this->search->providers();
        $this->entityTypes->all();
        $this->translationTypes->all();
        $this->usages->types();
        $this->systemChecks->all();
        // Its constructor asks the handlers for their kinds of runs and reports the mistakes
        $this->runs->types(); // @phpstan-ignore method.resultUnused
        $this->extraColumns->check();
        foreach ($this->others as $services) {
            foreach ($services as $service) {
                unset($service);
            }
        }

        return $this->faults->of($plugin);
    }

    /**
     * What works, but would be a mistake in a new plugin. Only for the check command, to be asked after check().
     *
     * @return list<string>
     */
    public function hints(string $plugin): array
    {
        return $this->guard->hints($plugin);
    }
}
