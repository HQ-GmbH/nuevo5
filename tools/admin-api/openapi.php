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
 * Writes docs/admin-api/openapi.yaml from the parts in docs/admin-api/openapi/ (one file per module).
 *
 *     php tools/admin-api/openapi.php           write the file
 *     php tools/admin-api/openapi.php --check   only compare, exit code 1 if the file is outdated
 *
 * Needs neither a shop nor Composer packages. Not part of release archives (.gitattributes).
 */

use Nuevo5\Tools\AdminApi\OpenApiMerger;

if (\PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/OpenApiMerger.php';

$arguments = \array_slice($_SERVER['argv'] ?? [], 1);
if (array_diff($arguments, ['--check']) !== []) {
    fwrite(\STDERR, "Usage: php tools/admin-api/openapi.php [--check]\n");
    exit(2);
}

$directory = __DIR__ . '/../../docs/admin-api';
$target = $directory . '/openapi.yaml';

try {
    $merger = new OpenApiMerger($directory . '/openapi');
    $merged = $merger->merge();
} catch (RuntimeException $exception) {
    fwrite(\STDERR, $exception->getMessage() . "\n");
    exit(1);
}

$current = is_file($target) ? file_get_contents($target) : null;
if ($current === $merged) {
    echo 'docs/admin-api/openapi.yaml is up to date (' . \count($merger->modules()) . " modules).\n";
    exit(0);
}
if ($arguments !== []) {
    fwrite(\STDERR, "docs/admin-api/openapi.yaml is outdated, run: php tools/admin-api/openapi.php\n");
    exit(1);
}
if (file_put_contents($target, $merged) !== \strlen($merged)) {
    fwrite(\STDERR, "Cannot write docs/admin-api/openapi.yaml\n");
    exit(1);
}
echo 'docs/admin-api/openapi.yaml written (' . \count($merger->modules()) . " modules).\n";
