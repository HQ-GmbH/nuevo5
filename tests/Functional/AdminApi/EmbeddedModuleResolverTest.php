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
        $id = $this->insertMenu('nuevo5 test order', 'Order', 'Index');

        static::assertSame(
            ['id' => $id, 'name' => 'nuevo5 test order', 'controller' => 'Order', 'action' => 'Index', 'onclick' => null],
            $this->resolver->resolve($id, $this->adminContext())
        );
    }

    public function testRecordParameterOnlyForKnownModules(): void
    {
        static::assertSame('orderId', EmbeddedModuleResolver::recordParameter('Order', 'Index'));
        static::assertSame('articleId', EmbeddedModuleResolver::recordParameter('Article', 'Detail'));
        static::assertNull(EmbeddedModuleResolver::recordParameter('ArticleList', 'Index'));
        static::assertNull(EmbeddedModuleResolver::recordParameter('Order', 'Detail'));
        static::assertNull(EmbeddedModuleResolver::recordParameter('Customer', 'Index'));
        static::assertNull(EmbeddedModuleResolver::recordParameter(null, null));
    }

    public function testHandlerEntryIsResolved(): void
    {
        $id = $this->insertMenu('nuevo5 test handler', null, null, 1, 'createTestWindow();');

        $entry = $this->resolver->resolve($id, $this->adminContext());
        static::assertNotNull($entry);
        static::assertNull($entry['controller']);
        static::assertSame('createTestWindow();', $entry['onclick']);
    }

    public function testUnusableEntriesAreNotResolved(): void
    {
        $context = $this->adminContext();
        $inactive = $this->insertMenu('nuevo5 test inactive', 'Order', 'Index', 0);
        $category = $this->insertMenu('nuevo5 test category', 'Order');
        $badName = $this->insertMenu('nuevo5 test bad name', "Order'];alert(1);//", 'Index');

        static::assertNull($this->resolver->resolve($inactive, $context));
        static::assertNull($this->resolver->resolve($category, $context));
        static::assertNull($this->resolver->resolve($badName, $context));
        static::assertNull($this->resolver->resolve(0, $context));
        static::assertNull($this->resolver->resolve(PHP_INT_MAX, $context));
    }

    public function testDetailEntryOpensARecordWithTheReadPrivilege(): void
    {
        $id = $this->insertMenu('nuevo5 test article detail', 'Article', 'Detail');
        $entry = $this->resolver->resolve($id, $this->adminContext(), true);
        static::assertNotNull($entry);
        static::assertSame('articleId', EmbeddedModuleResolver::recordParameter($entry['controller'], $entry['action']));

        $role = new Role();
        $role->setName('nuevo5_role_unknown_to_the_acl_2');
        $identity = new stdClass();
        $identity->role = $role;
        static::assertNull($this->resolver->resolve($id, new AdminApiContext($identity, null, $this->getContainer()->get('acl')), true), 'still no access without any privilege');
    }

    public function testRoleWithoutAclEntryGetsNothing(): void
    {
        $id = $this->insertMenu('nuevo5 test order 2', 'Order', 'Index');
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

    private function insertMenu(string $name, ?string $controller = null, ?string $action = null, int $active = 1, ?string $onclick = null): int
    {
        $this->connection->insert('s_core_menu', [
            'parent' => null,
            'name' => $name,
            'onclick' => $onclick,
            'position' => 0,
            'active' => $active,
            'controller' => $controller,
            'action' => $action,
        ]);

        return (int) $this->connection->lastInsertId();
    }
}
