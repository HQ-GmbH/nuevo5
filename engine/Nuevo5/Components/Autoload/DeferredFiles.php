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

use Closure;
use Composer\Autoload\ClassLoader;

/**
 * Composer loads the files of the section "autoload.files" of all packages with every request, and those load more than
 * 70 classes only to create aliases. A page from the HTTP cache needs none of them. shopware.php therefore postpones the
 * expensive ones; they are loaded as soon as the shop starts (Kernel::boot) or any class is requested that does not
 * belong to the HTTP cache, for example by config.php or by a cache store of a plugin.
 *
 * Only shopware.php allows this. Everything else that includes autoload.php, like bin/console, a changed shopware.php or
 * the tests, gets all files at once as before. The same applies if autoload.php was replaced.
 *
 * This file is included before the autoloader exists.
 */
final class DeferredFiles
{
    /**
     * Identifiers of Composer, md5("<package>:<path>"). Unknown or outdated ones have no effect, the file is then loaded
     * at once. Only files that declare classes: functions cannot be loaded on demand, config.php may use them. Shopware()
     * is the exception, it needs a started shop anyway.
     */
    public const FILES = [
        '0174385c3be07e86008907d06ee66531' => 'sabberworm/php-css-parser:src/Rule/Rule.php',
        '98aea6e41b9cb79b379b10f37ba1f0b7' => 'sabberworm/php-css-parser:src/RuleSet/RuleContainer.php',
        '8592c7b0947d8a0965a9e8c3d16f9c24' => 'elasticsearch/elasticsearch:src/autoload.php',
        'f037a05d1aea9edae9bad8fbb59c4bc4' => 'hq-gmbh/nuevo5:engine/Shopware/Shopware.php',
    ];

    /**
     * Classes used until a page from the HTTP cache is sent. None of them needs the postponed files. With an older PHP the
     * polyfills of Symfony are used as well.
     */
    private const CACHE_CLASSES = [
        'Doctrine\Common\Collections\ArrayCollection' => true,
        'Doctrine\Common\Collections\Collection' => true,
        'Doctrine\Common\Collections\ReadableCollection' => true,
        'Doctrine\Common\Collections\Selectable' => true,
        'Enlight\Event\SubscriberInterface' => true,
        'Nuevo5\Components\Http\ProxyHeaders' => true,
        'Nuevo5\Components\Http\SingleValues' => true,
        'Nuevo5\Components\HttpCache\PurgeTimes' => true,
        'Shopware\Bundle\CookieBundle\CookieCollection' => true,
        'Shopware\Bundle\CookieBundle\CookieGroupCollection' => true,
        'Shopware\Bundle\CookieBundle\Services\CookieHandler' => true,
        'Shopware\Bundle\CookieBundle\Services\CookieHandlerInterface' => true,
        'Shopware\Bundle\CookieBundle\Services\CookieRemoveHandler' => true,
        'Shopware\Bundle\CookieBundle\Services\CookieRemoveHandlerInterface' => true,
        'Shopware\Bundle\CookieBundle\Structs\CookieGroupStruct' => true,
        'Shopware\Bundle\CookieBundle\Structs\CookieStruct' => true,
        'Shopware\Components\ConfigLoader' => true,
        'Shopware\Components\HttpCache\AppCache' => true,
        'Shopware\Components\HttpCache\Store' => true,
        'Shopware\Components\ObjectJsonSerializeTrait' => true,
        'Shopware\Components\Privacy\CookieRemoveSubscriber' => true,
        'Shopware\Kernel' => true,
        'Symfony\Component\Config\ConfigCache' => true,
        'Symfony\Component\Config\ConfigCacheInterface' => true,
        'Symfony\Component\Config\ResourceCheckerConfigCache' => true,
        'Symfony\Component\HttpFoundation\AcceptHeader' => true,
        'Symfony\Component\HttpFoundation\AcceptHeaderItem' => true,
        'Symfony\Component\HttpFoundation\Cookie' => true,
        'Symfony\Component\HttpFoundation\FileBag' => true,
        'Symfony\Component\HttpFoundation\HeaderBag' => true,
        'Symfony\Component\HttpFoundation\HeaderUtils' => true,
        'Symfony\Component\HttpFoundation\InputBag' => true,
        'Symfony\Component\HttpFoundation\IpUtils' => true,
        'Symfony\Component\HttpFoundation\ParameterBag' => true,
        'Symfony\Component\HttpFoundation\Request' => true,
        'Symfony\Component\HttpFoundation\Response' => true,
        'Symfony\Component\HttpFoundation\ResponseHeaderBag' => true,
        'Symfony\Component\HttpFoundation\ServerBag' => true,
        'Symfony\Component\HttpKernel\HttpCache\AbstractSurrogate' => true,
        'Symfony\Component\HttpKernel\HttpCache\Esi' => true,
        'Symfony\Component\HttpKernel\HttpCache\HttpCache' => true,
        'Symfony\Component\HttpKernel\HttpCache\ResponseCacheStrategy' => true,
        'Symfony\Component\HttpKernel\HttpCache\ResponseCacheStrategyInterface' => true,
        'Symfony\Component\HttpKernel\HttpCache\Store' => true,
        'Symfony\Component\HttpKernel\HttpCache\StoreInterface' => true,
        'Symfony\Component\HttpKernel\HttpCache\SurrogateInterface' => true,
        'Symfony\Component\HttpKernel\HttpKernelInterface' => true,
        'Symfony\Component\HttpKernel\Kernel' => true,
        'Symfony\Component\HttpKernel\KernelInterface' => true,
        'Symfony\Component\HttpKernel\RebootableInterface' => true,
        'Symfony\Component\HttpKernel\TerminableInterface' => true,
    ];

