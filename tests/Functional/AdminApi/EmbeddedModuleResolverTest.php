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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Legacy\EmbeddedModuleResolver;
use Nuevo5\AdminApi\Security\AdminApiContext;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\User\Role;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use stdClass;

/**
 * Compatibility mode (C1c): which menu entry the classic backend opens when the new backend embeds it.
 */
class EmbeddedModuleResolverTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private EmbeddedModuleResolver $resolver;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = $this->getContainer()->get(EmbeddedModuleResolver::class);
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testModuleEntryIsResolvedForAdministrators(): void
    {
        $id = $this->insertMenu(['name' => 'nuevo5 test order', 'controller' => 'Order', 'action' => 'Index']);

        static::assertSame(
            ['id' => $id, 'name' => 'nuevo5 test order', 'controller' => 'Order', 'action' => 'Index', 'onclick' => null],
            $this->resolver->resolve($id, $this->adminContext())
        );
    }

    public function testHandlerEntryIsResolved(): void
    {
        $id = $this->insertMenu(['name' => 'nuevo5 test handler', 'onclick' => 'createTestWindow();']);

        $entry = $this->resolver->resolve($id, $this->adminContext());
        static::assertNotNull($entry);
        static::assertNull($entry['controller']);
        static::assertSame('createTestWindow();', $entry['onclick']);
    }

    public function testUnusableEntriesAreNotResolved(): void
    {
        $context = $this->adminContext();
        $inactive = $this->insertMenu(['name' => 'nuevo5 test inactive', 'controller' => 'Order', 'action' => 'Index', 'active' => 0]);
        $category = $this->insertMenu(['name' => 'nuevo5 test category', 'controller' => 'Order']);
        $badName = $this->insertMenu(['name' => 'nuevo5 test bad name', 'controller' => "Order'];alert(1);//", 'action' => 'Index']);

        static::assertNull($this->resolver->resolve($inactive, $context));
        static::assertNull($this->resolver->resolve($category, $context));
        static::assertNull($this->resolver->resolve($badName, $context));
        static::assertNull($this->resolver->resolve(0, $context));
        static::assertNull($this->resolver->resolve(PHP_INT_MAX, $context));
    }

    public function testRoleWithoutAclEntryGetsNothing(): void
    {
        $id = $this->insertMenu(['name' => 'nuevo5 test order 2', 'controller' => 'Order', 'action' => 'Index']);
        $role = new Role();
        $role->setName('nuevo5_role_unknown_to_the_acl');
        $identity = new stdClass();
        $identity->role = $role;

        static::assertNull($this->resolver->resolve($id, new AdminApiContext($identity, null, $this->getContainer()->get('acl'))));
        static::assertNull($this->resolver->resolve($id, new AdminApiContext(null, null, $this->getContainer()->get('acl'))));
    }

    private function adminContext(): AdminApiContext
    {
        $role = $this->getContainer()->get(ModelManager::class)->find(Role::class, 1);
        static::assertInstanceOf(Role::class, $role);
        $identity = new stdClass();
        $identity->role = $role;

        return new AdminApiContext($identity, null, $this->getContainer()->get('acl'));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insertMenu(array $values): int
    {
        $this->connection->insert('s_core_menu', array_merge(['parent' => null, 'position' => 0, 'active' => 1], $values));

        return (int) $this->connection->lastInsertId();
    }
}
