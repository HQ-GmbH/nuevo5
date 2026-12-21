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

namespace Shopware\Tests\Unit\Controllers\Backend;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use Shopware_Controllers_Backend_ExtJs;
use SplFileInfo;

/**
 * Collects the access rules of all controllers of the classic backend that belong to the core.
 */
final class ControllerRules
{
    /**
     * Inherited actions that load the module or read a record; without a rule they need the privilege "read" of the
     * controller.
     */
    public const MODULE_ACTIONS = ['index', 'load', 'extends', 'skeleton', 'detail', 'searchAssociation', 'reloadAssociation'];

    /**
     * @return array<class-string, array{actions: list<string>, rules: array<string, array<string, mixed>>, resource: string|null}>
     */
    public static function all(): array
    {
        $result = [];
        foreach (self::classes() as $class) {
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->isSubclassOf(Shopware_Controllers_Backend_ExtJs::class)) {
                continue;
            }
            $controller = $reflection->newInstanceWithoutConstructor();
            (new ReflectionMethod($controller, 'initAcl'))->invoke($controller);

            $actions = [];
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (str_ends_with($method->getName(), 'Action')) {
                    $actions[] = substr($method->getName(), 0, -6);
                }
            }
            $result[$class] = [
                'actions' => $actions,
                'rules' => $controller->getAclRules(),
                'resource' => $controller->getAclResourceName(),
            ];
        }

        return $result;
    }

    /**
     * @return list<class-string>
     */
    private static function classes(): array
    {
        $root = __DIR__ . '/../../../../engine/Shopware';
        $classes = [];
        foreach (['Controllers/Backend', 'Bundle', 'Plugins/Default'] as $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, FilesystemIterator::SKIP_DOTS));
            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php' || !str_contains($file->getPathname(), '/Controller')) {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (preg_match('/^(?:abstract |final )?class (\w+) extends (?:\\\\)?Shopware_Controllers_Backend_/m', $code, $class) !== 1) {
                    continue;
                }
                $namespace = preg_match('/^namespace ([^;]+);/m', $code, $match) === 1 ? $match[1] . '\\' : '';
                $name = $namespace . $class[1];
                if (!class_exists($name)) {
                    require_once $file->getPathname();
                }
                \assert(class_exists($name));
                $classes[] = $name;
            }
        }
        sort($classes);

        return $classes;
    }
}
