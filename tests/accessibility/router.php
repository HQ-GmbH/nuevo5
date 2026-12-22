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
 * Router for the PHP built-in web server in the accessibility test (.github/scripts/accessibility-storefront.sh),
 * development and CI only: "php -S localhost:8000 tests/accessibility/router.php" from the shop root.
 *
 * Existing static files (compiled theme CSS and JavaScript, fonts, images) are served by the built-in server, as
 * the browser needs them to render the pages like in production; everything else goes to shopware.php. PHP files
 * and hidden files are never served as static files.
 */

$root = (string) ($_SERVER['DOCUMENT_ROOT'] ?? getcwd());
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

if (\is_string($path)
    && $path !== '/'
    && !str_contains($path, '/.')
    && strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'php'
    && is_file($root . $path)
) {
    return false;
}

// Diagnosis of crashes (.github/scripts/php-server-diagnosis.sh): a request with "start" but without "end" is the one
// in which the PHP process died. Path only, without the query string.
$requestLog = getenv('A11Y_REQUEST_LOG');
if (\is_string($requestLog) && $requestLog !== '') {
    $pid = (int) getmypid();
    $line = $pid . ' ' . ($_SERVER['REQUEST_METHOD'] ?? '-') . ' ' . (\is_string($path) ? $path : '-') . "\n";
    file_put_contents($requestLog, 'start ' . $line, FILE_APPEND | LOCK_EX);
    register_shutdown_function(static function () use ($requestLog, $line): void {
        file_put_contents($requestLog, 'end ' . $line, FILE_APPEND | LOCK_EX);
    });
}

// Behave as if shopware.php had been called directly (base URL detection of the request).
$_SERVER['SCRIPT_NAME'] = '/shopware.php';
$_SERVER['PHP_SELF'] = '/shopware.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/shopware.php';

require $root . '/shopware.php';
