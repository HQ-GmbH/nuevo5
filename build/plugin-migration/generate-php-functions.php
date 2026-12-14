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
 * Generates engine/Nuevo5/PluginMigration/Resources/php-functions.php, the PHP function data of the plugin migration
 * rules "php-removed-functions" and "php-deprecated-functions". The data is taken from the PHP binaries themselves,
 * not from memory:
 *  - deprecated: every internal function for which ReflectionFunction::isDeprecated() is true, with the first of the
 *    given PHP versions that reports it,
 *  - removed: the candidates below that none of the given PHP versions defines, while the extension that used to
 *    provide them is loaded (checked with a function of the same extension that still exists).
 *
 * Only functions of the extensions loaded in the given binaries are covered (php -m); the list of extensions loaded in
 * all of them is written to the data file (key "extensions").
 *
 * Usage: php build/plugin-migration/generate-php-functions.php /path/to/php8.3 /path/to/php8.4 /path/to/php8.5
 */

/**
 * Candidates for removed functions => function of the same extension that still exists (null: core, always loaded).
 * A prefix ends with "*".
 */
const REMOVED_CANDIDATES = [
    'each' => null,
    'create_function' => null,
    'money_format' => null,
    'ezmlm_hash' => null,
    'restore_include_path' => null,
    'get_magic_quotes_gpc' => null,
    'get_magic_quotes_runtime' => null,
    'set_magic_quotes_runtime' => null,
    'magic_quotes_runtime' => null,
    'fgetss' => null,
    'is_real' => null,
    'hebrevc' => null,
    'convert_cyr_string' => null,
    'ereg' => null,
    'eregi' => null,
    'ereg_replace' => null,
    'eregi_replace' => null,
    'split' => null,
    'spliti' => null,
    'sql_regcase' => null,
    'call_user_method' => null,
    'call_user_method_array' => null,
    'define_syslog_variables' => null,
    'set_socket_blocking' => null,
    'session_register' => 'session_start',
    'session_unregister' => 'session_start',
    'session_is_registered' => 'session_start',
    'gzgetss' => 'gzopen',
    'image2wbmp' => 'imagecreate',
    'jpeg2wbmp' => 'imagecreate',
    'png2wbmp' => 'imagecreate',
    'mbsplit' => 'mb_split',
    'mysql_*' => 'mysqli_connect',
];

if (($argv[1] ?? '') === '--dump') {
    $deprecated = [];
    foreach (get_defined_functions()['internal'] as $function) {
        if ((new ReflectionFunction($function))->isDeprecated()) {
            $deprecated[] = $function;
        }
    }
    $missing = [];
    $defined = get_defined_functions()['internal'];
    foreach (REMOVED_CANDIDATES as $candidate => $witness) {
        if ($witness !== null && !function_exists($witness)) {
            continue;
        }
        if (str_ends_with($candidate, '*')) {
            $prefix = substr($candidate, 0, -1);
            $hits = array_filter($defined, static fn (string $f): bool => str_starts_with($f, $prefix));
            if ($hits === []) {
                $missing[] = $candidate;
            }
        } elseif (!function_exists($candidate)) {
            $missing[] = $candidate;
        }
    }
    $extensions = array_map('strtolower', get_loaded_extensions());
    echo json_encode(['version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'deprecated' => $deprecated, 'missing' => $missing, 'extensions' => $extensions], JSON_THROW_ON_ERROR);
    exit(0);
}

$binaries = array_slice($argv, 1);
if ($binaries === []) {
    fwrite(STDERR, "Usage: php generate-php-functions.php PHP_BINARY...\n");
    exit(1);
}

$deprecatedSince = [];
$missingEverywhere = null;
$extensionsEverywhere = null;
$versions = [];
foreach ($binaries as $binary) {
    $output = shell_exec(escapeshellarg($binary) . ' ' . escapeshellarg(__FILE__) . ' --dump');
    $data = json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
    $versions[] = $data['version'];
    foreach ($data['deprecated'] as $function) {
        $deprecatedSince[$function] ??= $data['version'];
    }
    $missingEverywhere = $missingEverywhere === null ? $data['missing'] : array_values(array_intersect($missingEverywhere, $data['missing']));
    $extensionsEverywhere = $extensionsEverywhere === null ? $data['extensions'] : array_values(array_intersect($extensionsEverywhere, $data['extensions']));
}
ksort($deprecatedSince);
$removed = array_values(array_filter($missingEverywhere ?? [], static fn (string $f): bool => !str_ends_with($f, '*')));
$prefixes = array_values(array_map(static fn (string $f): string => substr($f, 0, -1), array_filter($missingEverywhere ?? [], static fn (string $f): bool => str_ends_with($f, '*'))));
sort($removed);
$extensions = $extensionsEverywhere ?? [];
sort($extensions);

$export = static function (array $value): string {
    $lines = [];
    foreach ($value as $key => $item) {
        $lines[] = '        ' . (array_is_list($value) ? '' : var_export($key, true) . ' => ') . var_export($item, true) . ',';
    }

    return "[\n" . implode("\n", $lines) . "\n    ]";
};

$header = substr((string) file_get_contents(__FILE__), 0, (int) strpos((string) file_get_contents(__FILE__), 'declare(strict_types=1);'));
$content = $header . "declare(strict_types=1);\n\n"
    . "/*\n * Generated by build/plugin-migration/generate-php-functions.php with PHP " . implode(', ', $versions) . ".\n"
    . " * Do not edit by hand; run the script again instead.\n */\n\n"
    . "return [\n"
    . "    'removed' => " . $export($removed) . ",\n"
    . "    'removedPrefixes' => " . $export($prefixes) . ",\n"
    . "    'deprecatedSince' => " . $export($deprecatedSince) . ",\n"
    . "    // extensions loaded in all given binaries: the data is complete only for their functions\n"
    . "    'extensions' => " . $export($extensions) . ",\n"
    . "];\n";

$target = dirname(__DIR__, 2) . '/engine/Nuevo5/PluginMigration/Resources/php-functions.php';
file_put_contents($target, $content);
echo 'Written: ' . $target . "\n";
