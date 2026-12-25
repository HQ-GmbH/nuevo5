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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Enlight_Controller_Action;
use Enlight_Controller_Exception;
use Enlight_Controller_Request_RequestTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Resource\User as UserResource;
use Shopware\Tests\Functional\Traits\BackendRoleTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Acl;
use Shopware_Controllers_Api_Users;

/**
 * Names of actions and fields work in several spellings; checks have to hold for all of them.
 */
class RequestSpellingTest extends Enlight_Components_Test_Controller_TestCase
{
    use BackendRoleTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->getContainer()->get('backendsession')->clear();
        $this->getContainer()->reset('acl');
        $this->getContainer()->reset('auth');
        $this->reset();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function spellings(): array
    {
        return [
            'regular' => ['getForm', 'getForm'],
            'lower case' => ['getform', 'getForm'],
            'upper case' => ['GETFORM', 'getForm'],
            'underscore' => ['get_form', 'getForm'],
            'other underscore' => ['getfo_rm', 'getForm'],
        ];
    }

    #[DataProvider('spellings')]
    public function testListenersSeeTheNameOfTheMethod(string $spelling, string $expected): void
    {
        $this->signInWithRole($this->createRole(['config' => ['read']]));
        $this->resetWithRights();
        $seen = [];
        $this->getContainer()->get('events')->addListener('Enlight_Controller_Action_PreDispatch_Backend_Config', static function ($args) use (&$seen): void {
            $seen[] = $args->getRequest()->getActionName();
        });
        $this->Request()->setPost(['filter' => json_encode([['property' => 'name', 'value' => 'Frontend100']])]);
        $this->dispatch('backend/Config/' . $spelling);

        static::assertSame([$expected], $seen);
    }

    #[TestWith(['top_seller', 'top_seller'])]
    #[TestWith(['topseller', 'topSeller'])]
    public function testNotationOfTheTemplatesStays(string $spelling, string $expected): void
    {
        $seen = [];
        $this->getContainer()->get('events')->addListener('Enlight_Controller_Action_PreDispatch_Widgets_Listing', static function ($args) use (&$seen): void {
            $seen[] = $args->getRequest()->getActionName();
        });
        $this->dispatch('widgets/listing/' . $spelling . '?sCategory=5');

        static::assertSame([$expected], $seen);
    }

    #[TestWith(['showlist'])]
    #[TestWith(['SHOWLIST'])]
    public function testTemplatesNamedAfterTheAddressOfAPlugin(string $spelling): void
    {
        $directory = sys_get_temp_dir() . '/n5_' . bin2hex(random_bytes(6));
        $file = $directory . '/frontend/n5_spelling/showlist.tpl';
        mkdir(\dirname($file), 0700, true);
        file_put_contents($file, 'n5 template');
        $template = $this->getContainer()->get('template');
        $directories = $template->getTemplateDir();
        $this->getContainer()->get('events')->addListener('Enlight_Controller_Dispatcher_ControllerPath_Frontend_N5Spelling', static function () use ($template, $directory): Enlight_Controller_Action {
            // The shop sets the directories of its theme before
            $template->addTemplateDir($directory);

            return new class() extends Enlight_Controller_Action {
                public function showListAction(): void
                {
                }
            };
        });

        try {
            $this->dispatch('/n5Spelling/' . $spelling);
            static::assertSame('n5 template', $this->Response()->getBody());
            static::assertSame('showList', $this->Request()->getActionName());
        } finally {
            $template->setTemplateDir($directories);
            unlink($file);
            rmdir(\dirname($file));
            rmdir(\dirname($file, 2));
            rmdir($directory);
        }
    }

    public function testProductExport(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $id = (int) $connection->fetchOne('SELECT MIN(id) FROM s_export');
        $connection->update('s_export', ['own_filter' => '', 'hash' => 'n5hash', 'filename' => 'export.txt'], ['id' => $id]);
        $this->signInWithRole($this->createRole(['productfeed' => ['read', 'create', 'update']]));

        foreach (['ownFilter', 'OwnFilter', 'ownfilter'] as $field) {
            $this->call('backend/ProductFeed/saveFeed', ['id' => $id, 'fileName' => 'export.txt', $field => 'a.id = 1']);
            static::assertTrue($this->View()->getAssign('success'), $field);
            static::assertSame('', (string) $connection->fetchOne('SELECT own_filter FROM s_export WHERE id = ?', [$id]), $field);
        }
        foreach (['hash', 'Hash'] as $field) {
            $this->call('backend/ProductFeed/saveFeed', ['id' => $id, 'fileName' => 'export.txt', $field => '../n5']);
            static::assertSame('n5hash', $connection->fetchOne('SELECT hash FROM s_export WHERE id = ?', [$id]), $field);
        }
        foreach (['fileName', 'FileName'] as $field) {
            $this->call('backend/ProductFeed/saveFeed', ['id' => $id, $field => 'n5.php']);
            static::assertFalse($this->View()->getAssign('success'), $field);
            static::assertSame('export.txt', $connection->fetchOne('SELECT filename FROM s_export WHERE id = ?', [$id]), $field);
        }
    }

