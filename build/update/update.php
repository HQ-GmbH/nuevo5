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
 * Writes the description of an update package for the backend (build/update/README.md). package.sh calls it. Runs without
 * network and without Composer: it needs this repository and PHP with "zip".
 */

use Nuevo5\Build\AuditEvidence;
use Nuevo5\Components\Theme\MinifiedJavascript;
use Nuevo5\Components\Update\PackageContents;
use Nuevo5\Components\Update\UpdateException;
use Nuevo5\Components\Update\UpdateManifest;
use Nuevo5\PluginMigration\Archive\ExtractionException;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$repository = \dirname(__DIR__, 2);
spl_autoload_register(static function (string $class) use ($repository): void {
    foreach ([UpdateManifest::class, SafeZipExtractor::class, MinifiedJavascript::class] as $known) {
        $namespace = substr($known, 0, (int) strrpos($known, '\\') + 1);
        if (str_starts_with($class, $namespace)) {
            require $repository . '/engine/' . str_replace('\\', '/', $class) . '.php';
        }
    }
});

require __DIR__ . '/AuditEvidence.php';

const USAGE = <<<'TEXT'
Usage: php build/update/update.php <command>

  describe <package.zip> <release.json>   check a package and write its description, update.json, next to it; also
                                          renews its line in the checksums of package.sh, if they are there
  verify <update.json> <package.zip>      the checks of a shop

TEXT;

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function readInput(string $file): string
{
    $content = is_file($file) ? file_get_contents($file) : false;

    return $content !== false ? $content : fail(sprintf('Cannot read %s', $file));
}

