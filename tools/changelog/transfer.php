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
 * Transfers the fragments of changelog.d/ to CHANGELOG.md, FEATURELISTE.md and docs/handbuch/STICHPUNKTE.md and
 * deletes them (format: changelog.d/README.md). Run on main after merging, not in the branch of a module.
 *
 *     php tools/changelog/transfer.php           transfer all fragments
 *     php tools/changelog/transfer.php --check   only check the fragments
 *     php tools/changelog/transfer.php --none    exit code 1 if fragments are left (before a release)
 *
 * Needs neither a shop nor Composer packages. Not part of release archives (.gitattributes).
 */

use Nuevo5\Tools\Changelog\ChangelogFragments;

if (\PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/ChangelogFragments.php';

$arguments = \array_slice($_SERVER['argv'] ?? [], 1);
$mode = $arguments[0] ?? '';
if (\count($arguments) > 1 || !\in_array($mode, ['', '--check', '--none'], true)) {
    fwrite(\STDERR, "Usage: php tools/changelog/transfer.php [--check|--none]\n");
    exit(2);
}

$root = \dirname(__DIR__, 2);
$files = ChangelogFragments::files($root . '/changelog.d');
if ($files === []) {
    echo "No fragments in changelog.d/.\n";
    exit(0);
}
if ($mode === '--none') {
    fwrite(\STDERR, 'Fragments not transferred yet: ' . implode(', ', array_keys($files)) . "\nRun: php tools/changelog/transfer.php\n");
    exit(1);
}

try {
    $documents = [];
    foreach ([ChangelogFragments::CHANGELOG, ChangelogFragments::FEATURES, ChangelogFragments::HANDBOOK] as $file) {
        $documents[$file] = (string) file_get_contents($root . '/' . $file);
    }
    $fragments = new ChangelogFragments($documents);
    foreach ($files as $name => $file) {
        $fragments->apply($name, (string) file_get_contents($file));
    }
} catch (RuntimeException $exception) {
    fwrite(\STDERR, 'changelog.d/' . $exception->getMessage() . "\nNothing was changed.\n");
    exit(1);
}

if ($mode === '--check') {
    echo \count($files) . " fragment(s) in changelog.d/ are valid.\n";
    exit(0);
}

foreach ($fragments->documents() as $file => $content) {
    if ($content !== $documents[$file] && file_put_contents($root . '/' . $file, $content) !== \strlen($content)) {
        fwrite(\STDERR, sprintf("Cannot write %s; the fragments were kept. Restore the files with git and try again.\n", $file));
        exit(1);
    }
}
foreach ($files as $name => $file) {
    unlink($file);
    echo $name . " transferred.\n";
}
