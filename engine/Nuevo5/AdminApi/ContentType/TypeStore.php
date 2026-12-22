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

namespace Nuevo5\AdminApi\ContentType;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * The definitions of the content types (s_content_types). Read from the database, because the services of the core
 * know them only as they were when the container was built.
 *
 * @phpstan-type Row array{id: int, name: string, source: string|null, config: array<array-key, mixed>}
 */
final class TypeStore
{
    /**
     * Column "config" (TEXT)
     */
    public const MAX_BYTES = 65535;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<Row> sorted by their label
     */
    public function all(): array
    {
        $rows = array_map(self::row(...), $this->connection->fetchAllAssociative('SELECT id, internalName, name, source, config FROM s_content_types ORDER BY name, id'));

        // Without a unique index a name can be there twice; the core uses the last one
        return array_values(array_column($rows, null, 'name'));
    }

    /**
     * @return Row
     */
    public function get(string $name): array
    {
        foreach ($this->all() as $row) {
            if (strcasecmp($row['name'], $name) === 0) {
                return $row;
            }
        }
        throw ProblemException::notFound('Unknown content type.');
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_column($this->all(), 'name');
    }

    /**
     * @param array<array-key, mixed> $config
     */
    public function insert(string $name, string $label, array $config): void
    {
        $this->connection->insert('s_content_types', ['internalName' => $name, 'name' => $label, 'source' => null, 'config' => self::encode($config)]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    public function update(string $name, string $label, array $config): void
    {
        $this->connection->update('s_content_types', ['name' => $label, 'config' => self::encode($config)], ['internalName' => $name]);
    }

    public function delete(string $name): void
    {
        $this->connection->delete('s_content_types', ['internalName' => $name]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    public static function encode(array $config): string
    {
        return json_encode($config, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return Row
     */
    private static function row(array $row): array
    {
        $config = json_decode((string) $row['config'], true);
        $config = \is_array($config) ? $config : [];
        if (!isset($config['name'])) {
            $config['name'] = (string) $row['name'];
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['internalName'],
            'source' => $row['source'] !== null && $row['source'] !== '' ? (string) $row['source'] : null,
            'config' => $config,
        ];
    }
}
