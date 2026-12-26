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
 * Composer autoloader of the test suite (loaded by tests/phpunit.php), with one addition: deprecations that PHP
 * raises (E_DEPRECATED) in a file under vendor/ or recovery/common/vendor/ while that file is being loaded are
 * not displayed. If PHP writes errors to a log file (log_errors=On, error_log set, as in the CI), they are
 * written there in PHP's own format, so the deprecation report of the CI still lists them. This is the log file at
 * the start: during a test PHPUnit sets a file of its own and treats its content as output of the test.
 *
 * Why: tests with #[RunInSeparateProcess] run in a child process that PHPUnit starts with display_errors=stderr,
 * and PHPUnit counts any output on stderr as an error of the test. On newer PHP versions some third-party
 * packages raise compile-time deprecations when their files are loaded (for example Symfony 4.4 and
 * react/promise 2); they would fail such tests although the project code is not affected. The packages are
 * updated in Roadmap Phase D.
 *
 * Deliberately narrow:
 *  - only while a file from vendor/ is loaded: by Composer itself (autoload "files") or by the class
 *    autoloader below; the error handler is pushed for that moment and removed right after, so the error
 *    handler of PHPUnit (warnings and notices as exceptions) and all later code work as before;
 *  - only E_DEPRECATED raised in a file under vendor/; not E_USER_DEPRECATED, which packages often use to
 *    report a deprecated use by the calling code;
 *  - every other error, including deprecations in engine/, recovery/ (without its vendor/), tests/ and
 *    generated files, goes to the previous error handler or to PHP's standard error handling, unchanged;
 *  - errors suppressed with @ or excluded by error_reporting are not logged.
 */

/**
 * Runs $load with an error handler that keeps E_DEPRECATED from files under vendor/ off the output.
 *
 * @template T
 *
 * @param callable(): T $load
 *
 * @return T
 */
function nuevo5TestsLoadVendorFile(callable $load)
{
    static $vendorDirs = null;
    static $errorLog = '';
    if ($vendorDirs === null) {
        $errorLog = (string) ini_get('error_log');
        $root = \dirname(__DIR__);
        $vendorDirs = [
            $root . \DIRECTORY_SEPARATOR . 'vendor' . \DIRECTORY_SEPARATOR,
            $root . \DIRECTORY_SEPARATOR . 'recovery' . \DIRECTORY_SEPARATOR . 'common' . \DIRECTORY_SEPARATOR . 'vendor' . \DIRECTORY_SEPARATOR,
        ];
    }

    $previous = null;
    $previous = set_error_handler(static function (int $errno, string $errstr, string $errfile = '', int $errline = 0) use (&$previous, $vendorDirs, $errorLog): bool {
        if ($errno === \E_DEPRECATED) {
            foreach ($vendorDirs as $vendorDir) {
                if (str_starts_with($errfile, $vendorDir)) {
                    if ((error_reporting() & $errno) !== 0 && ini_get('log_errors') && $errorLog !== '') {
                        $current = (string) ini_set('error_log', $errorLog);
                        error_log(sprintf('PHP Deprecated:  %s in %s on line %d', $errstr, $errfile, $errline));
                        ini_set('error_log', $current);
                    }

                    return true;
                }
            }
        }

        // Everything else: as without this handler.
        return \is_callable($previous) ? (bool) $previous($errno, $errstr, $errfile, $errline) : false;
    });

    try {
        return $load();
    } finally {
        restore_error_handler();
    }
}

$loader = nuevo5TestsLoadVendorFile(static function () {
    return require __DIR__ . '/../vendor/autoload.php';
});

// Classes from vendor/ are loaded through the error handler above; all other classes are left to Composer.
spl_autoload_register(static function (string $class) use ($loader): void {
    $file = $loader->findFile($class);
    if (!\is_string($file) || !preg_match('#[/\\\\]vendor[/\\\\]#', $file)) {
        return;
    }

    nuevo5TestsLoadVendorFile(static function () use ($file): void {
        include $file;
    });
}, true, true);

return $loader;
