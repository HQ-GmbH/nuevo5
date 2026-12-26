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

namespace Shopware\Tests\Functional\Bundle\ContentTypeBundle\Controller;

use Enlight_Components_Test_Controller_TestCase;
use Shopware\Bundle\ContentTypeBundle\Controller\Api\ContentType;
use Shopware\Bundle\ContentTypeBundle\Services\AclSynchronizerInterface;
use Shopware\Bundle\ContentTypeBundle\Services\RepositoryInterface;
use Shopware\Bundle\ContentTypeBundle\Structs\SearchResult;
use Shopware\Components\Api\Exception\PrivilegeException;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\User\Role;
use Shopware\Tests\Functional\Traits\BackendRoleTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Rights of a role for the entries of a content type in the REST API.
 */
class ApiContentTypeRightsTest extends Enlight_Components_Test_Controller_TestCase
{
    use BackendRoleTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const RESOURCE = 'customn5rights';

    protected function tearDown(): void
    {
        $this->getContainer()->get('auth')->clearIdentity();
        $this->getContainer()->reset('acl');
        $this->getContainer()->get(ModelManager::class)->clear();
        parent::tearDown();
    }

    public function testEachActionNeedsItsRight(): void
    {
        $this->getContainer()->get(AclSynchronizerInterface::class)->update([self::RESOURCE]);

        $actions = ['index' => 'read', 'get' => 'read', 'post' => 'create', 'put' => 'edit', 'delete' => 'delete'];
        foreach (['read', 'create', 'edit', 'delete'] as $granted) {
            $this->signInWith([self::RESOURCE => [$granted]]);
            foreach ($actions as $action => $needed) {
                static::assertSame($needed === $granted, $this->mayCall($action), $granted . ' / ' . $action);
            }
        }
        $this->signInWith([]);
        static::assertFalse($this->mayCall('index'));
    }

    public function testWithoutResourceNothingIsChecked(): void
    {
        $this->signInWith([]);
        static::assertTrue($this->mayCall('index'));
    }

    /**
     * @param array<string, list<string>> $rights
     */
    private function signInWith(array $rights): void
    {
        $role = $this->getContainer()->get(ModelManager::class)->find(Role::class, $this->createRole($rights));
        static::assertInstanceOf(Role::class, $role);
        $this->getContainer()->reset('acl');
        $this->getContainer()->get('auth')->getStorage()->write((object) ['id' => 0, 'role' => $role]);
    }

    private function mayCall(string $action): bool
    {
        $repository = static::createStub(RepositoryInterface::class);
        $result = new SearchResult();
        $result->items = [];
        $result->total = 0;
        $repository->method('findAll')->willReturn($result);

        $this->reset();
        $this->Request()->setModuleName('api')->setControllerName('CustomN5rights')->setActionName($action);
        $controller = new ContentType(
            $repository,
            $this->getContainer()->get(ModelManager::class),
            $this->getContainer()->get(ShopRegistrationServiceInterface::class)
        );
        $controller->setContainer($this->getContainer());
        $controller->setFront($this->Front());
        $controller->setRequest($this->Request());
        $controller->setResponse($this->Response());
        try {
            $controller->preDispatch();

            return true;
        } catch (PrivilegeException) {
            return false;
        }
    }
}
