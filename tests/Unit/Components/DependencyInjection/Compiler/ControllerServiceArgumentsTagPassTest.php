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

namespace Shopware\Tests\Unit\Components\DependencyInjection\Compiler;

use Nuevo5\Components\DependencyInjection\Compiler\ControllerServiceArgumentsTagPass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

class ControllerServiceArgumentsTagPassTest extends TestCase
{
    public function testCopiesShopwareControllerTagsWithAttributes(): void
    {
        $container = new ContainerBuilder();

        $controller = new Definition(stdClass::class);
        $controller->addTag('shopware.controller', ['module' => 'frontend', 'controller' => 'listing']);
        $controller->addTag('shopware.controller', ['module' => 'frontend', 'controller' => 'listing', 'action' => 'indexAction', 'argument' => 'foo', 'id' => 'bar']);
        $container->setDefinition('controller', $controller);

        $other = new Definition(stdClass::class);
        $container->setDefinition('other', $other);

        (new ControllerServiceArgumentsTagPass())->process($container);

        static::assertSame([
            ['module' => 'frontend', 'controller' => 'listing'],
            ['module' => 'frontend', 'controller' => 'listing', 'action' => 'indexAction', 'argument' => 'foo', 'id' => 'bar'],
        ], $controller->getTag('controller.service_arguments'));
        static::assertFalse($other->hasTag('controller.service_arguments'));
    }

    public function testDoesNotDuplicateExistingTags(): void
    {
        $container = new ContainerBuilder();

        $controller = new Definition(stdClass::class);
        $controller->addTag('shopware.controller', ['module' => 'backend', 'controller' => 'test']);
        $controller->addTag('controller.service_arguments', ['module' => 'backend', 'controller' => 'test']);
        $container->setDefinition('controller', $controller);

        $pass = new ControllerServiceArgumentsTagPass();
        $pass->process($container);
        $pass->process($container);

        static::assertCount(1, $controller->getTag('controller.service_arguments'));
    }
}
