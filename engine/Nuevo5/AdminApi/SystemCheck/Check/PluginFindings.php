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

use Nuevo5\AdminApi\Plugin\PluginDependencies;
use Nuevo5\AdminApi\Plugin\PluginDirectories;
use Nuevo5\AdminApi\Plugin\PluginRecords;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\Severity;

/**
 * Plugins that cannot work as they are. Reads the database and plugin.xml only: the code of a plugin is not executed.
 */
final class PluginFindings
{
    public function __construct(
        private readonly PluginRecords $records,
        private readonly PluginDirectories $directories,
        private readonly PluginDependencies $dependencies,
    ) {
    }

    /**
     * @return iterable<CheckFinding>
     */
    public function findings(): iterable
    {
        foreach ($this->records->thirdParty() as $plugin) {
            if (!$plugin['installed']) {
                continue;
            }
            $path = $this->directories->path($plugin['namespace'], $plugin['source'], $plugin['name']);
            if ($path === null || !is_file($path . '/' . PluginDirectories::mainFile($plugin['namespace'], $plugin['name']))) {
                yield self::finding($plugin, $plugin['active'] ? Severity::Error : Severity::Hint, $plugin['active'] ? 'files_missing' : 'files_missing_inactive');
                continue;
            }
            if ($plugin['inSafeMode']) {
                yield self::finding($plugin, Severity::Warning, 'safe_mode');
            }
            if (!$plugin['active']) {
                continue;
            }
            if ($plugin['updateVersion'] !== null && $plugin['version'] !== null && version_compare($plugin['updateVersion'], $plugin['version'], '>')) {
                yield self::finding($plugin, Severity::Hint, 'update_open');
            }
            foreach ($this->dependencies->requires($plugin) as $required) {
                $code = self::dependency($required);
                if ($code !== null) {
                    yield self::finding($plugin, Severity::Warning, $code, $required['label'] ?? $required['name']);
                }
            }
        }
    }

    /**
     * @param array{minVersion: string|null, maxVersion: string|null, installed: bool, active: bool, version: string|null, ...} $required
     */
    public static function dependency(array $required): ?string
    {
        $version = (string) $required['version'];

        return match (true) {
            !$required['installed'] => 'required_missing',
            !$required['active'] => 'required_inactive',
            $required['minVersion'] !== null && $required['minVersion'] !== '' && version_compare($version, $required['minVersion'], '<'),
            $required['maxVersion'] !== null && $required['maxVersion'] !== '' && version_compare($version, $required['maxVersion'], '>') => 'required_version',
            default => null,
        };
    }

    /**
     * @param array{id: int, name: string, label: string, ...} $plugin
     */
    private static function finding(array $plugin, Severity $severity, string $code, ?string $other = null): CheckFinding
    {
        return new CheckFinding(
            mb_substr($code . '-' . $plugin['id'] . ($other !== null ? '-' . substr(hash('sha256', $other), 0, 8) : ''), 0, Acknowledgements::MAX_REASON),
            $severity,
            $code,
            label: ($plugin['label'] !== '' ? $plugin['label'] : $plugin['name']) . ($other !== null ? ' → ' . $other : '')
        );
    }
}
