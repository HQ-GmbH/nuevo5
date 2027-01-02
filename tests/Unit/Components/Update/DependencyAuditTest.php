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
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

require_once __DIR__ . '/../../../../build/update/AuditEvidence.php';

/**
 * Check for known vulnerabilities before a package is built (.github/scripts/dependency-audit.php), in a repository of
 * its own and with programs that answer what the test wants. Nothing is asked in the network.
 */
class DependencyAuditTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    private const CLEAN = [
        'composer' => '{"advisories":[],"abandoned":{"old/package":null}}',
        'npm-dev' => '{"vulnerabilities":{},"metadata":{"dependencies":{"total":5}}}',
        'npm-runtime' => '{"vulnerabilities":{},"metadata":{"dependencies":{"total":5}}}',
    ];

    private const LOCK_FILES = ['composer.lock', 'admin-app/package-lock.json', 'themes/package-lock.json', 'themes/Frontend/Responsive/package-lock.json'];

    private const COMPOSER_FINDING = '{"advisories":{"acme/library":[{"advisoryId":"PKSA-aaaa-bbbb-cccc","packageName":"acme/library","title":"Fixture","cve":"CVE-2027-0001","severity":"low","sources":[{"name":"GitHub","remoteId":"GHSA-aaaa-bbbb-cccc"}]}]},"abandoned":[]}';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = (string) realpath(sys_get_temp_dir()) . '/n5-audit-' . bin2hex(random_bytes(6));
        $files = new Filesystem();
        foreach (['.github/scripts/dependency-audit.php', 'build/update/AuditEvidence.php', 'build/update/package.sh', 'build/update/release.json', 'engine/Nuevo5/Components/Update/Nuevo5Version.php'] as $file) {
            $files->copy(self::ROOT . '/' . $file, $this->directory . '/repository/' . $file);
        }
        foreach (self::LOCK_FILES as $file) {
            $files->dumpFile($this->directory . '/repository/' . $file, '{}');
        }
        $files->dumpFile($this->directory . '/repository/admin-app/.nvmrc', "24\n");
        $files->dumpFile($this->directory . '/earlier/autoload.php', '<?php');
        foreach (['composer', 'npm'] as $program) {
            $files->dumpFile($this->directory . '/bin/' . $program, '#!' . PHP_BINARY . "\n" . '<?php
                $name = ' . var_export($program, true) . ';
                $name .= $name === "npm" ? (in_array("--omit=dev", $argv, true) ? "-runtime" : "-dev") : "";
                file_put_contents(dirname(__DIR__) . "/calls", $name . "\n", FILE_APPEND);
                $file = dirname(__DIR__) . "/answers/" . $name;
                if (is_file($file . ".once")) {
                    echo file_get_contents($file . ".once");
                    unlink($file . ".once");
                    exit(1);
                }
                echo file_get_contents($file);
                exit(1);');
            $files->chmod($this->directory . '/bin/' . $program, 0755);
        }
        $files->dumpFile($this->directory . '/bin/node', "#!/bin/sh\necho v24.1.0\n");
        $files->chmod($this->directory . '/bin/node', 0755);
        $this->answer(self::CLEAN);
        $this->git('init', '-q');
        $this->except([]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testNothingFound(): void
    {
        $output = $this->audit(0);
        foreach (self::LOCK_FILES as $file) {
            static::assertStringContainsString('`' . $file . '`: nothing found', $output);
        }
    }

    public function testWhatStopsAPackage(): void
    {
        $this->answer(['composer' => self::COMPOSER_FINDING]);
        static::assertStringContainsString('::error::composer.lock: acme/library, PKSA-aaaa-bbbb-cccc / CVE-2027-0001 / GHSA-aaaa-bbbb-cccc', $this->audit(1), 'every severity');
        static::assertStringContainsString('::warning::composer.lock: acme/library', $this->audit(0, ['--report']));

        $this->answer(['composer' => '{"advisories":[],"ignored-advisories":' . json_encode(json_decode(self::COMPOSER_FINDING, true)['advisories']) . '}'] + self::CLEAN);
        $this->audit(1);

        $this->answer(['npm-dev' => $this->npmFinding('moderate')] + self::CLEAN);
        static::assertStringContainsString('(does not block)', $this->audit(0));
        $this->answer(['npm-dev' => $this->npmFinding('high')] + self::CLEAN);
        $this->audit(1);
        $this->answer(['npm-dev' => $this->npmFinding('low'), 'npm-runtime' => $this->npmFinding('low')] + self::CLEAN);
        $output = $this->audit(1);
        static::assertSame(2, substr_count($output, '::error::'), 'the tools in themes/ are not delivered');
        static::assertStringContainsString('::error::admin-app/package-lock.json: acme-tool', $output);
        static::assertStringContainsString('::error::themes/Frontend/Responsive/package-lock.json: acme-tool', $output);
    }

    public function testExceptions(): void
    {
        $this->answer(['composer' => self::COMPOSER_FINDING]);
        $valid = ['id' => 'GHSA-aaaa-bbbb-cccc', 'package' => 'acme/library', 'reason' => 'The shop never calls this function.', 'approvedBy' => 'hqgmbh', 'added' => gmdate('Y-m-d'), 'expires' => gmdate('Y-m-d', time() + 30 * 86400)];
        foreach (['GHSA-aaaa-bbbb-cccc', 'CVE-2027-0001', 'PKSA-aaaa-bbbb-cccc'] as $id) {
            $this->except([['id' => $id] + $valid]);
            static::assertStringContainsString('exception until ' . $valid['expires'], $this->audit(0));
        }
        foreach ([
            'at most 30 days' => ['expires' => gmdate('Y-m-d', time() + 32 * 86400)],
            'expired on' => ['added' => gmdate('Y-m-d', time() - 20 * 86400), 'expires' => gmdate('Y-m-d', time() - 2 * 86400)],
            'not in the future' => ['added' => gmdate('Y-m-d', time() + 3 * 86400)],
            'is no date' => ['expires' => '31.01.2027'],
            'the reason must say' => ['reason' => 'later'],
            '"approvedBy" is missing' => ['approvedBy' => ' '],
            'is not needed any more' => ['package' => 'acme/other'],
        ] as $message => $change) {
            $this->except([array_merge($valid, $change)]);
            $output = $this->audit(1);
            static::assertStringContainsString($message, $output);
            static::assertStringContainsString('::error::composer.lock: acme/library', $output);
        }
        $this->except([$valid]);
        $this->answer(self::CLEAN);
        static::assertStringContainsString('is not needed any more', $this->audit(1));
        file_put_contents($this->directory . '/repository/.github/audit-exceptions.json', '{');
        $this->audit(1);
    }

    public function testServiceWithoutAnAnswer(): void
    {
        foreach ([
            'npm-dev' => '{"error":{"code":"ENOTFOUND","summary":"registry not reachable"}}',
            'npm-runtime' => 'no json',
            'composer' => '{"advisories":[],"unreachable-repositories":["https://repo.example"]}',
        ] as $program => $answer) {
            if ($program === 'npm-runtime') {
                $this->answer(['npm-dev' => $this->npmFinding('low')] + self::CLEAN);
            } else {
                $this->answer(self::CLEAN);
            }
            // Once: the next attempt helps
            file_put_contents($this->directory . '/answers/' . $program . '.once', $answer);
            $this->audit(0);

            $this->answer([$program => $answer]);
            @unlink($this->directory . '/calls');
            $output = $this->audit(2);
            static::assertStringContainsString('::error::NOT CHECKED', $output);
            static::assertStringContainsString('run the same command again later', $output);
            static::assertStringNotContainsString('BLOCKED', $output);
            static::assertStringContainsString('::warning::NOT CHECKED', $this->audit(0, ['--report']));
        }
        static::assertSame(3 * 2, substr_count((string) file_get_contents($this->directory . '/calls'), 'composer'), 'three attempts in both runs');

        // npm without packages has not looked at the lock file
        $this->answer(['npm-dev' => '{"vulnerabilities":{},"metadata":{"dependencies":{"total":0}}}'] + self::CLEAN);
        $this->audit(2);
    }

    public function testProofForAPackage(): void
    {
        $proof = $this->directory . '/nuevo5-1.0.0-beta.1.audit.json';
        $packages = [$this->directory . '/nuevo5-1.0.0-beta.1.zip', $this->directory . '/nuevo5-1.0.0-beta.1-installation.zip'];
        foreach ($packages as $package) {
            file_put_contents($package, basename($package));
            static::assertSame($proof, AuditEvidence::file($package));
        }
        $this->audit(0, ['--evidence=' . $proof]);
        $commit = $this->git('rev-parse', 'HEAD');
        $now = new DateTimeImmutable();
        static::assertSame('it belongs to another package', AuditEvidence::problem($this->read($proof), $now, $commit, $packages[0]));
        $this->audit(0, ['--bind=' . $proof, ...$packages]);
        foreach ($packages as $package) {
            static::assertNull(AuditEvidence::problem($this->read($proof), $now, $commit, $package));
        }
        static::assertStringContainsString('at most 24 hours', (string) AuditEvidence::problem($this->read($proof), $now->modify('+25 hours'), $commit));
        static::assertStringContainsString('commit', (string) AuditEvidence::problem($this->read($proof), $now, str_repeat('0', 40)));
        static::assertNotNull(AuditEvidence::problem('{}', $now, null));
        static::assertNotNull(AuditEvidence::problem('<html>', $now, null));

        // Renewed for the same commit: the packages stay. A finding leaves the old proof as it was.
        file_put_contents($proof, str_replace(substr($this->read($proof), (int) strpos($this->read($proof), '"checkedAt": "') + 14, 10), '2026-12-01', $this->read($proof)));
        $old = $this->read($proof);
        static::assertNotNull(AuditEvidence::problem($old, $now, $commit, $packages[0]));
        $this->answer(['composer' => self::COMPOSER_FINDING]);
        $this->audit(1, ['--evidence=' . $proof]);
        static::assertSame($old, $this->read($proof));
        $this->answer(self::CLEAN);
        $this->audit(0, ['--evidence=' . $proof]);
        static::assertNull(AuditEvidence::problem($this->read($proof), $now, $commit, $packages[0]));

        // Local changes: the proof would not belong to the commit
        file_put_contents($this->directory . '/repository/composer.lock', '{"changed":true}');
        $this->audit(2, ['--evidence=' . $proof]);
    }

    public function testWithoutNetworkOnlyWithAProofOfTheSameCommit(): void
    {
        $proof = $this->directory . '/proof.json';
        $new = $this->directory . '/new.json';
        $this->audit(0, ['--evidence=' . $proof]);
        unlink($this->directory . '/calls');
        foreach ([['COMPOSER_DISABLE_NETWORK' => '1'], ['npm_config_offline' => 'true']] as $offline) {
            static::assertStringContainsString('NOT CHECKED', $this->audit(2, [], $offline));
            $this->audit(0, ['--evidence=' . $new], $offline + ['NUEVO5_AUDIT_EVIDENCE' => $proof]);
            static::assertSame($this->read($proof), $this->read($new));
        }
        $this->git('commit', '-q', '--allow-empty', '-m', 'next');
        static::assertStringContainsString('it belongs to commit', $this->audit(2, [], ['COMPOSER_DISABLE_NETWORK' => '1', 'NUEVO5_AUDIT_EVIDENCE' => $proof]));
        static::assertFileDoesNotExist($this->directory . '/calls', 'nothing was asked');
    }

    /**
     * build/update/package.sh ends before it builds anything.
     */
    public function testNoPackageIsBuiltWithAFinding(): void
    {
        $this->answer(['composer' => self::COMPOSER_FINDING]);
        $version = json_decode((string) file_get_contents(self::ROOT . '/build/update/release.json'), true)['version'];
        $process = new Process(
            ['bash', $this->directory . '/repository/build/update/package.sh', $version, $this->directory . '/earlier', $this->directory . '/out'],
            null,
            $this->environment() + ['PHP_BIN' => PHP_BINARY, 'PATH' => $this->directory . '/bin:' . getenv('PATH'), 'NUEVO5_TRIAL_BUILD' => false]
        );
        $process->run();
        $output = $process->getOutput() . $process->getErrorOutput();

        static::assertSame(1, $process->getExitCode(), $output);
        static::assertStringContainsString('BLOCKED', $output);
        static::assertSame(['.', '..'], scandir($this->directory . '/out'));
    }

    private function npmFinding(string $severity): string
    {
        return json_encode([
            'vulnerabilities' => [
                'acme-tool' => ['name' => 'acme-tool', 'severity' => $severity, 'via' => [['source' => 1, 'name' => 'acme-tool', 'title' => 'Fixture', 'url' => 'https://github.com/advisories/GHSA-dddd-eeee-ffff', 'severity' => $severity]]],
                'acme-parent' => ['name' => 'acme-parent', 'severity' => $severity, 'via' => ['acme-tool']],
            ],
            'metadata' => ['dependencies' => ['total' => 5]],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string> $answers by program; the others stay
     */
    private function answer(array $answers): void
    {
        foreach ($answers as $program => $answer) {
            (new Filesystem())->dumpFile($this->directory . '/answers/' . $program, $answer);
        }
    }

    /**
     * @param list<array<string, string>> $exceptions
     */
    private function except(array $exceptions): void
    {
        file_put_contents($this->directory . '/repository/.github/audit-exceptions.json', json_encode(['exceptions' => $exceptions], JSON_THROW_ON_ERROR));
        $this->git('add', '.');
        $this->git('commit', '-q', '--allow-empty', '-m', 'state');
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($file);
    }

    private function git(string ...$arguments): string
    {
        $process = new Process(['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false', ...array_values($arguments)], $this->directory . '/repository');
        $process->mustRun();

        return trim($process->getOutput());
    }

    /**
     * @return array<string, string|false>
     */
    private function environment(): array
    {
        return [
            'COMPOSER_BIN' => $this->directory . '/bin/composer', 'NPM_BIN' => $this->directory . '/bin/npm',
            'COMPOSER_DISABLE_NETWORK' => false, 'npm_config_offline' => false, 'NUEVO5_AUDIT_EVIDENCE' => false, 'GITHUB_STEP_SUMMARY' => false,
        ];
    }

    /**
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     */
    private function audit(int $exitCode, array $arguments = [], array $environment = []): string
    {
        $process = new Process([PHP_BINARY, $this->directory . '/repository/.github/scripts/dependency-audit.php', '--wait=0', ...$arguments], null, $environment + $this->environment());
        $process->run();
        $output = $process->getOutput() . $process->getErrorOutput();
        static::assertSame($exitCode, $process->getExitCode(), $output);

        return $output;
    }
}
