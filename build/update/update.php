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
 * Signs an update package for the backend (build/update/README.md). Runs offline and without Composer: it needs this
 * repository and PHP with "sodium" and "zip". The secret key never belongs into the repository or onto a web server.
 */

use Nuevo5\Build\AuditEvidence;
use Nuevo5\Components\Theme\MinifiedJavascript;
use Nuevo5\Components\Update\Nuevo5Version;
use Nuevo5\Components\Update\PackageContents;
use Nuevo5\Components\Update\SignedManifest;
use Nuevo5\Components\Update\UpdateException;
use Nuevo5\Components\Update\UpdateKeys;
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

  key <file>                                     create a key pair; the secret key is written to <file>, encrypted
  public <key file>                              show the public key again
  sign <package.zip> <description.json> <key file> [update.json]
                                                 sign a package; writes update.json next to it
  add-signature <update.json> <key file>         add the signature of a second key (change of the key)
  renew <update.json> <key file> [days]          same package, new dates, signed again
  expiry <update.json>...                        days until the descriptions expire; exit code 1 if one has to be renewed
  verify <update.json> <package.zip> <public key>...
                                                 the checks of a shop

TEXT;

/**
 * How long a signed description is valid at most, and how many days before the end "expiry" asks to renew it.
 */
const VALID_DAYS = 90;
const REMIND_DAYS = 21;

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

/**
 * From the terminal without showing it, otherwise from standard input (one line), never as an argument: arguments are
 * visible to other users and end up in the history of the shell.
 */
function askPassphrase(string $question): string
{
    $terminal = stream_isatty(STDIN);
    fwrite(STDERR, $question . ': ');
    if ($terminal) {
        shell_exec('stty -echo');
    }
    try {
        $passphrase = rtrim((string) fgets(STDIN), "\r\n");
    } finally {
        if ($terminal) {
            shell_exec('stty echo');
        }
        fwrite(STDERR, PHP_EOL);
    }

    return $passphrase;
}

function deriveKey(string $passphrase, string $salt): string
{
    return sodium_crypto_pwhash(
        SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
        $passphrase,
        $salt,
        SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE,
        SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE,
        SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13
    );
}

