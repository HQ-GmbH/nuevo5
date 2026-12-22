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
 * Privileges for the shared part of the Admin API:
 *
 * - Privilege "delete" of the resource "notification" (stock notifications). Until now nobody could delete them, so
 *   no role gets it here; only roles with all privileges of the resource have it. Others get it in the user manager.
 * - Privileges that change something name "read" of their resource as required, where the entry was missing. The user
 *   manager then offers to grant both. Privileges already granted to a role stay as they are.
 */
class Migrations_Migration3199 extends AbstractMigration
{
    /**
     * resource => privileges that need "read"
     */
    public const NEED_READ = [
        'banner' => ['create'],
        'benchmark' => ['submit', 'manage'],
        'blog' => ['create', 'comments'],
        'canceledorder' => ['delete'],
        'category' => ['create'],
        'config' => ['create'],
        'customer' => ['create', 'perform_order'],
        'datev' => ['settings', 'preview', 'export', 'finalize', 'unlock'],
        'maillog' => ['resend', 'manage'],
        'mail' => ['create'],
        'mediamanager' => ['create'],
        'notification' => ['delete'],
        'order' => ['create', 'deleteDocument'],
        'partner' => ['create'],
        'premium' => ['create'],
        'productfeed' => ['create'],
        'shipping' => ['create', 'sql_rule'],
        'site' => ['createGroup'],
        'snippet' => ['create'],
        'supplier' => ['create'],
        'usermanager' => ['create'],
        'voucher' => ['create'],
    ];

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_acl_privileges` (`resourceID`, `name`)
SELECT `resource`.`id`, 'delete' FROM `s_core_acl_resources` AS `resource`
WHERE `resource`.`name` = 'notification'
  AND NOT EXISTS (SELECT 1 FROM `s_core_acl_privileges` AS `known` WHERE `known`.`resourceID` = `resource`.`id` AND `known`.`name` = 'delete')
SQL);

        foreach (self::NEED_READ as $resource => $privileges) {
            $this->addSql(sprintf(
                <<<'SQL'
INSERT IGNORE INTO `s_core_acl_privilege_requirements` (`privilege_id`, `required_privilege_id`)
SELECT `privilege`.`id`, `required`.`id`
FROM `s_core_acl_resources` AS `resource`
INNER JOIN `s_core_acl_privileges` AS `privilege` ON `privilege`.`resourceID` = `resource`.`id`
INNER JOIN `s_core_acl_privileges` AS `required` ON `required`.`resourceID` = `resource`.`id` AND `required`.`name` = 'read'
WHERE `resource`.`name` = %s AND `privilege`.`name` IN (%s)
SQL,
                $this->connection->quote($resource),
                implode(', ', array_map(fn (string $privilege): string => $this->connection->quote($privilege), $privileges))
            ));
        }
    }
}
