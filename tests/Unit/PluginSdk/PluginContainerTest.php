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

use ArrayObject;
use Closure;
use Nuevo5\AdminApi\Report\Report;
use Nuevo5\PluginSdk\Internal\OutdatedPluginPass;
use Nuevo5\PluginSdk\Internal\PluginServiceClassPass;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Nuevo5\PluginSdk\Tags;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use RuntimeException;
use stdClass;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\XmlFileLoader;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Builds a container with the services of plugins as the kernel does. The classes below "AcmeOutdated\" do not exist:
 * the test notes every attempt to load one of them, which would be a fatal error with a real outdated class.
 */
class PluginContainerTest extends TestCase
{
    private const REPORT = '<tag name="nuevo5.admin_api.report"/>';

    private string $directory;

    private Closure $autoloader;

    /**
     * @var list<string>
     */
    private array $requested = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-plugin-container-' . bin2hex(random_bytes(6));
        $this->autoloader = $this->noteClass(...);
        spl_autoload_register($this->autoloader, true, true);
    }

    protected function tearDown(): void
    {
        spl_autoload_unregister($this->autoloader);
        (new Filesystem())->remove($this->directory);
    }

    public function testClassesOfAnOutdatedPluginAreNotLoaded(): void
    {
        $this->manifest('AcmeOutdated', '{"sdk": "0.9"}');
        $container = $this->build(
            // Symfony loads each of them for another reason
            '<service id="AcmeOutdated\WithoutClass">' . self::REPORT . '</service>'
            . '<service id="acme.autowired" class="AcmeOutdated\Autowired" autowire="true" autoconfigure="true">' . self::REPORT . '</service>'
            . '<service id="acme.unused_tag" class="AcmeOutdated\Column"><tag name="nuevo5.plugin_sdk.list_column"/></service>'
            . '<service id="acme.parameter" class="%acme.class%">' . self::REPORT . '</service>'
            . '<service id="acme.child" parent="acme.base">' . self::REPORT . '</service>'
            . '<service id="acme.base" class="AcmeOutdated\Base" abstract="true"/>'
            . '<service id="acme.decorator" class="AcmeOutdated\Decorator" decorates="core.report"/>'
            . '<service id="other.decorator" class="stdClass" decorates="acme.autowired"/>'
            // No tag and no class of their own: Symfony would stop without the parent
            . '<service id="acme.alias" alias="acme.autowired"/>'
            . '<service id="acme.heir" parent="acme.alias"/>'
            . '<service id="acme.heir_of_heir" parent="acme.heir"/>'
            // Refers to a service that is left out
            . '<service id="acme.other" class="ArrayObject" public="true"><argument type="service" id="acme.autowired"/></service>'
            . '<service id="acme.free" class="stdClass" public="true"/>'
        );

        static::assertSame([], $this->requested);
        static::assertSame(['core.report'], array_keys($this->reports($container)->getProvidedServices()));
        static::assertInstanceOf(stdClass::class, $this->service($this->reports($container), 'core.report'));
        static::assertInstanceOf(stdClass::class, $this->service($container, 'acme.free'));
    }

    public function testPluginsThatFitKeepTheirServices(): void
    {
        foreach (['{"sdk": "1.0"}', '{"sdk": ["0.9", "1.0"]}', '{"sdk": "x"}', '{"sdk": [1]}', '{}', 'no json', null] as $manifest) {
            (new Filesystem())->remove($this->directory);
            if ($manifest !== null) {
                $this->manifest('AcmeOutdated', $manifest);
            }
            $this->requested = [];
            $container = $this->build('<service id="acme.report" class="AcmeOutdated\Report">' . self::REPORT . '</service>', false);

            static::assertTrue($container->getDefinition('acme.report')->hasTag(Tags::REPORT), (string) $manifest);
            static::assertFalse($container->getDefinition('acme.report')->isSynthetic());
        }
    }

    public function testAChangeOfTheManifestBuildsTheContainerAgain(): void
    {
        $file = $this->directory . '/AcmeOutdated/' . OutdatedPluginPass::MANIFEST;
        $service = '<service id="acme.report" class="AcmeOutdated\Report">' . self::REPORT . '</service>';

        static::assertContains('existence.' . $file, array_map('\strval', $this->build($service, false)->getResources()));
        $this->manifest('AcmeOutdated', '{"sdk": "0.9"}');
        static::assertContains(realpath($file), array_map('\strval', $this->build($service)->getResources()));
        // Shops without such plugins do not read any file
        static::assertNotContains(realpath($file), array_map('\strval', $this->build('')->getResources()));
    }

    public function testABrokenServiceDoesNotStopTheOthers(): void
    {
        $container = $this->build(
            '<service id="acme.broken" class="stdClass"><factory class="' . self::class . '" method="broken"/>' . self::REPORT . '</service>'
            . '<service id="acme.works" class="stdClass">' . self::REPORT . '</service>'
        );
        $reports = $this->reports($container);

        try {
            $this->service($reports, 'acme.broken');
            static::fail('The factory throws.');
        } catch (RuntimeException $exception) {
            static::assertSame('broken', $exception->getMessage());
        }
        static::assertInstanceOf(stdClass::class, $this->service($reports, 'acme.works'));
        static::assertInstanceOf(stdClass::class, $this->service($reports, 'core.report'));
    }

    public function testThePluginOfAServiceIsKnownWithoutCreatingIt(): void
    {
        $container = $this->build(
            '<service id="acme.report" class="' . self::class . '">' . self::REPORT . '</service>'
            . '<service id="acme.plugin" class="ArrayObject">' . self::REPORT . '</service>'
            . '<service id="acme.decorator" class="SplObjectStorage" decorates="core.report"/>'
            // Created by a factory, the class only names the interface
            . '<service id="acme.static" class="' . Report::class . '"><factory class="ArrayObject" method="create"/>' . self::REPORT . '</service>'
            . '<service id="acme.factory" class="SplObjectStorage"/>'
            . '<service id="acme.created" class="' . Report::class . '"><factory service="acme.factory" method="create"/>' . self::REPORT . '</service>'
            . '<service id="core.created" class="' . Report::class . '"><factory class="' . self::class . '" method="broken"/>' . self::REPORT . '</service>'
        );
        $classes = $this->service($container, ServiceClasses::class);

        static::assertInstanceOf(ServiceClasses::class, $classes);
        static::assertNull($classes->plugin('acme.report'), 'Classes of the core');
        static::assertSame('ArrayObject', $classes->plugin('acme.plugin'));
        // The locator still calls the service by the name of the decorated one
        static::assertSame('SplObjectStorage', $classes->plugin('core.report'));
        static::assertNull($classes->plugin('unknown'));
        static::assertSame(['ArrayObject', 'SplObjectStorage', null], array_map($classes->plugin(...), ['acme.static', 'acme.created', 'core.created']));
    }

    /**
     * Deleting must know what it cannot ask any more, see UsageCheck.
     */
    public function testUsageProvidersOfOutdatedPluginsAreRemembered(): void
    {
        $this->manifest('AcmeOutdated', '{"sdk": "0.9"}');
        $tag = '<tag name="nuevo5.admin_api.usage_provider" record-type="%s"/>';
        $container = $this->build(
            '<service id="acme.manufacturers" class="AcmeOutdated\Manufacturers">' . sprintf($tag, 'manufacturer') . '</service>'
            . '<service id="acme.unknown" class="AcmeOutdated\Unknown"><tag name="nuevo5.admin_api.usage_provider"/></service>'
            . '<service id="acme.report" class="AcmeOutdated\Report">' . self::REPORT . '</service>'
            . '<service id="other.forms" class="ArrayObject">' . sprintf($tag, 'form') . '</service>'
        );
        $classes = $this->service($container, ServiceClasses::class);

        static::assertInstanceOf(ServiceClasses::class, $classes);
        static::assertSame(['acme.manufacturers' => 'AcmeOutdated', 'acme.unknown' => 'AcmeOutdated'], $classes->withdrawnUsageProviders());
        static::assertSame(['manufacturer', null, 'form'], array_map($classes->recordType(...), ['acme.manufacturers', 'acme.unknown', 'other.forms']));
        static::assertSame([], $this->requested);
    }

    public function testServiceClassesCostNothingWithoutAUser(): void
    {
        static::assertFalse($this->build('', true, false)->has(ServiceClasses::class));
    }

    public function testEveryTagIsListed(): void
    {
        $tags = (new ReflectionClass(Tags::class))->getConstants();
        unset($tags['ALL']);

        static::assertSame(Tags::ALL, array_values($tags));
        static::assertSame(Tags::ALL, array_values(array_unique(Tags::ALL)));
    }

    public static function broken(): stdClass
    {
        throw new RuntimeException('broken');
    }

    private function noteClass(string $class): void
    {
        if (str_starts_with($class, 'AcmeOutdated\\')) {
            $this->requested[] = $class;
        }
    }

    private function manifest(string $plugin, string $content): void
    {
        (new Filesystem())->dumpFile($this->directory . '/' . $plugin . '/' . OutdatedPluginPass::MANIFEST, $content);
    }

    /**
     * PHPStan compares ids written at get() with the container of the shop, which does not know the ones of this test.
     */
    private function service(ContainerInterface $container, string $id): mixed
    {
        return $container->get($id);
    }

    /**
     * @return ServiceLocator<object>
     */
    private function reports(ContainerBuilder $container): ServiceLocator
    {
        $holder = $this->service($container, 'reports');
        static::assertInstanceOf(ArrayObject::class, $holder);
        $locator = $holder['locator'];
        static::assertInstanceOf(ServiceLocator::class, $locator);

        return $locator;
    }

    private function build(string $services, bool $compile = true, bool $publicClasses = true): ContainerBuilder
    {
        $file = $this->directory . '/services.xml';
        (new Filesystem())->dumpFile($file, '<?xml version="1.0"?>
            <container xmlns="http://symfony.com/schema/dic/services">
                <parameters><parameter key="acme.class">AcmeOutdated\Parameter</parameter></parameters>
                <services>
                    <service id="core.report" class="stdClass">' . self::REPORT . '</service>
                    <service id="reports" class="ArrayObject" public="true">
                        <argument type="collection"><argument key="locator" type="tagged_locator" tag="nuevo5.admin_api.report"/></argument>
                    </service>
                    <service id="' . ServiceClasses::class . '" class="' . ServiceClasses::class . '" public="' . ($publicClasses ? 'true' : 'false') . '">
                        <argument type="collection"/>
                        <argument type="collection"/>
                        <argument type="collection"/>
                        <argument type="collection"/>
                    </service>
                    ' . $services . '
                </services>
            </container>');

        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles_metadata', [
            'EmotionBundle' => ['path' => $this->directory . '/EmotionBundle', 'namespace' => 'Shopware\Bundle\EmotionBundle'],
            'AcmeOutdated' => ['path' => $this->directory . '/AcmeOutdated', 'namespace' => 'AcmeOutdated'],
        ]);
        (new XmlFileLoader($container, new FileLocator()))->load($file);
        if (!$compile) {
            (new OutdatedPluginPass())->process($container);

            return $container;
        }
        $container->addCompilerPass(new OutdatedPluginPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, OutdatedPluginPass::PRIORITY);
        $container->addCompilerPass(new PluginServiceClassPass(), PassConfig::TYPE_OPTIMIZE);
        $container->compile();

        return $container;
    }
}