function createKey(string $file, string $repository): void
{
    $directory = realpath(\dirname($file));
    if ($directory === false || file_exists($file)) {
        fail('The directory does not exist, or the file already exists.');
    }
    if (str_starts_with($directory . '/', realpath($repository) . '/')) {
        fail('The secret key must not be stored inside the repository.');
    }
    $passphrase = askPassphrase('New passphrase (at least 16 characters)');
    if (mb_strlen($passphrase) < 16) {
        fail('The passphrase is too short.');
    }
    if (!hash_equals($passphrase, askPassphrase('Passphrase again'))) {
        fail('The passphrases are different.');
    }
    $pair = sodium_crypto_sign_keypair();
    $public = sodium_crypto_sign_publickey($pair);
    $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    umask(0077);
    $written = file_put_contents($file, json_encode([
        'type' => 'nuevo5-update-key',
        'name' => UpdateKeys::name($public),
        'public' => base64_encode($public),
        'salt' => base64_encode($salt),
        'nonce' => base64_encode($nonce),
        'secret' => base64_encode(sodium_crypto_secretbox(sodium_crypto_sign_secretkey($pair), $nonce, deriveKey($passphrase, $salt))),
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL);
    if ($written === false) {
        fail('The key could not be written.');
    }
    showPublicKey($file);
}

/**
 * @return array<string, string>
 */
function readKeyFile(string $file): array
{
    $data = json_decode(readInput($file), true);
    if (!\is_array($data) || ($data['type'] ?? null) !== 'nuevo5-update-key') {
        fail(sprintf('%s is not a key file of this tool.', $file));
    }

    return array_map(strval(...), $data);
}

function showPublicKey(string $file): void
{
    $data = readKeyFile($file);
    echo 'Name of the key: ', $data['name'], PHP_EOL, 'Public key (engine/Nuevo5/Components/Update/UpdateKeys.php): ', $data['public'], PHP_EOL;
}

function openKey(string $file): string
{
    $data = readKeyFile($file);
    $secret = sodium_crypto_secretbox_open(
        (string) base64_decode($data['secret'], true),
        (string) base64_decode($data['nonce'], true),
        deriveKey(askPassphrase('Passphrase of the key ' . $data['name']), (string) base64_decode($data['salt'], true))
    );

    return $secret !== false && $secret !== '' ? $secret : fail('The passphrase is wrong or the key file is damaged.');
}

function writeOutput(string $file, string $content): void
{
    if (file_put_contents($file, $content) === false) {
        fail(sprintf('Cannot write %s', $file));
    }
    echo 'Written: ', $file, PHP_EOL;
}

/**
 * @return array{0: string, 1: string} times "created" and "expires"
 */
function validity(mixed $days): array
{
    if (!is_numeric($days) || (int) $days < 1 || (int) $days > VALID_DAYS) {
        fail(sprintf('The description must be valid for 1 to %d days ("validDays").', VALID_DAYS));
    }

    return [gmdate('Y-m-d\TH:i:s\Z'), gmdate('Y-m-d\TH:i:s\Z', time() + (int) $days * 86400)];
}

function sign(string $package, string $descriptionFile, string $keyFile, string $output): void
{
    $input = json_decode(readInput($descriptionFile), true);
    if (!\is_array($input) || !Nuevo5Version::isValid((string) ($input['version'] ?? ''))) {
        fail('The description needs a valid "version".');
    }
    [$files, $unpacked] = measure($package);
    checkAudit($package);
    checkThemeJavascript($package);
    [$created, $expires] = validity($input['validDays'] ?? VALID_DAYS);
    $manifest = json_encode([
        'format' => UpdateManifest::FORMAT,
        'product' => UpdateManifest::PRODUCT,
        'version' => $input['version'],
        'package' => basename($package),
        'size' => filesize($package),
        'sha256' => hash_file('sha256', $package),
        'files' => $files,
        'unpackedSize' => $unpacked,
        'minimumVersion' => $input['minimumVersion'] ?? null,
        'minimumPhp' => $input['minimumPhp'] ?? null,
        'minimumMysql' => $input['minimumMysql'] ?? null,
        'minimumMariadb' => $input['minimumMariadb'] ?? null,
        'created' => $created,
        'released' => $created,
        'expires' => $expires,
        'security' => $input['security'] ?? null,
        'notes' => $input['notes'] ?? null,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // The same rules as in the shop, before the passphrase is asked
    $checked = UpdateManifest::fromJson($manifest);
    PackageContents::check($package, $checked->version, $checked->files, $checked->unpackedSize);
    printf("Version %s, %d files, %.1f MB, valid until %s\n", $checked->version, $files, $checked->size / 1048576, $expires);
    if (Nuevo5Version::isPreRelease($checked->version)) {
        echo 'Pre-release: only for the address of the pre-releases, never for the one of the stable versions.', PHP_EOL;
    } else {
        echo 'Stable version: put it at both addresses, so that shops with a pre-release get it as well (unless a higher version is there).', PHP_EOL;
    }
    writeOutput($output, SignedManifest::create($manifest, openKey($keyFile)));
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

function renew(string $file, string $keyFile, string|int $days = VALID_DAYS): void
{
    [$manifest] = SignedManifest::parse(readInput($file));
    $secret = openKey($keyFile);
    // Only what this key has signed before gets new dates
    SignedManifest::open(readInput($file), new UpdateKeys([base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret))]));
    [$created, $expires] = validity($days);
    $before = (array) json_decode($manifest, true, 8, JSON_THROW_ON_ERROR);
    // The day of the release stays, shops show it
    $data = ['created' => $created, 'released' => $before['released'] ?? $before['created'], 'expires' => $expires] + $before;
    $renewed = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    UpdateManifest::fromJson($renewed);
    writeOutput($file, SignedManifest::create($renewed, $secret));
    echo 'Valid until ', $expires, '. Signatures of other keys are gone; add them again with "add-signature".', PHP_EOL;
}

/**
 * Reminder for the publisher, e.g. from a daily cron job with copies of the published files. Needs no key and no network.
 *
 * @param list<string> $files
 */
function expiry(array $files): void
{
    $keys = new UpdateKeys();
    $now = new DateTimeImmutable();
    $isDue = false;
    foreach ($files as $file) {
        try {
            $content = is_file($file) ? (string) file_get_contents($file) : throw new UpdateException(UpdateException::INVALID, 'The file cannot be read.');
            // Before the keys of the project are in the code, only the dates can be read
            $manifest = $keys->isEmpty() ? UpdateManifest::fromJson(SignedManifest::parse($content)[0]) : SignedManifest::open($content, $keys);
        } catch (UpdateException $exception) {
            $isDue = true;
            printf("PROBLEM  %s: %s\n", $file, $exception->getMessage());
            continue;
        }
        $days = (int) floor(($manifest->expires->getTimestamp() - $now->getTimestamp()) / 86400);
        $status = $manifest->isExpired($now) ? 'EXPIRED' : ($days <= REMIND_DAYS ? 'RENEW' : 'OK');
        $isDue = $isDue || $status !== 'OK';
        printf("%-8s %s: version %s, valid until %s (%d days)\n", $status, $file, $manifest->version, $manifest->expires->format('Y-m-d H:i T'), max(0, $days));
    }
    if ($keys->isEmpty()) {
        echo 'Signatures not checked: there is no public key in UpdateKeys.php yet.', PHP_EOL;
    }
    if ($isDue) {
        fail('Renew these descriptions with "renew" and publish them again (build/update/README.md).');
    }
}

/**
 * @param list<string> $publicKeys
 */
function verify(string $file, string $package, array $publicKeys): void
{
    $manifest = SignedManifest::open(readInput($file), new UpdateKeys($publicKeys));
    if ($manifest->isExpired(new DateTimeImmutable())) {
        fail('The description has expired.');
    }
    if (basename($package) !== $manifest->package || filesize($package) !== $manifest->size || hash_file('sha256', $package) !== $manifest->sha256) {
        fail('The package is not the one of the description.');
    }
    PackageContents::check($package, $manifest->version, $manifest->files, $manifest->unpackedSize);
    printf("OK: version %s, valid until %s\n", $manifest->version, $manifest->expires->format('Y-m-d H:i T'));
}

if (!SignedManifest::isSupported() || !\extension_loaded('zip')) {
    fail('PHP needs the extensions "sodium" and "zip".');
}

$arguments = \array_slice($argv, 1);
$command = array_shift($arguments);
$count = \count($arguments);
try {
    match (true) {
        $command === 'key' && $count === 1 => createKey($arguments[0], $repository),
        $command === 'public' && $count === 1 => showPublicKey($arguments[0]),
        $command === 'sign' && ($count === 3 || $count === 4) => sign($arguments[0], $arguments[1], $arguments[2], $arguments[3] ?? \dirname($arguments[0]) . '/update.json'),
        $command === 'add-signature' && $count === 2 => (static function (string $file, string $keyFile): void {
            [$manifest, $signatures] = SignedManifest::parse(readInput($file));
            UpdateManifest::fromJson($manifest);
            writeOutput($file, SignedManifest::create($manifest, openKey($keyFile), $signatures));
        })(...$arguments),
        $command === 'renew' && ($count === 2 || $count === 3) => renew(...$arguments),
        $command === 'expiry' && $count >= 1 => expiry($arguments),
        $command === 'verify' && $count >= 3 => verify($arguments[0], $arguments[1], \array_slice($arguments, 2)),
        default => fail(USAGE),
    };
} catch (UpdateException|ExtractionException|JsonException|SodiumException $exception) {
    fail($exception->getMessage());
}
