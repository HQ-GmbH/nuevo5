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

namespace Shopware\Tests\Unit\PluginSdk;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\PluginSdk\Extension\ExtensionFiles;
use Nuevo5\PluginSdk\Extension\ExtensionHash;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use Nuevo5\PluginSdk\Extension\ExtensionPresenter;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Extension\PluginFolders;
use Nuevo5\PluginSdk\Internal\AclSynchronizer;
use Nuevo5\PluginSdk\Internal\PackageCheck;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Models\User\Role;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Shopware_Components_Acl;
use stdClass;
use Zend_Cache_Core;

/**
 * State of the extensions of all plugins, and what the browser and the list of plugins learn about it.
 */
class ExtensionRegistryTest extends TestCase
{
    private PluginWorld $world;

    protected function setUp(): void
    {
        $this->world = new PluginWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testThePluginInstalledFirstKeepsThePrefix(): void
    {
        $this->addPlugin('AcmeLater', '{"sdk": "1.0", "prefix": "acme-x"}');
        $this->addPlugin('AcmeFirst', '{"sdk": "1.0", "prefix": "acme-x"}');
        $this->addPlugin('AcmeNone', null);
        $registry = $this->registry(['AcmeLater', 'AcmeFirst', 'AcmeNone'], ['AcmeFirst' => 5, 'AcmeLater' => 9]);

        static::assertSame(['AcmeFirst', 'AcmeLater'], $registry->plugins());
        static::assertSame(['ok', 'prefix_taken', null], array_map($registry->serverStatus(...), ['AcmeFirst', 'AcmeLater', 'AcmeNone']));
        static::assertSame('AcmeFirst', $registry->serverProblem('AcmeLater')?->detail);
        static::assertSame(['AcmeFirst', 'AcmeLater', null], [$registry->prefixOwner('acme-x'), $registry->prefixOwner('acme-x', 'AcmeFirst'), $registry->prefixOwner('acme-y')]);
    }

    public function testBrowserGetsTheAddressesOnlyOfWorkingExtensions(): void
    {
        $this->addPlugin('AcmeWorks', '{"sdk": "1.0", "prefix": "acme-works", "entry": "index.js", "styles": ["css/a.css"], "rights": [["acme_works", "read"]]}', ['index.js' => 'x', 'css/a.css' => 'y']);
        $this->addPlugin('AcmeGone', '{"sdk": "1.0", "prefix": "acme-gone", "entry": "index.js"}');
        $presenter = $this->presenter(['AcmeWorks', 'AcmeGone']);

        $works = $presenter->forBrowser('AcmeWorks', $this->context(['acme_works:read']), '/shop', 'de');
        static::assertIsArray($works);
        static::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $works['hash']);
        unset($works['hash']);
        static::assertSame([
            'prefix' => 'acme-works', 'status' => 'ok', 'sdk' => ['1.0'], 'baseUrl' => '/shop/plugins/AcmeWorks/Resources/admin/', 'entry' => 'index.js', 'styles' => ['css/a.css'],
        ], $works);

        static::assertNull($presenter->forBrowser('AcmeWorks', $this->context([]), '', 'de'));
        $refused = $presenter->forBrowser('AcmeWorks', $this->context(['pluginmanager:read']), '', 'en');
        static::assertSame(['missing_rights', 'The extension is off: Your role has none of the rights it needs: acme_works:read.'], [$refused['status'] ?? null, $refused['message'] ?? null]);

        static::assertSame(['prefix' => 'acme-gone', 'status' => 'invalid_files', 'sdk' => ['1.0']], $presenter->forBrowser('AcmeGone', $this->context([]), '', 'de'));
        static::assertSame(
            ['status' => 'invalid_files', 'sdk' => ['1.0'], 'servicesLeftOut' => 0, 'message' => 'Die Erweiterung ist aus: Die Datei „index.js“ fehlt.'],
            $presenter->note('AcmeGone', 'de')
        );
    }

    public function testListOfPluginsCountsTheServicesLeftOut(): void
    {
        $this->addPlugin('AcmeOld', '{"sdk": "0.9", "prefix": "acme-old"}');
        $this->addPlugin('AcmeBad', '{"sdk": "1.0"}');
        $this->addPlugin('AcmeFine', '{"sdk": "1.0", "prefix": "acme-fine"}');
        $presenter = $this->presenter(['AcmeOld', 'AcmeBad', 'AcmeFine']);

        static::assertSame(['sdk_too_new', 3], [$presenter->note('AcmeOld', 'en')['status'] ?? null, $presenter->note('AcmeOld', 'en')['servicesLeftOut'] ?? null]);
        static::assertSame(['invalid_manifest', 2], [$presenter->note('AcmeBad', 'en')['status'] ?? null, $presenter->note('AcmeBad', 'en')['servicesLeftOut'] ?? null]);
        static::assertSame(['status' => 'ok', 'sdk' => ['1.0'], 'servicesLeftOut' => 0, 'message' => null], $presenter->note('AcmeFine', 'en'));
    }

