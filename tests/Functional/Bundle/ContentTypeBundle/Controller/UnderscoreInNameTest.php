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

namespace Shopware\Tests\Functional\Bundle\ContentTypeBundle\Controller;

use Enlight_Controller_Dispatcher_Default;
use Enlight_Controller_Request_RequestTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Controller\Backend\ContentType as BackendContentType;
use Shopware\Bundle\ContentTypeBundle\Services\ExtjsBuilderInterface;
use Shopware\Bundle\ContentTypeBundle\Services\RepositoryInterface;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Components\DependencyInjection\Container;
use stdClass;

/**
 * The internal name of a content type may contain underscores.
 */
class UnderscoreInNameTest extends TestCase
{
    /**
     * @param list<string> $types
     */
    #[DataProvider('addresses')]
    public function testController(string $module, string $controller, array $types, ?string $expected): void
    {
        $services = [];
        $container = static::createStub(Container::class);
        $container->method('get')->willReturnCallback(static function (string $id): stdClass {
            $service = new stdClass();
            $service->id = $id;

            return $service;
        });
        foreach ($types as $type) {
            $services[$module . '_custom' . $type] = $type;
        }

        $dispatcher = new Enlight_Controller_Dispatcher_Default($services, $container);
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setModuleName($module)->setControllerName($controller);
        $dispatcher->getControllerClass($request);
        $found = $dispatcher->getControllerPath($request);

        static::assertSame($expected, $found instanceof stdClass ? $found->id : null);
    }

    /**
     * @return iterable<string, array{string, string, list<string>, string|null}>
     */
    public static function addresses(): iterable
    {
        foreach (['backend', 'api', 'frontend'] as $module) {
            yield $module . ', as in the menu' => [$module, 'CustomN5test_type', ['n5test_type'], 'n5test_type'];
            yield $module . ', lower case' => [$module, 'customn5test_type', ['n5test_type'], 'n5test_type'];
            yield $module . ', without underscore' => [$module, 'CustomN5testtype', ['n5testtype'], 'n5testtype'];
            yield $module . ', both types' => [$module, 'CustomN5test_type', ['n5testtype', 'n5test_type'], 'n5test_type'];
            yield $module . ', both types, the other one' => [$module, 'CustomN5testtype', ['n5testtype', 'n5test_type'], 'n5testtype'];
            yield $module . ', unknown' => [$module, 'CustomN5testtype', ['n5test_type'], null];
        }
    }

    public function testRightsHaveTheNameOfTheType(): void
    {
        $controller = new BackendContentType(static::createStub(ExtjsBuilderInterface::class), (new Type())->setInternalName('n5Test_type'), static::createStub(RepositoryInterface::class));

        static::assertSame('customn5test_type', $controller->getAclResourceName());
    }
}
