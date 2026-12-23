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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\PluginSdk\Extension\ExtensionPresenter;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Extension\ExtensionState;
use Nuevo5\PluginSdk\SdkVersion;
use Symfony\Component\HttpFoundation\Request;

/**
 * Extensions of the backend that plugins bring (Resources/admin/extension.json). The new backend loads their files with
 * the answer of this route.
 */
final class ExtensionController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ExtensionRegistry $extensions,
        private readonly ExtensionPresenter $presenter,
        private readonly bool $enabled,
    ) {
    }

    /**
     * @return array{enabled: bool, sdk: string, state: string, data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/extensions', methods: ['GET'], name: 'extensions.list', acl: AdminRoute::ACL_AUTHENTICATED, query: [])]
    public function list(Request $request, AdminApiContext $context): array
    {
        $language = DashboardController::language($context);
        $data = [];
        $plugins = $this->enabled ? $this->extensions->plugins() : [];
        $rows = $this->rows($plugins);
        foreach ($plugins as $plugin) {
            $extension = $this->presenter->forBrowser($plugin, $context, $request->getBasePath(), $language);
            if ($extension !== null) {
                $row = $rows[$plugin] ?? ['label' => $plugin, 'version' => '', 'translations' => null];
                $data[] = [
                    'plugin' => $plugin,
                    'label' => PluginConfigService::pluginLabel((string) $row['label'], $row['translations'], $language),
                    'version' => (string) $row['version'],
                ] + $extension;
            }
        }

        return [
            'enabled' => $this->enabled,
            'sdk' => SdkVersion::current(),
            'state' => ExtensionState::read($this->connection),
            'data' => $data,
        ];
    }

    /**
     * @param list<string> $plugins
     *
     * @return array<string, array<string, mixed>>
     */
    private function rows(array $plugins): array
    {
        if ($plugins === []) {
            return [];
        }

        return array_column($this->connection->fetchAllAssociative(
            "SELECT name, label, version, translations FROM s_core_plugins WHERE name IN (?) AND namespace IN ('ShopwarePlugins', 'ProjectPlugins')",
            [$plugins],
            [ArrayParameterType::STRING]
        ), null, 'name');
    }
}
