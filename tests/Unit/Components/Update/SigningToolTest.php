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

namespace Shopware\Tests\Unit\Components\Update;

use DateTimeImmutable;
use Nuevo5\Build\AuditEvidence;
use Nuevo5\Components\Update\SignedManifest;
use Nuevo5\Components\Update\UpdateManifest;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

require_once __DIR__ . '/../../../../build/update/AuditEvidence.php';

/**
 * Tool of the release (build/update/update.php): what it signs, a shop accepts. The keys only exist during the test.
 */
#[RequiresPhpExtension('sodium')]
class SigningToolTest extends TestCase
{
    private const PASSPHRASE = 'only for this test, long enough';

    private UpdateWorld $world;

    protected function setUp(): void
    {
        $this->world = new UpdateWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testCreatesKeysSignsRenewsAndVerifies(): void
    {
        $directory = $this->world->root;
        $first = $this->createKey('first.json');
        $second = $this->createKey('second.json');
        static::assertStringNotContainsString(self::PASSPHRASE, (string) file_get_contents($directory . '/first.json'));
        static::assertSame('0600', substr(sprintf('%o', (int) fileperms($directory . '/first.json')), -4));

        $package = $directory . '/nuevo5-1.2.0.zip';
        file_put_contents($package, $this->world->zip(UpdateWorld::files()));
        file_put_contents($directory . '/description.json', json_encode([
            'version' => '1.2.0', 'minimumVersion' => '1.0.0', 'minimumPhp' => '8.3.0', 'minimumMysql' => '8.0', 'minimumMariadb' => '10.6',
            'security' => false, 'validDays' => 90, 'notes' => ['de' => 'Neu', 'en' => 'New'],
        ]));
        $this->runTool(['sign', $package, $directory . '/description.json', $directory . '/first.json'], self::PASSPHRASE, 1);
        static::assertFileDoesNotExist($directory . '/update.json', 'without the proof of the vulnerability check');
        $this->addAudit($package, '-25 hours');
        $this->runTool(['sign', $package, $directory . '/description.json', $directory . '/first.json'], self::PASSPHRASE, 1);
        $this->addAudit($package);
        $this->runTool(['sign', $package, $directory . '/description.json', $directory . '/first.json'], self::PASSPHRASE);
        $signed = $directory . '/update.json';
        $this->runTool(['verify', $signed, $package, $first]);
        $this->runTool(['verify', $signed, $package, $second], '', 1);

        $this->runTool(['add-signature', $signed, $directory . '/second.json'], self::PASSPHRASE);
        $this->runTool(['verify', $signed, $package, $first]);
        $this->runTool(['verify', $signed, $package, $second]);

        $this->runTool(['renew', $signed, $directory . '/first.json', '30'], 'wrong passphrase', 1);
        $this->makeOlder($signed, 'first.json');
        $this->runTool(['renew', $signed, $directory . '/first.json', '30'], self::PASSPHRASE);
        $this->runTool(['renew', $signed, $directory . '/first.json', '30'], self::PASSPHRASE);
        $renewed = UpdateManifest::fromJson(SignedManifest::parse((string) file_get_contents($signed))[0]);
        static::assertSame('2026-01-15', $renewed->released->format('Y-m-d'), 'day of the release');
        static::assertGreaterThan(new DateTimeImmutable('-1 hour'), $renewed->created);
        $this->runTool(['verify', $signed, $package, $first]);
        file_put_contents($package, 'x', FILE_APPEND);
        $this->runTool(['verify', $signed, $package, $first], '', 1);
    }

    public function testRemindsBeforeADescriptionExpires(): void
    {
        $directory = $this->world->root;
        $write = function (string $name, string $expires) use ($directory): string {
            $manifest = UpdateWorld::manifest('package', ['expires' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($expires)), 'created' => '2026-01-15T10:00:00Z']);
            file_put_contents($directory . '/' . $name, SignedManifest::create($manifest, $this->world->secretKey));

            return $directory . '/' . $name;
        };
        $fine = $write('fine.json', '+22 days +1 hour');
        $due = $write('due.json', '+21 days +1 hour');
        $expired = $write('expired.json', '-1 hour');
        file_put_contents($directory . '/broken.json', '<html>');

        static::assertStringContainsString('(22 days)', $this->runTool(['expiry', $fine]));
        $output = $this->runTool(['expiry', $fine, $due, $expired, $directory . '/broken.json', $directory . '/missing.json'], '', 1);
        static::assertSame(1, preg_match_all('/^OK /m', $output));
        static::assertSame(1, preg_match_all('/^RENEW .*due\.json.*\(21 days\)/m', $output));
        static::assertSame(1, preg_match_all('/^EXPIRED .*expired\.json/m', $output));
        static::assertSame(2, preg_match_all('/^PROBLEM /m', $output));
    }

    public function testASignatureIsValidForAtMost90Days(): void
    {
        $directory = $this->world->root;
        $this->createKey('key.json');
        $signed = $directory . '/update.json';
        file_put_contents($signed, SignedManifest::create(UpdateWorld::manifest(), $this->secretKey('key.json')));
        $this->runTool(['renew', $signed, $directory . '/key.json', '91'], self::PASSPHRASE, 1);
        $this->runTool(['renew', $signed, $directory . '/key.json'], self::PASSPHRASE);
        $manifest = UpdateManifest::fromJson(SignedManifest::parse((string) file_get_contents($signed))[0]);
        static::assertSame(90 * 86400, $manifest->expires->getTimestamp() - $manifest->created->getTimestamp());
    }

