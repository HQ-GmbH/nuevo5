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

namespace Shopware\Tests\Unit\Components\Config\Secret;

use Nuevo5\Components\Config\Secret\SecretEnvelope;
use Nuevo5\Components\Config\Secret\SecretKey;
use Nuevo5\Components\Config\Secret\SecretKeyException;
use Nuevo5\Components\Config\Secret\SecretKeyFile;
use Nuevo5\Components\Config\Secret\SecretKeyRing;
use Nuevo5\Components\Config\Secret\SecretKeys;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Keys for stored passwords, their file and the encrypted texts.
 */
class SecretKeysTest extends TestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/n5_secret_' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        file_put_contents($this->directory . '/config.php', '<?php return [];');
        chmod($this->directory . '/config.php', 0640);
    }

    protected function tearDown(): void
    {
        foreach (['/shared', '/var/cache', '/var', ''] as $part) {
            foreach (glob($this->directory . $part . '/{,.}*.php', \GLOB_BRACE) ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($this->directory . $part)) {
                rmdir($this->directory . $part);
            }
        }
        parent::tearDown();
    }

    public function testAValueIsOnlyValidWithItsKeyAndInItsPlace(): void
    {
        $key = SecretKey::generate();
        $text = SecretEnvelope::seal("n5 äöü \0", 'setting.5', $key);

        static::assertTrue(SecretEnvelope::isEnvelope($text));
        static::assertNotSame($text, SecretEnvelope::seal("n5 äöü \0", 'setting.5', $key));
        $envelope = SecretEnvelope::parse($text);
        static::assertNotNull($envelope);
        static::assertSame([$key->id, 'setting.5'], [$envelope->keyId, $envelope->context]);
        static::assertSame("n5 äöü \0", $envelope->open($key));
        static::assertNull($envelope->open(SecretKey::generate()));
        static::assertNull(SecretEnvelope::parse(str_replace('setting.5', 'setting.6', $text))?->open($key));
        static::assertNull(SecretEnvelope::parse(substr($text, 0, -8) . 'AAAAAAA=')?->open($key));
        static::assertNull(SecretEnvelope::parse('nuevo5-secret:1:x'));
        static::assertNull(SecretEnvelope::parse(''));
    }

    public function testAKeyIsNeverShown(): void
    {
        $key = SecretKey::generate();

        static::assertSame($key->id, SecretKey::fromText(' ' . $key->toText() . "\n")?->id);
        static::assertStringNotContainsString($key->toText(), print_r(new SecretKeys(['key' => $key->toText()], $this->file()), true) . print_r($key, true));
        foreach ([null, '', false, 'short', str_repeat('=', 44), base64_encode(random_bytes(31)), ['x']] as $text) {
            static::assertNull(SecretKey::fromText($text));
        }
    }

    public function testTheFileHasTheRightsOfTheConfiguration(): void
    {
        $file = $this->file();
        static::assertSame([SecretKeyFile::MISSING, null], [$file->state(), $file->read()]);
        $ring = SecretKeyRing::create(SecretKey::generate());
        $file->write($ring);

        static::assertSame(SecretKeyFile::OK, $file->state());
        static::assertSame($ring->toArray(), $file->read()?->toArray());
        static::assertSame($this->directory . '/config_secrets.php', $file->path());
        static::assertStringStartsWith('<?php exit;', (string) file_get_contents($file->path()));
        static::assertSame([], glob($this->directory . '/.*.php'), 'no temporary file is left');
        if (\DIRECTORY_SEPARATOR !== '\\') {
            static::assertSame(0640, fileperms($file->path()) & 0777);
        }
    }

    /**
     * @param list<int> $expected rights of the key file and whether they are too wide
     */
    #[TestWith([0600, null, [0600, 0]])]
    #[TestWith([0644, null, [0640, 0]])]
    #[TestWith([0604, null, [0600, 0]])]
    #[TestWith([0644, 0755, [0640, 0]])]
    #[TestWith([0644, 0777, [0644, 0]])]
    public function testOtherUsersCannotReadTheKeysUnlessTheWebServerMayBeOneOfThem(int $config, ?int $cache, array $expected): void
    {
        if (\DIRECTORY_SEPARATOR === '\\') {
            static::markTestSkipped('No permissions on Windows.');
        }
        chmod($this->directory . '/config.php', $config);
        if ($cache !== null) {
            mkdir($this->directory . '/var/cache', 0755, true);
            chmod($this->directory . '/var/cache', $cache);
        }
        $file = $this->file();
        $file->write(SecretKeyRing::create(SecretKey::generate()));

        static::assertSame($expected, [fileperms($file->path()) & 0777, (int) $file->isTooOpen()]);
    }

    /**
     * config.php and the directory of the cache belong to users and groups this process cannot give files to.
     *
     * @param array{0: int, 1: bool, 2: bool}      $config rights, owned by this user, group of this user
     * @param array{0: int, 1: bool, 2: bool}|null $cache  the same for var/cache
     * @param int|null                             $rights of the key file; null: it is not written
     */
    #[TestWith([[0640, true, false], null, 0600])]
    #[TestWith([[0640, true, false], [0755, true, false], 0600])]
    #[TestWith([[0600, true, false], [0755, true, false], 0600])]
    #[TestWith([[0640, true, false], [0755, false, false], null])]
    #[TestWith([[0640, true, false], [0777, true, true], null])]
    #[TestWith([[0640, true, false], [0775, true, false], null])]
    #[TestWith([[0640, false, false], null, null])]
    #[TestWith([[0600, false, true], null, null])]
    public function testOnlyTheOwnerReadsTheKeysIfTheGroupCannotBeTaken(array $config, ?array $cache, ?int $rights): void
    {
        if (!\function_exists('posix_geteuid') || posix_geteuid() === 0) {
            static::markTestSkipped('Needs a user who cannot give files away.');
        }
        OwnedFiles::$files = array_filter(['config.php' => $config, 'var/cache' => $cache]);
        stream_wrapper_register('n5owned', OwnedFiles::class);
        try {
            $path = $this->directory . '/config_secrets.php';
            $file = new SecretKeyFile('n5owned://shop', 'testing', $path);
            if ($rights === null) {
                try {
                    $file->write(SecretKeyRing::create(SecretKey::generate()));
                    static::fail('Somebody who needs the keys could not read them');
                } catch (SecretKeyException) {
                    static::assertSame([$this->directory . '/config.php'], glob($this->directory . '/{,.}*.php', \GLOB_BRACE));
                }

                return;
            }
            $file->write(SecretKeyRing::create(SecretKey::generate()));
            static::assertSame([$rights, SecretKeyFile::OK, false], [fileperms($path) & 0777, $file->state(), $file->isTooOpen()]);
        } finally {
            stream_wrapper_unregister('n5owned');
        }
    }

    public function testAFileThatIsTooOpenIsRestricted(): void
    {
        if (\DIRECTORY_SEPARATOR === '\\') {
            static::markTestSkipped('No permissions on Windows.');
        }
        $file = $this->file();
        $file->restrict();
        static::assertFalse($file->isTooOpen());
        $file->write(SecretKeyRing::create(SecretKey::generate()));
        chmod($file->path(), 0644);
        static::assertTrue($file->isTooOpen());
        $file->restrict();
        static::assertSame([0640, false], [fileperms($file->path()) & 0777, $file->isTooOpen()]);
    }

    public function testNothingIsWrittenIfItIsNotSafe(): void
    {
        unlink($this->directory . '/config.php');
        try {
            $this->file()->write(SecretKeyRing::create(SecretKey::generate()));
            static::fail('Without config.php nobody knows who has to read the file');
        } catch (SecretKeyException) {
            static::assertSame([], glob($this->directory . '/{,.}*.php', \GLOB_BRACE));
        }
        $this->expectException(SecretKeyException::class);
        (new SecretKeyFile($this->directory, 'testing', $this->directory . '/missing/key.php'))->write(SecretKeyRing::create(SecretKey::generate()));
    }

    public function testTheFileIsNextToASharedConfiguration(): void
    {
        mkdir($this->directory . '/shared');
        rename($this->directory . '/config.php', $this->directory . '/shared/config.php');
        if (!@symlink($this->directory . '/shared/config.php', $this->directory . '/config.php')) {
            static::markTestSkipped('No links on this system.');
        }
        $this->file()->write(SecretKeyRing::create(SecretKey::generate()));

        static::assertFileExists($this->directory . '/shared/config_secrets.php');
        static::assertSame(SecretKeyFile::OK, $this->file()->state());
    }

    #[TestWith([''])]
    #[TestWith(['<?php return [];'])]
    #[TestWith(["<?php exit; ?>\n{\"current\":\"x\",\"keys\":{}}"])]
    #[TestWith(["<?php exit; ?>\n{\"current\":\"x\",\"keys\":{\"x\":\"y\"}}"])]
    public function testADamagedFileIsNoticedAndKept(string $content): void
    {
        file_put_contents($this->directory . '/config_secrets.php', $content);
        $keys = new SecretKeys([], $this->file());

        static::assertSame([SecretKeys::PROBLEM_INVALID, null, null], [$keys->problem(), $keys->source(), $keys->current()]);
        static::assertSame($content, file_get_contents($this->directory . '/config_secrets.php'));
    }

    public function testKeysAreChangedInSteps(): void
    {
        $first = SecretKey::generate();
        $second = SecretKey::generate();
        $ring = SecretKeyRing::create($first)->withNext($second);
        static::assertSame([$first->id, $second->id], [$ring->current, $ring->next]);
        $ring = $ring->changed(SecretKey::generate());
        static::assertSame([$second->id, null, 2], [$ring->current, $ring->next, \count($ring->keys)]);
        $third = SecretKey::generate();
        static::assertSame($third->id, $ring->changed($third)->current);
        static::assertCount(1, $ring->withoutOldKeys()->keys);
        static::assertFalse(SecretKeyRing::fromArray($ring->withUse(false)->toArray())?->use);
    }

    public function testKeysFromTheConfiguration(): void
    {
        $key = SecretKey::generate();
        $old = SecretKey::generate();
        $inFile = SecretKey::generate();
        $this->file()->write(SecretKeyRing::create($inFile));
        $keys = new SecretKeys(['enabled' => true, 'key' => $key->toText(), 'previous_keys' => [$old->toText()]], $this->file());

        static::assertSame([$key->id, SecretKeys::SOURCE_CONFIG, null], [$keys->current()?->id, $keys->source(), $keys->problem()]);
        static::assertSame([$old->id, $inFile->id, null], [$keys->find($old->id)?->id, $keys->find($inFile->id)?->id, $keys->find('000000000000')]);

        // A variable of the environment that is missing must not lead to a new key
        foreach (['', false, 'nonsense'] as $wrong) {
            $keys = new SecretKeys(['key' => $wrong], $this->file());
            static::assertSame([SecretKeys::PROBLEM_CONFIG, null], [$keys->problem(), $keys->current()]);
        }
        $off = new SecretKeys(['enabled' => false, 'key' => $key->toText()], $this->file());
        static::assertSame([false, null, $key->id], [$off->isEnabled(), $off->current(), $off->find($key->id)?->id], 'what is encrypted stays readable');
    }

    private function file(): SecretKeyFile
    {
        return new SecretKeyFile($this->directory . '/', 'testing');
    }
}
