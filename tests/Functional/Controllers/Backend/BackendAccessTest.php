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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Mail;
use Enlight_Components_Test_Controller_TestCase;
use Enlight_Controller_Exception;
use Nuevo5\Components\Acl\ActionRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Shopware\Models\Customer\Customer;
use Shopware\Tests\Functional\Traits\BackendRoleTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Unit\Controllers\Backend\ControllerRules;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zend_Mail_Transport_Abstract;

/**
 * The classic backend with roles that do not have all rights: a role without the right is refused, a role with exactly
 * this right can use the function.
 */
class BackendAccessTest extends Enlight_Components_Test_Controller_TestCase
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
        // also removes the listeners of the test
        $this->reset();
    }

    /**
     * Functions that only read, with one right that is enough.
     *
     * @return array<string, array{string, array{string, string}, 2?: array<string, mixed>}>
     */
    public static function readingFunctions(): array
    {
        return [
            'attributes' => ['backend/Attributes/getTables', ['attributes', 'read']],
            'attributes of articles' => ['backend/AttributeData/loadData', ['article', 'read'], ['_table' => 's_articles_attributes', '_foreignKey' => 3]],
            'entity search' => ['backend/EntitySearch/search', ['customer', 'read'], ['model' => Customer::class]],
            'translations' => ['backend/Translation/readTranslation', ['article', 'read'], ['type' => 'article', 'key' => 3, 'language' => 2]],
            'product streams' => ['backend/ProductStream/list', ['productstream', 'read']],
            'properties' => ['backend/Property/getSets', ['property', 'read']],
            'cache' => ['backend/Cache/getInfo', ['performance', 'read']],
            'similar products' => ['backend/SimilarShown/getSimilarShownCount', ['performance', 'read']],
            'top sellers' => ['backend/TopSeller/getTopSellerCount', ['performance', 'read']],
            'last orders' => ['backend/Widgets/getLastOrders', ['widgets', 'swag-last-orders-widget']],
            'recipients of mails' => ['backend/MailLogContact/list', ['maillog', 'read']],
            'filters, configuration' => ['backend/CustomFacet/list', ['config', 'read']],
            'filters, categories' => ['backend/CustomFacet/list', ['category', 'read']],
            'sortings' => ['backend/CustomSorting/list', ['config', 'read']],
            'shopping worlds' => ['backend/Emotion/list', ['emotion', 'read']],
            'presets' => ['backend/EmotionPreset/list', ['emotion', 'read']],
            'locales of snippets' => ['backend/Snippet/getLocales', ['snippet', 'read']],
            'reviews' => ['backend/Vote/list', ['vote', 'read']],
            'newsletter groups' => ['backend/NewsletterManager/getGroups', ['newslettermanager', 'read']],
            'groups of pages' => ['backend/Site/getGroups', ['site', 'read'], ['grouping' => '']],
            'taxes' => ['backend/Config/getList', ['config', 'read'], ['_repositoryClass' => 'tax']],
            'document types' => ['backend/Order/getDocumentTypes', ['order', 'read']],
            'time zone' => ['backend/Systeminfo/getTimezone', ['systeminfo', 'read']],
        ];
    }

    /**
     * @param array{string, string} $right
     * @param array<string, mixed>  $params
     */
    #[DataProvider('readingFunctions')]
    public function testReadingNeedsTheRight(string $url, array $right, array $params = []): void
    {
        $this->signInWithRole($this->createRole(['overview' => ['read']]));
        $this->assertDenied($url, $params);

        $this->signInWithRole($this->createRole([$right[0] => [$right[1]]]));
        $this->call($url, $params);
        static::assertTrue($this->View()->getAssign('success'), $url);
    }

    public function testPluginInformationNeedsTheRight(): void
    {
        $this->signInWithRole($this->createRole(['overview' => ['read']]));
        $this->assertDenied('backend/PluginManager/getPluginInformation');
        $this->assertDenied('backend/PluginManager/checkSecret');
    }

    /**
     * The backend must not ask for something at its start that the server refuses to this user.
     *
     * @param array<string, list<string>> $privileges
     */
    #[TestWith([['overview' => ['read']], false])]
    #[TestWith([['pluginmanager' => ['read']], true])]
    public function testStartAsksForPluginInformationOnlyWithTheRight(array $privileges, bool $asks): void
    {
        $this->signInWithRole($this->createRole($privileges));
        // The templates get to know the role when the service is created, as at the start of every request
        $this->getContainer()->reset('auth');
        $this->call('backend/base', ['file' => 'bootstrap']);

        $script = $this->Response()->getBody();
        static::assertIsString($script);
        static::assertStringContainsString("Ext.define('Shopware.notification.SubscriptionWarning'", $script);
        static::assertSame($asks, str_contains($script, 'me.getPluginInformation(function (data)'));
    }

    public function testNoticeNeedsTheRight(): void
    {
        $this->signInWithRole($this->createRole(['overview' => ['read']]));
        $this->assertDenied('backend/Widgets/getNotice');

        $this->signInWithRole($this->createRole(['widgets' => ['swag-notice-widget']]));
        // The action reads the user from the PHP session, which the session of the tests does not fill.
        $_SESSION['ShopwareBackend']['Auth'] = $this->getContainer()->get('auth')->getIdentity();
        try {
            $this->call('backend/Widgets/getNotice');
        } finally {
            unset($_SESSION['ShopwareBackend']);
        }
        static::assertTrue($this->View()->getAssign('success'));
    }

    /**
     * Functions that change data: resource, right to change, parameters. The last entry tells whether the test can really
     * execute the function; otherwise only the access is checked (caches, plugins, search index, mails).
     *
     * @return array<string, array{string, string, string, array<string, mixed>, bool}>
     */
    public static function changingFunctions(): array
    {
        return [
            'attribute' => ['backend/Attributes/delete', 'attributes', 'update', [], false],
            'plugin' => ['backend/PluginInstaller/installPlugin', 'pluginmanager', 'install', [], false],
            'plugin upload' => ['backend/PluginInstaller/upload', 'pluginmanager', 'upload', [], false],
            'store data' => ['backend/PluginManager/toggleSafeMode', 'pluginmanager', 'install', [], false],
            'cache' => ['backend/Cache/clearCache', 'performance', 'clear', [], false],
            'search index' => ['backend/SearchIndex/build', 'performance', 'update', [], false],
            'SEO URLs' => ['backend/Seo/initSeo', 'performance', 'update', [], false],
            'performance settings' => ['backend/Performance/saveConfig', 'performance', 'update', [], false],
            'stream' => ['backend/ProductStream/delete', 'productstream', 'delete', ['id' => 0], true],
            'property' => ['backend/Property/deleteSet', 'property', 'delete', ['id' => 0], true],
            'filter' => ['backend/CustomFacet/delete', 'config', 'delete', ['id' => 0], true],
            'settings' => ['backend/Config/saveForm', 'config', 'update', [], true],
            'review' => ['backend/Vote/delete', 'vote', 'delete', ['id' => 0], true],
            'snippets' => ['backend/Snippet/removeNamespace', 'snippet', 'delete', ['id' => 'n5/unknown'], true],
            'media file' => ['backend/MediaManager/saveMedia', 'mediamanager', 'update', ['id' => 0], true],
            'mail of an order' => ['backend/Order/sendMail', 'order', 'update', [], false],
            'mail to a customer' => ['backend/CanceledOrder/sendCanceledQuestionMail', 'canceledorder', 'update', [], true],
            'contact' => ['backend/MailLogContact/delete', 'maillog', 'manage', ['id' => 0], true],
            'shopping world' => ['backend/Emotion/delete', 'emotion', 'delete', ['emotions' => []], false],
            'newsletter' => ['backend/NewsletterManager/releaseNewsletter', 'newslettermanager', 'write', ['id' => 0], true],
        ];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('changingFunctions')]
    public function testChangingDataNeedsTheRight(string $url, string $resource, string $privilege, array $params, bool $execute): void
    {
        $this->signInWithRole($this->createRole([$resource => ['read']]));
        $this->assertDenied($url, $params);

        $this->signInWithRole($this->createRole([$resource => [$privilege]]));
        $reached = false;
        $this->resetWithRights();
        $this->getContainer()->get('events')->addListener(
            'Enlight_Controller_Action_' . str_replace('/', '_', ucfirst($url)),
            static function () use (&$reached, $execute): ?bool {
                $reached = true;

                // a value replaces the action
                return $execute ? null : true;
            }
        );
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($params);
        $this->dispatch($url);
        static::assertTrue($reached, $url);
    }

    public function testChangingAFileNeedsTheRightToUpdate(): void
    {
        $this->signInWithRole($this->createRole(['mediamanager' => ['read', 'create']]));

        $this->assertDenied('backend/MediaManager/saveMedia', ['id' => 1, 'name' => 'n5']);
    }

    public function testCustomerOfAPartnerNeedsARightForCustomers(): void
    {
        $this->signInWithRole($this->createRole(['partner' => ['read', 'create', 'update']]));
        $this->assertDenied('backend/Partner/mapCustomerAccount', ['mapCustomerAccountValue' => 1]);

        $this->signInWithRole($this->createRole(['partner' => ['read', 'update'], 'customer' => ['read']]));
        $this->call('backend/Partner/mapCustomerAccount', ['mapCustomerAccountValue' => 1]);
        static::assertNotEmpty($this->Response()->getBody());
    }

    public function testTranslationsOfAttributesNeedTheRightOfTheModule(): void
    {
        $params = ['type' => 's_articles_attributes', 'key' => 3, 'language' => 2];

        $this->signInWithRole($this->createRole(['overview' => ['read']]));
        $this->assertDenied('backend/Translation/readTranslation', $params);

        $this->signInWithRole($this->createRole(['article' => ['read']]));
        $this->call('backend/Translation/readTranslation', $params);
        static::assertTrue($this->View()->getAssign('success'));
    }

    public function testSpellingOfAnActionDoesNotMatter(): void
    {
        $this->signInWithRole($this->createRole(['vote' => ['read'], 'config' => ['read']]));

        foreach (['Vote/delete', 'vote/Delete', 'VOTE/DELETE', 'vote/_delete', 'vote/delete-', 'Config/saveform', 'config/save_form', 'config/save-form', 'config/SAVEFORM'] as $path) {
            $this->assertDenied('backend/' . $path);
        }
    }

    public function testEveryRightOfTheRulesExists(): void
    {
        $existing = $this->getContainer()->get(Connection::class)->fetchFirstColumn(
            'SELECT LOWER(CONCAT(resource.name, "/", privilege.name)) FROM s_core_acl_resources AS resource
             INNER JOIN s_core_acl_privileges AS privilege ON privilege.resourceID = resource.id'
        );
        // optional rights that no migration creates
        array_push($existing, 'widgets/swag-rating-widget', 'swagupdate/notification');

        $missing = [];
        foreach (ControllerRules::all() as $class => $controller) {
            if (str_starts_with($class, 'Shopware\\Bundle\\ContentTypeBundle\\Controller\\Backend\\ContentType') && $class !== 'Shopware\\Bundle\\ContentTypeBundle\\Controller\\Backend\\ContentTypeManager') {
                // the resource is created with the content type
                continue;
            }
            $name = substr((string) strrchr('_' . str_replace('\\', '_', $class), '_'), 1);
            $default = $controller['resource'] ?? ActionRules::normalizeName($name);
            foreach ($controller['rules'] as $rule) {
                if (!empty($rule['signedIn'])) {
                    continue;
                }
                foreach ($rule['anyOf'] ?? [[$rule['resource'] ?? $default, $rule['privilege']]] as [$resource, $privilege]) {
                    $right = strtolower($resource . '/' . $privilege);
                    if (!\in_array($right, $existing, true)) {
                        $missing[$class . ': ' . $right] = true;
                    }
                }
            }
        }

        static::assertSame([], array_keys($missing));
    }

    public function testRecordsOfOtherModulesAreNotPartOfTheConfiguration(): void
    {
        $this->signInWithRole($this->createRole(['config' => ['read', 'create', 'update', 'delete'], 'widgets' => ['read']]));

        foreach (['getList', 'getValues', 'saveValues', 'deleteValues'] as $action) {
            $this->assertDenied('backend/Config/' . $action, ['_repositoryClass' => 'auth', 'id' => 1]);
            $this->assertDenied('backend/Config/' . $action, ['_repositoryClass' => 'plugin', 'id' => 1]);
        }
        $this->assertDenied('backend/Config/saveValues', ['_repositoryClass' => 'form', 'id' => 1]);

        $this->call('backend/Config/getList', ['_repositoryClass' => 'widget']);
        static::assertTrue($this->View()->getAssign('success'));
    }

    public function testWidgetsOfTheStartPageAreThoseOfTheSignedInUser(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $roleId = $this->createRole(['config' => ['read'], 'widgets' => ['read']]);
        $otherUserId = $this->createBackendUser('n5_other_' . bin2hex(random_bytes(6)), 'n5-test-secret', $roleId);
        $userId = $this->signInWithRole($roleId);
        $widgetId = (int) $connection->fetchOne("SELECT id FROM s_core_widgets WHERE name = 'swag-notice-widget'");
        $viewIds = [];
        foreach ([$userId, $otherUserId] as $authId) {
            $connection->insert('s_core_widget_views', ['widget_id' => $widgetId, 'auth_id' => $authId, '`column`' => 1, 'position' => 1]);
            $viewIds[] = (int) $connection->lastInsertId();
        }

        $filters = [
            [],
            [['property' => 'position', 'value' => 1, 'expression' => '=']],
            [['property' => 'position', 'value' => 0, 'expression' => '>', 'operator' => 'OR']],
            [['property' => 'name', 'value' => '%notice%']],
            [['property' => 'label', 'value' => '%Notiz%']],
            // unknown fields are ignored
            ['widgetView.id' => $viewIds[1]],
            ['widgetView.authId' => $otherUserId],
        ];
        foreach (['getList', 'getValues'] as $action) {
            foreach ($filters as $filter) {
                $this->call('backend/Config/' . $action, ['_repositoryClass' => 'widgetView', 'filter' => json_encode($filter, JSON_THROW_ON_ERROR)]);
                static::assertSame([$viewIds[0]], array_column($this->View()->getAssign('data'), 'id'));
            }
        }

        $this->call('backend/Config/getList', ['_repositoryClass' => 'widgetView', 'filter' => json_encode([['property' => 'name', 'value' => 'n5 unknown']], JSON_THROW_ON_ERROR)]);
        static::assertSame([], $this->View()->getAssign('data'));
    }

    public function testCreatingAndUpdatingAreSeparateRights(): void
    {
        $supplierId = (int) $this->getContainer()->get(Connection::class)->fetchOne('SELECT id FROM s_articles_supplier LIMIT 1');

        $this->signInWithRole($this->createRole(['supplier' => ['read', 'update'], 'config' => ['read', 'update']]));
        $this->assertDenied('backend/Supplier/updateSupplier', ['name' => 'n5 new supplier']);
        $this->assertDenied('backend/Config/saveValues', ['_repositoryClass' => 'unit', 'name' => 'n5 unit', 'unit' => 'n5']);

        $this->signInWithRole($this->createRole(['supplier' => ['read', 'create'], 'config' => ['read', 'create']]));
        $this->assertDenied('backend/Supplier/createSupplier', ['id' => $supplierId, 'name' => 'n5 other name']);
        $this->call('backend/Config/saveValues', ['_repositoryClass' => 'unit', 'name' => 'n5 unit', 'unit' => 'n5']);
        static::assertTrue($this->View()->getAssign('success'));
    }

    public function testActionsWithoutSignInStayAvailable(): void
    {
        foreach (['backend/Login/getLocales', 'backend/CSRFToken/generate'] as $url) {
            $this->call($url);
        }
        static::assertSame(200, $this->Response()->getHttpResponseCode());
    }

    public function testDeletingAPrivilegeNeedsTheRightToDelete(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        [$resourceId] = $this->privilegeIds('vote', 'read');
        $connection->insert('s_core_acl_privileges', ['resourceID' => $resourceId, 'name' => 'n5_test']);
        $id = (int) $connection->lastInsertId();
        $this->createRole(['vote' => ['n5_test']]);
        $count = static fn (): array => [
            (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_privileges WHERE id = ?', [$id]),
            (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_roles WHERE privilegeID = ?', [$id]),
        ];

        $this->signInWithRole($this->createRole(['usermanager' => ['read', 'create', 'update']]));
        foreach (['UserManager/deletePrivilege', 'usermanager/deleteprivilege', 'UserManager/delete_privilege', 'UserManager/delete-privilege', 'USERMANAGER/DELETEPRIVILEGE'] as $path) {
            $this->confirmPassword();
            $this->assertDenied('backend/' . $path, ['id' => $id]);
        }
        static::assertSame([1, 1], $count());

        // Another right of the same module is not enough
        $this->signInWithRole($this->createRole(['usermanager' => ['delete'], 'vote' => ['read']]));
        $this->confirmPassword();
        $this->assertDenied('backend/UserManager/deletePrivilege', ['id' => $id]);
        static::assertSame([1, 1], $count());

        $this->signInWithRole($this->createRole(['usermanager' => ['delete'], 'vote' => ['n5_test']]));
        $this->confirmPassword();
        $this->call('backend/UserManager/deletePrivilege', ['id' => $id]);
        static::assertTrue($this->View()->getAssign('success'));
        static::assertSame([0, 0], $count());
    }

    public function testReplacingAFileNeedsTheRightToUpdate(): void
    {
        $media = $this->getContainer()->get('shopware_media.media_service');
        $name = 'n5_access_' . bin2hex(random_bytes(6));
        $path = 'media/pdf/' . $name . '.pdf';
        $media->write($path, 'old');
        $upload = (string) tempnam(sys_get_temp_dir(), 'n5');
        try {
            $connection = $this->getContainer()->get(Connection::class);
            $connection->insert('s_media', ['albumID' => -10, 'name' => $name, 'description' => '', 'path' => $path, 'type' => 'PDF', 'extension' => 'pdf', 'file_size' => 3, 'userID' => 0, 'created' => '2026-01-01']);
            $id = (int) $connection->lastInsertId();
            $replace = function (string $url) use ($id, $upload): void {
                file_put_contents($upload, 'new');
                $this->resetWithRights();
                $this->Request()->setMethod('POST');
                $this->Request()->setPost(['mediaId' => $id]);
                $this->Request()->files->set('file', new UploadedFile($upload, 'n5.pdf', 'application/pdf', null, true));
                $this->dispatch('backend/' . $url);
            };

            $this->signInWithRole($this->createRole(['mediamanager' => ['read', 'create', 'upload', 'delete']]));
            foreach (['MediaManager/singleReplace', 'mediamanager/singlereplace', 'MediaManager/single_replace', 'MediaManager/single-replace', 'MEDIAMANAGER/SINGLEREPLACE'] as $url) {
                try {
                    $replace($url);
                    static::fail($url . ' was not refused');
                } catch (Enlight_Controller_Exception $exception) {
                    static::assertSame(401, $exception->getCode(), $url);
                }
                static::assertSame('old', $media->read($path), $url);
            }

            $this->signInWithRole($this->createRole(['mediamanager' => ['update']]));
            $replace('MediaManager/singleReplace');
            static::assertTrue($this->View()->getAssign('success'), (string) $this->View()->getAssign('message'));
            static::assertSame('new', $media->read($path));
        } finally {
            if ($media->has($path)) {
                $media->delete($path);
            }
            if (is_file($upload)) {
                unlink($upload);
            }
        }
    }

    public function testMailTemplatesAreTriedWithTheRightToUpdate(): void
    {
        $id = (int) $this->getContainer()->get(Connection::class)->fetchOne("SELECT id FROM s_core_config_mails WHERE name = 'sREGISTERCONFIRMATION'");
        $params = ['id' => $id, 'value' => 'n5 {1+1}'];
        $transport = new class() extends Zend_Mail_Transport_Abstract {
            public int $sent = 0;

            protected function _sendMail(): void
            {
                ++$this->sent;
            }
        };
        $collectMails = fn () => $this->getContainer()->get('events')->addListener('Enlight_Components_Mail_Send', static fn () => Enlight_Components_Mail::setDefaultTransport($transport));

        try {
            $this->signInWithRole($this->createRole(['mail' => ['read', 'create', 'delete']]));
            foreach (['Mail/sendTestmail', 'mail/sendtestmail', 'Mail/send_testmail', 'Mail/send-testmail', 'MAIL/SENDTESTMAIL', 'Mail/verifySmarty', 'mail/verifysmarty', 'Mail/verify_smarty', 'Mail/verify-smarty', 'MAIL/VERIFYSMARTY'] as $path) {
                $this->resetWithRights();
                $collectMails();
                $this->Request()->setMethod('POST');
                $this->Request()->setPost($params);
                try {
                    $this->dispatch('backend/' . $path);
                    static::fail($path . ' was not refused');
                } catch (Enlight_Controller_Exception $exception) {
                    static::assertSame(401, $exception->getCode(), $path);
                }
            }
            static::assertSame(0, $transport->sent);

            $this->signInWithRole($this->createRole(['mail' => ['update']]));
            $this->call('backend/Mail/verifySmarty', $params);
            static::assertSame([true, 'n5 2'], [$this->View()->getAssign('success'), $this->View()->getAssign('message')]);

            $this->resetWithRights();
            $collectMails();
            $this->Request()->setMethod('POST');
            $this->Request()->setPost($params);
            $this->dispatch('backend/Mail/sendTestmail');
            static::assertTrue($this->View()->getAssign('success'), (string) $this->View()->getAssign('message'));
            static::assertSame(1, $transport->sent);
        } finally {
            $this->getContainer()->reset('mailtransport');
            $this->getContainer()->load('mailtransport');
        }
    }

    public function testCountriesOfPaymentsNeedTheRightToRead(): void
    {
        $this->signInWithRole($this->createRole(['payment' => ['create', 'update', 'delete']]));
        foreach (['Payment/getCountries', 'payment/getcountries', 'Payment/get_countries', 'Payment/get-countries', 'PAYMENT/GETCOUNTRIES'] as $path) {
            $this->assertDenied('backend/' . $path);
        }

        $this->signInWithRole($this->createRole(['payment' => ['read']]));
        $this->call('backend/Payment/getCountries');
        static::assertTrue($this->View()->getAssign('success'));
        static::assertNotEmpty($this->View()->getAssign('data'));
    }

    public function testListOfUsersContainsNoSecrets(): void
    {
        $this->signInWithRole($this->createRole(['blog' => ['read']]));
        $this->call('backend/Base/getUsers', ['sort' => json_encode([['property' => 'password', 'direction' => 'ASC'], ['property' => 'name', 'direction' => 'ASC']], JSON_THROW_ON_ERROR)]);

        $users = $this->View()->getAssign('data');
        static::assertNotEmpty($users);
        static::assertArrayHasKey('name', $users[0]);
        static::assertArrayNotHasKey('password', $users[0]);
        static::assertArrayNotHasKey('sessionId', $users[0]);
    }

    public function testUserManagerDoesNotGrantMoreRightsThanTheUserHas(): void
    {
        $adminRoleId = (int) $this->getContainer()->get(Connection::class)->fetchOne(
            'SELECT roleID FROM s_core_acl_roles WHERE resourceID IS NULL AND privilegeID IS NULL LIMIT 1'
        );
        $targetRoleId = $this->createRole(['overview' => ['read']]);
        $this->signInWithRole($this->createRole(['usermanager' => ['read', 'create', 'update', 'delete'], 'vote' => ['read']]));

        $this->confirmPassword();
        $this->assertDenied('backend/UserManager/updateUser', [
            'username' => 'n5_new_admin',
            'password' => 'n5-test-secret',
            'name' => 'n5',
            'email' => 'n5@example.org',
            'localeId' => 1,
            'roleId' => $adminRoleId,
            'active' => 1,
        ]);

        [$configId, $configRead] = $this->privilegeIds('config', 'read');
        $this->confirmPassword();
        $this->assertDenied('backend/UserManager/updateRolePrivileges', [
            'id' => $targetRoleId,
            'privileges' => [['resourceId' => $configId, 'privilegeId' => $configRead]],
        ]);

        [$voteId, $voteRead] = $this->privilegeIds('vote', 'read');
        [$overviewId, $overviewRead] = $this->privilegeIds('overview', 'read');
        $this->confirmPassword();
        $this->call('backend/UserManager/updateRolePrivileges', [
            'id' => $targetRoleId,
            'privileges' => [
                ['resourceId' => $voteId, 'privilegeId' => $voteRead],
                // the role already has this right
                ['resourceId' => $overviewId, 'privilegeId' => $overviewRead],
            ],
        ]);
        static::assertTrue($this->View()->getAssign('success'));
    }

    public function testUsersCanOnlyBeManagedWithTheRightsOfTheirRole(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $smallerRoleId = $this->createRole(['vote' => ['read']]);
        $otherRoleId = $this->createRole(['vote' => ['read'], 'config' => ['read']]);
        $otherUserId = $this->createBackendUser('n5_other_' . bin2hex(random_bytes(6)), 'n5-test-secret', $otherRoleId);
        $connection->update('s_core_auth', ['apiKey' => 'n5-test-key'], ['id' => $otherUserId]);
        $userId = $this->signInWithRole($this->createRole(['usermanager' => ['read', 'create', 'update', 'delete'], 'vote' => ['read']]));

        foreach ([
            ['updateUser', ['id' => $userId, 'roleId' => $otherRoleId]],
            ['updateUser', ['id' => $otherUserId, 'password' => 'n5-other-secret']],
            ['updateUser', ['id' => $otherUserId, 'roleId' => $smallerRoleId]],
            ['deleteUser', ['id' => $otherUserId]],
            ['unlockUser', ['userId' => $otherUserId]],
        ] as [$action, $params]) {
            $this->confirmPassword();
            $this->assertDenied('backend/UserManager/' . $action, $params);
        }
        $this->call('backend/UserManager/getUserDetails', ['id' => $otherUserId]);
        static::assertArrayNotHasKey('apiKey', $this->View()->getAssign('data'));

        // only the known fields are saved
        $roleId = $this->roleOfUser($userId);
        $this->confirmPassword();
        $this->call('backend/UserManager/updateUser', ['id' => $userId, 'name' => 'n5 renamed', 'RoleId' => $otherRoleId, 'roleid' => $otherRoleId]);
        static::assertTrue($this->View()->getAssign('success'));
        static::assertSame($roleId, $this->roleOfUser($userId));
        static::assertSame('n5 renamed', $connection->fetchOne('SELECT name FROM s_core_auth WHERE id = ?', [$userId]));

        // a user with a role that has no other rights can be managed
        $smallerUserId = $this->createBackendUser('n5_smaller_' . bin2hex(random_bytes(6)), 'n5-test-secret', $smallerRoleId);
        $this->confirmPassword();
        $this->call('backend/UserManager/updateUser', ['id' => $smallerUserId, 'name' => 'n5 smaller', 'roleId' => $smallerRoleId]);
        static::assertTrue($this->View()->getAssign('success'));
        $this->confirmPassword();
        $this->call('backend/UserManager/deleteUser', ['id' => $smallerUserId]);
        static::assertTrue($this->View()->getAssign('success'));
    }

    public function testInheritedRightsOfARoleCount(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $adminRoleId = (int) $connection->fetchOne('SELECT roleID FROM s_core_acl_roles WHERE resourceID IS NULL AND privilegeID IS NULL LIMIT 1');
        $childRoleId = $this->createRole(['vote' => ['read']]);
        $connection->update('s_core_auth_roles', ['parentID' => $adminRoleId], ['id' => $childRoleId]);
        $parentRoleId = $this->createRole(['vote' => ['read']]);
        $ownRoleId = $this->createRole(['usermanager' => ['read', 'create', 'update', 'delete'], 'vote' => ['read']]);
        $userId = $this->signInWithRole($ownRoleId);
        $role = ['id' => $ownRoleId, 'name' => 'n5_renamed_' . bin2hex(random_bytes(6)), 'description' => 'test', 'source' => 'custom', 'enabled' => true, 'admin' => false];

        foreach ([
            ['updateUser', ['id' => $userId, 'roleId' => $childRoleId]],
            ['updateRole', ['parentId' => $adminRoleId] + $role],
            ['updateRole', ['parentId' => $childRoleId] + $role],
            ['updateRole', ['id' => $childRoleId] + $role],
        ] as [$action, $params]) {
            $this->confirmPassword();
            $this->assertDenied('backend/UserManager/' . $action, $params);
        }

        $this->confirmPassword();
        $this->call('backend/UserManager/updateRole', ['ParentId' => $adminRoleId, 'parentid' => $adminRoleId] + $role);
        static::assertTrue($this->View()->getAssign('success'));
        $saved = $connection->fetchAssociative('SELECT name, parentID FROM s_core_auth_roles WHERE id = ?', [$ownRoleId]);
        static::assertSame(['name' => $role['name'], 'parentID' => null], $saved);

        // a parent role without other rights; the new name ended the session
        $this->signInWithRole($ownRoleId);
        $this->confirmPassword();
        $this->call('backend/UserManager/updateRole', ['parentId' => $parentRoleId] + $role);
        static::assertTrue($this->View()->getAssign('success'));
    }

    public function testDeletingAResourceNeedsItsRights(): void
    {
        [$configId] = $this->privilegeIds('config', 'read');
        $this->signInWithRole($this->createRole(['usermanager' => ['read', 'delete']]));

        $this->confirmPassword();
        $this->assertDenied('backend/UserManager/deleteResource', ['id' => $configId]);
    }

    #[TestWith(['deletePrivilege'])]
    #[TestWith(['deleteResource'])]
    public function testDeletingRightsRemovesTheirRequirements(string $action): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_acl_resources', ['name' => 'n5_test']);
        $resourceId = (int) $connection->lastInsertId();
        $connection->insert('s_core_acl_privileges', ['resourceID' => $resourceId, 'name' => 'read']);
        $id = (int) $connection->lastInsertId();
        [, $voteRead] = $this->privilegeIds('vote', 'read');
        foreach ([[$id, $voteRead], [$voteRead, $id]] as [$privilege, $required]) {
            $connection->insert('s_core_acl_privilege_requirements', ['privilege_id' => $privilege, 'required_privilege_id' => $required]);
        }
        $role = $this->createRole(['n5_test' => ['read'], 'vote' => ['read']]);

        $manager = $this->createRole(['usermanager' => ['delete']]);
        $connection->insert('s_core_acl_roles', ['roleID' => $manager, 'resourceID' => $resourceId, 'privilegeID' => null]);
        $this->signInWithRole($manager);
        $this->confirmPassword();
        $this->call('backend/UserManager/' . $action, ['id' => $action === 'deleteResource' ? $resourceId : $id]);

        static::assertTrue($this->View()->getAssign('success'));
        static::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_privilege_requirements WHERE privilege_id = ? OR required_privilege_id = ?', [$id, $id]));
        static::assertSame([$voteRead], array_map(intval(...), $connection->fetchFirstColumn('SELECT privilegeID FROM s_core_acl_roles WHERE roleID = ?', [$role])));
        static::assertSame($action === 'deleteResource' ? 0 : 1, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_resources WHERE id = ?', [$resourceId]));
    }

    public function testTheBackendPreloadsOnlyModulesTheRoleMayOpen(): void
    {
        $this->signInWithRole($this->createRole(['order' => ['read'], 'blog' => ['read']]));
        $this->resetWithRights();
        // As with every request of a browser; the tests keep the service
        $this->getContainer()->get('plugins')->Backend()->Auth()->registerAclPlugin($this->getContainer()->get('auth'));
        $this->dispatch('backend/base/index?file=bootstrap');

        $body = $this->Response()->getBody();
        static::assertIsString($body);
        static::assertStringContainsString('requiredComponents: [', $body);
        foreach (['Order' => true, 'Blog' => true, 'ProductStream' => false, 'Emotion' => false, 'MediaManager' => false] as $module => $expected) {
            static::assertSame($expected, str_contains($body, "'Shopware.apps." . $module . "': false"), $module);
        }
    }

    public function testNamesOfResourcesAndPrivilegesExistOnce(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $this->signInWithRole(1);
        $vote = (int) $connection->fetchOne("SELECT id FROM s_core_acl_resources WHERE name = 'vote'");
        foreach ([['saveResource', ['name' => 'Vote']], ['savePrivilege', ['name' => 'Read', 'resourceId' => $vote]]] as [$action, $data]) {
            $this->confirmPassword();
            $this->call('backend/UserManager/' . $action, $data);
            static::assertFalse($this->View()->getAssign('success'), $action);
            static::assertNotEmpty($this->View()->getAssign('message'), $action);
        }
        static::assertSame(1, (int) $connection->fetchOne("SELECT COUNT(*) FROM s_core_acl_resources WHERE name = 'vote'"));
        static::assertSame(1, (int) $connection->fetchOne("SELECT COUNT(*) FROM s_core_acl_privileges WHERE name = 'read' AND resourceID = ?", [$vote]));

        $this->confirmPassword();
        $this->call('backend/UserManager/savePrivilege', ['name' => 'n5_only_here', 'resourceId' => $vote]);
        static::assertTrue($this->View()->getAssign('success'));
    }

    public function testARoleThatOthersInheritFromCannotBeDeleted(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $parent = $this->createRole(['vote' => ['read']]);
        $child = $this->createRole([]);
        $connection->update('s_core_auth_roles', ['parentID' => $parent], ['id' => $child]);
        $count = static fn (): int => (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_auth_roles WHERE id IN (?, ?)', [$parent, $child]);
        $this->signInWithRole($this->createRole(['usermanager' => ['delete'], 'vote' => ['read']]));

        $this->confirmPassword();
        $this->call('backend/UserManager/deleteRole', ['id' => $parent]);
        static::assertFalse($this->View()->getAssign('success'));
        $name = (string) $connection->fetchOne('SELECT name FROM s_core_auth_roles WHERE id = ?', [$child]);
        static::assertStringContainsString($name, (string) $this->View()->getAssign('message'));
        static::assertSame(2, $count());

        foreach ([$child, $parent] as $id) {
            $this->confirmPassword();
            $this->call('backend/UserManager/deleteRole', ['id' => $id]);
            static::assertTrue($this->View()->getAssign('success'));
        }
        static::assertSame(0, $count());
        static::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_roles WHERE roleID = ?', [$parent]));
    }

    public function testLogEntriesCarryTheSignedInUser(): void
    {
        $userId = $this->signInWithRole($this->createRole(['overview' => ['read']]));
        $this->call('backend/Logger/createLog', ['type' => 'backend', 'key' => 'n5', 'text' => 'n5 test', 'user' => 'someone else', 'date' => '2001-01-01']);

        static::assertTrue($this->View()->getAssign('success'));
        $connection = $this->getContainer()->get(Connection::class);
        $entry = $connection->fetchAssociative("SELECT * FROM s_core_log WHERE `key` = 'n5' ORDER BY id DESC LIMIT 1");
        static::assertIsArray($entry);
        static::assertSame($connection->fetchOne('SELECT name FROM s_core_auth WHERE id = ?', [$userId]), $entry['user']);
        static::assertStringStartsWith(date('Y'), $entry['date']);
    }

    public function testNamesAreCheckedOnTheServer(): void
    {
        $this->signInWithRole($this->createRole(['productfeed' => ['read', 'create'], 'riskmanagement' => ['read', 'save']]));

        $this->call('backend/ProductFeed/saveFeed', ['name' => 'n5', 'fileName' => 'export.php']);
        static::assertFalse($this->View()->getAssign('success'));

        $this->call('backend/RiskManagement/createRule', ['paymentId' => 4, 'rule1' => 'n5 rule', 'value1' => '1', 'rule2' => '', 'value2' => '']);
        static::assertFalse($this->View()->getAssign('success'));

        $this->call('backend/RiskManagement/createRule', ['paymentId' => 4, 'rule1' => 'CUSTOMERGROUPISNOT', 'value1' => 'EK', 'rule2' => '', 'value2' => '']);
        static::assertTrue($this->View()->getAssign('success'));
    }

    public function testSqlFieldOfTheConfigurationNeedsItsOwnRight(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $elementId = (int) $connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'premiumshippiungasketselect'");
        $params = ['elements' => [['id' => $elementId, 'values' => [['shopId' => 1, 'value' => 'MAX(a.topseller) as n5_test']]]]];
        $count = static fn (): int => (int) $connection->fetchOne("SELECT COUNT(*) FROM s_core_config_values WHERE element_id = ? AND value LIKE '%n5_test%'", [$elementId]);

        $this->signInWithRole($this->createRole(['config' => ['read', 'update']]));
        $this->call('backend/Config/saveForm', $params);
        static::assertSame(0, $count());

        $this->signInWithRole($this->createRole(['config' => ['read', 'update'], 'shipping' => ['read', 'sql_rule']]));
        $this->call('backend/Config/saveForm', $params);
        static::assertSame(1, $count());
    }

    public function testAnAdministratorAlwaysRemains(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $adminRoleId = $this->createRole([]);
        $connection->insert('s_core_acl_roles', ['roleID' => $adminRoleId, 'resourceID' => null, 'privilegeID' => null]);
        $connection->update('s_core_auth_roles', ['admin' => 1], ['id' => $adminRoleId]);
        $otherRoleId = $this->createRole(['vote' => ['read']]);
        $userId = $this->signInWithRole($adminRoleId);
        $connection->executeStatement('UPDATE s_core_auth SET active = 0 WHERE id <> ?', [$userId]);
        $name = (string) $connection->fetchOne('SELECT name FROM s_core_auth_roles WHERE id = ?', [$adminRoleId]);
        $role = ['id' => $adminRoleId, 'name' => $name, 'description' => 'test', 'source' => 'custom'];

        foreach ([
            ['updateUser', ['id' => $userId, 'active' => 0]],
            ['updateUser', ['id' => $userId, 'roleId' => $otherRoleId]],
            ['updateRole', $role + ['enabled' => false, 'admin' => true]],
            ['updateRole', $role + ['enabled' => true, 'admin' => false]],
            ['updateRolePrivileges', ['id' => $adminRoleId, 'privileges' => []]],
        ] as [$action, $params]) {
            $this->confirmPassword();
            $this->call('backend/UserManager/' . $action, $params);
            static::assertFalse($this->View()->getAssign('success'), $action);
            static::assertNotEmpty($this->View()->getAssign('message'), $action);
        }
        static::assertSame(
            ['active' => '1', 'roleID' => (string) $adminRoleId, 'enabled' => '1', 'admin' => '1'],
            array_map(strval(...), (array) $connection->fetchAssociative('SELECT u.active, u.roleID, r.enabled, r.admin FROM s_core_auth u INNER JOIN s_core_auth_roles r ON r.id = u.roleID WHERE u.id = ?', [$userId]))
        );
        static::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_roles WHERE roleID = ? AND resourceID IS NULL AND privilegeID IS NULL', [$adminRoleId]));
    }

    public function testChangingAUserEndsItsSession(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $roleId = $this->createRole(['vote' => ['read']]);
        $otherRoleId = $this->createRole([]);
        $targetId = $this->createBackendUser('n5_target_' . bin2hex(random_bytes(6)), 'n5-test-secret', $roleId);
        $this->signInWithRole($this->createRole(['usermanager' => ['read', 'create', 'update', 'delete'], 'vote' => ['read']]));

        foreach ([
            [['name' => 'n5 only the name'], false],
            [['password' => 'n5-new-secret'], true],
            [['roleId' => $otherRoleId], true],
            [['active' => 0], true],
        ] as [$params, $ended]) {
            $connection->update('s_core_auth', ['sessionID' => 'n5-session'], ['id' => $targetId]);
            $this->confirmPassword();
            $this->call('backend/UserManager/updateUser', ['id' => $targetId] + $params);
            static::assertTrue($this->View()->getAssign('success'));
            static::assertSame($ended ? null : 'n5-session', $connection->fetchOne('SELECT sessionID FROM s_core_auth WHERE id = ?', [$targetId]), (string) json_encode(array_keys($params)));
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private function assertDenied(string $url, array $params = []): void
    {
        try {
            $this->call($url, $params);
        } catch (Enlight_Controller_Exception $exception) {
            static::assertSame(401, $exception->getCode(), $url);

            return;
        }
        static::fail($url . ' was not refused');
    }

    /**
     * @param array<string, mixed> $params
     */
    private function call(string $url, array $params = []): void
    {
        $this->resetWithRights();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($params);
        $this->dispatch($url);
    }

    private function roleOfUser(int $userId): int
    {
        return (int) $this->getContainer()->get(Connection::class)->fetchOne('SELECT roleID FROM s_core_auth WHERE id = ?', [$userId]);
    }

    private function confirmPassword(): void
    {
        $this->getContainer()->get('backendsession')->offsetSet('passwordVerified', true);
    }
}