    public function testRefusesKeysInTheRepositoryAndShortPassphrases(): void
    {
        $inRepository = __DIR__ . '/../../../../build/update/test-key.json';
        $this->runTool(['key', $inRepository], self::PASSPHRASE . "\n" . self::PASSPHRASE, 1);
        static::assertFileDoesNotExist($inRepository);
        $this->runTool(['key', $this->world->root . '/key.json'], "short\nshort", 1);
        static::assertFileDoesNotExist($this->world->root . '/key.json');
    }

    public function testRefusesAPackageOfAnotherVersion(): void
    {
        $directory = $this->world->root;
        $this->createKey('key.json');
        file_put_contents($directory . '/package.zip', $this->world->zip(UpdateWorld::files('1.1.0')));
        file_put_contents($directory . '/description.json', json_encode([
            'version' => '1.2.0', 'minimumVersion' => '1.0.0', 'minimumPhp' => '8.3.0', 'minimumMysql' => '8.0', 'minimumMariadb' => '10.6',
            'security' => false, 'validDays' => 90, 'notes' => ['de' => '', 'en' => ''],
        ]));
        $this->addAudit($directory . '/package.zip');
        $this->runTool(['sign', $directory . '/package.zip', $directory . '/description.json', $directory . '/key.json'], self::PASSPHRASE, 1);
        static::assertFileDoesNotExist($directory . '/update.json');
    }

    public function testRefusesAPackageWithoutFreshCopiesOfTheThemeScripts(): void
    {
        $directory = $this->world->root;
        $this->createKey('key.json');
        file_put_contents($directory . '/description.json', json_encode([
            'version' => '1.2.0', 'minimumVersion' => '1.0.0', 'minimumPhp' => '8.3.0', 'minimumMysql' => '8.0', 'minimumMariadb' => '10.6',
            'security' => false, 'validDays' => 90, 'notes' => ['de' => '', 'en' => ''],
        ]));
        $theme = 'themes/Frontend/Responsive/';
        $files = UpdateWorld::files() + [
            $theme . 'Theme.php' => "<?php ['src/js/a.js', 'vendors/js/b.min.js'];",
            $theme . 'frontend/_public/src/js/a.js' => 'a();',
        ];
        $copy = json_encode(['format' => 1, 'files' => ['src/js/a.js' => ['source' => hash('sha256', 'a();'), 'minified' => hash('sha256', 'a()'), 'code' => 'a()']]]);
        foreach ([[[], 1], [[$theme . 'javascript.min.json' => $copy, $theme . 'frontend/_public/src/js/a.js' => 'b();'], 1], [[$theme . 'javascript.min.json' => $copy], 0]] as [$change, $exitCode]) {
            file_put_contents($directory . '/package.zip', $this->world->zip(array_merge($files, $change)));
            $this->addAudit($directory . '/package.zip');
            $this->runTool(['sign', $directory . '/package.zip', $directory . '/description.json', $directory . '/key.json'], self::PASSPHRASE, $exitCode);
        }
        static::assertFileExists($directory . '/update.json');
    }

    private function addAudit(string $package, string $time = 'now'): void
    {
        $evidence = AuditEvidence::create(str_repeat('a', 40), new DateTimeImmutable($time), [], []);
        file_put_contents(AuditEvidence::file($package), AuditEvidence::withPackages($evidence, [basename($package) => (string) hash_file('sha256', $package)]));
    }

    /**
     * Released some time ago and never renewed, by a tool that did not write "released" yet.
     */
    private function makeOlder(string $file, string $keyName): void
    {
        $manifest = json_decode(SignedManifest::parse((string) file_get_contents($file))[0], true);
        static::assertSame($manifest['created'], $manifest['released']);
        unset($manifest['released']);
        $manifest['created'] = '2026-01-15T10:00:00Z';
        file_put_contents($file, SignedManifest::create(json_encode($manifest, JSON_THROW_ON_ERROR), $this->secretKey($keyName)));
    }

    /**
     * @return non-empty-string
     */
    private function secretKey(string $name): string
    {
        $key = array_map(static fn (string $value): string => (string) base64_decode($value, true), json_decode((string) file_get_contents($this->world->root . '/' . $name), true));
        $secret = sodium_crypto_secretbox_open($key['secret'], $key['nonce'], sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
            self::PASSPHRASE,
            $key['salt'],
            SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE,
            SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13
        ));
        static::assertNotFalse($secret);
        static::assertNotSame('', $secret);

        return $secret;
    }

    /**
     * @return string public key
     */
    private function createKey(string $name): string
    {
        $output = $this->runTool(['key', $this->world->root . '/' . $name], self::PASSPHRASE . "\n" . self::PASSPHRASE);
        static::assertSame(1, preg_match('/UpdateKeys\.php\): (\S+)/', $output, $match));

        return $match[1];
    }

    /**
     * @param list<string> $arguments
     */
    private function runTool(array $arguments, string $input = '', int $exitCode = 0): string
    {
        $process = new Process([PHP_BINARY, __DIR__ . '/../../../../build/update/update.php', ...$arguments], null, null, $input . "\n");
        $process->run();
        static::assertSame($exitCode, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());

        return $process->getOutput();
    }
}
