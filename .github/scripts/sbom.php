<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Software bill of materials and licence check for the Composer dependencies.
 *
 *   php .github/scripts/sbom.php generate   writes sbom/composer.cdx.json (CycloneDX 1.5) and
 *                                           sbom/composer-licenses.md from composer.json/composer.lock
 *   php .github/scripts/sbom.php check      fails if a runtime dependency has a licence outside
 *                                           .github/license-policy.json, or if the files in sbom/
 *                                           do not match composer.lock (run "generate" after
 *                                           every dependency change)
 *   php .github/scripts/sbom.php notices <file>
 *                                           after "composer install --no-dev": bundles the licence
 *                                           and notice files (LICENSE*, COPYING*, NOTICE*) of every
 *                                           runtime package from vendor/ into <file>, for release
 *                                           archives (docs/RELEASE-CHECKLISTE.md); fails if a
 *                                           package has no such file (e.g. deleted by a build step)
 *
 * Only runtime dependencies ("packages") are listed; development tools ("packages-dev") are not
 * distributed. Libraries embedded in the repository are documented in THIRD-PARTY-NOTICES.md.
 * The output is deterministic (no timestamps), so the check can compare it byte by byte.
 * No personal data: author names and e-mail addresses from composer.lock are not copied.
 */

declare(strict_types=1);

$root = \dirname(__DIR__, 2);
$mode = $argv[1] ?? '';

/**
 * @return array<string, mixed>
 */
function readJson(string $path): array
{
    $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    if (!\is_array($data)) {
        throw new RuntimeException('Invalid JSON: ' . $path);
    }

    return $data;
}

/**
 * Composer licence entries are either SPDX ids or expressions like "(Apache-2.0 or GPL-2.0)".
 *
 * @param list<string> $licenses
 *
 * @return list<string>
 */
function licenseIds(array $licenses): array
{
    $ids = [];
    foreach ($licenses as $license) {
        foreach (preg_split('/\s+(?:or|OR)\s+/', trim($license, '() ')) ?: [] as $id) {
            $ids[] = trim($id, '() ');
        }
    }

    return $ids;
}

/**
 * Deterministic UUID (version 5 layout) from the content hash of composer.lock.
 */
function serialNumber(string $seed): string
{
    $hash = sha1('nuevo5-sbom:' . $seed);
    $hash[12] = '5';
    $hash[16] = dechex((hexdec($hash[16]) & 0x3) | 0x8);

    return sprintf('urn:uuid:%s-%s-%s-%s-%s', substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20, 12));
}

/**
 * @param array<string, mixed> $composer
 * @param array<string, mixed> $lock
 *
 * @return array{0: string, 1: string}
 */
