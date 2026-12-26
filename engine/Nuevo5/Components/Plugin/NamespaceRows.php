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

namespace Nuevo5\Components\Plugin;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Plugins and listeners of the namespaces Core, Frontend and Backend, read with two queries for all of them instead of
 * two for each. Every namespace gets its rows once, when it is created; after that it reads the database itself.
 */
final class NamespaceRows
{
    /**
     * @var array<string, list<array<string, mixed>>>|null
     */
    private ?array $plugins = null;

    /**
     * @var array<string, list<array<string, mixed>>>|null
     */
    private ?array $listeners = null;

    /**
     * @param list<string> $namespaces
     */
    public function __construct(private readonly array $namespaces)
    {
    }

    /**
     * @param list<string> $without names of plugins
     *
     * @return list<array<string, mixed>>|null null: already taken
     */
    public function takePlugins(Connection $connection, string $namespace, array $without): ?array
    {
        $this->plugins ??= $this->read($connection, $without, '
            SELECT
              name,
              id,
              label,
              description,
              source,
              active,
              installation_date as installationDate,
              update_date as updateDate,
              version,
              namespace
            FROM s_core_plugins
            WHERE namespace IN (:namespaces) AND name NOT IN (:names)
            ORDER BY id
        ');

        return self::take($this->plugins, $namespace);
    }

    /**
     * @param list<string> $without names of plugins
     *
     * @return list<array<string, mixed>>|null null: already taken
     */
    public function takeListeners(Connection $connection, string $namespace, array $without): ?array
    {
        $this->listeners ??= $this->read($connection, $without, '
            SELECT
              ce.subscribe as name,
              ce.listener,
              ce.position,
              cp.name as plugin,
              cp.source,
              cp.namespace
            FROM s_core_subscribes ce
            JOIN s_core_plugins cp
              ON cp.id = ce.pluginID
              AND cp.active = 1
              AND cp.namespace IN (:namespaces)
            WHERE ce.type = 0 AND cp.name NOT IN (:names)
            ORDER BY name, position, ce.id
        ');

        return self::take($this->listeners, $namespace);
    }

    /**
     * @param list<string> $without
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function read(Connection $connection, array $without, string $sql): array
    {
        $rows = array_fill_keys($this->namespaces, []);
        // The database finds "core" or "Core " for "Core" as well
        $names = array_combine(array_map('strtolower', $this->namespaces), $this->namespaces);
        $result = $connection->fetchAllAssociative(
            $sql,
            ['namespaces' => $this->namespaces, 'names' => $without],
            ['namespaces' => ArrayParameterType::STRING, 'names' => ArrayParameterType::STRING]
        );
        foreach ($result as $row) {
            $namespace = $names[strtolower(rtrim($row['namespace'], ' '))] ?? null;
            unset($row['namespace']);
            if ($namespace !== null) {
                $rows[$namespace][] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param array<string, list<array<string, mixed>>> $rows
     *
     * @return list<array<string, mixed>>|null
     */
    private static function take(array &$rows, string $namespace): ?array
    {
        $taken = $rows[$namespace] ?? null;
        unset($rows[$namespace]);

        return $taken;
    }
}
