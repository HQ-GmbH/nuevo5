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
 * Checks a release package before it is packed: every script of the theme "Responsive" has a minified copy that belongs
 * to it (javascript.min.json, written by "npm run build" in admin-app/). The rules are the ones of the theme compiler.
 *
 *   php .github/scripts/check-theme-javascript.php [<directory of the unpacked package>]
 */

use Nuevo5\Components\Theme\MinifiedJavascript;

require \dirname(__DIR__, 2) . '/engine/Nuevo5/Components/Theme/MinifiedJavascript.php';

$theme = rtrim($argv[1] ?? \dirname(__DIR__, 2), '/') . '/themes/Frontend/Responsive/';
$file = $theme . MinifiedJavascript::FILE;
$names = is_file($theme . 'Theme.php') ? MinifiedJavascript::scriptsOfTheme((string) file_get_contents($theme . 'Theme.php')) : [];
$sources = [];
foreach ($names as $name) {
    $sources[$name] = (string) file_get_contents($theme . 'frontend/_public/' . $name);
}
$outdated = MinifiedJavascript::outdated(is_file($file) ? (string) file_get_contents($file) : '', $sources);
if ($sources === [] || $outdated !== []) {
    fwrite(STDERR, sprintf('::error::%s: %s%s', $file, $sources === [] ? 'no scripts found in Theme.php' : 'no copy or an old one for ' . implode(', ', $outdated), PHP_EOL));
    fwrite(STDERR, 'Run "npm run build" (or "npm run theme-javascript") in admin-app/.' . PHP_EOL);
    exit(1);
}
printf('%d scripts of the theme have a minified copy that belongs to them.%s', count($sources), PHP_EOL);
