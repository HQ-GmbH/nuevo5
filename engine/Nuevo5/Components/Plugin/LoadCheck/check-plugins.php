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
 * Trial start of the shop with a plugin, only started by PluginLoadCheck as a PHP process of its own.
 * Argument: directory with input.json, which also gets report.json and all generated files.
 */

if (\PHP_SAPI !== 'cli' || !isset($argv[1])) {
    http_response_code(404);
    exit(1);
}

require __DIR__ . '/../../../../../autoload.php';

Nuevo5\Components\Plugin\LoadCheck\CheckProcess::run($argv[1]);
