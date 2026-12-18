<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi;

use Doctrine\DBAL\Connection;
use Shopware_Components_Acl;

/**
 * ACL resource of the Admin API endpoints of the Enterprise Search (docs/admin-api/plugins.md, section 2).
 *
 * The resource is separate from the Ext JS controllers of the plugin (their resource names are derived from the
 * controller names and have no ACL entry), so the classic module keeps working as before. Roles get the privileges
 * in the user manager of the backend; a resource that does not exist is never allowed in the Admin API.
 */
final class AclResource
{
    public const NAME = 'hq_enterprise_search';

    public const READ = 'read';
    public const UPDATE = 'update';
    public const CREATE = 'create';
    public const DELETE = 'delete';
    /** Rebuild the search index and synchronise the backlog */
    public const INDEX = 'index';

    public const PRIVILEGES = [self::READ, self::UPDATE, self::CREATE, self::DELETE, self::INDEX];

    /**
     * Creates the resource with all privileges, or adds privileges missing in an older installation.
     */
    public static function ensure(Shopware_Components_Acl $acl, Connection $connection, ?int $pluginId): void
    {
        if (!$acl->hasResourceInDatabase(self::NAME)) {
            $acl->createResource(self::NAME, self::PRIVILEGES, null, $pluginId);

            return;
        }

        $resourceId = (int) $connection->fetchOne('SELECT id FROM s_core_acl_resources WHERE name = :name', ['name' => self::NAME]);
        $existing = $connection->fetchFirstColumn('SELECT name FROM s_core_acl_privileges WHERE resourceID = :id', ['id' => $resourceId]);
        foreach (array_diff(self::PRIVILEGES, $existing) as $privilege) {
            $acl->createPrivilege($resourceId, $privilege);
        }
    }

    /**
     * Removes the resource, its privileges and the assignments to roles.
     */
    public static function remove(Shopware_Components_Acl $acl): void
    {
        $acl->deleteResource(self::NAME);
    }
}
