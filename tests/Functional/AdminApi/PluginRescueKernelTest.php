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

use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware;
use Shopware\Tests\Functional\TestKernel;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Symfony\Component\HttpFoundation\Request;
use Zend_Db_Adapter_Abstract;
use Zend_Db_Table_Abstract;

/**
 * A plugin whose main file is broken stops every request of the shop, even if the plugin is switched off. The page of
 * the backend and the paths below /v1/plugin-rescue answer anyway (docs/backend/plugin-management.md).
 */
class PluginRescueKernelTest extends TestCase
{
    private PluginWorld $world;

    private Shopware $shopware;

    private ?Zend_Db_Adapter_Abstract $database;

    /**
     * @var array<string, array<mixed>>
     */
    private array $globals;

    protected function setUp(): void
    {
        $this->shopware = Shopware();
        $this->database = Zend_Db_Table_Abstract::getDefaultAdapter();
        $this->globals = ['server' => $_SERVER, 'get' => $_GET, 'post' => $_POST, 'cookie' => $_COOKIE, 'request' => $_REQUEST];
        $this->world = new PluginWorld();
        $this->world->write('plugins/N5KernelBroken/N5KernelBroken.php', '<?php namespace N5KernelBroken; class SomethingElse {}');
    }

    protected function tearDown(): void
    {
        // A kernel registers its shop and its database connection as the global ones, handling a request the globals
        Shopware($this->shopware);
        Zend_Db_Table_Abstract::setDefaultAdapter($this->database);
        ['server' => $_SERVER, 'get' => $_GET, 'post' => $_POST, 'cookie' => $_COOKIE, 'request' => $_REQUEST] = $this->globals;
        $this->world->remove();
    }

    public function testBrokenPluginStopsTheShopButNotTheRescuePaths(): void
    {
        try {
            $this->createKernel()->bootFor(Request::create('/admin-api/v1/me'));
            static::fail('The shop started with a broken plugin');
        } catch (RuntimeException $exception) {
            restore_error_handler();
            static::assertStringContainsString('N5KernelBroken', $exception->getMessage());
        }

        $kernel = $this->createKernel();
        $kernel->bootFor(Request::create('/admin-api/v1/plugin-rescue'));
        static::assertTrue($kernel->isWithoutPlugins());
        static::assertSame([], $kernel->getPlugins());
        static::assertSame([], $kernel->getContainer()->getParameter('active_plugins'));

        $response = $kernel->handle(Request::create('/admin-api/v1/plugin-rescue/N5KernelBroken/deactivate', 'POST'));
        static::assertSame(401, $response->getStatusCode(), 'sign-in and privileges stay as they are');
    }

    public function testPageOfTheBackendNeedsNoContainer(): void
    {
        $kernel = $this->createKernel();
        $response = $kernel->handle(Request::create('/admin/plugins'));

        // 503: the page is not built in the test environment
        static::assertContains($response->getStatusCode(), [200, 503]);
        static::assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        static::assertFalse($kernel->isWithoutPlugins());
        $this->expectException(LogicException::class);
        $kernel->getContainer();
    }

    private function createKernel(): TestKernel
    {
        $paths = $this->world->paths();

        return new class($paths) extends TestKernel {
            /**
             * @param array<string, string> $pluginDirectories
             */
            public function __construct(private readonly array $pluginDirectories)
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
        };
    }
}
