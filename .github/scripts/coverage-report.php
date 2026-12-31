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
 * Test coverage of the PHP core (workflow "Testabdeckung"): merges the Clover reports of the unit tests and of the
 * parts of the functional tests. A statement counts as covered if one of the reports has executed it.
 *
 * Usage: php .github/scripts/coverage-report.php <clover.xml> [<clover.xml> ...]
 * Exits with 1 if a report is missing or incomplete; there is no minimum coverage. With GITHUB_STEP_SUMMARY set, the
 * table is also written there.
 */

$reports = \array_slice($argv, 1);
if ($reports === []) {
    fwrite(\STDERR, "Usage: php .github/scripts/coverage-report.php <clover.xml> [<clover.xml> ...]\n");
    exit(2);
}

$covered = [];
foreach ($reports as $report) {
    $document = new DOMDocument();
    if (!is_file($report) || !@$document->load($report)) {
        fwrite(\STDERR, "Bericht fehlt oder ist unvollständig: $report\n");
        exit(1);
    }
    foreach ($document->getElementsByTagName('file') as $file) {
        // The parts of the functional tests work on copies of the shop
        if (preg_match('#/(engine/(?:Nuevo5|Shopware|Library/Enlight)/.+)$#', $file->getAttribute('name'), $match) !== 1) {
            continue;
        }
        foreach ($file->getElementsByTagName('line') as $line) {
            if ($line->getAttribute('type') === 'stmt') {
                $number = (int) $line->getAttribute('num');
                $covered[$match[1]][$number] = ($covered[$match[1]][$number] ?? false) || (int) $line->getAttribute('count') > 0;
            }
        }
    }
}

$areas = [];
foreach ($covered as $path => $lines) {
    $parts = explode('/', $path);
    $names = ['Gesamt', implode('/', \array_slice($parts, 0, $parts[1] === 'Library' ? 3 : 2))];
    if ($parts[1] !== 'Library' && \count($parts) > 3) {
        $names[] = implode('/', \array_slice($parts, 0, 3));
    }
    foreach ($names as $name) {
        $areas[$name] ??= [0, 0];
        $areas[$name][0] += \count(array_filter($lines));
        $areas[$name][1] += \count($lines);
    }
}
if (($areas['Gesamt'][1] ?? 0) === 0) {
    fwrite(\STDERR, "Die Berichte enthalten keine Anweisungen des Kerns.\n");
    exit(1);
}
uasort($areas, static fn (array $a, array $b): int => $b[1] <=> $a[1]);

$table = "### Testabdeckung des PHP-Kerns\n\n| Bereich | Abgedeckt | Anweisungen |\n|---|---:|---:|\n";
foreach ($areas as $name => [$hit, $all]) {
    $table .= sprintf("| %s | %.1f %% | %d von %d |\n", $name, 100 * $hit / $all, $hit, $all);
}
$table .= "\nGezählt sind ausgeführte Anweisungen, nicht jede Verzweigung. JavaScript und Vue sind nicht enthalten.\n";
echo $table;
$summary = getenv('GITHUB_STEP_SUMMARY');
if ($summary !== false && $summary !== '') {
    file_put_contents($summary, $table, \FILE_APPEND);
}
