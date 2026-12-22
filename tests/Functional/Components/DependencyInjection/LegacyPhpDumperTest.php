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
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components\DependencyInjection;

use ArrayObject;
use Enlight_Event_EventManager;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\DependencyInjection\LegacyPhpDumper;
use Shopware\Tests\Functional\Components\DependencyInjection\_fixtures\PrivateTestService;
use Shopware\Tests\Functional\Components\DependencyInjection\_fixtures\PublicTestService;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\XmlFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use TestContainerLegacyPhpDumperTest;

class LegacyPhpDumperTest extends TestCase
{
    public function testGetServiceCallShouldNotFireEventForPrivateServices(): void
    {
        $containerBuilder = new ContainerBuilder();
        $loader = new XmlFileLoader($containerBuilder, new FileLocator(__DIR__));
        $loader->load(__DIR__ . '/_fixtures/test_services.xml');

        $containerBuilder->compile();

        $dumper = new LegacyPhpDumper($containerBuilder);

        $tmpContainerFile = __DIR__ . '/TestContainerLegacyPhpDumperTest.php';

        $content = $dumper->dump(['class' => 'TestContainerLegacyPhpDumperTest', 'base_class' => Container::class]);

        file_put_contents($tmpContainerFile, $content);

        require_once __DIR__ . '/TestContainerLegacyPhpDumperTest.php';

        $testContainer = new TestContainerLegacyPhpDumperTest();

        $privateCalled = false;
        $testContainer->get('events')->addListener(sprintf('Enlight_Bootstrap_InitResource_%s', PrivateTestService::class), function () use (&$privateCalled) {
            $privateCalled = true;
        });

        $publicCalled = false;
        $testContainer->get('events')->addListener(sprintf('Enlight_Bootstrap_InitResource_%s', PublicTestService::class), function () use (&$publicCalled) {
            $publicCalled = true;
        });

        $testContainer->get(PublicTestService::class);

        unlink($tmpContainerFile);

        static::assertFalse($privateCalled);
        static::assertTrue($publicCalled);
    }

    /**
     * The configuration of a plugin is a service that is an array (factory "getByPluginName"). It must work as argument
     * of other services, no matter whether it is public or private.
     */
    public function testServicesThatAreArrays(): void
    {
        $containerBuilder = new ContainerBuilder();
        $containerBuilder->register('events', Enlight_Event_EventManager::class)->setPublic(true);
        $containerBuilder->register('config_reader', ArrayObject::class)->setPublic(true)->addArgument(['name' => 'value']);
        foreach (['public' => true, 'private' => false] as $name => $public) {
            $containerBuilder->register($name . '_config', 'array')
                ->setFactory([new Reference('config_reader'), 'getArrayCopy'])
                ->setPublic($public);
            $containerBuilder->register($name . '_user', ArrayObject::class)
                ->setPublic(true)
                ->addArgument(new Reference($name . '_config'))
                ->addMethodCall('exchangeArray', [new Reference($name . '_config')]);
        }
        $containerBuilder->compile();

        $code = (new LegacyPhpDumper($containerBuilder))->dump(['class' => 'TestContainerWithArrayServices', 'base_class' => Container::class]);
        static::assertIsString($code);
        $file = (string) tempnam(sys_get_temp_dir(), 'nuevo5-container');
        file_put_contents($file, $code);

        try {
            require $file;
        } finally {
            unlink($file);
        }

        $class = 'TestContainerWithArrayServices';
        $container = new $class();
        static::assertInstanceOf(Container::class, $container);

        foreach (['public_user', 'private_user'] as $id) {
            $service = $container->get($id);
            static::assertInstanceOf(ArrayObject::class, $service);
            static::assertSame(['name' => 'value'], $service->getArrayCopy());
        }
        static::assertSame(['name' => 'value'], $container->getValue('public_config'));
    }
}
