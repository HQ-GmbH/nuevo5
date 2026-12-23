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

namespace Nuevo5\AdminApi\Emotion;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Plugins a preset or file needs, compared with those of this shop. Asks no store.
 *
 * @phpstan-type Plugin array{name: string, label: string, version: string|null, status: 'missing'|'inactive'|'outdated'|'ok'}
 */
final class EmotionPlugins
{
    private const MAX_TEXT = 255;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<mixed> $lists each the decoded list "requiredPlugins" of a preset or file
     *
     * @return list<list<Plugin>> in the same order
     */
    public function status(array $lists): array
    {
        $required = array_map(self::read(...), $lists);
        $names = array_values(array_unique(array_column(array_merge([], ...$required), 'name')));
        $installed = [];
        foreach ($names === [] ? [] : $this->connection->fetchAllAssociative(
            'SELECT name, active, version, installation_date FROM s_core_plugins WHERE name IN (?)',
            [$names],
            [ArrayParameterType::STRING]
        ) as $row) {
            $installed[(string) $row['name']] = $row;
        }

        return array_map(static fn (array $plugins): array => array_map(static function (array $plugin) use ($installed): array {
            $row = $installed[$plugin['name']] ?? null;

            return $plugin + ['status' => match (true) {
                $row === null || $row['installation_date'] === null => 'missing',
                (int) $row['active'] !== 1 => 'inactive',
                $plugin['version'] !== null && version_compare((string) $row['version'], $plugin['version'], '<') => 'outdated',
                default => 'ok',
            }];
        }, $plugins), $required);
    }

    /**
     * @param list<Plugin> $plugins
     */
    public static function areUsable(array $plugins): bool
    {
        return array_filter($plugins, static fn (array $plugin): bool => $plugin['status'] !== 'ok') === [];
    }

    /**
     * @return list<array{name: string, label: string, version: string|null}>
     */
    private static function read(mixed $list): array
    {
        $plugins = [];
        foreach (\is_array($list) ? $list : [] as $plugin) {
            $name = \is_array($plugin) ? $plugin['name'] ?? null : null;
            if (\is_array($plugin) && \is_string($name) && $name !== '') {
                $label = $plugin['label'] ?? null;
                $version = $plugin['version'] ?? null;
                $plugins[$name] = [
                    'name' => mb_substr($name, 0, self::MAX_TEXT),
                    'label' => mb_substr(\is_string($label) && $label !== '' ? $label : $name, 0, self::MAX_TEXT),
                    'version' => \is_scalar($version) && (string) $version !== '' ? mb_substr((string) $version, 0, 50) : null,
                ];
            }
        }

        return array_values($plugins);
    }
}
