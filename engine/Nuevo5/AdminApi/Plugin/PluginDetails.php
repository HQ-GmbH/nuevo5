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

namespace Nuevo5\AdminApi\Plugin;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Plugin\Extension\PluginLicenceProvider;
use Nuevo5\AdminApi\Plugin\Extension\PluginPackageSource;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Everything the page of one plugin shows. Reads only and runs no code of the plugin.
 *
 * @phpstan-import-type Record from PluginRecords
 */
final class PluginDetails
{
    /**
     * What an uninstallation removes: elements of shopping worlds and settings only with the data, payment methods never.
     */
    private const CONSEQUENCES = [
        'shoppingWorldElements' => 'SELECT COUNT(*) FROM s_emotion_element e JOIN s_library_component c ON c.id = e.componentID JOIN s_emotion w ON w.id = e.emotionID AND w.preview_id IS NULL WHERE c.pluginID = ?',
        'cronJobs' => 'SELECT COUNT(*) FROM s_crontab WHERE pluginID = ?',
        'menuEntries' => 'SELECT COUNT(*) FROM s_core_menu WHERE pluginID = ?',
        'themes' => 'SELECT COUNT(*) FROM s_core_templates WHERE plugin_id = ?',
        'paymentMethods' => 'SELECT COUNT(*) FROM s_core_paymentmeans WHERE pluginID = ?',
        'configValues' => 'SELECT COUNT(*) FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id JOIN s_core_config_forms f ON f.id = e.form_id WHERE f.plugin_id = ?',
    ];

    /**
     * @param iterable<PluginPackageSource>   $packageSources   tag "nuevo5.plugin_package_source"
     * @param iterable<PluginLicenceProvider> $licenceProviders tag "nuevo5.plugin_licence_provider"
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly PluginDirectories $directories,
        private readonly PluginDependencies $dependencies,
        private readonly iterable $packageSources,
        private readonly iterable $licenceProviders,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param Record $plugin
     *
     * @return array<string, mixed>
     */
    public function present(array $plugin, string $language): array
    {
        $core = $plugin['source'] === 'Default';
        $path = $this->directories->path($plugin['namespace'], $plugin['source'], $plugin['name']);
        $filesPresent = $path !== null && is_file($path . '/' . PluginDirectories::mainFile($plugin['namespace'], $plugin['name']));
        $texts = static fn (string $key): array => array_map(
            static fn (mixed $entry): mixed => \is_array($entry) ? ($entry[$key] ?? null) : null,
            $plugin['translations']
        );

        $consequences = [];
        foreach (self::CONSEQUENCES as $name => $sql) {
            $consequences[$name] = (int) $this->connection->fetchOne($sql, [$plugin['id']]);
        }

        return [
            'name' => $plugin['name'],
            'label' => PluginText::localised($texts('label'), $language, $plugin['label']) ?? $plugin['name'],
            'description' => PluginText::localised($texts('description'), $language, $plugin['description']),
            'author' => PluginText::plain($plugin['author'], 255),
            'link' => self::link($plugin['link']),
            'version' => $plugin['version'],
            'updateVersion' => $plugin['updateVersion'],
            'format' => PluginDirectories::isNewStyle($plugin['namespace']) ? 'plugin' : 'legacy',
            'core' => $core,
            'active' => $plugin['active'],
            'installed' => $plugin['installed'],
            'inSafeMode' => $plugin['inSafeMode'] && !$plugin['active'],
            'installedAt' => $plugin['installedAt'],
            'updatedAt' => $plugin['updatedAt'],
            'filesPresent' => $filesPresent,
            'filesWritable' => !$core && $this->directories->isWritable($plugin['namespace'], $plugin['source'], $plugin['name']),
            'hasIcon' => $path !== null && is_file($path . '/plugin.png'),
            'hasConfig' => $plugin['installed'] && $this->connection->fetchOne('SELECT 1 FROM s_core_config_forms f JOIN s_core_config_elements e ON e.form_id = f.id WHERE f.plugin_id = ? LIMIT 1', [$plugin['id']]) !== false,
            'can' => [
                'install' => !$plugin['installed'] && $plugin['canInstall'] && $filesPresent,
                'activate' => $plugin['installed'] && !$plugin['active'] && $filesPresent,
                'deactivate' => $plugin['installed'] && $plugin['active'],
                'update' => $plugin['installed'] && $plugin['updateVersion'] !== null && $plugin['canUpdate'] && $filesPresent,
                'uninstall' => $plugin['installed'] && $plugin['canInstall'] && $filesPresent,
                'keepData' => $plugin['canKeepData'],
                'delete' => !$plugin['installed'] && !$core,
            ],
            'changelog' => self::changelog($plugin['changes'], $language),
            'requires' => $this->dependencies->requires($plugin),
            'requiredBy' => $this->dependencies->requiredBy($plugin['name']),
            'consequences' => $consequences,
            'licence' => $this->licence($plugin['name']),
            'packages' => $this->packages($plugin),
        ];
    }

    /**
     * Only web addresses, so that a plugin cannot place a "javascript:" link on the page.
     */
    private static function link(?string $link): ?string
    {
        return $link !== null && preg_match('#^https?://[^\s"\'<>]+$#i', $link) === 1 ? $link : null;
    }

    /**
     * @param array<string, mixed> $changes [version => [language => text or list of texts]]
     *
     * @return list<array{version: string, changes: string}>
     */
    private static function changelog(array $changes, string $language): array
    {
        $result = [];
        uksort($changes, static fn (int|string $a, int|string $b): int => version_compare((string) $b, (string) $a));
        foreach ($changes as $version => $texts) {
            $text = \is_array($texts) ? PluginText::localised($texts, $language, null) : null;
            if ($text !== null) {
                $result[] = ['version' => (string) $version, 'changes' => $text];
            }
        }

        return \array_slice($result, 0, 50);
    }

    /**
     * @return array{state: string, validUntil: string|null, note: string|null}|null
     */
    private function licence(string $name): ?array
    {
        foreach ($this->licenceProviders as $provider) {
            try {
                $licence = $provider->licence($name);
            } catch (Throwable $exception) {
                $this->logger->error('A licence provider failed.', ['provider' => $provider::class, 'exception' => $exception]);
                continue;
            }
            if ($licence !== null) {
                return [
                    'state' => $licence->state,
                    'validUntil' => $licence->validUntil?->format('Y-m-d'),
                    'note' => PluginText::plain($licence->note, 500),
                ];
            }
        }

        return null;
    }

    /**
     * @param Record $plugin
     *
     * @return list<array{source: string, label: string, version: string, changes: string|null, newer: bool}>
     */
    private function packages(array $plugin): array
    {
        $result = [];
        foreach ($plugin['source'] === 'Default' ? [] : $this->packageSources as $source) {
            try {
                $package = $source->offers($plugin['name'], $plugin['version']);
            } catch (Throwable $exception) {
                $this->logger->error('A package source failed.', ['source' => $source::class, 'exception' => $exception]);
                continue;
            }
            if ($package !== null) {
                $result[] = [
                    'source' => $source->id(),
                    'label' => PluginText::plain($source->label(), 255) ?? $source->id(),
                    'version' => $package->version,
                    'changes' => PluginText::plain($package->changes),
                    'newer' => $plugin['version'] === null || version_compare($package->version, $plugin['version'], '>'),
                ];
            }
        }

        return $result;
    }
}
