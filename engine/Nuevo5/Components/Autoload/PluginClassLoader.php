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

namespace Nuevo5\Components\Autoload;

use Composer\Autoload\ClassLoader;

/**
 * Class loader for the plugins. It is asked first for every class of a request, although nearly all of them belong to
 * the shop: a class whose namespace does not begin with the name of a plugin is not searched for.
 *
 * Once more than PSR-4 namespaces are registered, it searches as the class loader of Composer does.
 */
class PluginClassLoader extends ClassLoader
{
    /**
     * First part of the registered namespaces
     *
     * @var array<string, true>
     */
    private array $names = [];

    private bool $searchAlways = false;

    /**
     * @param string              $prefix
     * @param list<string>|string $paths
     * @param bool                $prepend
     *
     * @return void
     */
    public function addPsr4($prefix, $paths, $prepend = false)
    {
        parent::addPsr4($prefix, $paths, $prepend);
        $this->remember((string) $prefix);
    }

    /**
     * @param string              $prefix
     * @param list<string>|string $paths
     *
     * @return void
     */
    public function setPsr4($prefix, $paths)
    {
        parent::setPsr4($prefix, $paths);
        $this->remember((string) $prefix);
    }

    /**
     * @param string              $prefix
     * @param list<string>|string $paths
     * @param bool                $prepend
     *
     * @return void
     */
    public function add($prefix, $paths, $prepend = false)
    {
        $this->searchAlways = true;
        parent::add($prefix, $paths, $prepend);
    }

    /**
     * @param string              $prefix
     * @param list<string>|string $paths
     *
     * @return void
     */
    public function set($prefix, $paths)
    {
        $this->searchAlways = true;
        parent::set($prefix, $paths);
    }

    /**
     * @param array<string, string> $classMap
     *
     * @return void
     */
    public function addClassMap(array $classMap)
    {
        $this->searchAlways = true;
        parent::addClassMap($classMap);
    }

    /**
     * @param bool $useIncludePath
     *
     * @return void
     */
    public function setUseIncludePath($useIncludePath)
    {
        $this->searchAlways = true;
        parent::setUseIncludePath($useIncludePath);
    }

    /**
     * @param string $class
     *
     * @return string|false
     */
    public function findFile($class)
    {
        if (!$this->searchAlways && !isset($this->names[(string) strstr($class, '\\', true)])) {
            return false;
        }

        return parent::findFile($class);
    }

    private function remember(string $prefix): void
    {
        $name = strstr($prefix, '\\', true);
        if ($name === false || $name === '') {
            $this->searchAlways = true;

            return;
        }

        $this->names[$name] = true;
    }
}
