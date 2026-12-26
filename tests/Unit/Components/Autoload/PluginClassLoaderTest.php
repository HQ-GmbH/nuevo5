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

namespace Shopware\Tests\Unit\Components\Autoload;

use Composer\Autoload\ClassLoader;
use Nuevo5\Components\Autoload\PluginClassLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The class loader for plugins finds the same files as the one of Composer.
 */
class PluginClassLoaderTest extends TestCase
{
    private const CLASSES = [
        self::class,
        '\\' . self::class,
        'Shopware\\Tests\\Unit\\Components\\Autoload\\Missing',
        'shopware\\tests\\unit\\Components\\Autoload\\PluginClassLoaderTest',
        'Shopware\\Components\\Plugin',
        'PluginClassLoaderTest',
        'Autoload\\PluginClassLoaderTest',
        'Missing\\PluginClassLoaderTest',
        'Mapped',
        '',
    ];

    /**
     * @param callable(ClassLoader): void $register
     */
    #[DataProvider('provideRegistrations')]
    public function testFindsTheSameFilesAsComposer(callable $register): void
    {
        $expected = new ClassLoader();
        $actual = new PluginClassLoader();
        // Classes asked for before the plugins are registered
        foreach (self::CLASSES as $class) {
            static::assertFalse($actual->findFile($class));
        }

        $register($expected);
        $register($actual);

        $found = 0;
        foreach (self::CLASSES as $class) {
            static::assertSame($expected->findFile($class), $actual->findFile($class), $class);
            $found += $expected->findFile($class) === false ? 0 : 1;
        }
        static::assertGreaterThan(0, $found);
    }

    /**
     * @return iterable<string, array{callable(ClassLoader): void}>
     */
    public static function provideRegistrations(): iterable
    {
        yield 'plugin' => [static function (ClassLoader $loader): void {
            $loader->addPsr4('Shopware\\Tests\\Unit\\Components\\', \dirname(__DIR__));
        }];
        yield 'replaced namespace' => [static function (ClassLoader $loader): void {
            $loader->addPsr4('Autoload\\', '/missing');
            $loader->setPsr4('Autoload\\', __DIR__);
        }];
        yield 'any namespace' => [static function (ClassLoader $loader): void {
            $loader->addPsr4('', __DIR__);
        }];
        yield 'class map' => [static function (ClassLoader $loader): void {
            $loader->addClassMap(['Mapped' => __FILE__]);
        }];
        yield 'PSR-0' => [static function (ClassLoader $loader): void {
            $loader->add('Autoload\\', \dirname(__DIR__));
        }];
        yield 'any PSR-0' => [static function (ClassLoader $loader): void {
            $loader->set('', __DIR__);
        }];
    }
}
