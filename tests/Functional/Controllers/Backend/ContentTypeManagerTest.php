<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Controller_Request_RequestHttp;
use Enlight_Template_Manager;
use Enlight_View_Default;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Controller\Backend\ContentTypeManager;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class ContentTypeManagerTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    #[DataProvider('searchQueries')]
    public function testFieldsAction(string $searchQuery, int $expectedCount): void
    {
        $controller = $this->getController();
        $request = new Enlight_Controller_Request_RequestHttp();
        $request->setParam('query', $searchQuery);
        $controller->setRequest($request);

        $controller->fieldsAction();

        $fields = $controller->View()->getAssign('data');
        static::assertCount($expectedCount, $fields);
    }

    public static function searchQueries(): Generator
    {
        yield 'No search query' => [
            '',
            15,
        ];

        yield 'Search for "Pro" uppercase' => [
            'Pro',
            2,
        ];

        yield 'Search for "pro" lowercase' => [
            'Pro',
            2,
        ];
    }

    /**
     * The module only shows the content types of plugins, and the server does not change them either.
     */
    #[DataProvider('changes')]
    public function testTypeOfAPluginStays(string $action): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_content_types', ['internalName' => 'n5testplugin', 'name' => 'N5test', 'source' => 'N5TestPlugin', 'config' => '{}']);
        $rows = $connection->fetchAllAssociative("SELECT * FROM s_content_types WHERE internalName = 'n5testplugin'");

        $request = new Enlight_Controller_Request_RequestHttp();
        $request->request->replace(['internalName' => 'n5testplugin', 'name' => 'Taken over', 'fields' => [['name' => 'question', 'label' => 'Frage', 'type' => 'text']]]);
        $controller = $this->getController();
        match ($action) {
            'create' => $controller->createAction($request),
            'update' => $controller->updateAction($request),
            default => $controller->deleteAction('n5testplugin'),
        };

        static::assertFalse($controller->View()->getAssign('success'));
        static::assertStringContainsString('N5TestPlugin', (string) $controller->View()->getAssign('message'));
        static::assertSame($rows, $connection->fetchAllAssociative("SELECT * FROM s_content_types WHERE internalName = 'n5testplugin'"));
    }

    public function testDeletingAnUnknownTypeChangesNothing(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $rows = $connection->fetchAllAssociative('SELECT * FROM s_content_types ORDER BY id');
        $controller = $this->getController();
        $controller->deleteAction('n5test😀');

        static::assertTrue($controller->View()->getAssign('success'));
        static::assertSame($rows, $connection->fetchAllAssociative('SELECT * FROM s_content_types ORDER BY id'));
    }

    public static function changes(): Generator
    {
        yield 'A new type of the same name' => ['create'];
        yield 'Changing' => ['update'];
        yield 'Deleting' => ['delete'];
    }

    /**
     * The names become a table and its columns, so nothing is stored if one of them is not valid.
     */
    #[DataProvider('invalidNames')]
    public function testInvalidNamesAreNotStored(string $action, string $internalName, string $fieldName): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_content_types', ['internalName' => 'n5teststored', 'name' => 'N5test', 'config' => '{"fields":[{"name":"question"}]}']);
        $rows = $connection->fetchAllAssociative('SELECT * FROM s_content_types ORDER BY id');

        $request = new Enlight_Controller_Request_RequestHttp();
        $request->request->replace(['internalName' => $internalName, 'name' => 'N5test', 'fields' => [['name' => $fieldName, 'label' => 'Frage', 'type' => 'text']]]);
        $controller = $this->getController();
        $action === 'create' ? $controller->createAction($request) : $controller->updateAction($request);

        static::assertFalse($controller->View()->getAssign('success'));
        static::assertNotEmpty($controller->View()->getAssign('message'));
        static::assertSame($rows, $connection->fetchAllAssociative('SELECT * FROM s_content_types ORDER BY id'));
    }

    public static function invalidNames(): Generator
    {
        yield 'New type' => ['create', 'n5 test', 'question'];
        yield 'Field of a new type' => ['create', 'n5testnew', 'my question'];
        yield 'New field of a stored type' => ['update', 'n5teststored', 'my question'];
        yield 'Reserved name of a new field' => ['update', 'n5teststored', 'created_at'];
    }

    private function getController(): ContentTypeManager
    {
        $view = new Enlight_View_Default(new Enlight_Template_Manager());
        $controller = $this->getContainer()->get(ContentTypeManager::class);
        $controller->setView($view);
        $controller->setContainer($this->getContainer());

        return $controller;
    }
}