    public function testShippingMethod(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $this->signInWithRole($this->createRole(['shipping' => ['read', 'create', 'update']]));
        $method = ['id' => 9, 'name' => 'n5 test', 'type' => 0, 'description' => '', 'comment' => '', 'active' => 1, 'position' => 1, 'calculation' => 1, 'surchargeCalculation' => 3, 'taxCalculation' => 0, 'bindLastStock' => 0];

        foreach (['bindSql', 'BindSql', 'calculationSql', 'CalculationSQL'] as $field) {
            $this->call('backend/Shipping/updateDispatch', $method + [$field => 'b.n5_test > 1']);
            static::assertTrue($this->View()->getAssign('success'), $field);
            static::assertSame([null, null], $connection->fetchNumeric('SELECT bind_sql, calculation_sql FROM s_premium_dispatch WHERE id = 9'), $field);
        }
    }

    public function testReview(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_articles_vote', ['articleID' => 3, 'name' => 'n5', 'headline' => 'n5', 'comment' => 'n5', 'points' => 5, 'datum' => '2026-12-01 00:00:00', 'active' => 0, 'email' => '', 'answer' => '']);
        $id = (int) $connection->lastInsertId();
        $this->signInWithRole($this->createRole(['vote' => ['read', 'comment']]));

        foreach (['active', 'Active'] as $field) {
            try {
                $this->call('backend/Vote/update', ['id' => $id, $field => 1]);
                static::fail($field . ' was not refused');
            } catch (Enlight_Controller_Exception $exception) {
                static::assertSame(401, $exception->getCode());
            }
            static::assertSame(0, (int) $connection->fetchOne('SELECT active FROM s_articles_vote WHERE id = ?', [$id]), $field);
        }
    }

    public function testKeyOfAPageGroup(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $id = (int) $connection->fetchOne("SELECT id FROM s_cms_static_groups WHERE `key` <> '' ORDER BY id LIMIT 1");
        $key = $connection->fetchOne('SELECT `key` FROM s_cms_static_groups WHERE id = ?', [$id]);
        $this->signInWithRole($this->createRole(['config' => ['read', 'create', 'update'], 'site' => ['read', 'createGroup', 'updateSite', 'createSite']]));

        foreach (['key', 'Key'] as $field) {
            $this->call('backend/Config/saveValues?_repositoryClass=pageGroup', ['id' => $id, $field => 'a|b']);
            static::assertSame($key, $connection->fetchOne('SELECT `key` FROM s_cms_static_groups WHERE id = ?', [$id]), $field);
        }
    }

    public function testDateOfAPartner(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_emarketing_partner', ['idcode' => 'n5', 'datum' => '2020-01-01', 'company' => 'n5', 'contact' => '', 'street' => '', 'zipcode' => '', 'city' => '', 'phone' => '', 'fax' => '', 'country' => '', 'email' => '', 'web' => '', 'profil' => '', 'fix' => 0, 'percent' => 0, 'cookielifetime' => 0, 'active' => 1]);
        $id = (int) $connection->lastInsertId();
        $this->signInWithRole($this->createRole(['partner' => ['read', 'create', 'update']]));

        foreach (['date', 'Date'] as $field) {
            $this->call('backend/Partner/savePartner', ['id' => $id, 'idCode' => 'n5', 'company' => 'n5', $field => '2025-05-05']);
            static::assertSame('2020-01-01', $connection->fetchOne('SELECT datum FROM s_emarketing_partner WHERE id = ?', [$id]), $field);
        }
    }

    public function testBackendUserOfTheRestApi(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $id = $this->createBackendUser('n5_rest_' . bin2hex(random_bytes(4)), 'n5-test-secret', 1);
        $before = $connection->fetchAssociative('SELECT sessionID, encoder FROM s_core_auth WHERE id = ?', [$id]);
        $resource = new UserResource();
        $resource->setManager($this->getContainer()->get('models'));
        $resource->setContainer($this->getContainer());
        $acl = static::createStub(Shopware_Components_Acl::class);
        $acl->method('has')->willReturn(true);
        $acl->method('isAllowed')->willReturn(true);
        $resource->setAcl($acl);
        $resource->setRole('local_admins');

        $resource->update($id, ['name' => 'n5', 'SessionId' => 'n5-session', 'Encoder' => 'n5']);
        static::assertSame($before, $connection->fetchAssociative('SELECT sessionID, encoder FROM s_core_auth WHERE id = ?', [$id]));

        $resource->update($id, ['Password' => 'n5-new-secret']);
        static::assertNotSame('n5-new-secret', $connection->fetchOne('SELECT password FROM s_core_auth WHERE id = ?', [$id]));

        $controller = new Shopware_Controllers_Api_Users($resource);
        foreach (['apiKey', 'ApiKey'] as $field) {
            $request = new Enlight_Controller_Request_RequestTestCase();
            $request->setPost([$field => 'short']);
            $request->setParam('id', $id);
            $controller->setRequest($request);
            try {
                $controller->putAction();
                static::fail($field . ' was not refused');
            } catch (CustomValidationException $exception) {
                static::assertStringContainsString('apiKey', $exception->getMessage());
            }
        }
    }

    #[TestWith(['/note'])]
    #[TestWith(['/Note'])]
    public function testPagesThatSearchEnginesShallLeaveOut(string $address): void
    {
        $this->dispatch($address);

        static::assertSame('noindex,follow', $this->View()->getAssign('SeoMetaRobots'));
    }

    /**
     * @param array<string, mixed> $params
     */
    private function call(string $url, array $params): void
    {
        $this->resetWithRights();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($params);
        $this->dispatch($url);
    }
}