function build(array $composer, array $lock): array
{
    $packages = $lock['packages'];
    usort($packages, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

    $components = [];
    $rows = [];
    foreach ($packages as $package) {
        $version = ltrim((string) $package['version'], 'v');
        $licenses = $package['license'] ?? [];
        $licenseEntries = [];
        if (\count($licenses) === 1 && preg_match('/\s(?:or|and)\s/i', $licenses[0]) === 1) {
            $licenseEntries[] = ['expression' => str_replace([' or ', ' and '], [' OR ', ' AND '], trim($licenses[0]))];
        } elseif (\count($licenses) > 1) {
            $licenseEntries[] = ['expression' => implode(' OR ', $licenses)];
        } else {
            foreach ($licenses as $license) {
                $licenseEntries[] = ['license' => ['id' => $license]];
            }
        }

        $component = [
            'type' => 'library',
            'bom-ref' => 'pkg:composer/' . $package['name'] . '@' . $version,
            'name' => $package['name'],
            'version' => $version,
            'purl' => 'pkg:composer/' . $package['name'] . '@' . $version,
            'licenses' => $licenseEntries,
        ];
        $references = [];
        if (!empty($package['source']['url'])) {
            $references[] = ['type' => 'vcs', 'url' => $package['source']['url'], 'comment' => 'reference ' . ($package['source']['reference'] ?? '')];
        }
        if (!empty($package['homepage'])) {
            $references[] = ['type' => 'website', 'url' => $package['homepage']];
        }
        if ($references !== []) {
            $component['externalReferences'] = $references;
        }
        $components[] = $component;
        $rows[] = sprintf('| `%s` | %s | %s |', $package['name'], $version, $licenses === [] ? '**keine Angabe**' : implode(' oder ', $licenses));
    }

    $bom = [
        'bomFormat' => 'CycloneDX',
        'specVersion' => '1.5',
        'serialNumber' => serialNumber((string) $lock['content-hash']),
        'version' => 1,
        'metadata' => [
            'component' => [
                'type' => 'application',
                'bom-ref' => 'pkg:composer/' . $composer['name'],
                'name' => $composer['name'],
                'licenses' => [['license' => ['id' => $composer['license']]]],
                'externalReferences' => [['type' => 'vcs', 'url' => $composer['support']['source'] ?? '']],
            ],
            'properties' => [
                ['name' => 'composer:content-hash', 'value' => $lock['content-hash']],
                ['name' => 'scope', 'value' => 'runtime dependencies from composer.lock; embedded libraries: THIRD-PARTY-NOTICES.md'],
            ],
        ],
        'components' => $components,
    ];

    $json = json_encode($bom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";

    $markdown = "# Composer-Abhängigkeiten (Laufzeit)\n\n"
        . 'Erzeugt mit `php .github/scripts/sbom.php generate` aus `composer.lock` (content-hash `' . $lock['content-hash'] . "`). Nicht von Hand bearbeiten.\n"
        . "Maschinenlesbar: [`composer.cdx.json`](./composer.cdx.json) (CycloneDX 1.5). Lizenzrichtlinie und Ausnahmen: [`.github/license-policy.json`](../.github/license-policy.json).\n\n"
        . '| Paket | Version | Lizenz laut Paket |' . "\n|---|---|---|\n"
        . implode("\n", $rows) . "\n";

    return [$json, $markdown];
}

$composer = readJson($root . '/composer.json');
$lock = readJson($root . '/composer.lock');
[$json, $markdown] = build($composer, $lock);
$jsonPath = $root . '/sbom/composer.cdx.json';
$markdownPath = $root . '/sbom/composer-licenses.md';

if ($mode === 'generate') {
    if (!is_dir($root . '/sbom') && !mkdir($root . '/sbom') && !is_dir($root . '/sbom')) {
        throw new RuntimeException('Cannot create sbom/');
    }
    file_put_contents($jsonPath, $json);
    file_put_contents($markdownPath, $markdown);
    echo 'SBOM written: ' . \count($lock['packages']) . " runtime packages\n";
    exit(0);
}

if ($mode === 'notices') {
    $policy = readJson($root . '/.github/license-policy.json');
    $target = $argv[2] ?? '';
    if ($target === '') {
        fwrite(STDERR, "Usage: php .github/scripts/sbom.php notices <file>\n");
        exit(2);
    }
    $packages = $lock['packages'];
    usort($packages, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
    $out = 'Third-party licences of the Composer runtime dependencies of ' . $composer['name'] . "\n"
        . 'composer.lock content-hash ' . $lock['content-hash'] . "\n"
        . "Generated with: php .github/scripts/sbom.php notices\n"
        . "Libraries embedded in the repository: see THIRD-PARTY-NOTICES.md and the licence files next to them.\n";
    $missing = [];
    foreach ($packages as $package) {
        $dir = $root . '/vendor/' . $package['name'];
        $files = [];
        foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $entry) {
            if (preg_match('/^(licen[cs]e|copying|notice)/i', $entry) === 1 && is_file($dir . '/' . $entry)) {
                $files[] = $dir . '/' . $entry;
            }
        }
        sort($files);
        if ($files === []) {
            $documented = $policy['packagesWithoutLicenseFile'][$package['name']] ?? null;
            if ($documented === null) {
                $missing[] = $package['name'];
                continue;
            }
            $out .= "\n" . str_repeat('=', 78) . "\n" . $package['name'] . ' ' . ltrim((string) $package['version'], 'v')
                . ' (' . implode(' or ', $package['license'] ?? []) . ")\n" . str_repeat('=', 78) . "\n\n" . $documented . "\n";
            continue;
        }
        $out .= "\n" . str_repeat('=', 78) . "\n" . $package['name'] . ' ' . ltrim((string) $package['version'], 'v')
            . ' (' . implode(' or ', $package['license'] ?? []) . ")\n" . str_repeat('=', 78) . "\n";
        foreach ($files as $file) {
            $out .= "\n--- " . basename($file) . " ---\n" . rtrim((string) file_get_contents($file)) . "\n";
        }
    }
    if ($missing !== []) {
        foreach ($missing as $name) {
            echo '::error::' . $name . ': no LICENSE/COPYING/NOTICE file in vendor/ (not installed, or removed by a build step?)' . "\n";
        }
        exit(1);
    }
    file_put_contents($target, $out);
    echo 'Licence texts of ' . \count($packages) . ' runtime packages written to ' . $target . "\n";
    exit(0);
}

if ($mode !== 'check') {
    fwrite(STDERR, "Usage: php .github/scripts/sbom.php generate|check|notices <file>\n");
    exit(2);
}

$policy = readJson($root . '/.github/license-policy.json');
$allowed = array_flip($policy['allowed']);
$errors = [];

foreach ($lock['packages'] as $package) {
    $name = $package['name'];
    $ids = licenseIds($package['license'] ?? []);
    if (isset($policy['exceptions'][$name])) {
        if (!\in_array($policy['exceptions'][$name]['license'], $ids, true)) {
            $errors[] = sprintf('%s: licence changed to "%s", review the documented exception', $name, implode(' or ', $ids));
        }
        echo sprintf("EXCEPTION %s %s (%s)\n", $name, $package['version'], $policy['exceptions'][$name]['license']);
        continue;
    }
    $ok = false;
    foreach ($ids as $id) {
        if (isset($allowed[$id])) {
            $ok = true;
        }
    }
    if (!$ok) {
        $errors[] = sprintf('%s %s: licence "%s" is not allowed (.github/license-policy.json)', $name, $package['version'], $ids === [] ? 'none' : implode(' or ', $ids));
    }
}

foreach (array_keys($policy['exceptions']) as $name) {
    $found = array_filter($lock['packages'], static fn (array $package): bool => $package['name'] === $name);
    if ($found === []) {
        $errors[] = sprintf('Exception for %s is obsolete (package no longer installed); remove it from .github/license-policy.json', $name);
    }
}

if (!is_file($jsonPath) || file_get_contents($jsonPath) !== $json || !is_file($markdownPath) || file_get_contents($markdownPath) !== $markdown) {
    $errors[] = 'sbom/ does not match composer.lock; run: php .github/scripts/sbom.php generate';
}

if ($errors !== []) {
    foreach ($errors as $error) {
        echo '::error::' . $error . "\n";
    }
    exit(1);
}

echo 'Licence check OK: ' . \count($lock['packages']) . " runtime packages, SBOM up to date.\n";
