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
 * Writes the data at the end of tools/umstiegs-check/nuevo5-umstiegs-check.php:
 *
 *     php build/umstiegs-check/generate.php [--core=DIRECTORY]
 *
 *  - rules for plugins, from engine/Nuevo5/PluginMigration/Resources/rules.php (after every change of the rules),
 *  - with --core also the checksums of the delivered files of Shopware 5.7.20. DIRECTORY is an unchanged copy of it
 *    with vendor/ ("composer install --no-dev" of the first commit of this repository). Only needed if the check
 *    compares other files than before.
 */

declare(strict_types=1);

use Nuevo5\PluginMigration\Rule\CheckRules;
use Nuevo5\PluginMigration\Rule\RuleSet;
use Nuevo5\UmstiegsCheck\CheckData;
use Nuevo5\UmstiegsCheck\CoreFiles;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$repository = \dirname(__DIR__, 2);
spl_autoload_register(static function (string $class) use ($repository): void {
    if (str_starts_with($class, 'Nuevo5\\PluginMigration\\')) {
        require $repository . '/engine/' . str_replace('\\', '/', $class) . '.php';
    }
});
$check = $repository . '/tools/umstiegs-check/nuevo5-umstiegs-check.php';
require $check;

$core = getopt('', ['core:'])['core'] ?? null;
$rules = CheckRules::export(RuleSet::createDefault());
$flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
$sections = [
    // One rule per line: readable differences without a line for every class name
    'rules' => "[\n" . implode(",\n", array_map(static fn (array $rule): string => json_encode($rule, $flags), $rules)) . "\n]",
    'services' => json_encode(CheckRules::services($rules), $flags),
];
if (\is_string($core)) {
    if (!is_file($core . '/shopware.php') || !is_file($core . '/vendor/autoload.php')) {
        fwrite(STDERR, "--core needs the directory of a complete Shopware 5.7.20 with vendor/\n");
        exit(1);
    }
    $paths = [];
    $sums = '';
    foreach (CoreFiles::collect($core) as $path) {
        $paths[] = $path;
        $sums .= CoreFiles::sum($core . '/' . $path);
    }
    $sections['core-paths'] = trim(chunk_split(base64_encode((string) gzcompress(implode("\n", $paths), 9)), 160, "\n"));
    $sections['core-sums'] = trim(chunk_split(base64_encode($sums), 160, "\n"));
    echo \count($paths), " files of Shopware 5.7.20\n";
} else {
    $sections['core-paths'] = CheckData::section('core-paths');
    $sections['core-sums'] = CheckData::section('core-sums');
}

$code = (string) file_get_contents($check);
$code = substr($code, 0, (int) strrpos($code, '__halt_compiler();')) . "__halt_compiler();\n";
foreach ($sections as $name => $content) {
    $code .= CheckData::MARK . $name . "\n" . $content . "\n";
}
file_put_contents($check, $code);
echo strlen($code), " bytes\n";
