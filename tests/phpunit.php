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

/*
 * PHPUnit launcher of the test suite (Makefile, CI): runs vendor/bin/phpunit with
 * tests/phpunit-autoload.php as the Composer autoloader.
 *
 *     php tests/phpunit.php --config tests/phpunit.xml.dist
 *
 * PHPUnit loads the autoloader named here first in the main process and in every test that runs in a separate
 * process (@runInSeparateProcess), before the bootstrap of the configuration. This is the only place where
 * the test environment can act before Composer loads files from vendor/. See tests/phpunit-autoload.php.
 */

$phpunit = __DIR__ . '/../vendor/phpunit/phpunit/phpunit';

// Same globals as the Composer proxy vendor/bin/phpunit, with a different autoloader.
$GLOBALS['_composer_autoload_path'] = __DIR__ . '/phpunit-autoload.php';
$GLOBALS['__PHPUNIT_ISOLATION_EXCLUDE_LIST'] = $GLOBALS['__PHPUNIT_ISOLATION_BLACKLIST'] = [realpath($phpunit), __FILE__];

return include $phpunit;
