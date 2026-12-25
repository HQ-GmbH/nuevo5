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

namespace Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch;

use Nuevo5\Components\Acl\ActionRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Shopware_Controllers_Backend_ExtJs;

/**
 * Rights of the classic module of the Enterprise Search.
 */
class ClassicControllerRightsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    public function testEveryControllerNeedsARight(): void
    {
        $files = glob(__DIR__ . '/../../../../custom/project/HQGmbHEnterpriseSearch/Controllers/Backend/*.php') ?: [];
        static::assertCount(8, $files);
        foreach ($files as $file) {
            static::assertSame('hq_enterprise_search', $this->controller(basename($file, '.php'))->getAclResourceName(), basename($file));
        }
    }

    /**
     * @param list<string> $granted
     */
    #[DataProvider('actionProvider')]
    public function testActions(string $controller, string $action, array $granted): void
    {
        $controller = $this->controller('HQGmbHEnterpriseSearch' . $controller);
        $rights = ['hq_enterprise_search:read', 'hq_enterprise_search:create', 'hq_enterprise_search:update', 'hq_enterprise_search:delete', 'productstream:create', 'productstream:update', 'productstream:delete', 'analytics:read'];
        $rule = ActionRules::find($controller->getAclRules(), $action) ?? ['privilege' => 'read'];

        static::assertSame($granted, array_values(array_filter($rights, static fn (string $right): bool => ActionRules::isGranted(
            $rule,
            static fn (array $asked): bool => ($asked['resource'] ?? $controller->getAclResourceName()) . ':' . $asked['privilege'] === $right
        ))));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function actionProvider(): iterable
    {
        $own = static fn (string $privilege): array => ['hq_enterprise_search:' . $privilege];
        yield 'open the module' => ['', 'index', $own('read')];
        yield 'preview' => ['Preview', 'list', $own('read')];
        yield 'settings are one record' => ['Settings', 'create', $own('update')];
        yield 'relevance' => ['Relevance', 'delete', $own('delete')];
        yield 'synonyms' => ['Synonyms', 'update', $own('update')];
        yield 'copy synonyms' => ['Synonyms', 'cloneSynonymGroup', $own('create')];
        yield 'choose a stream' => ['ProductStreams', 'list', $own('read')];
        yield 'change a stream' => ['ProductStreams', 'update', ['productstream:update']];
        yield 'statistics' => ['Statistics', 'getStatistics', [...$own('read'), 'analytics:read']];
    }

    private function controller(string $name): Shopware_Controllers_Backend_ExtJs
    {
        $class = 'HQGmbHEnterpriseSearch\Controllers\Backend\\' . $name;
        static::assertTrue(class_exists($class), $class);
        $controller = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        static::assertInstanceOf(Shopware_Controllers_Backend_ExtJs::class, $controller);
        (new ReflectionMethod($controller, 'initAcl'))->invoke($controller);

        return $controller;
    }
}
