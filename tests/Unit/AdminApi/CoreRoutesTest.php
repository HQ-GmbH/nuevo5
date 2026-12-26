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

namespace Shopware\Tests\Unit\AdminApi;

use ArrayObject;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Routing\CoreRoutes;
use Nuevo5\AdminApi\Routing\CoreRoutesPass;
use Nuevo5\AdminApi\Routing\RouteLoader;
use Nuevo5\PluginSdk\Tags;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Throwable;

/**
 * Routes prepared with the container answer like those read in the request.
 */
class CoreRoutesTest extends TestCase
{
    public function testEveryRouteOfTheCoreMatchesAsBefore(): void
    {
        $classes = AdminApiModules::controllers();
        $routes = RouteLoader::load($classes);
        $prepared = $this->prepare(array_combine($classes, $classes));

        foreach ($routes->all() as $name => $route) {
            // Numbers and names are allowed at most places; what no route takes must be unknown to both
            foreach (['7', 'abc', 'a.b%20c'] as $value) {
                $path = (string) preg_replace('/\{\w+\}/', $value, $route->getPath());
                foreach ([...$route->getMethods(), 'HEAD'] as $method) {
                    $context = new RequestContext('', $method);
                    try {
                        $expected = (new UrlMatcher($routes, $context))->match($path);
                    } catch (Throwable) {
                        $expected = null;
                    }
                    static::assertEquals($expected, $prepared->match($path, $context), $method . ' ' . $path . ' (' . $name . ')');
                }
            }
        }
        static::assertSame($classes[0], $prepared->serviceId($classes[0]));
        static::assertNull($prepared->match('/v1/unknown-address', new RequestContext()));
        static::assertNull($prepared->serviceId(self::class));
    }

    public function testPercentSignsArePartOfTheRoute(): void
    {
        $prepared = $this->prepare(['percent' => PercentController::class]);

        static::assertSame('5%', $prepared->match('/v1/percent/5%25', new RequestContext())['value'] ?? null);
    }

    public function testDecoratedControllersAreLeftToTheRequest(): void
    {
        $prepared = $this->prepare(['percent' => PercentController::class], ['percent' => 'container.decorator']);

        static::assertNull($prepared->match('/v1/percent/5%25', new RequestContext()));
        static::assertNull($prepared->serviceId(PercentController::class));
    }

    public function testAMistakeInAControllerDoesNotStopTheContainer(): void
    {
        // The name of a route may be used only once
        $prepared = $this->prepare(['first' => PercentController::class, 'second' => PercentAgainController::class]);

        static::assertNull($prepared->match('/v1/percent/5%25', new RequestContext()));
        static::assertNull($prepared->serviceId(PercentController::class));
    }

    /**
     * The service as it comes from the dumped container.
     *
     * @param array<string, class-string> $controllers class by service id
     * @param array<string, string>       $tags        further tag by service id
     */
    private function prepare(array $controllers, array $tags = []): CoreRoutes
    {
        $container = new ContainerBuilder();
        $container->register(CoreRoutes::class, CoreRoutes::class)->setPublic(true);
        foreach ($controllers as $id => $class) {
            $definition = $container->register($id, $class)->addTag(Tags::CONTROLLER);
            if (isset($tags[$id])) {
                $definition->addTag($tags[$id]);
            }
        }
        (new CoreRoutesPass())->process($container);
        // Only this service: the controllers would need theirs
        foreach (array_keys($controllers) as $id) {
            $container->removeDefinition($id);
        }
        $container->compile();
        $class = 'CoreRoutesTestContainer' . bin2hex(random_bytes(6));
        $code = (new PhpDumper($container))->dump(['class' => $class]);
        static::assertIsString($code);
        eval(substr($code, \strlen('<?php')));

        $dumped = new $class();
        static::assertInstanceOf(ContainerInterface::class, $dumped);
        $service = self::service($dumped, CoreRoutes::class);
        static::assertInstanceOf(CoreRoutes::class, $service);

        return $service;
    }

    private static function service(ContainerInterface $container, string $id): mixed
    {
        return $container->get($id);
    }
}

class PercentController
{
    /**
     * @return ArrayObject<int, mixed>
     */
    #[AdminRoute(path: '/percent/{value}', methods: ['GET'], name: 'percent.show', acl: AdminRoute::ACL_AUTHENTICATED, requirements: ['value' => '[0-9]+%'])]
    public function show(): ArrayObject
    {
        return new ArrayObject();
    }
}

class PercentAgainController
{
    /**
     * @return ArrayObject<int, mixed>
     */
    #[AdminRoute(path: '/percent-again', methods: ['GET'], name: 'percent.show', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function show(): ArrayObject
    {
        return new ArrayObject();
    }
}
