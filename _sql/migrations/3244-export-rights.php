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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Rights of the backend roles:
 *
 * - Privilege "export" of the resources "customer" and "order". Every role that may read the list could export it until
 *   now and gets the privilege once, so nothing changes for it.
 * - Migration 3197 gave all rights for product streams and properties to every role. Roles without any right for
 *   articles or categories lose them again, unless somebody changed them in the meantime.
 *
 * Repeating the migration changes nothing. Values are literals: the updater runs migrations without the autoloader.
 */
class Migrations_Migration3244 extends AbstractMigration
{
    public const EXPORT_OF = ['customer', 'order'];

    public function up($modus)
    {
        // The privilege of the customers shows whether this migration ran before; it is created last
        $this->addSql(<<<'SQL'
SET @exportRightsAreNew = (SELECT NOT EXISTS (
    SELECT 1 FROM `s_core_acl_privileges` AS `privilege`
    INNER JOIN `s_core_acl_resources` AS `resource` ON `resource`.`id` = `privilege`.`resourceID`
    WHERE `resource`.`name` = 'customer' AND `privilege`.`name` = 'export'
))
SQL);
        $this->addSql($this->withdrawUnneededRights());
        foreach (array_reverse(self::EXPORT_OF) as $resource) {
            $this->addExportPrivilege($resource);
        }
    }

    private function addExportPrivilege(string $resource): void
    {
        $this->addSql(sprintf(
            'SET @aclResourceId = (SELECT `id` FROM `s_core_acl_resources` WHERE `name` = %s LIMIT 1)',
            $this->connection->quote($resource)
        ));
        $this->addSql(<<<'SQL'
SET @aclPrivilegeIsNew = (SELECT @aclResourceId IS NOT NULL AND NOT EXISTS (
    SELECT 1 FROM `s_core_acl_privileges` WHERE `resourceID` = @aclResourceId AND `name` = 'export'
))
SQL);
        $this->addSql("INSERT INTO `s_core_acl_privileges` (`resourceID`, `name`) SELECT @aclResourceId, 'export' FROM DUAL WHERE @aclPrivilegeIsNew = 1");
        $this->addSql("SET @aclPrivilegeId = (SELECT `id` FROM `s_core_acl_privileges` WHERE `resourceID` = @aclResourceId AND `name` = 'export' LIMIT 1)");
        // Roles with all rights, also those with all rights of the resource, need no entry
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_acl_roles` (`roleID`, `resourceID`, `privilegeID`)
SELECT DISTINCT `granted`.`roleID`, @aclResourceId, @aclPrivilegeId
FROM `s_core_acl_roles` AS `granted`
INNER JOIN `s_core_acl_privileges` AS `privilege` ON `privilege`.`id` = `granted`.`privilegeID`
WHERE @aclPrivilegeIsNew = 1
  AND `granted`.`resourceID` = @aclResourceId
  AND `privilege`.`name` = 'read'
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_acl_privilege_requirements` (`privilege_id`, `required_privilege_id`)
SELECT @aclPrivilegeId, `id` FROM `s_core_acl_privileges`
WHERE `resourceID` = @aclResourceId AND `name` = 'read' AND @aclPrivilegeIsNew = 1
SQL);
    }

    /**
     * Only a role that still has exactly the rights of migration 3197. A role that inherits the rights of another one
     * keeps what that role has.
     */
    private function withdrawUnneededRights(): string
    {
        return <<<'SQL'
DELETE `granted` FROM `s_core_acl_roles` AS `granted`
INNER JOIN (
    SELECT `entry`.`roleID`, `entry`.`resourceID`
    FROM `s_core_acl_roles` AS `entry`
    INNER JOIN `s_core_acl_resources` AS `resource` ON `resource`.`id` = `entry`.`resourceID` AND `resource`.`name` IN ('productstream', 'property')
    INNER JOIN `s_core_acl_privileges` AS `privilege` ON `privilege`.`id` = `entry`.`privilegeID` AND `privilege`.`resourceID` = `entry`.`resourceID`
    WHERE `privilege`.`name` IN ('read', 'create', 'update', 'delete')
    GROUP BY `entry`.`roleID`, `entry`.`resourceID`
    HAVING COUNT(DISTINCT `privilege`.`name`) = 4
) AS `complete` ON `complete`.`roleID` = `granted`.`roleID` AND `complete`.`resourceID` = `granted`.`resourceID`
LEFT JOIN (
    SELECT DISTINCT `entry`.`roleID`
    FROM `s_core_acl_roles` AS `entry`
    INNER JOIN `s_core_acl_resources` AS `resource` ON `resource`.`id` = `entry`.`resourceID`
    WHERE `resource`.`name` IN ('article', 'articlelist', 'category')
) AS `catalog` ON `catalog`.`roleID` = `granted`.`roleID`
WHERE `catalog`.`roleID` IS NULL
  AND `granted`.`privilegeID` IS NOT NULL
  AND @exportRightsAreNew = 1
SQL;
    }
}
