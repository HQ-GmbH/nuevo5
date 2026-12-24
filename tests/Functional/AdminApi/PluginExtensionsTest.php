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

use Nuevo5\Components\Plugin\LoadCheck\CheckPluginInitializer;
use Nuevo5\PluginSdk\Command\ExtensionCheckCommand;
use Nuevo5\PluginSdk\Internal\PluginProbe;
use PDO;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\TestCase;
use Shopware;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginInitializer;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Tests\Functional\TestKernel;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Symfony\Component\Console\Tester\CommandTester;
use Zend_Db_Adapter_Abstract;
use Zend_Db_Table_Abstract;

/**
 * A shop with plugins that make mistakes on purpose: only their own part is missing, the rest of the Admin API answers
 * (docs/backend/plugin-sdk-server.md).
 */
class PluginExtensionsTest extends TestCase
{
    use AdminApiRequestTrait;

    private const PLUGINS = ['N5SdkGood', 'N5SdkBroken', 'N5SdkRoutes', 'N5SdkOutdated', 'N5SdkSame'];

    private static PluginWorld $world;

    private TestKernel $kernel;

    private Shopware $shopware;

    private ?Zend_Db_Adapter_Abstract $database;

    /**
     * The own container, not the one of the other tests
     */
    public function getContainer(): Container
    {
        return $this->kernel->getContainer();
    }

    /**
     * Once for all tests: the classes of the plugins stay loaded and name this directory.
     */
    #[BeforeClass]
    public static function createPlugins(): void
    {
        self::$world = new PluginWorld();

        self::addPlugin('N5SdkGood', [
            'Resources/admin/extension.json' => '{"sdk": "1.0", "prefix": "n5-good", "entry": "index.js", "rights": [["article", "read"]]}',
            'Resources/admin/index.js' => 'export default function () {}',
            'Resources/acl.xml' => '<acl><resource name="n5_good"><label lang="de">Gute Rechte</label><label>Good rights</label><privilege name="read"><label lang="de">Ansehen</label></privilege></resource></acl>',
            'Api.php' => self::controller('N5SdkGood', self::route('/plugins/n5-good/hello', 'plugin.n5_good.hello', 'hello')
                . self::route('/plugins/n5-good/locked', 'plugin.n5_good.locked', 'locked', 'n5_missing:read')),
        ], ['Api' => 'nuevo5.admin_api.controller']);
        self::addPlugin('N5SdkBroken', [
            'Api.php' => self::controller('N5SdkBroken', 'public function __construct() { throw new \RuntimeException("N5 cannot start"); }' . self::route('/plugins/n5-broken/hello', 'plugin.n5_broken.hello', 'hello')),
            'Listener.php' => '<?php namespace N5SdkBroken; class Listener {}',
        ], ['Api' => 'nuevo5.admin_api.controller', 'Missing' => 'nuevo5.admin_api.report', 'Listener' => 'nuevo5.admin_api.dashboard_tile']);
        self::addPlugin('N5SdkRoutes', [
            'Api.php' => self::controller(
                'N5SdkRoutes',
                self::route('/shops', 'plugin.n5_routes.core', 'core')
                . self::route('/plugins/n5-good/hello', 'plugin.n5_good.hello', 'foreign')
                . self::route('/plugins/n5-routes/works', 'plugin.n5_routes.works', 'works')
                . self::route('/n5-old/works', 'n5_old.works', 'fromBefore')
                . self::route('/plugins/n5-routes/again', 'plugin.n5_routes.works', 'sameName')
                . self::route('/plugins/n5-routes/config', 'plugin.n5_routes.config', 'hiddenByCore')
                . self::route('/plugins/n5-routes/x/{id}/{id}', 'plugin.n5_routes.pattern', 'sameVariable')
                . self::route('/plugins/n5-routes/other', 'shops.list', 'nameOfCoreRoute')
                . self::route('/plugins/n5-routes/y/{id}', 'plugin.n5_routes.expression', 'brokenExpression', requirements: "['id' => '[0-9']")
            ),
        ], ['Api' => 'nuevo5.admin_api.controller']);
        // Its class would be a fatal error
        self::addPlugin('N5SdkOutdated', [
            'Resources/admin/extension.json' => '{"sdk": "0.9", "prefix": "n5-outdated"}',
            'Api.php' => '<?php namespace N5SdkOutdated; class Api implements \Nuevo5\PluginSdk\RemovedInterface {}',
        ], ['Api' => 'nuevo5.admin_api.controller']);
        self::addPlugin('N5SdkSame', [
            'Resources/admin/extension.json' => '{"sdk": "1.0", "prefix": "n5-good"}',
            'Api.php' => self::controller('N5SdkSame', self::route('/plugins/n5-good/same', 'plugin.n5_good.same', 'same')),
        ], ['Api' => 'nuevo5.admin_api.controller']);
    }

