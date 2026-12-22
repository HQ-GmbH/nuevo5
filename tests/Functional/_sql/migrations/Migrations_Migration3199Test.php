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

namespace Shopware\Tests\Functional\_sql\migrations;

use Migrations_Migration3199;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3199Test extends TestCase
{
    use ContainerTrait;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3199-shared-records-privileges.php';
    }

    public function testNoRoleGotTheNewPrivilege(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $privilege = $connection->fetchOne("SELECT p.id FROM s_core_acl_privileges p INNER JOIN s_core_acl_resources r ON r.id = p.resourceID WHERE r.name = 'notification' AND p.name = 'delete'");
        static::assertNotFalse($privilege);
        static::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_roles WHERE privilegeID = ?', [$privilege]));
    }

    public function testListedPrivilegesNeedRead(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        foreach (Migrations_Migration3199::NEED_READ as $resource => $privileges) {
            foreach ($privileges as $privilege) {
                static::assertNotFalse($connection->fetchOne(
                    "SELECT 1 FROM s_core_acl_resources r
                     INNER JOIN s_core_acl_privileges p ON p.resourceID = r.id AND p.name = ?
                     INNER JOIN s_core_acl_privilege_requirements q ON q.privilege_id = p.id
                     INNER JOIN s_core_acl_privileges n ON n.id = q.required_privilege_id AND n.resourceID = r.id AND n.name = 'read'
                     WHERE r.name = ?",
                    [$privilege, $resource]
                ), $resource . ':' . $privilege);
            }
        }
    }
}
