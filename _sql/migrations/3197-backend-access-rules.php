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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Access rules of the classic backend for functions that had none:
 *
 * - ACL resources "productstream" and "property" with the privileges read, create, update, delete.
 * - Privilege "update" of the resource "canceledorder" (mails to customers of canceled orders, turning them into
 *   regular orders).
 *
 * Every existing role that could use a function until now gets the new privileges once, so nothing changes for it.
 * New roles get them in the user manager. Also texts of the web server self-test (System information) for paths behind
 * a password protection and of the module for canceled orders. Values are literals: the updater runs migrations without
 * the autoloader of the shop.
 */
class Migrations_Migration3197 extends AbstractMigration
{
    /**
     * resource => privileges
     */
    public const PRIVILEGES = [
        'productstream' => ['read', 'create', 'update', 'delete'],
        'property' => ['read', 'create', 'update', 'delete'],
        'canceledorder' => ['update'],
    ];

    /**
     * namespace => name => locale => value, identical to snippets/<namespace>.ini
     */
    public const SNIPPETS = [
        'backend/systeminfo/view' => [
            'webserver/state/skipped' => [
                'de_DE' => 'nicht geprüft (HTTP %s)',
                'en_GB' => 'not checked (HTTP %s)',
            ],
            'webserver/notice/password' => [
                'de_DE' => 'Der Shop liegt hinter einem Passwortschutz (HTTP 401), deshalb lässt sich die Sperre dieses Pfads nicht beurteilen. Prüfen Sie erneut, sobald der Passwortschutz entfernt ist.',
                'en_GB' => 'The shop is behind a password protection (HTTP 401), so it is not possible to tell whether this path is blocked. Check again once the password protection has been removed.',
            ],
        ],
        'backend/canceled_order/controller/main' => [
            'errorMessage/noCanceledOrder' => [
                'de_DE' => 'Diese Bestellung wurde nicht abgebrochen.',
                'en_GB' => 'This order has not been canceled.',
            ],
        ],
    ];

    public function up($modus)
    {
        foreach (self::PRIVILEGES as $resource => $privileges) {
            $isNewResource = $resource !== 'canceledorder';
            if ($isNewResource) {
                $this->addSql(sprintf(
                    'INSERT INTO `s_core_acl_resources` (`name`) SELECT %1$s FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_acl_resources` WHERE `name` = %1$s)',
                    $this->connection->quote($resource)
                ));
            }
            $this->addSql(sprintf(
                'SET @aclResourceId = (SELECT `id` FROM `s_core_acl_resources` WHERE `name` = %s LIMIT 1)',
                $this->connection->quote($resource)
            ));

            foreach ($privileges as $privilege) {
                $this->addSql(sprintf(
                    'SET @aclPrivilegeIsNew = (SELECT @aclResourceId IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `s_core_acl_privileges` WHERE `resourceID` = @aclResourceId AND `name` = %s))',
                    $this->connection->quote($privilege)
                ));
                $this->addSql(sprintf(
                    'INSERT INTO `s_core_acl_privileges` (`resourceID`, `name`) SELECT @aclResourceId, %s FROM DUAL WHERE @aclPrivilegeIsNew = 1',
                    $this->connection->quote($privilege)
                ));
                $this->addSql(sprintf(
                    'SET @aclPrivilegeId = (SELECT `id` FROM `s_core_acl_privileges` WHERE `resourceID` = @aclResourceId AND `name` = %s LIMIT 1)',
                    $this->connection->quote($privilege)
                ));
                $this->addSql($isNewResource ? $this->grantToAllRoles() : $this->grantToReaders());

                if ($privilege !== 'read') {
                    $this->addSql(<<<'SQL'
INSERT INTO `s_core_acl_privilege_requirements` (`privilege_id`, `required_privilege_id`)
SELECT @aclPrivilegeId, `id` FROM `s_core_acl_privileges`
WHERE `resourceID` = @aclResourceId AND `name` = 'read' AND @aclPrivilegeIsNew = 1
SQL);
                }
            }
        }

        foreach (self::SNIPPETS as $namespace => $snippets) {
            foreach ($snippets as $name => $values) {
                foreach ($values as $locale => $value) {
                    $this->addSql(sprintf(
                        'INSERT IGNORE INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)'
                        . ' SELECT %s, 1, id, %s, %s, NOW(), NOW(), 0 FROM s_core_locales WHERE locale = %s',
                        $this->connection->quote($namespace),
                        $this->connection->quote($name),
                        $this->connection->quote($value),
                        $this->connection->quote($locale)
                    ));
                }
            }
        }
    }

    /**
     * Without a resource every signed-in user could use the module. Roles with all rights need no entry.
     */
    private function grantToAllRoles(): string
    {
        return <<<'SQL'
INSERT INTO `s_core_acl_roles` (`roleID`, `resourceID`, `privilegeID`)
SELECT `role`.`id`, @aclResourceId, @aclPrivilegeId
FROM `s_core_auth_roles` AS `role`
WHERE @aclPrivilegeIsNew = 1
  AND NOT EXISTS (
      SELECT 1 FROM `s_core_acl_roles` AS `admin`
      WHERE `admin`.`roleID` = `role`.`id` AND `admin`.`resourceID` IS NULL AND `admin`.`privilegeID` IS NULL
  )
SQL;
    }

    /**
     * The functions were part of the privilege "read".
     */
    private function grantToReaders(): string
    {
        return <<<'SQL'
INSERT INTO `s_core_acl_roles` (`roleID`, `resourceID`, `privilegeID`)
SELECT DISTINCT `granted`.`roleID`, @aclResourceId, @aclPrivilegeId
FROM `s_core_acl_roles` AS `granted`
INNER JOIN `s_core_acl_privileges` AS `privilege` ON `privilege`.`id` = `granted`.`privilegeID`
WHERE @aclPrivilegeIsNew = 1
  AND `granted`.`resourceID` = @aclResourceId
  AND `privilege`.`name` = 'read'
SQL;
    }
}