    #[AfterClass]
    public static function removePlugins(): void
    {
        self::$world->remove();
    }

    #[Before(100)]
    public function startShopWithPlugins(): void
    {
        $this->shopware = Shopware();
        $this->database = Zend_Db_Table_Abstract::getDefaultAdapter();
        $this->kernel = $this->createKernel();
        $this->kernel->boot();
        Shopware($this->kernel->getContainer()->get('application'));
    }

    #[After(-100)]
    public function putTheShopBack(): void
    {
        Shopware($this->shopware);
        Zend_Db_Table_Abstract::setDefaultAdapter($this->database);
    }

    public function testMistakesOfAPluginOnlyCostItsOwnPart(): void
    {
        $this->addRows();
        $this->loginAsAdministrator();

        foreach (['/v1/me', '/v1/dashboard', '/v1/reports', '/v1/system-checks', '/v1/plugins', '/v1/shops'] as $path) {
            $this->call(200, 'GET', $path);
        }
        static::assertSame(['N5SdkGood', 'hello'], $this->call(200, 'GET', '/v1/plugins/n5-good/hello')['by']);
        static::assertSame(['N5SdkRoutes', 'works'], $this->call(200, 'GET', '/v1/plugins/n5-routes/works')['by']);
        static::assertSame(['N5SdkRoutes', 'fromBefore'], $this->call(200, 'GET', '/v1/n5-old/works')['by'], 'a plugin without extension.json');
        $this->call(403, 'GET', '/v1/plugins/n5-good/locked');
        foreach (['n5-broken/hello', 'n5-routes/again', 'n5-routes/other', 'n5-good/same'] as $path) {
            $this->call(404, 'GET', '/v1/plugins/' . $path);
        }
        static::assertArrayNotHasKey('by', $this->call(200, 'GET', '/v1/shops'));

        $outdated = $this->plugins()['N5SdkOutdated']['extension'];
        static::assertSame(['sdk_too_new', ['0.9'], 1], [$outdated['status'], $outdated['sdk'], $outdated['servicesLeftOut']]);
        static::assertStringContainsString('SDK-Version 0.9', $outdated['message']);
        static::assertSame(['prefix_taken', 1], [$this->plugins()['N5SdkSame']['extension']['status'], $this->plugins()['N5SdkSame']['extension']['servicesLeftOut']]);
        static::assertNull($this->plugins()['N5SdkBroken']['extension']);
    }

    public function testListOfExtensions(): void
    {
        $this->addRows();
        $this->loginAsAdministrator();

        $answer = $this->call(200, 'GET', '/v1/extensions');
        static::assertSame([true, '1.0'], [$answer['enabled'], $answer['sdk']]);
        static::assertNull($this->call(200, 'GET', '/v1/me')['extensions']);
        static::assertSame($answer['state'], $this->call(200, 'GET', '/v1/menu')['extensions']);
        static::assertSame(['N5SdkGood', 'N5SdkOutdated', 'N5SdkSame'], array_column($answer['data'], 'plugin'));
        // The plugins of the test are outside the directory of the shop
        static::assertSame(['not_public', 'sdk_too_new', 'prefix_taken'], array_column($answer['data'], 'status'));
        static::assertStringContainsString('N5SdkGood', $answer['data'][2]['message']);
        static::assertArrayNotHasKey('hash', $answer['data'][0]);

        $this->loginWith([['article', 'read']]);
        $answer = $this->call(200, 'GET', '/v1/extensions');
        static::assertSame(['not_public', 'sdk_too_new', 'prefix_taken'], array_column($answer['data'], 'status'));
        static::assertSame([], array_column($answer['data'], 'message'), 'reasons are for those who manage plugins');
        $this->loginWith([['customer', 'read']]);
        static::assertSame(['N5SdkOutdated', 'N5SdkSame'], array_column($this->call(200, 'GET', '/v1/extensions')['data'], 'plugin'));
        $this->loginWith([['pluginmanager', 'read']]);
        static::assertSame('missing_rights', $this->call(200, 'GET', '/v1/extensions')['data'][0]['status']);

        $state = $answer['state'];
        $this->connection->update('s_core_plugins', ['version' => '1.0.1'], ['name' => 'N5SdkGood']);
        static::assertNotSame($state, $this->call(200, 'GET', '/v1/extensions')['state']);
        $this->signOut();
        static::assertSame(401, $this->send('GET', '/v1/extensions', signedIn: false)->getStatusCode());
    }