    public function testFilesAndTheirHash(): void
    {
        $manifest = ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x", "entry": "index.js"}');
        $directory = $this->world->root . '/plugins/AcmeFiles';
        $problem = static fn (): ?string => ExtensionFiles::read($directory, $manifest)->problem?->reason;
        static::assertSame('unreadable', $problem());
        $this->world->write('plugins/AcmeFiles/Resources/admin/readme.txt', '');
        static::assertSame('missing', $problem());
        $this->world->write('plugins/AcmeFiles/Resources/admin/index.js', 'one');
        static::assertNull($problem());

        $hash = ExtensionHash::calculate(ExtensionFiles::read($directory, $manifest));
        touch($directory . '/Resources/admin/index.js', 1700000000);
        static::assertSame($hash, ExtensionHash::calculate(ExtensionFiles::read($directory, $manifest)), 'same contents on every server');
        $this->world->write('plugins/AcmeFiles/Resources/admin/index.js', 'two');
        static::assertNotSame($hash, ExtensionHash::calculate(ExtensionFiles::read($directory, $manifest)));

        static::assertSame('path', ExtensionFiles::read($directory, ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x", "entry": "../../config.js"}'))->problem?->reason);
        static::assertSame('path', ExtensionFiles::read($directory, ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x", "styles": ["index.js"]}'))->problem?->reason);
        symlink('/etc/hosts', $directory . '/Resources/admin/hosts.js');
        static::assertSame('link', $problem());
        unlink($directory . '/Resources/admin/hosts.js');
        symlink($directory . '/Resources', $this->world->root . '/plugins/Resources');
        static::assertSame('link', ExtensionFiles::read($this->world->root . '/plugins', $manifest)->problem?->reason, 'also the directory above');
        unlink($this->world->root . '/plugins/Resources');
        file_put_contents($directory . '/Resources/admin/big.js', str_repeat('x', ExtensionFiles::MAX_BYTES + 1));
        static::assertSame('size', $problem());
    }

    public function testUploadNamesMistakesBeforeTheFilesAreInPlace(): void
    {
        $this->addPlugin('AcmeFirst', '{"sdk": "1.0", "prefix": "acme-x"}');
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturnCallback(static fn (string $sql): array => str_contains($sql, 's_core_acl_resources')
            ? [['id' => 1, 'name' => 'article', 'plugin_id' => null, 'plugin' => null]] : []);
        $check = new PackageCheck($this->registry(['AcmeFirst'], []), new AclSynchronizer($connection));
        $levels = function (array $files) use ($check): array {
            $directory = 'upload' . bin2hex(random_bytes(3));
            $this->world->addPlugin($directory, $files + ['AcmeNew.php' => '<?php']);

            return array_column($check->checks($this->world->root . '/' . $directory, 'AcmeNew'), 'level', 'code');
        };

        static::assertSame([], $levels([]), 'plugins that do not use the SDK');
        static::assertSame(['extension' => 'error'], $levels(['Resources/admin/extension.json' => '{}']));
        static::assertSame(['sdk' => 'ok', 'prefix' => 'ok', 'rights_new' => 'ok'], $levels([
            'Resources/admin/extension.json' => '{"sdk": "1.0", "prefix": "acme-new"}',
            'Resources/acl.xml' => '<acl><resource name="acme_new"><privilege name="read"/></resource></acl>',
        ]));
        static::assertSame(['sdk' => 'warning', 'prefix' => 'error', 'extension_files' => 'warning', 'rights_taken' => 'error'], $levels([
            'Resources/admin/extension.json' => '{"sdk": "0.9", "prefix": "acme-x", "entry": "index.js"}',
            'Resources/acl.xml' => '<acl><resource name="article"><privilege name="read"/></resource></acl>',
        ]));
        static::assertSame(['rights' => 'error'], $levels(['Resources/acl.xml' => '<acl><resource/></acl>']));
        static::assertSame(['sdk_services' => 'warning'], $levels(['Resources/services.xml' => '<container xmlns="http://symfony.com/schema/dic/services"><services>'
            . '<prototype namespace="AcmeNew\" resource="../"><tag name="nuevo5.admin_api.controller"/></prototype></services></container>']));
    }

    /**
     * @param array<string, string> $files below Resources/admin
     */
    private function addPlugin(string $name, ?string $manifest, array $files = []): void
    {
        $this->world->addPlugin('plugins/' . $name, PluginWorld::files($name));
        foreach ($files + ($manifest !== null ? ['extension.json' => $manifest] : []) as $file => $content) {
            $this->world->write('plugins/' . $name . '/Resources/admin/' . $file, $content);
        }
    }

    /**
     * @param list<string> $active
     */
    private function folders(array $active): PluginFolders
    {
        return new PluginFolders(array_combine($active, array_map(fn (string $name): string => $this->world->root . '/plugins/' . $name, $active)), [], [$this->world->root . '/plugins'], $this->world->root);
    }

    /**
     * @param list<string>       $active
     * @param array<string, int> $ids
     */
    private function registry(array $active, array $ids): ExtensionRegistry
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn(array_map(static fn (string $name, int $id): array => ['id' => $id, 'name' => $name], array_keys($ids), $ids));

        return new ExtensionRegistry($this->folders($active), $connection, new NullLogger());
    }

    /**
     * @param list<string> $active
     */
    private function presenter(array $active): ExtensionPresenter
    {
        return new ExtensionPresenter(
            $this->registry($active, array_flip($active)),
            $this->folders($active),
            new ExtensionHash(static::createStub(Zend_Cache_Core::class)),
            new ServiceClasses(['a' => 'AcmeBad\A', 'b' => 'AcmeBad\B', 'c' => 'AcmeFine\C'], ['AcmeOld' => 3])
        );
    }

    /**
     * @param list<string> $rights
     */
    private function context(array $rights): AdminApiContext
    {
        $acl = static::createStub(Shopware_Components_Acl::class);
        $acl->method('has')->willReturn(true);
        $acl->method('hasRole')->willReturn(true);
        $acl->method('isAllowed')->willReturnCallback(static fn (mixed $role, string $resource, string $privilege): bool => \in_array($resource . ':' . $privilege, $rights, true));

        $identity = new stdClass();
        $identity->role = new Role();

        return new AdminApiContext($identity, null, $acl);
    }
}
