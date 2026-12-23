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

namespace Nuevo5\AdminApi\Usage;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Internal\PluginServices;
use Nuevo5\PluginSdk\Internal\SdkStatus;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use ReflectionClass;
use Throwable;

/**
 * Usage providers of active plugins the shop cannot ask, because they cannot be created or the SDK version of the plugin
 * does not fit. Nobody knows then whether the plugin still needs a record, so {@see UsageCheck} refuses to delete it.
 *
 * The type of record comes from the attribute "record-type" of the tag, else from the class if it can be loaded. If it
 * stays unknown, all types are affected.
 */
final class MissingUsageProviders
{
    /**
     * @param PluginServices<UsageProvider>       $providers
     * @param PluginServices<UsageProviderSource> $sources
     */
    public function __construct(
        private readonly PluginServices $providers,
        private readonly PluginServices $sources,
        private readonly ServiceClasses $classes,
        private readonly ExtensionRegistry $extensions,
        private readonly Connection $connection,
    ) {
    }

    /**
     * To be asked after all providers were tried.
     *
     * @return list<array{plugin: string, type: string|null}> null: type not known
     */
    public function all(): array
    {
        $missing = [];
        foreach ($this->classes->withdrawnUsageProviders() as $id => $plugin) {
            $missing[] = ['plugin' => $plugin, 'type' => $this->classes->recordType($id)];
        }
        foreach ($this->providers->missing() as $id => $plugin) {
            $missing[] = ['plugin' => $plugin, 'type' => $this->classes->recordType($id) ?? $this->typeOfClass($plugin, $id)];
        }
        foreach ($this->sources->missing() as $plugin) {
            $missing[] = ['plugin' => $plugin, 'type' => null];
        }

        return $missing;
    }

    /**
     * Sentence for the user: which plugins cannot answer and what helps.
     *
     * @param list<string> $plugins
     * @param string       $language "de" or "en"
     */
    public function explain(array $plugins, string $language): string
    {
        $rows = array_column($this->connection->fetchAllAssociative(
            "SELECT name, label, translations FROM s_core_plugins WHERE name IN (?) AND namespace IN ('ShopwarePlugins', 'ProjectPlugins')",
            [$plugins],
            [ArrayParameterType::STRING]
        ), null, 'name');
        $names = implode(', ', array_map(static function (string $plugin) use ($rows, $language): string {
            $label = isset($rows[$plugin]) ? PluginConfigService::pluginLabel((string) $rows[$plugin]['label'], $rows[$plugin]['translations'], $language) : $plugin;

            return $language === 'de' ? '„' . $label . '“' : '"' . $label . '"';
        }, $plugins));

        return $language === 'de'
            ? \sprintf('Der Shop kann nicht prüfen, ob dieser Eintrag noch gebraucht wird von: %s. Dieses Plugin ist fehlerhaft oder passt nicht zu dieser Version von nuevo5. Aktualisiere es oder schalte es unter „Einstellungen → Plugins“ aus, dann kannst du löschen.', $names)
            : \sprintf('The shop cannot check whether this record is still needed by: %s. This plugin is faulty or does not fit this version of nuevo5. Update it or switch it off under "Settings → Plugins", then you can delete.', $names);
    }

    /**
     * What the class answers without its constructor; null if it needs that or cannot be loaded.
     */
    private function typeOfClass(string $plugin, string $id): ?string
    {
        $class = $this->classes->className($id);
        if ($class === null || \in_array($this->extensions->serverStatus($plugin), [SdkStatus::TOO_OLD, SdkStatus::TOO_NEW], true)) {
            // Loading a class that does not fit the SDK any more is a fatal error
            return null;
        }
        try {
            $provider = class_exists($class) ? (new ReflectionClass($class))->newInstanceWithoutConstructor() : null;

            return $provider instanceof UsageProvider && $provider->recordType() !== '' ? $provider->recordType() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
