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

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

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
        $this->runTool(['sign', $package, $directory . '/description.json', $directory . '/first.json'], self::PASSPHRASE);
        $signed = $directory . '/update.json';
        $this->runTool(['verify', $signed, $package, $first]);
        $this->runTool(['verify', $signed, $package, $second], '', 1);

        $this->runTool(['add-signature', $signed, $directory . '/second.json'], self::PASSPHRASE);
        $this->runTool(['verify', $signed, $package, $first]);
        $this->runTool(['verify', $signed, $package, $second]);

        $this->runTool(['renew', $signed, $directory . '/first.json', '30'], 'wrong passphrase', 1);
        $this->runTool(['renew', $signed, $directory . '/first.json', '30'], self::PASSPHRASE);
        $this->runTool(['verify', $signed, $package, $first]);
        file_put_contents($package, 'x', FILE_APPEND);
        $this->runTool(['verify', $signed, $package, $first], '', 1);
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
        $this->runTool(['sign', $directory . '/package.zip', $directory . '/description.json', $directory . '/key.json'], self::PASSPHRASE, 1);
        static::assertFileDoesNotExist($directory . '/update.json');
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
