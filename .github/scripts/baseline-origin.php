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
 * Origin of the errors in the PHPStan baseline (docs/handbuch/STICHPUNKTE.md, "Werkzeugkonfiguration"): compares
 * .phpstan-baseline.neon with the baseline of the unchanged Shopware 5.7.20 import (Git commit, default e33ead07)
 * by file and message, and sorts the errors that are not in it by the origin of their file (file header):
 * nuevo5 (own file), upstream changed by nuevo5 (modification note), upstream unchanged.
 *
 * Usage: php .github/scripts/baseline-origin.php [commit of the upstream import]
 * Report only, exits with 0; with GITHUB_STEP_SUMMARY set, the tables are also written there.
 */

$root = \dirname(__DIR__, 2);
$commit = $argv[1] ?? 'e33ead07';
if (preg_match('/^[0-9a-f]{7,40}$/', $commit) !== 1) {
    fwrite(STDERR, "Commit must be a hexadecimal Git commit id.\n");
    exit(2);
}

/**
 * Errors per file and message: [path => [message => count]].
 *
 * @return array{errors: array<string, array<string, int>>, identifiers: array<string, string>}
 */
function readBaseline(string $content): array
{
    $errors = [];
    $identifiers = [];
    foreach (preg_split('/\n\t\t-\n/', $content) ?: [] as $index => $block) {
        if ($index === 0) {
            continue;
        }
        if (preg_match('/^\t\t\t(rawMessage|message):\s*(.+)$/m', $block, $message) !== 1
            || preg_match('/^\t\t\tcount:\s*(\d+)$/m', $block, $count) !== 1
            || preg_match('/^\t\t\tpath:\s*(\S+)$/m', $block, $path) !== 1) {
            continue;
        }
        $text = unquote($message[2]);
        if ($message[1] === 'message') {
            // PHPStan 1: a regular expression "#^…$#"
            $text = preg_replace('/^#\^|\$#$/', '', $text) ?? $text;
            $text = preg_replace('/\\\\(.)/', '$1', $text) ?? $text;
        }
        $errors[$path[1]][$text] = ($errors[$path[1]][$text] ?? 0) + (int) $count[1];
        if (preg_match('/^\t\t\tidentifier:\s*(\S+)$/m', $block, $identifier) === 1) {
            $identifiers[$path[1] . "\0" . $text] = $identifier[1];
        }
    }

    return ['errors' => $errors, 'identifiers' => $identifiers];
}

function unquote(string $value): string
{
    $value = trim($value);
    if (\strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
        return strtr(substr($value, 1, -1), ['\\\\' => '\\', '\\"' => '"']);
    }
    if (\strlen($value) >= 2 && $value[0] === "'" && str_ends_with($value, "'")) {
        return str_replace("''", "'", substr($value, 1, -1));
    }

    return $value;
}

function origin(string $root, string $path): string
{
    $head = @file_get_contents($root . '/' . $path, false, null, 0, 2500);
    if ($head === false) {
        return 'Datei fehlt';
    }
    if (str_contains($head, 'Modified by the nuevo5 project')) {
        return 'Upstream, von nuevo5 geändert';
    }
    if (str_contains($head, 'HQ GmbH and contributors') && !str_contains($head, 'Copyright (c) shopware AG')) {
        return 'nuevo5';
    }

    return 'Upstream unverändert';
}

$current = readBaseline((string) file_get_contents($root . '/.phpstan-baseline.neon'));
$upstreamContent = shell_exec('git -C ' . escapeshellarg($root) . ' show ' . $commit . ':.phpstan-baseline.neon 2>/dev/null');
if (!\is_string($upstreamContent) || $upstreamContent === '') {
    fwrite(STDERR, "The baseline of commit $commit cannot be read (shallow clone? fetch with --depth=0).\n");
    exit(0);
}
$upstream = readBaseline($upstreamContent)['errors'];

$total = 0;
$inherited = 0;
$byOrigin = [];
$byIdentifier = [];
$byFile = [];
foreach ($current['errors'] as $path => $messages) {
    foreach ($messages as $message => $count) {
        $total += $count;
        $known = min($count, $upstream[$path][$message] ?? 0);
        $inherited += $known;
        $new = $count - $known;
        if ($new === 0) {
            continue;
        }
        $origin = origin($root, $path);
        $byOrigin[$origin] = ($byOrigin[$origin] ?? 0) + $new;
        $identifier = $current['identifiers'][$path . "\0" . $message] ?? '?';
        $byIdentifier[$origin . ' | ' . $identifier] = ($byIdentifier[$origin . ' | ' . $identifier] ?? 0) + $new;
        if ($origin === 'nuevo5') {
            $byFile[$path] = ($byFile[$path] ?? 0) + $new;
        }
    }
}
$fixed = 0;
foreach ($upstream as $path => $messages) {
    foreach ($messages as $message => $count) {
        $fixed += max(0, $count - ($current['errors'][$path][$message] ?? 0));
    }
}
arsort($byOrigin);
arsort($byIdentifier);
arsort($byFile);

$lines = [];
$lines[] = '### PHPStan-Baseline nach Herkunft';
$lines[] = '';
$lines[] = '| | Fehler |';
$lines[] = '|---|---:|';
$lines[] = '| Baseline gesamt | ' . $total . ' |';
$lines[] = '| davon mit gleicher Datei und Meldung schon in Shopware 5.7.20 | ' . $inherited . ' |';
$lines[] = '| davon neu gegenüber Shopware 5.7.20 | ' . ($total - $inherited) . ' |';
foreach ($byOrigin as $origin => $count) {
    $lines[] = '| – neu, Datei: ' . $origin . ' | ' . $count . ' |';
}
$lines[] = '| Fehler aus Shopware 5.7.20, die nicht mehr in der Baseline stehen | ' . $fixed . ' |';
$lines[] = '';
$lines[] = '| Neu: Herkunft der Datei, Kategorie | Fehler |';
$lines[] = '|---|---:|';
foreach (\array_slice($byIdentifier, 0, 25, true) as $key => $count) {
    $lines[] = '| ' . $key . ' | ' . $count . ' |';
}
if ($byFile !== []) {
    $lines[] = '';
    $lines[] = '| Neu in nuevo5-Dateien | Fehler |';
    $lines[] = '|---|---:|';
    foreach ($byFile as $path => $count) {
        $lines[] = '| `' . $path . '` | ' . $count . ' |';
    }
}
$lines[] = '';
$lines[] = 'Neu heißt: nicht mit gleicher Datei und Meldung in der Baseline von Shopware 5.7.20. Dazu gehören auch Meldungen neuer PHPStan-Regeln und geänderter Typangaben von Bibliotheken (PHPStan 2, Doctrine DBAL 4) in unverändertem Code.';

$report = implode("\n", $lines) . "\n";
echo $report;
$summary = getenv('GITHUB_STEP_SUMMARY');
if (\is_string($summary) && $summary !== '') {
    file_put_contents($summary, $report, FILE_APPEND);
}
