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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckContext;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;

/**
 * Extensions of plugins that are off without anyone having switched them off, and controllers of plugins without rights.
 */
final class ExtensionChecks implements SystemCheckProvider
{
    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly ExtensionRegistry $extensions,
        private readonly Connection $connection,
        private readonly bool $isEnabled,
        private readonly PluginControllers $controllers,
    ) {
    }

    /**
     * @return iterable<SystemCheck>
     */
    public function checks(): iterable
    {
        yield new ListCheck('extensions-off', SystemCheck::GROUP_PLUGINS, [['systeminfo', 'read'], ['pluginmanager', 'read']], $this->acknowledgements, $this->extensions(...), listed: true);
        yield new ListCheck('plugin-controllers', SystemCheck::GROUP_PLUGINS, [['systeminfo', 'read'], ['pluginmanager', 'read']], $this->acknowledgements, $this->controllers->findings(...), listed: true);
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function extensions(CheckContext $context): iterable
    {
        $plugins = $this->extensions->plugins();
        if ($plugins === []) {
            return;
        }
        if (!$this->isEnabled) {
            yield CheckFinding::of('all_off', Severity::Hint);
        }
        /** @var array<string, array{label: string|null, translations: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociativeIndexed("SELECT name, label, translations FROM s_core_plugins WHERE namespace IN ('ShopwarePlugins', 'ProjectPlugins')");
        foreach ($plugins as $plugin) {
            $problem = $this->extensions->serverProblem($plugin) ?? $this->extensions->filesProblem($plugin);
            if ($problem !== null) {
                $label = PluginConfigService::pluginLabel((string) ($rows[$plugin]['label'] ?? ''), $rows[$plugin]['translations'] ?? null, $context->language);
                // Another problem of the same plugin is a new finding
                $reason = $problem->status . '-' . substr(hash('sha256', $plugin . ' ' . $problem->detail), 0, 16);
                yield new CheckFinding($reason, Severity::Warning, $problem->status, label: $label !== '' ? $label : $plugin);
            }
        }
    }
}