function describe(string $package, string $releaseFile): void
{
    $release = json_decode(readInput($releaseFile), true);
    if (!\is_array($release)) {
        fail(sprintf('%s is not valid JSON.', $releaseFile));
    }
    [$files, $unpacked] = measure($package);
    checkAudit($package);
    checkThemeJavascript($package);
    $json = json_encode([
        'format' => UpdateManifest::FORMAT,
        'product' => UpdateManifest::PRODUCT,
        'version' => $release['version'] ?? null,
        'package' => basename($package),
        'size' => filesize($package),
        'sha256' => hash_file('sha256', $package),
        'files' => $files,
        'unpackedSize' => $unpacked,
        'minimumVersion' => $release['minimumVersion'] ?? null,
        ...systemRequirements($package),
        'released' => gmdate('Y-m-d\TH:i:s\Z'),
        'security' => $release['security'] ?? null,
        'notes' => $release['notes'] ?? null,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
    // The same rules as in the shop
    $manifest = UpdateManifest::fromJson($json);
    PackageContents::check($package, $manifest->version, $manifest->files, $manifest->unpackedSize);
    $output = \dirname($package) . '/update.json';
    if (file_put_contents($output, $json) === false) {
        fail(sprintf('Cannot write %s', $output));
    }
    renewChecksum($output, substr($package, 0, -\strlen('.zip')) . '.sha256');
    printf("Written: %s, version %s, %d files, %.1f MB\n", $output, $manifest->version, $files, $manifest->size / 1048576);
}

/**
 * package.sh writes the checksums after the first description. A later one has another checksum.
 */
function renewChecksum(string $file, string $checksums): void
{
    if (!is_file($checksums)) {
        return;
    }
    $line = hash_file('sha256', $file) . '  ' . basename($file) . "\n";
    $others = preg_replace('/^[0-9a-f]{64} [ *]' . preg_quote(basename($file), '/') . '\R?/m', '', readInput($checksums));
    if ($others === null || file_put_contents($checksums, ($others === '' ? '' : rtrim($others) . "\n") . $line) === false) {
        fail(sprintf('Cannot write %s, it does not fit %s any more.', $checksums, $file));
    }
}

/**
 * The versions the system check of the package asks for.
 *
 * @return array<string, string>
 */
function systemRequirements(string $package): array
{
    $xml = simplexml_load_string(contentOf($package, 'engine/Shopware/Components/Check/Data/System.xml'));
    if ($xml === false) {
        fail('The system requirements of the package cannot be read.');
    }

    return array_map(static fn (string $path): string => (string) ($xml->xpath($path)[0] ?? ''), [
        'minimumPhp' => '//requirement[name="php"]/required',
        'minimumMysql' => '//mysql',
        'minimumMariadb' => '//mariadb',
    ]);
}

function contentOf(string $package, string $name): string
{
    $zip = new ZipArchive();
    if ($zip->open($package, ZipArchive::RDONLY) !== true) {
        fail('The package cannot be read.');
    }
    $content = (string) $zip->getFromName($name);
    $zip->close();

    return $content;
}

/**
 * The libraries of this package were checked for known vulnerabilities, and not long ago (written by package.sh).
 */
function checkAudit(string $package): void
{
    $file = AuditEvidence::file($package);
    $problem = is_file($file) ? AuditEvidence::problem((string) file_get_contents($file), new DateTimeImmutable(), null, $package) : 'the file is missing';
    if ($problem !== null) {
        fail(sprintf("The proof of the vulnerability check %s does not count: %s.\nIn a clone of the same commit, with network: php .github/scripts/dependency-audit.php --evidence=%s", $file, $problem, $file));
    }
}

/**
 * The scripts of the theme have minified copies that belong to them ("npm run build" in admin-app/). Without them a shop
 * works, but its visitors load more.
 */
function checkThemeJavascript(string $package): void
{
    $theme = 'themes/Frontend/Responsive/';
    $zip = new ZipArchive();
    if ($zip->open($package, ZipArchive::RDONLY) !== true) {
        fail('The package cannot be read.');
    }
    $names = MinifiedJavascript::scriptsOfTheme((string) $zip->getFromName($theme . 'Theme.php'));
    $sources = [];
    foreach ($names as $name) {
        $sources[$name] = (string) $zip->getFromName($theme . 'frontend/_public/' . $name);
    }
    $outdated = MinifiedJavascript::outdated((string) $zip->getFromName($theme . MinifiedJavascript::FILE), $sources);
    $zip->close();
    if ($outdated !== []) {
        fail(sprintf("%s%s has no copy for these scripts, or an old one. Run \"npm run build\" in admin-app/ and pack again:\n%s", $theme, MinifiedJavascript::FILE, implode("\n", $outdated)));
    }
}

/**
 * @return array{0: int, 1: int} number of files, size of the files
 */
function measure(string $package): array
{
    $files = (new SafeZipExtractor(UpdateManifest::MAX_FILES, UpdateManifest::MAX_PACKAGE_BYTES, UpdateManifest::MAX_UNPACKED_BYTES))->fileNames($package);
    $zip = new ZipArchive();
    if ($zip->open($package, ZipArchive::RDONLY) !== true) {
        fail('The package cannot be read.');
    }
    $bytes = 0;
    foreach ($files as $name) {
        $bytes += (int) ($zip->statName($name)['size'] ?? 0);
    }
    $zip->close();

    return [\count($files), $bytes];
}

function verify(string $file, string $package): void
{
    $manifest = UpdateManifest::fromJson(readInput($file));
    if (basename($package) !== $manifest->package || filesize($package) !== $manifest->size || hash_file('sha256', $package) !== $manifest->sha256) {
        fail('The package is not the one of the description.');
    }
    PackageContents::check($package, $manifest->version, $manifest->files, $manifest->unpackedSize);
    printf("OK: version %s\n", $manifest->version);
}

if (!\extension_loaded('zip')) {
    fail('PHP needs the extension "zip".');
}

$arguments = \array_slice($argv, 1);
$command = array_shift($arguments);
try {
    match (\count($arguments) === 2 ? $command : null) {
        'describe' => describe(...$arguments),
        'verify' => verify(...$arguments),
        default => fail(USAGE),
    };
} catch (UpdateException|ExtractionException|JsonException $exception) {
    fail($exception->getMessage());
}
