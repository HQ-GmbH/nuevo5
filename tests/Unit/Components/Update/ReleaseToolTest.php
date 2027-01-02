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
use Nuevo5\Components\Update\UpdateManifest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

require_once __DIR__ . '/../../../../build/update/AuditEvidence.php';

/**
 * Tool of the release (build/update/update.php): what it describes, a shop accepts.
 */
class ReleaseToolTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    private const SYSTEM = 'engine/Shopware/Components/Check/Data/System.xml';

    private const THEME = 'themes/Frontend/Responsive/';

    private UpdateWorld $world;

    private string $package;

    protected function setUp(): void
    {
        $this->world = new UpdateWorld();
        $this->package = $this->world->root . '/nuevo5-1.2.0.zip';
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testDescribesAndVerifiesAPackage(): void
    {
        $this->pack();
        $this->describe(1);
        static::assertFileDoesNotExist($this->world->root . '/update.json', 'without the proof of the vulnerability check');
        $this->addAudit($this->package, '-25 hours');
        $this->describe(1);
        $this->addAudit($this->package);
        $this->describe();
        $checksums = $this->world->root . '/nuevo5-1.2.0.sha256';
        static::assertFileDoesNotExist($checksums, 'package.sh writes it');
        $file = $this->world->root . '/update.json';
        $other = str_repeat('b', 64) . "  nuevo5-1.2.0.zip\n";
        foreach ([$other . str_repeat('a', 64) . "  update.json\n", $other] as $content) {
            file_put_contents($checksums, $content);
            $this->describe();
            static::assertSame($other . hash_file('sha256', $file) . "  update.json\n", file_get_contents($checksums));
        }

        $manifest = UpdateManifest::fromJson((string) file_get_contents($file));
        static::assertSame(
            ['1.2.0', 'nuevo5-1.2.0.zip', filesize($this->package), hash_file('sha256', $this->package), '1.0.0', true, 'Neu'],
            [$manifest->version, $manifest->package, $manifest->size, $manifest->sha256, $manifest->minimumVersion, $manifest->security, $manifest->notes['de']]
        );
        static::assertSame(['8.3.0', '8.0', '10.6'], [$manifest->minimumPhp, $manifest->minimumMysql, $manifest->minimumMariadb], 'from the system check of the package');
        static::assertEqualsWithDelta(time(), $manifest->released->getTimestamp(), 60);

        $this->runTool(['verify', $file, $this->package]);
        file_put_contents($this->package, 'x', FILE_APPEND);
        $this->runTool(['verify', $file, $this->package], 1);
    }

    public function testRefusesAPackageOfAnotherVersion(): void
    {
        $this->pack(UpdateWorld::files('1.1.0'));
        $this->addAudit($this->package);
        $this->describe(1);
        static::assertFileDoesNotExist($this->world->root . '/update.json');
    }

    public function testRefusesAPackageWithoutFreshCopiesOfTheThemeScripts(): void
    {
        $files = UpdateWorld::files() + [
            self::THEME . 'Theme.php' => "<?php ['src/js/a.js', 'vendors/js/b.min.js'];",
            self::THEME . 'frontend/_public/src/js/a.js' => 'a();',
        ];
        $copy = json_encode(['format' => 1, 'files' => ['src/js/a.js' => ['source' => hash('sha256', 'a();'), 'minified' => hash('sha256', 'a()'), 'code' => 'a()']]]);
        foreach ([[[], 1], [[self::THEME . 'javascript.min.json' => $copy, self::THEME . 'frontend/_public/src/js/a.js' => 'b();'], 1], [[self::THEME . 'javascript.min.json' => $copy], 0]] as [$change, $exitCode]) {
            $this->pack(array_merge($files, $change));
            $this->addAudit($this->package);
            $this->describe($exitCode);
        }
        static::assertFileExists($this->world->root . '/update.json');
    }

    /**
     * What the build takes from the repository for the next release.
     */
    public function testTheNotesOfTheNextReleaseAreComplete(): void
    {
        $release = json_decode((string) file_get_contents(self::ROOT . '/build/update/release.json'), true, 8, JSON_THROW_ON_ERROR);
        $manifest = UpdateManifest::fromJson(UpdateWorld::manifest('package', $release));
        static::assertNotSame('', trim($manifest->notes['de']));
        static::assertNotSame('', trim($manifest->notes['en']));
        static::assertTrue(version_compare($manifest->minimumVersion, $manifest->version, '<='));
    }

    /**
     * @param array<string, string>|null $files
     */
    private function pack(?array $files = null): void
    {
        file_put_contents($this->package, $this->world->zip(($files ?? UpdateWorld::files()) + [self::SYSTEM => (string) file_get_contents(self::ROOT . '/' . self::SYSTEM)]));
    }

    private function describe(int $exitCode = 0): void
    {
        $release = $this->world->root . '/release.json';
        file_put_contents($release, json_encode(['version' => '1.2.0', 'minimumVersion' => '1.0.0', 'security' => true, 'notes' => ['de' => 'Neu', 'en' => 'New']]));
        $this->runTool(['describe', $this->package, $release], $exitCode);
    }

    private function addAudit(string $package, string $time = 'now'): void
    {
        $evidence = AuditEvidence::create(str_repeat('a', 40), new DateTimeImmutable($time), [], []);
        file_put_contents(AuditEvidence::file($package), AuditEvidence::withPackages($evidence, [basename($package) => (string) hash_file('sha256', $package)]));
    }

    /**
     * @param list<string> $arguments
     */
    private function runTool(array $arguments, int $exitCode = 0): void
    {
        $process = new Process([PHP_BINARY, self::ROOT . '/build/update/update.php', ...$arguments]);
        $process->run();
        static::assertSame($exitCode, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
    }
}
