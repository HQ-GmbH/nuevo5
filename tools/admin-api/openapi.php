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
 * Writes docs/admin-api/openapi.yaml from the parts in docs/admin-api/openapi/ (one file per module) and the list of
 * the guide pages in docs/admin-api/README.md.
 *
 *     php tools/admin-api/openapi.php           write the files
 *     php tools/admin-api/openapi.php --check   only compare, exit code 1 if a file is outdated
 *
 * Needs neither a shop nor Composer packages. Not part of release archives (.gitattributes).
 */

use Nuevo5\Tools\AdminApi\EndpointList;
use Nuevo5\Tools\AdminApi\OpenApiMerger;

if (\PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/EndpointList.php';
require_once __DIR__ . '/OpenApiMerger.php';

$arguments = \array_slice($_SERVER['argv'] ?? [], 1);
if (array_diff($arguments, ['--check']) !== []) {
    fwrite(\STDERR, "Usage: php tools/admin-api/openapi.php [--check]\n");
    exit(2);
}

$root = __DIR__ . '/../../';
$specification = 'docs/admin-api/openapi.yaml';
$guide = 'docs/admin-api/README.md';

try {
    $merger = new OpenApiMerger($root . 'docs/admin-api/openapi');
    $endpoints = new EndpointList($root . 'engine/Shopware/Components/DependencyInjection/admin-api.xml', $root . 'docs/admin-api');
    // Both results exist before the first file is written, so an invalid part changes nothing
    $results = [
        $specification => $merger->merge(),
        $guide => $endpoints->update((string) file_get_contents($root . $guide)),
    ];
} catch (RuntimeException $exception) {
    fwrite(\STDERR, $exception->getMessage() . "\n");
    exit(1);
}

$exitCode = 0;
foreach ($results as $file => $content) {
    $current = is_file($root . $file) ? file_get_contents($root . $file) : null;
    if ($current === $content) {
        echo $file . " is up to date.\n";
    } elseif ($arguments !== []) {
        fwrite(\STDERR, $file . " is outdated, run: php tools/admin-api/openapi.php\n");
        $exitCode = 1;
    } elseif (file_put_contents($root . $file, $content) !== \strlen($content)) {
        fwrite(\STDERR, 'Cannot write ' . $file . "\n");
        $exitCode = 1;
    } else {
        echo $file . " written.\n";
    }
}
exit($exitCode);
