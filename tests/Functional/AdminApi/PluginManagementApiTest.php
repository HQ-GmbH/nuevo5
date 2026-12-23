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

use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Controller\PluginManagementController;
use Nuevo5\AdminApi\Controller\PluginRescueController;
use Nuevo5\AdminApi\Controller\PluginUploadController;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Plugin\Extension\PluginLicence;
use Nuevo5\AdminApi\Plugin\Extension\PluginLicenceProvider;
use Nuevo5\AdminApi\Plugin\Extension\PluginPackage;
use Nuevo5\AdminApi\Plugin\Extension\PluginPackageSource;
use Nuevo5\AdminApi\Plugin\PluginActions;
use Nuevo5\AdminApi\Plugin\PluginDependencies;
use Nuevo5\AdminApi\Plugin\PluginDetails;
use Nuevo5\AdminApi\Plugin\PluginPackageInspector;
use Nuevo5\AdminApi\Plugin\PluginRecords;
use Nuevo5\AdminApi\Plugin\PluginRescue;
use Nuevo5\AdminApi\Plugin\PluginSafeMode;
use Nuevo5\AdminApi\Plugin\PluginUploads;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Nuevo5\AdminApi\Theme\ThemeFileManager;
use Nuevo5\AdminApi\Theme\ThemeNames;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Bundle\PluginInstallerBundle\Service\LegacyPluginInstaller;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginInstaller;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Plugin as PluginBootstrap;
use Shopware\Components\Plugin\ConfigReader;
use Shopware\Components\Plugin\ConfigWriter;
use Shopware\Components\Plugin\RequirementValidator;
use Shopware\Components\ShopwareReleaseStruct;
use Shopware\Components\Snippet\DatabaseHandler;
use Shopware\Kernel;
use Shopware\Models\Plugin\Plugin;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Plugin management through the Admin API (docs/backend/plugin-management.md).
 *
 * All plugins here are created in temporary directories. The controllers get those directories and an installer that
 * only knows these plugins, so no plugin of the installation is touched.
 */
class PluginManagementApiTest extends TestCase
{
    use AdminApiBehaviour {
        send as private sendToShop;
    }

    private const PLUGIN = 'N5ApiWorld';

    private const CHILD = 'N5ApiChild';

    private const LEGACY = 'N5ApiLegacy';

    private PluginWorld $world;

    private AdminApiHandler $handler;

    private Connection $connection;

    private int $themeRuns = 0;

    private bool $themesUnreadable = false;

    private bool $themeAccepted = true;

    private ?PluginLoadCheck $loadCheck = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = new PluginWorld();
        $this->connection = $this->getContainer()->get(Connection::class);
        // Third-party plugins of the installation stay out of every action that concerns "all plugins"
        $this->connection->executeStatement("UPDATE s_core_plugins SET active = 0, in_safe_mode = 0 WHERE source <> 'Default'");