    public function testRolesNameTheRightsOfAPluginWithItsTexts(): void
    {
        $this->addRows();
        $this->connection->insert('s_core_acl_resources', ['name' => 'n5_good', 'pluginID' => (int) $this->connection->fetchOne("SELECT id FROM s_core_plugins WHERE name = 'N5SdkGood'")]);
        $this->connection->insert('s_core_acl_privileges', ['resourceID' => (int) $this->connection->lastInsertId(), 'name' => 'read']);
        $this->connection->update('s_core_plugins', ['translations' => '{"de": {"label": "Gutes Plugin"}, "en": {"label": "Good plugin"}}'], ['name' => 'N5SdkGood']);
        $this->loginAsAdministrator();

        $resources = array_column($this->call(200, 'GET', '/v1/roles/1/privileges')['resources'], null, 'name');
        static::assertSame(['Gute Rechte', 'Ansehen'], [$resources['n5_good']['label'], $resources['n5_good']['privileges'][0]['label']]);
        static::assertSame('Gutes Plugin', $resources['n5_good']['plugin']);
        static::assertNull($resources['article']['label']);
    }

    public function testCheckBeforeSwitchingOnNamesEveryMistake(): void
    {
        $this->addRows();
        $probe = $this->getContainer()->get(PluginProbe::class);
        $faults = array_combine(self::PLUGINS, array_map(static fn (string $plugin): array => array_map(
            static fn (array $fault): string => $fault['level'] . ': ' . $fault['message'],
            $probe->check($plugin)
        ), self::PLUGINS));

        static::assertCount(2, $faults['N5SdkGood'], implode("\n", $faults['N5SdkGood']));
        static::assertStringContainsString('already belongs to the active plugin N5SdkSame', implode("\n", $faults['N5SdkGood']));
        static::assertStringContainsString('warning: Plugin N5SdkGood: the route "plugin.n5_good.locked" needs the right "n5_missing:read"', implode("\n", $faults['N5SdkGood']));

        $broken = implode("\n", $faults['N5SdkBroken']);
        static::assertCount(3, $faults['N5SdkBroken'], $broken);
        foreach (['N5 cannot start', 'N5SdkBroken\Missing', 'N5SdkBroken\Listener'] as $text) {
            static::assertStringContainsString($text, $broken);
        }

        $routes = implode("\n", $faults['N5SdkRoutes']);
        static::assertCount(7, $faults['N5SdkRoutes'], $routes);
        foreach (['"plugin.n5_routes.core"', '"plugin.n5_good.hello"', 'Its name is used twice', '"plugin.n5_routes.config"', 'sameVariable()', 'brokenExpression()', '"shops.list"'] as $text) {
            static::assertStringContainsString($text, $routes);
        }

        static::assertStringNotContainsString('n5_old.works', $routes);
        static::assertStringContainsString('"n5_old.works" (/v1/n5-old/works) does not follow the rules', implode('', $probe->hints('N5SdkRoutes')));

        static::assertCount(1, $faults['N5SdkOutdated']);
        static::assertStringStartsWith('warning: Plugin N5SdkOutdated: its extension of the backend stays off.', $faults['N5SdkOutdated'][0], 'the rest of an outdated plugin works');
        static::assertStringStartsWith('error: ', $faults['N5SdkSame'][0]);
    }

