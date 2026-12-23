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

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Nuevo5\PluginSdk\Extension\PluginFolders;

/**
 * Rights in the database and what plugins say about theirs.
 */
final class AclRights
{
    /**
     * @var array<string, true>|null
     */
    private ?array $rights = null;

    public function __construct(private readonly Connection $connection, private readonly PluginFolders $folders)
    {
    }

    public function exists(string $resource, string $privilege): bool
    {
        if ($this->rights === null) {
            $this->rights = [];
            foreach ($this->connection->fetchAllAssociative(
                'SELECT r.name AS resource, p.name AS privilege FROM s_core_acl_resources r INNER JOIN s_core_acl_privileges p ON p.resourceID = r.id'
            ) as $row) {
                $this->rights[$row['resource'] . ':' . $row['privilege']] = true;
            }
        }

        return isset($this->rights[$resource . ':' . $privilege]);
    }

    /**
     * Whether the acl.xml of the plugin has the right.
     */
    public function isNamed(string $plugin, string $resource, string $privilege): bool
    {
        return \array_key_exists($privilege, $this->labels($plugin, 'en_GB')[$resource]['privileges'] ?? []);
    }

    /**
     * Labels from the acl.xml of a plugin, empty without a readable one.
     *
     * @param string $language e.g. "de_DE"
     *
     * @return array<string, array{label: string|null, privileges: array<string, string|null>}> by resource
     */
    public function labels(string $plugin, string $language): array
    {
        $directory = $this->folders->find($plugin);
        try {
            $resources = $directory !== null ? AclFile::ofPlugin($directory) ?? [] : [];
        } catch (InvalidArgumentException) {
            // The installer and the check command report it
            return [];
        }

        return array_map(static fn (array $resource): array => [
            'label' => AclFile::label($resource['labels'], $language),
            'privileges' => array_map(static fn (array $privilege): ?string => AclFile::label($privilege['labels'], $language), $resource['privileges']),
        ], $resources);
    }
}