        $this->world->addPlugin('plugins/' . self::PLUGIN, PluginWorld::files(
            self::PLUGIN,
            '1.0.0',
            'public function install(\Shopware\Components\Plugin\Context\InstallContext $context): void { if (is_file(__DIR__ . "/fail")) { throw new \Exception("Please <b>read</b> the manual."); }'
            . ' echo "output"; $context->scheduleMessage("<p>Thank <em>you</em></p>"); $context->scheduleClearCache(["config", "theme", "unknown"]); }'
            . ' public function deactivate(\Shopware\Components\Plugin\Context\DeactivateContext $context): void { if (is_file(__DIR__ . "/fail")) { throw new \Error("secret detail"); } }'
            . ' public function update(\Shopware\Components\Plugin\Context\UpdateContext $context): void { if (is_file(__DIR__ . "/fail")) { throw new \Exception("No update"); }'
            . ' if (is_file(__DIR__ . "/clear")) { Shopware()->Models()->clear(); }'
            . ' if (is_file(__DIR__ . "/migrate")) { copy(__DIR__ . "/../../php-without.json", __DIR__ . "/../../php-with.json"); } }',
            '<changelog version="1.0.0"><changes lang="de">Erste &lt;b&gt;Version&lt;/b&gt;</changes></changelog>'
        ));
        $this->world->addPlugin('plugins/' . self::CHILD, PluginWorld::files(
            self::CHILD,
            '1.0.0',
            '',
            '<requiredPlugins><requiredPlugin pluginName="' . self::PLUGIN . '" minVersion="1.0.0"/></requiredPlugins>'
        ));
        $this->insertPlugin(self::PLUGIN);
        $this->insertPlugin(self::CHILD);
        $this->handler = $this->createHandler();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
        parent::tearDown();
    }

    public function testEveryEndpointNeedsItsPrivilege(): void
    {
        $this->assertRoutesNeedPrivileges('plugin-management', ['id' => '20261222-120000-0123456789abcdef']);
    }

    public function testDetailsDescribeThePluginInPlainText(): void
    {
        $this->signIn();
        $details = $this->requestJson(200, 'GET', '/v1/plugins/' . self::PLUGIN . '/details');

        static::assertSame([self::PLUGIN, '1.0.0', false, false, true], [$details['name'], $details['version'], $details['installed'], $details['active'], $details['filesPresent']]);
        static::assertSame('Text ohne Markup', $details['description']);
        static::assertNull($details['link'], 'only web addresses become a link');
        static::assertTrue($details['can']['install']);
        static::assertFalse($details['can']['uninstall']);
        static::assertTrue($details['can']['delete']);
        static::assertSame([['version' => '1.1.0', 'changes' => 'Neu'], ['version' => '1.0.0', 'changes' => 'Erste']], $details['changelog']);
        static::assertSame(['state' => 'expiring', 'validUntil' => '2027-01-31', 'note' => 'Bald'], $details['licence']);
        static::assertSame([['source' => 'test', 'label' => 'Testquelle', 'version' => '1.1.0', 'changes' => null, 'newer' => true]], $details['packages']);

        $child = $this->requestJson(200, 'GET', '/v1/plugins/' . self::CHILD . '/details');
        static::assertSame([self::PLUGIN, '1.0.0', false], [$child['requires'][0]['name'], $child['requires'][0]['minVersion'], $child['requires'][0]['active']]);

        $this->requestJson(404, 'GET', '/v1/plugins/DoesNotExist/details');
        $this->requestJson(404, 'GET', '/v1/plugins/' . strtolower(self::PLUGIN) . '/details');
        $this->requestJson(404, 'GET', '/v1/plugins/' . self::PLUGIN . '/icon');
        $this->world->write('plugins/' . self::PLUGIN . '/plugin.png', 'no picture');
        $this->requestJson(404, 'GET', '/v1/plugins/' . self::PLUGIN . '/icon');
        $this->world->write('plugins/' . self::PLUGIN . '/plugin.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        static::assertSame('image/png', $this->request('GET', '/v1/plugins/' . self::PLUGIN . '/icon')->headers->get('Content-Type'));
    }

    public function testInstallActivateDeactivateAndUninstall(): void
    {
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN;

        static::assertSame('not_installed', $this->requestJson(409, 'POST', $path . '/activate')['code']);
        $result = $this->requestJson(200, 'POST', $path . '/install');
        static::assertSame(['plugin' => self::PLUGIN, 'installed' => true, 'active' => false, 'message' => 'Thank you', 'caches' => ['config', 'theme'], 'themes' => null, 'loadCheck' => null], $result);
        static::assertSame('already_installed', $this->requestJson(409, 'POST', $path . '/install')['code']);
        static::assertTrue($this->requestJson(200, 'POST', $path . '/activate')['active']);

        $this->requestJson(200, 'POST', '/v1/plugins/' . self::CHILD . '/install');
        $this->requestJson(200, 'POST', '/v1/plugins/' . self::CHILD . '/activate');
        static::assertSame([['name' => self::CHILD, 'label' => self::CHILD]], $this->requestJson(200, 'GET', $path . '/details')['requiredBy']);
        $problem = $this->requestJson(409, 'POST', $path . '/deactivate');
        static::assertSame(['required_by', self::CHILD], [$problem['code'], $problem['plugins'][0]['name']]);
        static::assertFalse($this->requestJson(200, 'POST', $path . '/deactivate', ['force' => true])['active']);

        $this->requestJson(422, 'POST', $path . '/uninstall', []);
        static::assertFalse($this->requestJson(200, 'POST', $path . '/uninstall', ['keepData' => true, 'force' => true])['installed']);
        static::assertSame('not_installed', $this->requestJson(409, 'POST', $path . '/uninstall', ['keepData' => true])['code']);
    }

    public function testRemovingDataNeedsThePasswordAndRemovesTheConfiguration(): void
    {
        $id = $this->markInstalled(self::PLUGIN, false);
        $this->connection->insert('s_core_config_forms', ['name' => self::PLUGIN, 'label' => 'x', 'position' => 0, 'plugin_id' => $id]);
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN . '/uninstall';

        static::assertSame('password_required', $this->requestJson(403, 'POST', $path, ['keepData' => false])['code']);
        $this->confirmPassword();
        static::assertFalse($this->requestJson(200, 'POST', $path, ['keepData' => false])['installed']);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_core_config_forms WHERE plugin_id = ?', [$id]));
    }

    public function testDataIsNeverRemovedSilentlyWhenThePluginCannotKeepIt(): void
    {
        $this->markInstalled(self::PLUGIN, false);
        $this->connection->update('s_core_plugins', ['capability_secure_uninstall' => 0], ['name' => self::PLUGIN]);
        $this->signIn();

        static::assertSame('cannot_keep_data', $this->requestJson(409, 'POST', '/v1/plugins/' . self::PLUGIN . '/uninstall', ['keepData' => true])['code']);
    }

    public function testThemesOfAPluginAreReadInAsSoonAsItIsActive(): void
    {
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN;
        static::assertNull($this->requestJson(200, 'POST', $path . '/install')['themes'], 'Plugin without themes');
        $this->requestJson(200, 'POST', $path . '/uninstall', ['keepData' => true]);
        $this->world->addPlugin('plugins/' . self::PLUGIN, ['Resources/Themes/Frontend/N5PluginDemo/Theme.php' => '<?php']);

        static::assertSame('after_activation', $this->requestJson(200, 'POST', $path . '/install')['themes']);
        static::assertSame(0, $this->themeRuns);

        $this->themeAccepted = false;
        static::assertSame('failed', $this->requestJson(200, 'POST', $path . '/activate')['themes'], 'The installer left the theme out');
        $this->requestJson(200, 'POST', $path . '/deactivate');

        $this->themeAccepted = true;
        static::assertSame('registered', $this->requestJson(200, 'POST', $path . '/activate')['themes']);
        static::assertSame(2, $this->themeRuns);

        $this->themesUnreadable = true;
        $answer = $this->requestJson(200, 'POST', $path . '/activate');
        static::assertSame('failed', $answer['themes'], 'A mistake in a theme does not undo the activation');
        static::assertTrue($answer['active']);
        static::assertNull($this->requestJson(200, 'POST', $path . '/deactivate')['themes']);
    }

    public function testPluginWithAThemeInUseIsNotUninstalled(): void
    {
        $id = $this->markInstalled(self::PLUGIN, true);
        $this->signIn();
        $this->connection->insert('s_core_templates', ['template' => 'N5PluginTheme', 'name' => 'Plugin theme', 'esi' => 1, 'style_support' => 1, 'emotion' => 1, 'version' => 3, 'plugin_id' => $id]);
        $themeId = (int) $this->connection->lastInsertId();
        $shopName = $this->connection->fetchOne('SELECT name FROM s_core_shops WHERE `default` = 1');
        $before = (int) $this->connection->fetchOne('SELECT template_id FROM s_core_shops WHERE `default` = 1');
        $this->connection->executeStatement('UPDATE s_core_shops SET template_id = ? WHERE `default` = 1', [$themeId]);
        $path = '/v1/plugins/' . self::PLUGIN . '/uninstall';

        $problem = $this->requestJson(409, 'POST', $path, ['keepData' => true, 'force' => true]);
        static::assertSame('theme_in_use', $problem['code']);
        static::assertSame([['shopName' => $shopName]], $problem['usedBy']);

        $this->connection->executeStatement('UPDATE s_core_shops SET template_id = ? WHERE `default` = 1', [$before]);
        $this->connection->insert('s_core_templates', ['template' => 'N5ChildTheme', 'name' => 'Child', 'esi' => 1, 'style_support' => 1, 'emotion' => 1, 'version' => 3, 'parent_id' => $themeId]);
        static::assertSame(['Child'], $this->requestJson(409, 'POST', $path, ['keepData' => true])['childNames']);

        $this->connection->delete('s_core_templates', ['template' => 'N5ChildTheme']);
        $this->requestJson(200, 'POST', $path, ['keepData' => true]);
    }

    public function testFailureOfAPluginIsExplained(): void
    {
        $this->signIn();
        $this->world->write('plugins/' . self::PLUGIN . '/fail', '');

        $problem = $this->requestJson(422, 'POST', '/v1/plugins/' . self::PLUGIN . '/install');
        static::assertSame(['plugin_failed', self::PLUGIN, 'Please read the manual.'], [$problem['code'], $problem['plugin'], $problem['reason']]);
        static::assertNull($this->connection->fetchOne('SELECT installation_date FROM s_core_plugins WHERE name = ?', [self::PLUGIN]));

        $this->markInstalled(self::PLUGIN, true);
        $content = (string) $this->request('POST', '/v1/plugins/' . self::PLUGIN . '/deactivate')->getContent();
        static::assertStringContainsString('plugin_failed', $content);
        static::assertStringNotContainsString('secret detail', $content);
    }

    public function testMissingFilesAreReported(): void
    {
        $this->insertPlugin('N5ApiGone');
        $this->signIn();
        static::assertFalse($this->requestJson(200, 'GET', '/v1/plugins/N5ApiGone/details')['filesPresent']);
        static::assertSame('files_missing', $this->requestJson(409, 'POST', '/v1/plugins/N5ApiGone/install')['code']);
    }

    public function testUpdateKeepsThePluginActive(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN;
        static::assertSame('no_update', $this->requestJson(409, 'POST', $path . '/update')['code']);

        $this->connection->update('s_core_plugins', ['update_version' => '1.1.0'], ['name' => self::PLUGIN]);
        static::assertTrue($this->requestJson(200, 'GET', $path . '/details')['can']['update']);
        static::assertTrue($this->requestJson(200, 'POST', $path . '/update')['active']);
        $row = $this->connection->fetchAssociative('SELECT version, update_version FROM s_core_plugins WHERE name = ?', [self::PLUGIN]);
        static::assertSame(['version' => '1.1.0', 'update_version' => null], $row);
    }

    public function testUpdateDoesNotUseStoredMetadataOfTheFormerModels(): void
    {
        $configuration = $this->getContainer()->get(ModelManager::class)->getConfiguration();
        $former = $configuration->getMetadataCache();
        static::assertNotNull($former);
        // Own cache: with APCu, which is off on the command line, the one of the shop stores nothing
        $cache = new ArrayAdapter();
        $configuration->setMetadataCache($cache);

        try {
            $this->markInstalled(self::PLUGIN, true);
            $this->connection->update('s_core_plugins', ['update_version' => '1.1.0'], ['name' => self::PLUGIN]);
            $this->signIn();
            $cache->save($cache->getItem('n5former')->set('former'));
            static::assertTrue($cache->getItem('n5former')->isHit());

            $this->requestJson(200, 'POST', '/v1/plugins/' . self::PLUGIN . '/update');

            static::assertFalse($cache->getItem('n5former')->isHit());
        } finally {
            $configuration->setMetadataCache($former);
        }
    }

    public function testFailedUpdateLeavesThePluginAsActiveAsBefore(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->connection->update('s_core_plugins', ['update_version' => '1.1.0'], ['name' => self::PLUGIN]);
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN . '/update';

        $this->world->write('plugins/' . self::PLUGIN . '/fail', '');
        static::assertSame('No update', $this->requestJson(422, 'POST', $path)['reason']);
        static::assertSame(1, $this->activeInDatabase(self::PLUGIN));

        $this->markInstalled(self::PLUGIN, false);
        $this->requestJson(422, 'POST', $path);
        static::assertSame(0, $this->activeInDatabase(self::PLUGIN), 'never switched on by a failure');
    }

    public function testPluginTheShopDoesNotStartWithIsNeitherSwitchedOnNorUpdated(): void
    {
        $this->markInstalled(self::PLUGIN, false);
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN;

        $this->useLoadCheck(['state' => 'failed', 'message' => 'Class "X" not found']);
        $problem = $this->requestJson(422, 'POST', $path . '/activate');
        static::assertSame(['plugin_load_failed', self::PLUGIN, 'Class "X" not found'], [$problem['code'], $problem['plugin'], $problem['reason']]);
        static::assertSame(0, $this->activeInDatabase(self::PLUGIN));

        // Its files are new already, so switched on again it would stop the shop
        $this->markInstalled(self::PLUGIN, true);
        $this->connection->update('s_core_plugins', ['update_version' => '1.1.0'], ['name' => self::PLUGIN]);
        static::assertSame('plugin_load_failed', $this->requestJson(422, 'POST', $path . '/update')['code']);
        static::assertSame(0, $this->activeInDatabase(self::PLUGIN));
        static::assertSame('1.1.0', $this->connection->fetchOne('SELECT update_version FROM s_core_plugins WHERE name = ?', [self::PLUGIN]), 'not updated');
    }

    public function testUpdateMayCreateWhatTheNewVersionReadsAtTheStart(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->connection->update('s_core_plugins', ['update_version' => '1.1.0'], ['name' => self::PLUGIN]);
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN;
        $this->world->write('plugins/' . self::PLUGIN . '/migrate', '');

        $this->useLoadCheck(['state' => 'failed', 'message' => 'Table missing', 'database' => true]);
        $result = $this->requestJson(200, 'POST', $path . '/update');
        static::assertSame([true, 'passed'], [$result['active'], $result['loadCheck']]);

        // Not created by the update either: updated, but off
        unlink($this->world->root . '/plugins/' . self::PLUGIN . '/migrate');
        $this->connection->update('s_core_plugins', ['update_version' => '1.2.0'], ['name' => self::PLUGIN]);
        $this->useLoadCheck(['state' => 'failed', 'message' => 'Table missing', 'database' => true]);
        static::assertSame('plugin_load_failed', $this->requestJson(422, 'POST', $path . '/update')['code']);
        static::assertSame(['version' => '1.2.0', 'active' => 0], array_map(
            static fn (mixed $value): mixed => $value === '0' ? 0 : $value,
            (array) $this->connection->fetchAssociative('SELECT version, active FROM s_core_plugins WHERE name = ?', [self::PLUGIN])
        ));
    }

    public function testAnswerSaysWhetherThePluginWasTried(): void
    {
        $this->markInstalled(self::PLUGIN, false);
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN;

        $this->useLoadCheck(['state' => 'passed']);
        static::assertSame('passed', $this->requestJson(200, 'POST', $path . '/activate')['loadCheck']);
        static::assertNull($this->requestJson(200, 'POST', $path . '/deactivate')['loadCheck']);

        $this->useLoadCheck(null);
        $result = $this->requestJson(200, 'POST', $path . '/activate');
        static::assertSame([true, 'skipped'], [$result['active'], $result['loadCheck']], 'switched on as without the check');
        static::assertSame(['possible' => false, 'reason' => 'not_started'], $this->requestJson(200, 'GET', '/v1/plugin-load-check'), 'the next question names the reason beforehand');

        $this->useLoadCheck(['state' => 'passed']);
        $this->requestJson(200, 'POST', $path . '/deactivate');
        $this->requestJson(200, 'POST', $path . '/activate');
        static::assertSame(['possible' => true, 'reason' => null], $this->requestJson(200, 'GET', '/v1/plugin-load-check'));
    }

    public function testEndOfTheSafeModeTriesAllPluginsAtOnce(): void
    {
        foreach ([self::PLUGIN, self::CHILD] as $name) {
            $this->markInstalled($name, false);
            $this->connection->update('s_core_plugins', ['in_safe_mode' => 1], ['name' => $name]);
        }
        $this->signIn();
        $this->useLoadCheck(['state' => 'passed']);

        $state = $this->requestJson(200, 'PUT', '/v1/plugin-safe-mode', ['enabled' => false]);
        static::assertEqualsCanonicalizing([self::PLUGIN, self::CHILD], array_column($state['active'], 'name'));
        static::assertSame(1, $this->world->starts());
    }

    public function testUpdateThatClearsTheEntityManagerKeepsThePluginActive(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->connection->update('s_core_plugins', ['update_version' => '1.1.0'], ['name' => self::PLUGIN]);
        $this->world->write('plugins/' . self::PLUGIN . '/clear', '');
        $this->signIn();

        static::assertTrue($this->requestJson(200, 'POST', '/v1/plugins/' . self::PLUGIN . '/update')['active']);
    }

    public function testActionsThePluginDoesNotAllowAreRefused(): void
    {
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN;
        $this->connection->update('s_core_plugins', ['capability_install' => 0, 'capability_update' => 0, 'update_version' => '1.1.0'], ['name' => self::PLUGIN]);

        static::assertSame('not_supported', $this->requestJson(409, 'POST', $path . '/install')['code']);
        $this->markInstalled(self::PLUGIN, false);
        static::assertSame('not_supported', $this->requestJson(409, 'POST', $path . '/update')['code']);
        static::assertSame('not_supported', $this->requestJson(409, 'POST', $path . '/uninstall', ['keepData' => true])['code']);
    }

    public function testPluginWithoutFilesCanBeSwitchedOff(): void
    {
        $this->insertPlugin('N5ApiGone');
        $this->markInstalled('N5ApiGone', true);
        $this->signIn();

        $result = $this->requestJson(200, 'POST', '/v1/plugins/N5ApiGone/deactivate');
        static::assertSame([true, false, null], [$result['installed'], $result['active'], $result['message']]);
        static::assertSame(0, $this->activeInDatabase('N5ApiGone'));
    }

    public function testDeletingNeedsPasswordAndAnUninstalledPluginOfAThirdParty(): void
    {
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN;
        static::assertSame('password_required', $this->requestJson(403, 'DELETE', $path)['code']);
        $this->confirmPassword();

        $this->markInstalled(self::PLUGIN, false);
        static::assertSame('installed', $this->requestJson(409, 'DELETE', $path)['code']);
        static::assertDirectoryExists($this->world->root . '/plugins/' . self::PLUGIN);

        $core = (string) $this->connection->fetchOne("SELECT name FROM s_core_plugins WHERE source = 'Default' AND capability_enable = 1 AND name <> 'PluginManager' LIMIT 1");
        static::assertSame('core_plugin', $this->requestJson(409, 'DELETE', '/v1/plugins/' . $core)['code']);

        $this->connection->insert('s_core_licenses', ['module' => self::CHILD, 'host' => 'x', 'label' => 'x', 'license' => 'x', 'version' => '1', 'type' => 1, 'source' => 0, 'added' => '2026-01-01', 'active' => 1]);
        $this->requestJson(204, 'DELETE', '/v1/plugins/' . self::CHILD);
        static::assertDirectoryDoesNotExist($this->world->root . '/plugins/' . self::CHILD);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_core_plugins WHERE name = ?', [self::CHILD]));
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_core_licenses WHERE module = ?', [self::CHILD]));
    }

    public function testSafeModeSwitchesThirdPartyPluginsOffAndOnAgain(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->markInstalled(self::CHILD, false);
        $this->signIn();
        static::assertSame([self::PLUGIN], array_column($this->requestJson(200, 'GET', '/v1/plugin-safe-mode')['active'], 'name'));

        // A plugin that fails is switched off anyway
        $this->world->write('plugins/' . self::PLUGIN . '/fail', '');
        $core = $this->connection->fetchOne("SELECT COUNT(*) FROM s_core_plugins WHERE source = 'Default' AND active = 1");
        $state = $this->requestJson(200, 'PUT', '/v1/plugin-safe-mode', ['enabled' => true]);
        static::assertTrue($state['enabled']);
        static::assertSame([self::PLUGIN], array_column($state['switchedOff'], 'name'));
        static::assertSame([['name' => self::PLUGIN, 'label' => self::PLUGIN, 'reason' => null]], $state['failed']);
        static::assertSame([], $state['active']);
        static::assertSame($core, $this->connection->fetchOne("SELECT COUNT(*) FROM s_core_plugins WHERE source = 'Default' AND active = 1"));

        $this->getContainer()->get('models')->clear();
        $state = $this->requestJson(200, 'PUT', '/v1/plugin-safe-mode', ['enabled' => false]);
        static::assertFalse($state['enabled']);
        static::assertSame([self::PLUGIN], array_column($state['active'], 'name'), 'only what the safe mode switched off');
        $this->requestJson(422, 'PUT', '/v1/plugin-safe-mode', []);
    }

    public function testUninstalledPluginNoLongerBelongsToTheSafeMode(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->signIn();
        $this->requestJson(200, 'PUT', '/v1/plugin-safe-mode', ['enabled' => true]);
        $this->getContainer()->get('models')->clear();
        $this->requestJson(200, 'POST', '/v1/plugins/' . self::PLUGIN . '/uninstall', ['keepData' => true]);
        $this->requestJson(200, 'POST', '/v1/plugins/' . self::PLUGIN . '/install');

        static::assertFalse($this->requestJson(200, 'GET', '/v1/plugin-safe-mode')['enabled']);
    }

    public function testSafeModeRemembersThePluginsAnInterruptedEndDidNotReach(): void
    {
        foreach ([self::PLUGIN, self::CHILD] as $name) {
            $this->markInstalled($name, false);
        }
        $this->connection->executeStatement('UPDATE s_core_plugins SET in_safe_mode = 1 WHERE name IN (?, ?)', [self::PLUGIN, self::CHILD]);

        // The first failure closes the entity manager
        $installer = static::createStub(InstallerService::class);
        $installer->method('getPluginByName')->willReturn(new Plugin());
        $installer->method('activatePlugin')->willThrowException(new RuntimeException('Failed'));
        $models = static::createStub(ModelManager::class);
        $models->method('isOpen')->willReturn(false);
        $container = new Container();
        $container->set(InstallerService::class, $installer);
        $container->set('models', $models);
        $records = new PluginRecords($this->connection);
        $safeMode = new PluginSafeMode($records, new PluginActions($container, $this->connection, $records, $this->world->directories(), static fn (): ThemeFileManager => throw new RuntimeException('Not needed'), new NullLogger()));

        static::assertCount(1, $safeMode->disable()['failed']);
        static::assertCount(1, $safeMode->state()['switchedOff']);
    }

    public function testActionsWaitForEachOther(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->signIn();
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = Db::createPDO($config);
        $lock = $other->prepare('SELECT GET_LOCK(' . \sprintf(ShopLock::NAME, '?') . ', 0)');
        $lock->execute(['admin_api_plugins']);
        static::assertSame(1, (int) $lock->fetchColumn());
        $lock->closeCursor();
        try {
            static::assertSame('busy', $this->requestJson(409, 'PUT', '/v1/plugin-safe-mode', ['enabled' => true])['code']);
        } finally {
            $release = $other->prepare('SELECT RELEASE_LOCK(' . \sprintf(ShopLock::NAME, '?') . ')');
            $release->execute(['admin_api_plugins']);
            $release->closeCursor();
        }
        static::assertSame(1, $this->activeInDatabase(self::PLUGIN));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT in_safe_mode FROM s_core_plugins WHERE name = ?', [self::PLUGIN]));
    }

    public function testUploadIsCheckedBeforeItReachesThePluginDirectory(): void
    {
        $this->signIn();
        $zip = $this->world->zip('N5ApiUpload', PluginWorld::files('N5ApiUpload', '2.0.0'));
        static::assertSame('password_required', $this->upload($zip, 403)['code']);
        $this->confirmPassword();

        $upload = $this->upload($zip, 201);
        static::assertSame(['N5ApiUpload', '2.0.0', 'ok', false], [$upload['plugin'], $upload['version'], $upload['result'], $upload['exists']]);
        static::assertDirectoryDoesNotExist($this->world->root . '/plugins/N5ApiUpload');
        static::assertSame($upload, $this->requestJson(200, 'GET', '/v1/plugin-uploads/' . $upload['id']));

        static::assertSame(['plugin' => 'N5ApiUpload', 'installed' => false, 'active' => false, 'replaced' => false], $this->requestJson(200, 'POST', '/v1/plugin-uploads/' . $upload['id'] . '/apply'));
        static::assertFileExists($this->world->root . '/plugins/N5ApiUpload/N5ApiUpload.php');
        $this->requestJson(404, 'GET', '/v1/plugin-uploads/' . $upload['id']);
        static::assertSame([], glob($this->world->root . '/work/uploads/*', GLOB_ONLYDIR));

        // Not installed yet and not in the list of the shop: the emergency page knows it
        static::assertContains('N5ApiUpload', array_column($this->requestJson(200, 'GET', '/v1/plugin-rescue')['plugins'], 'name'));
    }

    public function testUploadTheShopDoesNotStartWithLeavesThePresentFiles(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->signIn();
        $this->confirmPassword();
        $this->useLoadCheck(['state' => 'failed', 'message' => 'Class "X" not found']);

        $upload = $this->upload($this->world->zip(self::PLUGIN, PluginWorld::files(self::PLUGIN, '2.0.0')), 201);
        $problem = $this->requestJson(422, 'POST', '/v1/plugin-uploads/' . $upload['id'] . '/apply');
        static::assertSame(['plugin_load_failed', self::PLUGIN, 'Class "X" not found'], [$problem['code'], $problem['plugin'], $problem['reason']]);
        static::assertStringContainsString('1.0.0', (string) file_get_contents($this->world->root . '/plugins/' . self::PLUGIN . '/plugin.xml'));
        static::assertSame(1, $this->activeInDatabase(self::PLUGIN), 'the present version runs on');
    }

    public function testRefusedUploads(): void
    {
        $this->signIn();
        $this->confirmPassword();

        static::assertSame('not_zip', $this->upload($this->world->zip('N5ApiUpload', ['a' => 'a']), 422, 'plugin.txt')['code']);
        static::assertSame('no_plugin', $this->upload($this->world->zip('N5ApiUpload', ['readme.txt' => 'x']), 422)['code']);
        static::assertSame('archive_invalid', $this->upload($this->world->zip('N5ApiUpload', ['../../evil.php' => 'x']), 422)['code']);
        $this->world->write('text.zip', 'no archive');
        static::assertSame('archive_invalid', $this->upload($this->world->root . '/text.zip', 422)['code']);
        $this->requestJson(400, 'POST', '/v1/plugin-uploads');

        $upload = $this->upload($this->world->zip('Cron', PluginWorld::files('Cron')), 201);
        static::assertSame('error', $upload['result']);
        $problem = $this->requestJson(422, 'POST', '/v1/plugin-uploads/' . $upload['id'] . '/apply', ['force' => true]);
        static::assertSame('checks_failed', $problem['code'], '"force" accepts warnings only');
        static::assertDirectoryDoesNotExist($this->world->root . '/plugins/Cron');
        $this->requestJson(204, 'DELETE', '/v1/plugin-uploads/' . $upload['id']);
        $this->requestJson(404, 'DELETE', '/v1/plugin-uploads/' . $upload['id']);
    }

    public function testOlderVersionNeedsAConfirmationAndRescueBringsThePreviousFilesBack(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->signIn();
        $this->confirmPassword();

        $this->connection->update('s_core_plugins', ['update_version' => '2.0.0'], ['name' => self::PLUGIN]);
        $upload = $this->upload($this->world->zip(self::PLUGIN, PluginWorld::files(self::PLUGIN, '0.9.0')), 201);
        static::assertSame(['warning', '1.0.0', true], [$upload['result'], $upload['installedVersion'], $upload['exists']]);
        static::assertSame('warnings', $this->requestJson(409, 'POST', '/v1/plugin-uploads/' . $upload['id'] . '/apply')['code']);
        static::assertTrue($this->requestJson(200, 'POST', '/v1/plugin-uploads/' . $upload['id'] . '/apply', ['force' => true])['replaced']);
        static::assertStringContainsString('0.9.0', (string) file_get_contents($this->world->root . '/plugins/' . self::PLUGIN . '/plugin.xml'));

        $updateVersion = fn (): mixed => $this->connection->fetchOne('SELECT update_version FROM s_core_plugins WHERE name = ?', [self::PLUGIN]);
        static::assertNull($updateVersion(), 'the files of the update are gone');
        $this->connection->update('s_core_plugins', ['update_version' => '2.0.0'], ['name' => self::PLUGIN]);

        $entry = array_column($this->requestJson(200, 'GET', '/v1/plugin-rescue')['plugins'], null, 'name')[self::PLUGIN];
        static::assertSame(['1.0.0', true], [$entry['previousVersion'], $entry['active']]);
        static::assertSame('restored', $this->requestJson(200, 'POST', '/v1/plugin-rescue/' . self::PLUGIN . '/withdraw')['result']);
        static::assertNull($updateVersion());
        static::assertStringContainsString('1.0.0', (string) file_get_contents($this->world->root . '/plugins/' . self::PLUGIN . '/plugin.xml'));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT active FROM s_core_plugins WHERE name = ?', [self::PLUGIN]));
    }

    public function testUploadBelongsToItsUser(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $id = $this->upload($this->world->zip('N5ApiUpload', PluginWorld::files('N5ApiUpload')), 201)['id'];

        $this->signInWithPrivileges(['pluginmanager' => ['read', 'upload']]);
        $this->confirmPassword();
        $this->requestJson(404, 'GET', '/v1/plugin-uploads/' . $id);
        $this->requestJson(404, 'POST', '/v1/plugin-uploads/' . $id . '/apply');
    }

    public function testUploadCanBeSwitchedOffInTheConfiguration(): void
    {
        $this->handler = $this->createHandler(false);
        $this->signIn();
        $this->confirmPassword();
        static::assertFalse($this->requestJson(200, 'GET', '/v1/plugin-uploads')['enabled']);
        static::assertSame('upload_disabled', $this->upload($this->world->zip('N5ApiUpload', PluginWorld::files('N5ApiUpload')), 403)['code']);
    }

    public function testPackageOfASourcePassesTheSameChecks(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $body = ['source' => 'test', 'plugin' => self::PLUGIN, 'version' => '1.1.0'];

        $upload = $this->requestJson(201, 'POST', '/v1/plugin-uploads/source', $body);
        static::assertSame([self::PLUGIN, '1.1.0', 'ok'], [$upload['plugin'], $upload['version'], $upload['result']]);
        static::assertSame('other_plugin', $this->requestJson(422, 'POST', '/v1/plugin-uploads/source', ['plugin' => self::CHILD] + $body)['code']);
        static::assertSame('source_failed', $this->requestJson(502, 'POST', '/v1/plugin-uploads/source', ['version' => '9'] + $body)['code']);
        $this->requestJson(404, 'POST', '/v1/plugin-uploads/source', ['source' => 'other'] + $body);
    }

    public function testRescueSwitchesOffWithoutTheCodeOfThePlugin(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->world->write('plugins/' . self::PLUGIN . '/fail', '');
        $this->signIn();

        static::assertNotEmpty($this->requestJson(200, 'GET', '/v1/plugin-rescue')['csrfToken']);
        static::assertSame('deactivated', $this->requestJson(200, 'POST', '/v1/plugin-rescue/' . self::PLUGIN . '/deactivate')['result']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT active FROM s_core_plugins WHERE name = ?', [self::PLUGIN]));
        static::assertSame('moved', $this->requestJson(200, 'POST', '/v1/plugin-rescue/' . self::PLUGIN . '/withdraw')['result']);
        static::assertDirectoryDoesNotExist($this->world->root . '/plugins/' . self::PLUGIN);
        $this->requestJson(404, 'POST', '/v1/plugin-rescue/Cron/deactivate');
        $this->requestJson(404, 'POST', '/v1/plugin-rescue/DoesNotExist/deactivate');
    }

    public function testRescueAlsoSwitchesOffPluginsTheInstallerDoesNotManage(): void
    {
        $this->markInstalled(self::PLUGIN, true);
        $this->connection->update('s_core_plugins', ['capability_enable' => 0], ['name' => self::PLUGIN]);
        $this->signIn();

        $entry = array_column($this->requestJson(200, 'GET', '/v1/plugin-rescue')['plugins'], null, 'name')[self::PLUGIN];
        static::assertTrue($entry['active']);
        $this->requestJson(200, 'POST', '/v1/plugin-rescue/' . self::PLUGIN . '/deactivate');
        static::assertSame(0, $this->activeInDatabase(self::PLUGIN));
    }

    public function testRescueKnowsPluginsWithBootstrap(): void
    {
        $this->world->addPlugin('Community/Frontend/' . self::LEGACY, ['Bootstrap.php' => '<?php broken']);
        $this->signIn();
        static::assertContains(self::LEGACY, array_column($this->requestJson(200, 'GET', '/v1/plugin-rescue')['plugins'], 'name'));
        static::assertSame('moved', $this->requestJson(200, 'POST', '/v1/plugin-rescue/' . self::LEGACY . '/withdraw')['result']);
        static::assertDirectoryDoesNotExist($this->world->root . '/Community/Frontend/' . self::LEGACY);
    }

    public function testListShowsUpdatesAndSafeMode(): void
    {
        $this->markInstalled(self::PLUGIN, false);
        $this->connection->update('s_core_plugins', ['update_version' => '1.1.0', 'in_safe_mode' => 1], ['name' => self::PLUGIN]);
        $this->signIn();
        $rows = array_column($this->requestJson(200, 'GET', '/v1/plugins?filter[updateAvailable]=1&filter[inSafeMode]=1&filter[core]=0&filter[managed]=1')['data'], null, 'name');

        static::assertSame([self::PLUGIN], array_keys($rows));
        static::assertSame(['1.1.0', true, true, false], [$rows[self::PLUGIN]['updateVersion'], $rows[self::PLUGIN]['updateAvailable'], $rows[self::PLUGIN]['inSafeMode'], $rows[self::PLUGIN]['core']]);
    }

    public function testRightsOfTheAclFileFollowThePlugin(): void
    {
        $this->signIn();
        $path = '/v1/plugins/' . self::PLUGIN;
        $rights = 'plugins/' . self::PLUGIN . '/Resources/acl.xml';
        $this->world->write($rights, '<acl><resource name="article"><privilege name="read"/></resource></acl>');
        $problem = $this->requestJson(422, 'POST', $path . '/install');
        static::assertStringContainsString('already belongs to the shop', json_encode($problem, JSON_THROW_ON_ERROR));

        $this->world->write($rights, '<acl><resource name="n5_world"><privilege name="read"/><privilege name="update" requires="read"/></resource></acl>');
        $this->requestJson(200, 'POST', $path . '/install');
        static::assertSame(['read' => null, 'update' => 'read'], $this->rightsOfTheTest());
        $right = $this->connection->fetchAssociative("SELECT r.id AS resourceID, p.id AS privilegeID FROM s_core_acl_resources r INNER JOIN s_core_acl_privileges p ON p.resourceID = r.id WHERE r.name = 'n5_world' AND p.name = 'read'");
        static::assertIsArray($right);
        $this->connection->insert('s_core_acl_roles', ['roleID' => 1, 'resourceID' => (int) $right['resourceID'], 'privilegeID' => (int) $right['privilegeID']]);

        // A failed update must not take a right from the roles
        $this->world->write($rights, '<acl><resource name="n5_world"><privilege name="delete"/></resource></acl>');
        $this->world->write('plugins/' . self::PLUGIN . '/fail', '');
        $this->connection->update('s_core_plugins', ['update_version' => '1.1.0'], ['name' => self::PLUGIN]);
        $this->getContainer()->get('models')->clear();
        $this->requestJson(422, 'POST', $path . '/update');
        static::assertSame(['delete' => null, 'read' => null, 'update' => 'read'], $this->rightsOfTheTest());
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_roles WHERE resourceID = ?', [$right['resourceID']]));

        unlink($this->world->root . '/plugins/' . self::PLUGIN . '/fail');
        $this->requestJson(200, 'POST', $path . '/update');
        static::assertSame(['delete' => null], $this->rightsOfTheTest());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_roles WHERE resourceID = ?', [$right['resourceID']]));

        $this->requestJson(200, 'POST', $path . '/uninstall', ['keepData' => true]);
        static::assertSame(['delete' => null], $this->rightsOfTheTest(), 'part of the kept data');
        $this->requestJson(200, 'POST', $path . '/install');
        // A broken file must not prevent it
        $this->world->write($rights, '<acl>');
        $this->confirmPassword();
        $this->requestJson(200, 'POST', $path . '/uninstall', ['keepData' => false]);
        static::assertFalse($this->connection->fetchOne("SELECT 1 FROM s_core_acl_resources WHERE name = 'n5_world'"));
    }

    /**
     * The routes of this module go to the controllers with the temporary directories.
     */
    protected function send(Request $request): Response
    {
        $path = substr($request->getPathInfo(), \strlen('/admin-api'));
        if (preg_match('#^/v1/(plugin-|plugins/.)#', $path) !== 1) {
            return $this->sendToShop($request);
        }
        $response = $this->handler->handle($request);
        static::assertSame([], $this->openApiDescription()->checkResponse($request->getMethod(), $path, $response), $path . ': ' . $response->getContent());

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function upload(string $zip, int $status, string $name = 'plugin.zip'): array
    {
        $request = $this->createRequest('POST', '/v1/plugin-uploads', server: ['CONTENT_TYPE' => 'multipart/form-data']);
        $request->files->set('plugin', new UploadedFile($zip, $name, 'application/zip', null, true));
        $response = $this->send($request);
        static::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }

    private function insertPlugin(string $name): void
    {
        $this->connection->insert('s_core_plugins', [
            'namespace' => 'ShopwarePlugins',
            'name' => $name,
            'label' => $name,
            'source' => '',
            'description' => '<p>Text <b>ohne</b> Markup</p><script>x</script>',
            'link' => 'javascript:alert(1)',
            'active' => 0,
            'added' => '2026-01-01 00:00:00',
            'version' => '1.0.0',
            'changes' => json_encode(['1.0.0' => ['en' => ['Erste']], '1.1.0' => ['en' => ['Neu']]], JSON_THROW_ON_ERROR),
            'capability_update' => 1,
            'capability_install' => 1,
            'capability_enable' => 1,
            'capability_secure_uninstall' => 1,
        ]);
    }

    private function markInstalled(string $name, bool $active): int
    {
        $this->connection->update('s_core_plugins', ['installation_date' => (new DateTime())->format('Y-m-d H:i:s'), 'active' => (int) $active], ['name' => $name]);
        $this->getContainer()->get('models')->clear();

        return (int) $this->connection->fetchOne('SELECT id FROM s_core_plugins WHERE name = ?', [$name]);
    }

    private function activeInDatabase(string $name): int
    {
        return (int) $this->connection->fetchOne('SELECT active FROM s_core_plugins WHERE name = ?', [$name]);
    }

    /**
     * @return array<string, string|null> required right by right
     */
    private function rightsOfTheTest(): array
    {
        return $this->connection->fetchAllKeyValue(
            "SELECT p.name, required.name AS required
             FROM s_core_acl_privileges p
             INNER JOIN s_core_acl_resources r ON r.id = p.resourceID
             LEFT JOIN s_core_acl_privilege_requirements q ON q.privilege_id = p.id
             LEFT JOIN s_core_acl_privileges required ON required.id = q.required_privilege_id
             WHERE r.name = 'n5_world' ORDER BY p.name"
        );
    }

    private function createHandler(bool $uploads = true): AdminApiHandler
    {
        $container = $this->getContainer();
        $logger = new NullLogger();
        $directories = $this->world->directories();
        $records = new PluginRecords($this->connection);
        $dependencies = new PluginDependencies($records, $directories);

        $installerContainer = new Container();
        $installerContainer->set(InstallerService::class, $this->createInstaller());
        $installerContainer->set('models', $container->get(ModelManager::class));
        $actions = new PluginActions($installerContainer, $this->connection, $records, $directories, function (): ThemeFileManager {
            ++$this->themeRuns;
            if ($this->themesUnreadable) {
                throw new RuntimeException('Unreadable');
            }

            $themes = static::createStub(ThemeFileManager::class);
            $themes->method('refresh')->willReturnCallback(function (): void {
                if ($this->themeAccepted) {
                    $this->connection->insert('s_core_templates', ['template' => 'N5PluginDemo', 'name' => 'Demo', 'esi' => 1, 'style_support' => 1, 'emotion' => 1, 'version' => 3]);
                }
            });

            return $themes;
        }, $logger);
        $sources = [$this->createPackageSource()];
        $licences = [new class() implements PluginLicenceProvider {
            public function licence(string $pluginName): PluginLicence
            {
                return new PluginLicence(PluginLicence::EXPIRING, new DateTimeImmutable('2027-01-31'), '<b>Bald</b>');
            }
        }];
        $release = new ShopwareReleaseStruct('5.7.20', '', '1');
        $passwords = new PasswordConfirmation($container);

        return new AdminApiHandler([
            new PluginManagementController(
                $records,
                new PluginDetails($this->connection, $directories, $dependencies, $sources, $licences, $logger),
                $dependencies,
                $directories,
                $actions,
                new PluginSafeMode($records, $actions, $this->loadCheck),
                $passwords,
                $this->loadCheck ?? $this->world->loadCheck(['state' => 'passed']),
                new ThemeNames($container->get(ModelManager::class), $container->get('theme_service'))
            ),
            new PluginUploadController(new PluginUploads(
                new PluginPackageInspector($this->connection, $directories, static::createStub(RequirementValidator::class), $release),
                $directories,
                $records,
                $actions,
                $sources,
                $logger,
                $uploads,
                $this->loadCheck
            ), $passwords),
            new PluginRescueController(new PluginRescue($records, $directories, $container->get(CacheCleaner::class))),
        ], $container, $container->get(AdminPaths::class), $container->get(BackendSessionManager::class), $logger);
    }

    /**
     * @param array<string, mixed>|null $report of the trial start with a plugin
     */
    private function useLoadCheck(?array $report): void
    {
        $this->loadCheck = $this->world->loadCheck($report);
        $this->getContainer()->get(ModelManager::class)->clear();
        $this->handler = $this->createHandler();
    }

    /**
     * Installer of the shop that knows the plugins of this test only.
     */
    private function createInstaller(): InstallerService
    {
        $container = $this->getContainer();
        $models = $container->get(ModelManager::class);
        $release = new ShopwareReleaseStruct('5.7.20', '', '1');
        $plugins = [];
        /** @var list<string> $names */
        $names = [self::PLUGIN, self::CHILD];
        foreach ($names as $name) {
            $class = '\\' . $name . '\\' . $name;
            if (!class_exists($class, false)) {
                // The class stays loaded, its directory is a new one for every test
                $code = strtr((string) file_get_contents($this->world->root . '/plugins/' . $name . '/' . $name . '.php'), ['<?php ' => '', '__DIR__' => '$this->getPath()']);
                eval(str_replace('{ ', '{ public static string $directory = ""; public function getPath(): string { return self::$directory; } ', substr($code, 0, (int) strpos($code, '{') + 2)) . substr($code, (int) strpos($code, '{') + 2));
            }
            $class::$directory = $this->world->root . '/plugins/' . $name;
            $plugin = new $class(true, 'ShopwarePlugins');
            static::assertInstanceOf(PluginBootstrap::class, $plugin);
            $plugins[$name] = $plugin;
        }
        $kernel = static::createStub(Kernel::class);
        $kernel->method('getPlugins')->willReturn($plugins);

        return new InstallerService(
            $models,
            new PluginInstaller(
                $models,
                $container->get(DatabaseHandler::class),
                static::createStub(RequirementValidator::class),
                static::createStub(PDO::class),
                $container->get('events'),
                ['ShopwarePlugins' => $this->world->root . '/plugins'],
                $release,
                new NullLogger(),
                $kernel,
                $this->loadCheck
            ),
            static::createStub(LegacyPluginInstaller::class),
            static::createStub(ConfigWriter::class),
            static::createStub(ConfigReader::class),
            $release
        );
    }

    private function createPackageSource(): PluginPackageSource
    {
        return new class($this->world) implements PluginPackageSource {
            public function __construct(private readonly PluginWorld $world)
            {
            }

            public function id(): string
            {
                return 'test';
            }

            public function label(): string
            {
                return 'Testquelle';
            }

            public function offers(string $pluginName, ?string $installedVersion): PluginPackage
            {
                return new PluginPackage('1.1.0');
            }

            public function fetch(string $pluginName, string $version, string $targetFile): void
            {
                if ($version !== '1.1.0') {
                    throw new RuntimeException('Not found');
                }
                copy($this->world->zip('N5ApiWorld', PluginWorld::files('N5ApiWorld', $version)), $targetFile);
            }
        };
    }
}