    public function testCheckCommand(): void
    {
        $this->addRows();
        $command = $this->getContainer()->get(ExtensionCheckCommand::class);
        $command->setContainer($this->getContainer());
        $tester = new CommandTester($command);

        static::assertSame(1, $tester->execute(['plugin' => 'N5SdkBroken']));
        static::assertStringContainsString('N5 cannot start', $tester->getDisplay());
        static::assertStringContainsString('does not name its version', $tester->getDisplay());
        $tester->execute(['plugin' => 'N5SdkRoutes']);
        static::assertStringContainsString('n5_old.works', $tester->getDisplay());
        static::assertSame(1, $tester->execute(['plugin' => 'N5SdkOutdated']));
        static::assertStringContainsString('SDK version 0.9', $tester->getDisplay());
        static::assertSame(1, $tester->execute(['plugin' => 'N5SdkUnknown']));
        static::assertStringContainsString('does not know the plugin', $tester->getDisplay());
    }

    /**
     * @param array<string, string> $files
     * @param array<string, string> $services tag by class
     */
    private static function addPlugin(string $name, array $files, array $services): void
    {
        $xml = '';
        foreach ($services as $class => $tag) {
            $xml .= '<service id="' . $name . '\\' . $class . '" class="' . $name . '\\' . $class . '"><tag name="' . $tag . '"/></service>';
        }
        self::$world->addPlugin('plugins/' . $name, $files + PluginWorld::files($name) + [
            'Resources/services.xml' => '<?xml version="1.0"?><container xmlns="http://symfony.com/schema/dic/services"><services>' . $xml . '</services></container>',
        ]);
    }

    private static function controller(string $plugin, string $body): string
    {
        return '<?php namespace ' . $plugin . '; class Api { ' . $body . ' }';
    }

    private static function route(string $path, string $name, string $method, string $acl = 'authenticated', string $requirements = '[]'): string
    {
        return "\n#[\\Nuevo5\\AdminApi\\Attribute\\AdminRoute(path: '" . $path . "', methods: ['GET'], name: '" . $name . "', acl: '" . $acl . "', requirements: " . $requirements . ")]\n"
            . 'public function ' . $method . '(): array { return ["by" => [__NAMESPACE__, __FUNCTION__]]; }';
    }

    /**
     * Entries of the plugins in the database, in the transaction of the test.
     */
    private function addRows(): void
    {
        foreach (self::PLUGINS as $name) {
            $this->connection->insert('s_core_plugins', [
                'name' => $name, 'label' => $name, 'namespace' => 'ShopwarePlugins', 'source' => '', 'active' => 1, 'added' => '2026-12-23 10:00:00',
                'installation_date' => '2026-12-23 10:00:00', 'version' => '1.0.0', 'capability_update' => 1, 'capability_install' => 1, 'capability_enable' => 1,
                'capability_secure_uninstall' => 1,
            ]);
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function plugins(): array
    {
        return array_column($this->call(200, 'GET', '/v1/plugins?q=N5Sdk&limit=50')['data'], null, 'name');
    }

    private function createKernel(): TestKernel
    {
        return new class(self::$world->paths(), self::PLUGINS) extends TestKernel {
            /**
             * @param array<string, string> $pluginDirectories
             * @param list<string>          $switchedOn
             */
            public function __construct(private readonly array $pluginDirectories, private readonly array $switchedOn)
            {
                parent::__construct('testing', true);
            }

            protected function initializeConfig(): void
            {
                parent::initializeConfig();
                $this->config['plugin_directories'] = [
                    'ShopwarePlugins' => $this->pluginDirectories['ShopwarePlugins'],
                    'ProjectPlugins' => $this->pluginDirectories['ProjectPlugins'],
                ] + $this->config['plugin_directories'];
            }

            /**
             * @param array<string, string> $pluginDirectories
             */
            protected function createPluginInitializer(PDO $connection, array $pluginDirectories): PluginInitializer
            {
                return new CheckPluginInitializer($connection, $pluginDirectories, $this->switchedOn, [], []);
            }
        };
    }
}
