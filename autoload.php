<?php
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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

use Composer\Autoload\ClassLoader;
use Nuevo5\Components\Autoload\DeferredFiles;

// nuevo5: shopware.php postpones files that a page from the HTTP cache does not need
$deferFiles = class_exists(DeferredFiles::class, false);
if ($deferFiles) {
    DeferredFiles::prepare(__DIR__ . '/vendor');
}

/**
 * @var ClassLoader
 */
$loader = require __DIR__ . '/vendor/autoload.php';

// nuevo5: this package still has implicitly nullable parameters. PHP reports each of them when it reads the
// files, only these reports are left out.
if (PHP_VERSION_ID >= 80400) {
    spl_autoload_register(static function (string $class) use ($loader): void {
        if (str_starts_with($class, 'ONGR\\ElasticsearchDSL\\')) {
            $level = error_reporting(error_reporting() & ~E_DEPRECATED);
            try {
                $loader->loadClass($class);
            } finally {
                error_reporting($level);
            }
        }
    }, true, true);
}

if ($deferFiles) {
    DeferredFiles::watch($loader);
}

// nuevo5: doctrine/annotations 2 loads annotation classes via the autoloader, AnnotationRegistry::registerLoader() no longer exists

return $loader;
