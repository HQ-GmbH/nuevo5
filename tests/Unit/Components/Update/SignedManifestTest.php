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

use Nuevo5\Components\Update\Nuevo5Version;
use Nuevo5\Components\Update\SignedManifest;
use Nuevo5\Components\Update\UpdateException;
use Nuevo5\Components\Update\UpdateKeys;
use Nuevo5\Components\Update\UpdateManifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Signature and content of the description of an update (docs/backend/software-updates.md). All keys are created here.
 */
#[RequiresPhpExtension('sodium')]
class SignedManifestTest extends TestCase
{
    private UpdateWorld $world;

    protected function setUp(): void
    {
        $this->world = new UpdateWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    /**
     * Until the key of the project exists, nothing can be installed.
     */
    public function testThisVersionTrustsNoKeyYet(): void
    {
        static::assertTrue((new UpdateKeys())->isEmpty());
        static::assertTrue((new UpdateKeys(['short', base64_encode('short')]))->isEmpty());
        static::assertNull(Nuevo5Version::installed());
    }

    /**
     * A release without the backup key would leave the shops alone if the main key is lost.
     */
    public function testThereIsAMainAndABackupKeyOrNone(): void
    {
        // Read at run time: the values change with the first release
        $constants = (new ReflectionClass(UpdateKeys::class))->getConstants();
        $main = (string) $constants['CURRENT'];
        $backup = (string) $constants['NEXT'];
        static::assertSame((new UpdateKeys([$main]))->isEmpty(), (new UpdateKeys([$backup]))->isEmpty(), 'only one of the two keys is set or valid');
        static::assertTrue($main !== $backup || $main === '', 'the backup key is the main key');
    }

    public function testAcceptsTheMainKeyAndTheBackupKeyAlone(): void
    {
        $backup = new UpdateWorld();
        $backup->remove();
        $keys = new UpdateKeys([$this->world->publicKey, $backup->publicKey]);
        foreach ([$this->world->secretKey, $backup->secretKey] as $secretKey) {
            static::assertSame('1.2.0', SignedManifest::open(SignedManifest::create(UpdateWorld::manifest(), $secretKey), $keys)->version);
        }
    }

    public function testReadsWhatATrustedKeyHasSigned(): void
    {
        $manifest = SignedManifest::open(SignedManifest::create(UpdateWorld::manifest(), $this->world->secretKey), $this->world->keys());
        static::assertSame(['1.2.0', 'nuevo5-1.2.0.zip', false, 'Neu'], [$manifest->version, $manifest->package, $manifest->security, $manifest->notes['de']]);
    }

    public function testRefusesOtherKeysChangedBytesAndUnsignedFiles(): void
    {
        $envelope = SignedManifest::create(UpdateWorld::manifest(), $this->world->secretKey);
        $data = json_decode($envelope, true);
        $other = new UpdateWorld();
        $other->remove();
        $changed = ['manifest' => base64_encode(UpdateWorld::manifest('other'))] + $data;
        $stranger = $data;
        // Name of the trusted key, signature of another one
        $stranger['signatures'][0]['signature'] = json_decode(SignedManifest::create(UpdateWorld::manifest(), $other->secretKey), true)['signatures'][0]['signature'];
        $withoutContext = $data;
        $withoutContext['signatures'][0]['signature'] = base64_encode(sodium_crypto_sign_detached((string) base64_decode($data['manifest'], true), $this->world->secretKey));

        foreach ([
            SignedManifest::create(UpdateWorld::manifest(), $other->secretKey),
            json_encode($changed),
            json_encode($stranger),
            json_encode($withoutContext),
            json_encode(['signatures' => []] + $data),
            json_encode(['signatures' => [['key' => UpdateKeys::name((string) base64_decode($this->world->publicKey, true)), 'signature' => '']]] + $data),
            UpdateWorld::manifest(),
            '<html>',
            '',
            str_repeat(' ', SignedManifest::MAX_BYTES) . $envelope,
        ] as $index => $file) {
            static::assertSame(UpdateException::SIGNATURE, $this->reason(fn () => SignedManifest::open((string) $file, $this->world->keys())), 'file ' . $index);
        }
    }

    /**
     * Change of the key: the release has both signatures, shops with the old and with the new key accept it.
     */
    public function testASecondKeyCanSignTheSameDescription(): void
    {
        $next = new UpdateWorld();
        $next->remove();
        $envelope = SignedManifest::create(UpdateWorld::manifest(), $this->world->secretKey);
        [$manifest, $signatures] = SignedManifest::parse($envelope);
        $envelope = SignedManifest::create($manifest, $next->secretKey, $signatures);
        static::assertSame('1.2.0', SignedManifest::open($envelope, $this->world->keys())->version);
        static::assertSame('1.2.0', SignedManifest::open($envelope, $next->keys())->version);
        static::assertSame('1.2.0', SignedManifest::open($envelope, new UpdateKeys([$this->world->publicKey, $next->publicKey]))->version);
        // Signing again with the same key replaces its signature
        static::assertCount(2, SignedManifest::parse(SignedManifest::create($manifest, $next->secretKey, SignedManifest::parse($envelope)[1]))[1]);
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('invalidProvider')]
    public function testRefusesFieldsThatAreNotValid(array $changes): void
    {
        static::assertSame(UpdateException::INVALID, $this->reason(static fn () => UpdateManifest::fromJson(UpdateWorld::manifest('package', $changes))));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'format' => [['format' => 2]];
        yield 'product' => [['product' => 'other']];
        yield 'version' => [['version' => '1.2.0/../..']];
        yield 'version with line break' => [['version' => "1.2.0\n"]];
        yield 'package with path' => [['package' => '../nuevo5.zip']];
        yield 'package with address' => [['package' => 'https://example.org/a.zip']];
        yield 'no size' => [['size' => 0]];
        yield 'too large' => [['size' => UpdateManifest::MAX_PACKAGE_BYTES + 1]];
        yield 'size as text' => [['size' => '100']];
        yield 'check sum' => [['sha256' => 'abc']];
        yield 'date' => [['created' => '2027-01-01']];
        yield 'expires before created' => [['expires' => '2020-01-01T00:00:00Z']];
        yield 'released after created' => [['released' => '2099-01-01T00:00:00Z']];
        yield 'released' => [['released' => 'yesterday']];
        yield 'security' => [['security' => 'yes']];
        yield 'notes' => [['notes' => ['de' => 'Neu']]];
        yield 'php' => [['minimumPhp' => null]];
    }

    /**
     * A later version may add fields.
     */
    public function testIgnoresUnknownFields(): void
    {
        static::assertSame('1.2.0', UpdateManifest::fromJson(UpdateWorld::manifest('package', ['later' => true]))->version);
    }

    public function testTheDateOfTheReleaseIsOptional(): void
    {
        $manifest = UpdateManifest::fromJson(UpdateWorld::manifest());
        static::assertEquals($manifest->created, $manifest->released);
        $manifest = UpdateManifest::fromJson(UpdateWorld::manifest('package', ['released' => '2026-01-15T10:00:00Z']));
        static::assertSame('2026-01-15', $manifest->released->format('Y-m-d'));
        static::assertGreaterThan($manifest->released, $manifest->created);
    }

    public function testKnowsVersions(): void
    {
        foreach (['1.0', '1.2.3', '1.2.3.4', '2.0.0-rc1', '2.0.0-beta.2'] as $version) {
            static::assertSame($version, Nuevo5Version::installed($version));
        }
        foreach (['', '1', '01.2', 'v1.2.0', '1.2.0 ', '1.2.0-dev', '___NUEVO5_VERSION___'] as $version) {
            static::assertNull(Nuevo5Version::installed($version), $version);
        }
    }

    /**
     * The way of a shop from the first beta to later releases, as the search and the checks compare versions.
     */
    public function testPreReleasesComeBeforeTheirRelease(): void
    {
        $order = ['0.9.9', '1.0.0-alpha.1', '1.0.0-beta.1', '1.0.0-beta.2', '1.0.0-beta.10', '1.0.0-rc.1', '1.0.0', '1.0.1-beta.1', '1.0.1'];
        for ($i = 1; $i < \count($order); ++$i) {
            static::assertTrue(Nuevo5Version::isValid($order[$i]), $order[$i]);
            static::assertTrue(version_compare($order[$i - 1], $order[$i], '<'), $order[$i]);
            static::assertSame(str_contains($order[$i], '-'), Nuevo5Version::isPreRelease($order[$i]), $order[$i]);
        }
        static::assertFalse(Nuevo5Version::isPreRelease(Nuevo5Version::VERSION));
    }

    /**
     * @param callable(): mixed $call
     */
    private function reason(callable $call): ?string
    {
        try {
            $call();
        } catch (UpdateException $exception) {
            return $exception->reason;
        }

        return null;
    }
}
