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

/*
 * Receiver for WebhookClientTest, run by the web server of PHP. Notes every request in the file named by the environment
 * and answers as the path says.
 */
$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], \PHP_URL_PATH);
file_put_contents((string) getenv('N5_REQUESTS'), json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'path' => $path,
    'headers' => array_change_key_case(getallheaders()),
    'body' => file_get_contents('php://input'),
]) . "\n", \FILE_APPEND | \LOCK_EX);

if ($path === '/hangs') {
    sleep(5);
}
if ($path === '/redirect') {
    header('Location: /ok', true, 307);
}
if ($path === '/long') {
    echo str_repeat('x', 1000000);
}
if (preg_match('#^/status/(\d+)$#D', $path, $match) === 1) {
    http_response_code((int) $match[1]);
}