    /**
     * Classes the postponed files need themselves. If one of them is requested first, it is loaded before the files: PHP
     * does not find a class a second time while it is being loaded.
     */
    private const NEEDED_BY_FILES = '/^(?:Enlight_Application$|(?:Doctrine|Elasticsearch|League\\\\Flysystem|Nuevo5\\\\Components|Sabberworm)\\\\)/i';

    private static bool $allowed = false;

    /**
     * @var array<string, true>
     */
    private static array $pending = [];

    private static string $composerFiles = '';

    private static ?Closure $watcher = null;

    /**
     * True while the watcher loads the requested class itself
     */
    private static bool $loadsClass = false;

    /**
     * To be called by the entry script before autoload.php is included
     */
    public static function allow(): void
    {
        self::$allowed = true;
    }

    /**
     * To be called by autoload.php before the autoloader of Composer is included
     */
    public static function prepare(string $vendorDir): void
    {
        $composerFiles = $vendorDir . '/composer/autoload_files.php';
        if (!self::$allowed || !is_file($composerFiles)) {
            return;
        }

        self::$allowed = false;
        self::$composerFiles = $composerFiles;
        foreach (self::FILES as $identifier => $file) {
            // Composer skips files that are marked here
            if (empty($GLOBALS['__composer_autoload_files'][$identifier])) {
                $GLOBALS['__composer_autoload_files'][$identifier] = true;
                self::$pending[$identifier] = true;
            }
        }
    }

    /**
     * To be called by autoload.php after the autoloader of Composer was included
     */
    public static function watch(ClassLoader $loader): void
    {
        if (self::$pending !== []) {
            self::$watcher = static fn (string $class) => self::loadFor($class, $loader);
            spl_autoload_register(self::$watcher, true, true);
        }
    }

    /**
     * Loads the postponed files. Without any, nothing happens.
     */
    public static function load(): void
    {
        if (self::$watcher !== null) {
            spl_autoload_unregister(self::$watcher);
            self::$watcher = null;
        }
        self::loadPending();
    }

    private static function loadFor(string $class, ClassLoader $loader): void
    {
        // The watcher stays registered: PHP skips the next autoloader if one removes itself while it runs
        if (self::$loadsClass || self::$pending === [] || isset(self::CACHE_CLASSES[$class]) || str_starts_with($class, 'Symfony\Polyfill\\')) {
            return;
        }

        if (preg_match(self::NEEDED_BY_FILES, $class) === 1) {
            // If Composer does not know the class, it can be one of the aliases the files create
            self::$loadsClass = true;
            try {
                $loader->loadClass($class);
            } finally {
                self::$loadsClass = false;
            }
        }

        self::loadPending();
    }

    private static function loadPending(): void
    {
        if (self::$pending === []) {
            return;
        }

        $pending = self::$pending;
        self::$pending = [];

        foreach (require self::$composerFiles as $identifier => $file) {
            if (isset($pending[$identifier])) {
                self::requireFile($file);
            }
        }
    }

    private static function requireFile(string $file): void
    {
        require_once $file;
    }
}
