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

namespace Shopware\Tests\Unit\Components\Acl;

use Nuevo5\Components\Acl\RoleRights;
use PHPUnit\Framework\TestCase;

class RoleRightsTest extends TestCase
{
    private RoleRights $roles;

    protected function setUp(): void
    {
        $this->roles = new RoleRights(
            // 6 and 7 are parents of each other, the parent of 8 does not exist
            [1 => null, 2 => null, 3 => 2, 4 => 1, 5 => 3, 6 => 7, 7 => 6, 8 => 99],
            [
                1 => [['resource' => null, 'privilege' => null]],
                2 => [['resource' => 'article', 'privilege' => 'read']],
                3 => [['resource' => 'order', 'privilege' => null]],
                6 => [['resource' => 'vote', 'privilege' => 'read']],
            ]
        );
    }

    public function testLineage(): void
    {
        static::assertSame([5, 3, 2], $this->roles->lineage(5));
        static::assertSame([6, 7], $this->roles->lineage(6));
        static::assertSame([8], $this->roles->lineage(8));
        static::assertSame([], $this->roles->lineage(99));
        static::assertTrue($this->roles->exists(1));
        static::assertFalse($this->roles->exists(99));
    }

    public function testAllRightsAreInherited(): void
    {
        static::assertTrue($this->roles->isAdministrator(1));
        static::assertTrue($this->roles->isAdministrator(4));
        static::assertFalse($this->roles->isAdministrator(5));
        static::assertFalse($this->roles->isAdministrator(0));
    }

    public function testEveryRightIsCompared(): void
    {
        $user = static fn (array $rights): callable => static fn (string $resource, ?string $privilege): bool => \in_array($resource . '/' . $privilege, $rights, true);

        static::assertTrue($this->roles->isCoveredBy(2, $user(['article/read'])));
        static::assertFalse($this->roles->isCoveredBy(3, $user(['article/read'])));
        static::assertFalse($this->roles->isCoveredBy(5, $user(['order/', 'order/read'])));
        static::assertTrue($this->roles->isCoveredBy(5, $user(['order/', 'article/read'])));
        static::assertFalse($this->roles->isCoveredBy(4, static fn (): bool => true));
        static::assertTrue($this->roles->isCoveredBy(8, $user([])));
        static::assertTrue($this->roles->isCoveredBy(99, $user([])));
    }

    public function testASingleRight(): void
    {
        static::assertTrue($this->roles->allows(1, 'article', null));
        static::assertTrue($this->roles->allows(1, null, 'read'));
        static::assertTrue($this->roles->allows(5, 'article', 'read'), 'inherited');
        static::assertTrue($this->roles->allows(5, 'order', 'delete'), 'part of the whole resource');
        static::assertFalse($this->roles->allows(5, 'article', null), 'one privilege is not the whole resource');
        static::assertFalse($this->roles->allows(5, null, 'read'), 'one resource is not all of them');
        static::assertFalse($this->roles->allows(99, 'article', 'read'));

        $everywhere = new RoleRights([1 => null], [1 => [['resource' => null, 'privilege' => 'read']]]);
        static::assertTrue($everywhere->allows(1, 'article', 'read'));
        static::assertFalse($everywhere->allows(1, 'article', 'delete'));
        static::assertFalse($everywhere->allows(1, 'article', null));
        static::assertFalse($everywhere->isAdministrator(1));
    }

    public function testRolesAreCompared(): void
    {
        static::assertTrue($this->roles->covers(1, 5));
        static::assertTrue($this->roles->covers(4, 1), 'by inheritance');
        static::assertTrue($this->roles->covers(5, 2));
        static::assertFalse($this->roles->covers(2, 5));
        static::assertFalse($this->roles->covers(5, 1));
        static::assertTrue($this->roles->covers(2, 8), 'a role without rights');
    }
}
