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

use Closure;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\Components\Config\SecretSetting;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Plugin\Configuration\ReaderInterface;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Configuration of plugins through the Admin API (step C2a, docs/admin-api/plugin-config.md).
 */
class PluginConfigApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const ORIGIN = 'http://localhost';

    private const PLUGIN = 'Nuevo5ConfigFixture';

    private AdminApiHandler $handler;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->createPlugin();
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testListAndReadDescribeTheForm(): void
    {
        $this->login();
        $cookies = $this->sessionCookie();

        $list = $this->decode($this->request('GET', '/v1/plugins/configurable', $cookies))['items'];
        static::assertContains(self::PLUGIN, array_column($list, 'name'));

        $response = $this->request('GET', '/v1/plugins/' . self::PLUGIN . '/config', $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $data = $this->decode($response);
        static::assertSame(self::PLUGIN, $data['plugin']['name']);
        static::assertSame('Konfiguration ohne Markup', $data['plugin']['description']);
        static::assertSame(1, $data['shopId']);

        $fields = array_column($data['fields'], null, 'name');
        static::assertSame(['apiUrl', 'secret', 'timeout', 'debug', 'mode', 'startDate', 'sendAt', 'every', 'banner', 'privateKey'], array_keys($fields));
        static::assertSame('API-Adresse', $fields['apiUrl']['label']);
        static::assertSame('https://default.example', $fields['apiUrl']['value']);
        static::assertTrue($fields['apiUrl']['inherited']);
        static::assertSame('password', $fields['secret']['type']);
        static::assertNull($fields['secret']['value']);
        static::assertFalse($fields['secret']['isSet']);
        static::assertSame('integer', $fields['timeout']['type']);
        static::assertSame('global', $fields['debug']['scope']);
        static::assertSame([['value' => 'a', 'label' => 'Alpha'], ['value' => 'b', 'label' => 'Beta']], $fields['mode']['options']);

        static::assertSame('date', $fields['startDate']['type']);
        static::assertSame('time', $fields['sendAt']['type']);
        static::assertSame('07:30:00', $fields['sendAt']['value'], 'stored as in Ext JS, delivered as time');
        static::assertSame('interval', $fields['every']['type']);
        static::assertSame(3600, $fields['every']['value']);
        static::assertSame(['type' => 'media', 'media' => ['accept' => 'any', 'albumId' => null, 'store' => 'path', 'allowExternal' => false]], array_intersect_key($fields['banner'], ['type' => 1, 'media' => 1]));
        static::assertSame([], $data['unsupported']);

        static::assertSame(404, $this->request('GET', '/v1/plugins/DoesNotExist/config', $cookies)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/plugins/..%2Fx/config', $cookies)->getStatusCode());
        static::assertSame(400, $this->request('GET', '/v1/plugins/' . self::PLUGIN . '/config?shopId=999999', $cookies)->getStatusCode());
        static::assertSame(401, $this->request('GET', '/v1/plugins/' . self::PLUGIN . '/config')->getStatusCode());
    }

    public function testAPageOfThePluginCanReplaceAButton(): void
    {
        $this->login();
        $formId = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_forms WHERE name = ?', [self::PLUGIN]);
        $this->insertElement($formId, 'btnTest', 'button', 'Test', null, false, 1, ['handler' => 'function () {}']);
        $this->insertElement($formId, 'btnOther', 'button', 'Other', null, false, 1, ['handler' => 'function () {}']);
        $read = fn (): array => array_column($this->decode($this->request('GET', '/v1/plugins/' . self::PLUGIN . '/config', $this->sessionCookie()))['unsupported'], 'page', 'name');

        static::assertSame(['btnTest' => null, 'btnOther' => null], $read(), 'plugin without extension.json');

        $name = self::PLUGIN;
        $registry = $this->getContainer()->get(ExtensionRegistry::class);
        $set = Closure::bind(static function (?ExtensionManifest $manifest) use ($registry, $name): void {
            $registry->manifests[$name] = $manifest;
        }, null, ExtensionRegistry::class);
        $set(ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-fixture", "replacedSettings": {"btnTest": "setup"}}'));
        try {
            static::assertSame(['btnTest' => 'setup', 'btnOther' => null], $read());
        } finally {
            $set(null);
        }
    }

    public function testButtonsWithALineAreHeadings(): void
    {
        $this->login();
        $cookies = $this->sessionCookie();
        $path = '/v1/plugins/' . self::PLUGIN . '/config';

        static::assertSame([], $this->decode($this->request('GET', $path, $cookies))['groups']);

        $formId = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_forms WHERE name = ?', [self::PLUGIN]);
        foreach (['one', 'two', 'three', 'four'] as $name) {
            $this->insertElement($formId, $name . 'Heading', 'button', '--- ' . $name . ' ---', null, false, 1, []);
            $this->insertElement($formId, $name . 'Key', 'text', 'Key', null, $name === 'three', 1, []);
        }
        $this->insertElement($formId, 'line', 'button', '----------', null, false, 1, []);
        $this->insertElement($formId, 'test', 'button', 'Test', null, false, 1, ['handler' => 'function () {}']);
        $this->insertElement($formId, 'emptyHeading', 'button', '--- empty ---', null, false, 1, []);

        $data = $this->decode($this->request('GET', $path, $cookies));
        static::assertSame(['one' => false, 'two' => false, 'three' => false, 'four' => false], array_column($data['groups'], 'collapsed', 'label'), 'a short form is open');
        static::assertSame(['test'], array_column($data['unsupported'], 'name'), 'headings are no missing functions');
        $fields = array_column($data['fields'], null, 'name');
        static::assertArrayNotHasKey('group', $fields['apiUrl']);
        static::assertSame('oneHeading', $fields['oneKey']['group']);
        static::assertSame('fourHeading', $fields['fourKey']['group']);

        $this->insertElement($formId, 'fiveHeading', 'button', '--- five ---', null, false, 1, []);
        $five = $this->insertElement($formId, 'fiveKey', 'text', 'Key', null, false, 1, []);
        $this->connection->insert('s_core_config_values', ['element_id' => $five, 'shop_id' => 1, 'value' => serialize('own')]);
        $this->insertElement($formId, 'sixHeading', 'button', '--- six ---', null, false, 1, []);
        $this->insertElement($formId, 'sixKey', 'text', 'Key', null, false, 1, []);
        $groups = $this->decode($this->request('GET', $path, $cookies))['groups'];
        static::assertSame(['one' => false, 'two' => true, 'three' => false, 'four' => true, 'five' => false, 'six' => false], array_column($groups, 'collapsed', 'label'), 'first, required, own value and last are open');
    }

    public function testPluginListFollowsTheListSchema(): void
    {
        $this->login();
        $cookies = $this->sessionCookie();

        $schema = $this->decode($this->request('GET', '/v1/plugins/schema', $cookies));
        static::assertSame('label', $schema['defaultSort']);
        static::assertContains('hasConfig', array_column($schema['columns'], 'name'));

        $found = $this->decode($this->request('GET', '/v1/plugins?filter%5Bname%5D=' . self::PLUGIN, $cookies));
        static::assertSame(['total' => 1, 'page' => 1, 'limit' => 25, 'next' => null], $found['meta']);
        static::assertSame(self::PLUGIN, $found['data'][0]['name']);
        static::assertTrue($found['data'][0]['hasConfig']);
        static::assertTrue($found['data'][0]['installed']);
        static::assertSame('2026-12-17', substr((string) $found['data'][0]['installedAt'], 0, 10));

        $search = $this->decode($this->request('GET', '/v1/plugins?q=ConfigFixture&filter%5BhasConfig%5D=true&filter%5Bactive%5D=true', $cookies));
        static::assertContains(self::PLUGIN, array_column($search['data'], 'name'));

        $page = $this->decode($this->request('GET', '/v1/plugins?limit=2&page=2&sort=-installedAt,name', $cookies));
        static::assertSame(2, $page['meta']['limit']);
        static::assertSame(2, $page['meta']['page']);
        static::assertLessThanOrEqual(2, \count($page['data']));
        static::assertGreaterThan(2, $page['meta']['total']);

        static::assertSame(400, $this->request('GET', '/v1/plugins?sort=translations', $cookies)->getStatusCode());
        static::assertSame(400, $this->request('GET', '/v1/plugins?filter%5Bactive%5D%5Bcontains%5D=1', $cookies)->getStatusCode());
        static::assertSame(400, $this->request('GET', '/v1/plugins?limit=1000', $cookies)->getStatusCode());
        static::assertSame(401, $this->request('GET', '/v1/plugins')->getStatusCode());
    }

    public function testInvalidValuesSaveNothing(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();

        $response = $this->request('PUT', '/v1/plugins/' . self::PLUGIN . '/config', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['values' => [
            'apiUrl' => 'https://ok.example/😀',
            'timeout' => 500,
            'mode' => 'c',
            'debug' => 'yes',
            'banner' => 'media/image/nicht-vorhanden.png',
            'nope' => 1,
        ]]);
        static::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame([
            ['field' => 'apiUrl', 'code' => 'characters'],
            ['field' => 'timeout', 'code' => 'max'],
            ['field' => 'mode', 'code' => 'option'],
            ['field' => 'debug', 'code' => 'type'],
            ['field' => 'banner', 'code' => 'not_found'],
            ['field' => 'nope', 'code' => 'unknown'],
        ], $this->decode($response)['errors']);

        // A file of another server is not ours, even if we have one with the same path
        $file = (string) $this->connection->fetchOne("SELECT path FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 1");
        $response = $this->request('PUT', '/v1/plugins/' . self::PLUGIN . '/config', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['values' => ['banner' => 'https://fremd.example/' . $file]]);
        static::assertSame([['field' => 'banner', 'code' => 'invalid']], $this->decode($response)['errors'] ?? null);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id JOIN s_core_config_forms f ON f.id = e.form_id JOIN s_core_plugins p ON p.id = f.plugin_id WHERE p.name = ?', [self::PLUGIN]));

        static::assertSame(403, $this->request('PUT', '/v1/plugins/' . self::PLUGIN . '/config', $cookies, [], ['values' => ['timeout' => 5]])->getStatusCode(), 'CSRF token required');
        static::assertSame(400, $this->request('PUT', '/v1/plugins/' . self::PLUGIN . '/config', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['values' => [1, 2]])->getStatusCode());
    }

    public function testSavingKeepsPasswordsOnTheServerAndInheritance(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $path = '/v1/plugins/' . self::PLUGIN . '/config';

        $saved = $this->request('PUT', $path, $cookies, $writing, ['values' => ['apiUrl' => 'https://erp.example', 'secret' => 's3cr3t', 'timeout' => 30, 'debug' => true, 'mode' => 'b']]);
        static::assertSame(200, $saved->getStatusCode(), (string) $saved->getContent());
        static::assertStringNotContainsString('s3cr3t', (string) $saved->getContent());
        $fields = array_column($this->decode($saved)['fields'], null, 'name');
        static::assertSame('https://erp.example', $fields['apiUrl']['value']);
        static::assertFalse($fields['apiUrl']['inherited']);
        static::assertTrue($fields['secret']['isSet']);
        static::assertSame(SecretSetting::MASK, $fields['secret']['value']);
        static::assertSame(30, $fields['timeout']['value']);

        $config = $this->getContainer()->get(ReaderInterface::class)->getByPluginName(self::PLUGIN, 1);
        static::assertSame('s3cr3t', $config['secret']);
        static::assertTrue($config['debug']);

        // null: back to the default of the element
        $reset = $this->decode($this->request('PUT', $path, $cookies, $writing, ['values' => ['apiUrl' => null]]));
        $fields = array_column($reset['fields'], null, 'name');
        static::assertSame('https://default.example', $fields['apiUrl']['value']);
        static::assertTrue($fields['apiUrl']['inherited']);
        static::assertTrue($fields['secret']['isSet'], 'fields not sent stay unchanged');

        // A language shop inherits from its main shop and cannot change global fields
        $languageShop = $this->createLanguageShop();
        $shopPath = $path . '?shopId=' . $languageShop;
        $shopFields = array_column($this->decode($this->request('GET', $shopPath, $cookies))['fields'], null, 'name');
        static::assertTrue($shopFields['debug']['readOnly']);
        static::assertTrue($shopFields['timeout']['inherited']);

        $global = $this->request('PUT', $shopPath, $cookies, $writing, ['values' => ['debug' => false]]);
        static::assertSame(422, $global->getStatusCode());
        static::assertSame([['field' => 'debug', 'code' => 'scope']], $this->decode($global)['errors']);

        $own = $this->decode($this->request('PUT', $shopPath, $cookies, $writing, ['values' => ['timeout' => 45]]));
        $shopFields = array_column($own['fields'], null, 'name');
        static::assertSame(45, $shopFields['timeout']['value']);
        static::assertFalse($shopFields['timeout']['inherited']);
        $mainFields = array_column($this->decode($this->request('GET', $path, $cookies))['fields'], null, 'name');
        static::assertSame(30, $mainFields['timeout']['value'], 'the main shop keeps its value');
    }

    public function testSavingTheMaskChangesNothing(): void
    {
        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $path = '/v1/plugins/' . self::PLUGIN . '/config';
        $this->request('PUT', $path, $cookies, $writing, ['values' => ['secret' => 's3cr3t', 'privateKey' => "line 1\nline 2"]]);

        $fields = array_column($this->decode($this->request('GET', $path, $cookies))['fields'], null, 'name');
        static::assertSame(['password', true, SecretSetting::MASK], [$fields['privateKey']['type'], $fields['privateKey']['multiline'], $fields['privateKey']['value']]);

        foreach (['', '?shopId=' . $this->createLanguageShop()] as $shop) {
            $response = $this->request('PUT', $path . $shop, $cookies, $writing, ['values' => ['secret' => SecretSetting::MASK, 'privateKey' => SecretSetting::MASK, 'timeout' => 30]]);
            static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        }
        static::assertSame(['secret' => 's3cr3t', 'privateKey' => "line 1\nline 2", 'timeout' => 30], $this->stored());
    }

    /**
     * Forms of old plugins store yes/no as 1 and "0" and numbers as text; config.xml has 200 for the option "200".
     */
    public function testAnUnchangedAnswerCanBeSentBack(): void
    {
        $formId = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_forms WHERE name = ?', [self::PLUGIN]);
        $this->insertElement($formId, 'on', 'boolean', 'On', 'i:1;', false, 1, []);
        $this->insertElement($formId, 'off', 'checkbox', 'Off', 's:1:"0";', false, 1, []);
        $this->insertElement($formId, 'empty', 'boolean', 'Empty', 's:0:"";', false, 1, []);
        $own = $this->insertElement($formId, 'own', 'boolean', 'Own', 'i:0;', false, 1, []);
        $this->insertElement($formId, 'count', 'number', 'Count', 's:1:"5";', false, 1, []);
        $this->insertElement($formId, 'number', 'text', 'Number', 'i:12345;', false, 1, []);
        $this->insertElement($formId, 'size', 'select', 'Size', 'i:200;', false, 1, ['store' => [['100', 'Small'], ['200', 'Large']]]);
        $this->insertElement($formId, 'gone', 'select', 'Gone', 's:3:"old";', false, 1, ['store' => [['new', 'New']]]);
        $this->connection->insert('s_core_config_values', ['element_id' => $own, 'shop_id' => 1, 'value' => 's:1:"1";']);
        $expected = ['on' => true, 'off' => false, 'empty' => false, 'own' => true, 'count' => 5, 'number' => '12345', 'size' => '200', 'gone' => 'old'];

        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $path = '/v1/plugins/' . self::PLUGIN . '/config';
        $fields = array_column($this->decode($this->request('GET', $path, $cookies))['fields'], null, 'name');
        $values = array_intersect_key(array_column($fields, 'value', 'name'), $expected);
        static::assertSame($expected, $values);
        static::assertSame('Large', array_column($fields['size']['options'], 'label', 'value')[$fields['size']['value']]);

        $response = $this->request('PUT', $path, $cookies, $writing, ['values' => $values]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $fields = array_column($this->decode($response)['fields'], null, 'name');
        static::assertSame($expected, array_intersect_key(array_column($fields, 'value', 'name'), $expected));
        static::assertSame(['own' => true], $this->stored(), 'what equals the default is not stored as a value of the shop');

        $response = $this->request('PUT', $path, $cookies, $writing, ['values' => ['on' => false, 'gone' => 'unknown']]);
        static::assertSame([['field' => 'gone', 'code' => 'option']], $this->decode($response)['errors'] ?? null);
        $this->request('PUT', $path, $cookies, $writing, ['values' => ['on' => false]]);
        static::assertSame(['on' => false, 'own' => true], $this->stored());
    }

    /**
     * Lists behind the store names of the Ext JS backend: the states of the shop with their ids.
     */
    public function testOrderAndPaymentStatesCanBeChosen(): void
    {
        $formId = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_forms WHERE name = ?', [self::PLUGIN]);
        $this->insertElement($formId, 'paidState', 'combo', 'Paid', 'i:1;', false, 1, ['store' => 'Shopware.apps.Base.store.OrderStatus']);
        $this->insertElement($formId, 'openState', 'select', 'Open', 'N;', false, 1, ['store' => 'base.PaymentStatus']);
        $this->insertElement($formId, 'byName', 'combo', 'By name', 'N;', false, 1, ['store' => 'base.OrderStatus', 'valueField' => 'name']);
        $this->connection->insert('s_core_states', ['id' => 990, 'name' => 'n5_packed', 'description' => 'Packed', 'position' => 990, '`group`' => 'state', 'mail' => 0]);

        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $path = '/v1/plugins/' . self::PLUGIN . '/config';
        $data = $this->decode($this->request('GET', $path, $cookies));
        static::assertSame(['byName'], array_column($data['unsupported'], 'name'), 'only the ids are known');
        $fields = array_column($data['fields'], null, 'name');
        static::assertSame(['select', 1], [$fields['paidState']['type'], $fields['paidState']['value']]);
        $states = array_column($fields['paidState']['options'], 'label', 'value');
        $ids = array_map(intval(...), $this->connection->fetchFirstColumn("SELECT id FROM s_core_states WHERE `group` = 'state' ORDER BY position, id"));
        static::assertSame($ids, array_keys($states));
        static::assertSame('Packed', $states[990]);
        static::assertNotSame('in_process', $states[1]);
        static::assertArrayHasKey(12, array_column($fields['openState']['options'], 'label', 'value'));

        $response = $this->request('PUT', $path, $cookies, $writing, ['values' => ['paidState' => 990, 'openState' => 18]]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(['paidState' => 990, 'openState' => 18], $this->stored());

        $response = $this->request('PUT', $path, $cookies, $writing, ['values' => ['paidState' => 12]]);
        static::assertSame([['field' => 'paidState', 'code' => 'option']], $this->decode($response)['errors'] ?? null);
    }

    public function testHiddenSettingsAreNotShown(): void
    {
        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $path = '/v1/plugins/' . self::PLUGIN . '/config';

        $response = $this->request('GET', $path, $cookies);
        static::assertStringNotContainsString('internalKey', (string) $response->getContent());
        static::assertStringNotContainsString('n5-hidden', (string) $response->getContent());

        $refused = $this->request('PUT', $path, $cookies, $writing, ['values' => ['internalKey' => 'x']]);
        static::assertSame(422, $refused->getStatusCode());
        static::assertSame([['field' => 'internalKey', 'code' => 'unsupported']], $this->decode($refused)['errors']);
        static::assertStringNotContainsString('n5-hidden', (string) $refused->getContent());
    }

    public function testPluginsHearOfChangesAsInTheClassicBackend(): void
    {
        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $events = $this->getContainer()->get('events');
        $heard = [];
        $before = new Enlight_Event_Handler_Default('Shopware_Controllers_Backend_Config_Before_Save_Config_Element', static function (Enlight_Event_EventArgs $args) use (&$heard): void {
            $heard[] = 'before ' . $args->get('element')->getName();
        });
        $after = new Enlight_Event_Handler_Default('Shopware_Controllers_Backend_Config_After_Save_Config_Element', static function (Enlight_Event_EventArgs $args) use (&$heard): void {
            $heard[] = 'after ' . $args->get('element')->getName();
        });
        $events->registerListener($before);
        $events->registerListener($after);
        try {
            $response = $this->request('PUT', '/v1/plugins/' . self::PLUGIN . '/config', $cookies, $writing, ['values' => ['timeout' => 30, 'secret' => SecretSetting::MASK]]);
        } finally {
            $events->removeListener($before);
            $events->removeListener($after);
        }

        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(['before timeout', 'after timeout'], $heard);
    }

    public function testDateTimeAndIntervalAreStoredAsInExtJs(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $path = '/v1/plugins/' . self::PLUGIN . '/config';

        $saved = $this->request('PUT', $path, $cookies, $writing, ['values' => ['startDate' => '2026-12-17', 'sendAt' => '18:05:00', 'every' => 900]]);
        static::assertSame(200, $saved->getStatusCode(), (string) $saved->getContent());
        $fields = array_column($this->decode($saved)['fields'], null, 'name');
        static::assertSame('2026-12-17', $fields['startDate']['value']);
        static::assertSame('18:05:00', $fields['sendAt']['value']);
        static::assertSame(900, $fields['every']['value']);

        $stored = $this->connection->fetchAllKeyValue(
            'SELECT e.name, v.value FROM s_core_config_values v
             INNER JOIN s_core_config_elements e ON e.id = v.element_id
             INNER JOIN s_core_config_forms f ON f.id = e.form_id
             WHERE f.name = :form AND v.shop_id = 1',
            ['form' => self::PLUGIN]
        );
        static::assertSame('2026-12-17T00:00:00', unserialize((string) $stored['startDate']));
        static::assertSame('2008-01-01T18:05:00', unserialize((string) $stored['sendAt']));
        static::assertSame(900, unserialize((string) $stored['every']));

        $invalid = $this->request('PUT', $path, $cookies, $writing, ['values' => ['sendAt' => '25:00', 'every' => -1]]);
        static::assertSame(422, $invalid->getStatusCode());
        static::assertEqualsCanonicalizing(['sendAt', 'every'], array_column($this->decode($invalid)['errors'], 'field'));
    }

    private function createPlugin(): void
    {
        $this->connection->insert('s_core_plugins', [
            'namespace' => 'ShopwarePlugins',
            'name' => self::PLUGIN,
            'label' => 'Config fixture',
            'source' => '',
            'translations' => '{"de": {"label": "Konfigurations-Fixture"}}',
            'active' => 1,
            'added' => '2026-12-17 00:00:00',
            'installation_date' => '2026-12-17 00:00:00',
            'version' => '1.0.0',
            'capability_update' => 1,
            'capability_install' => 1,
            'capability_enable' => 1,
        ]);
        $pluginId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_core_config_forms', [
            'name' => self::PLUGIN,
            'label' => 'Config fixture',
            'description' => '<p>Konfiguration <b>ohne</b> Markup</p>',
            'position' => 0,
            'plugin_id' => $pluginId,
        ]);
        $formId = (int) $this->connection->lastInsertId();

        $apiUrl = $this->insertElement($formId, 'apiUrl', 'text', 'API address', 's:23:"https://default.example";', true, 1, []);
        $this->insertElement($formId, 'secret', 'text', 'Secret', null, false, 1, ['inputType' => 'password']);
        $this->insertElement($formId, 'timeout', 'number', 'Timeout', 'i:10;', false, 1, ['allowDecimals' => false, 'minValue' => 1, 'maxValue' => 120]);
        $this->insertElement($formId, 'debug', 'boolean', 'Debug', 'b:0;', false, 0, []);
        $this->insertElement($formId, 'mode', 'select', 'Mode', 's:1:"a";', false, 1, ['store' => [['a', ['de' => 'Alpha', 'en' => 'Alpha']], ['b', ['de' => 'Beta', 'en' => 'Beta']]]]);
        $this->insertElement($formId, 'startDate', 'date', 'Start', null, false, 1, []);
        $this->insertElement($formId, 'sendAt', 'time', 'Send at', 's:19:"2008-01-01T07:30:00";', false, 1, []);
        $this->insertElement($formId, 'every', 'interval', 'Every', 'i:3600;', false, 1, []);
        $this->insertElement($formId, 'banner', 'mediaselection', 'Banner', null, false, 1, []);
        $this->insertElement($formId, 'privateKey', 'textarea', 'Key', null, false, 1, ['secret' => 'true']);
        $this->insertElement($formId, 'internalKey', 'text', 'Internal', serialize('n5-hidden'), false, 1, ['hidden' => true]);

        $localeId = (int) $this->connection->fetchOne("SELECT localeID FROM s_core_auth WHERE username = 'demo'");
        $this->connection->insert('s_core_config_element_translations', ['element_id' => $apiUrl, 'locale_id' => $localeId, 'label' => 'API-Adresse', 'description' => null]);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $values = $this->connection->fetchAllKeyValue(
            'SELECT e.name, v.value FROM s_core_config_values v
             INNER JOIN s_core_config_elements e ON e.id = v.element_id
             INNER JOIN s_core_config_forms f ON f.id = e.form_id
             WHERE f.name = :form ORDER BY FIELD(e.name, "timeout"), e.id',
            ['form' => self::PLUGIN]
        );

        return array_map(static fn (string $value): mixed => unserialize($value, ['allowed_classes' => false]), $values);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function insertElement(int $formId, string $name, string $type, string $label, ?string $value, bool $required, int $scope, array $options): int
    {
        static $position = 0;
        $this->connection->insert('s_core_config_elements', [
            'form_id' => $formId,
            'name' => $name,
            'value' => $value,
            'label' => $label,
            'description' => null,
            'type' => $type,
            'required' => $required ? 1 : 0,
            'position' => ++$position,
            'scope' => $scope,
            'options' => serialize($options),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function createLanguageShop(): int
    {
        $this->connection->insert('s_core_shops', [
            'main_id' => 1,
            'name' => 'Language fixture',
            'position' => 99,
            'hosts' => '',
            'secure' => 0,
            'customer_scope' => 0,
            '`default`' => 0,
            'active' => 1,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function login(): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $csrf = $this->decode($response)['csrfToken'];
        static::assertIsString($csrf);

        return $csrf;
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => self::ORIGIN];
        }

        return $this->handler->handle(Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $json !== null ? (string) json_encode($json) : null));
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookie(): array
    {
        $session = $this->getContainer()->get('backendsession');

        return [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
