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

namespace Nuevo5\AdminApi\Migration;

/**
 * What the migration assistant (tools/umstieg/nuevo5-umstieg.php) has written down in files/backup/nuevo5-umstieg-…/, and
 * what it has left behind. Only reads; the file is data of the server and is never run or trusted with paths.
 *
 * @phpstan-type PluginEntry array{name: string, label: string, version: string, outcome: string, license: string, reasons: list<string>}
 */
class MigrationState
{
    public const DIRECTORY = 'files/backup/nuevo5-umstieg-*';

    private const FILE = 'stand.json';
    private const MAX_BYTES = 8388608;

    /**
     * The updater was called: before that nuevo5 cannot run, and a way back would have replaced it.
     */
    private const PHASE = 'updating';

    public function __construct(private readonly string $rootDir)
    {
    }

    /**
     * Data of the latest migration that has led to this shop, null if there was none with the assistant.
     *
     * @return array<array-key, mixed>|null
     */
    public function read(): ?array
    {
        $latest = null;
        foreach (glob($this->rootDir . '/' . self::DIRECTORY . '/' . self::FILE) ?: [] as $file) {
            if (!is_readable($file) || filesize($file) > self::MAX_BYTES) {
                continue;
            }
            $data = json_decode((string) file_get_contents($file), true);
            if (\is_array($data) && ($data['format'] ?? null) === 1 && ($data['phase'] ?? null) === self::PHASE && \is_string($data['started'] ?? null)
                && ($latest === null || $data['started'] > $latest['started'])
            ) {
                $latest = $data;
            }
        }

        return $latest;
    }

    /**
     * Files that should not stay: tools anyone could call, and copies of customer data.
     *
     * @return array<string, list<string>> paths relative to the shop, by code; those of backups are shortened
     */
    public function leftovers(): array
    {
        $found = [];
        foreach ([
            'assistant' => ['nuevo5-umstieg.php', 'nuevo5-umstieg-code.php', 'nuevo5-umstiegs-check.php'],
            'package' => ['nuevo5-*.zip', 'update-assets'],
            'backup' => [self::DIRECTORY],
        ] as $code => $patterns) {
            foreach ($patterns as $pattern) {
                foreach (glob($this->rootDir . '/' . $pattern) ?: [] as $path) {
                    // The full name of a backup protects it on servers that ignore .htaccess
                    $found[$code][] = $code === 'backup' ? 'files/backup/' . substr(basename($path), 0, 22) . '…' : substr($path, \strlen($this->rootDir) + 1);
                }
            }
        }

        return $found;
    }

    /**
     * Plugins the assistant has switched off, with the result of the check.
     *
     * @param array<array-key, mixed> $data
     *
     * @return list<PluginEntry>
     */
    public static function disabledPlugins(array $data): array
    {
        $disabled = self::texts($data['disabled'] ?? null);
        $plugins = [];
        foreach (\is_array($data['plugins'] ?? null) ? $data['plugins'] : [] as $plugin) {
            if (\is_array($plugin) && \is_string($plugin['name'] ?? null) && \in_array($plugin['name'], $disabled, true)) {
                $plugins[] = [
                    'name' => $plugin['name'],
                    'label' => self::text($plugin['label'] ?? null) ?? $plugin['name'],
                    'version' => self::text($plugin['version'] ?? null) ?? '',
                    'outcome' => match ($plugin['outcome'] ?? null) {
                        'geht' => 'works',
                        'geht nach Anpassung' => 'adaptable',
                        default => 'blocked',
                    },
                    'license' => self::text($plugin['license'] ?? null) ?? '',
                    'reasons' => self::texts($plugin['reasons'] ?? null),
                ];
            }
        }

        return $plugins;
    }

    /**
     * @return list<string>
     */
    public static function texts(mixed $value): array
    {
        return \is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    public static function text(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }
}
