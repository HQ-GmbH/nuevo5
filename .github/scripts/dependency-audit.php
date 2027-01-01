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
 * Checks all lock files of the repository for known vulnerabilities (composer audit, npm audit). Installs nothing. The
 * one place for this check: the CI, the weekly workflow and the build of a package (build/update/package.sh) use it.
 *
 *   php .github/scripts/dependency-audit.php [--report] [--evidence=<file>] [--wait=<seconds>]
 *   php .github/scripts/dependency-audit.php --bind=<evidence> <package.zip>...
 *
 *   --report     findings are only warnings (pull requests and pushes: a new advisory must not stop unrelated work)
 *   --evidence   writes the proof a package needs (build/update/AuditEvidence.php). An existing one of the same commit
 *                is renewed and keeps its packages.
 *   --wait       seconds before the second and third attempt if an advisory service does not answer, default 20
 *   --bind       adds the checksums of finished packages to a proof
 *
 * Exit codes: 0 nothing that blocks, 1 a finding or a wrong list of exceptions, 2 could not be checked (repeat it later).
 *
 * What blocks: every advisory for a Composer package, npm advisories of severity high and critical, and every npm
 * advisory for a package that is delivered (RUNTIME). Exceptions: .github/audit-exceptions.json, see SECURITY.md, 7.2.
 *
 * Without network (COMPOSER_DISABLE_NETWORK, npm_config_offline) NUEVO5_AUDIT_EVIDENCE can name a proof for the same
 * commit that is less than a day old.
 */

use Nuevo5\Build\AuditEvidence;

const EXCEPTIONS = '.github/audit-exceptions.json';
const EXCEPTION_DAYS = 30;
const ATTEMPTS = 3;
const TIME_LIMIT = 120;
const BLOCKING = ['high', 'critical'];
/**
 * Directories whose npm packages without "dev" end up in the shop
 */
const RUNTIME = ['admin-app', 'themes/Frontend/Responsive'];

require \dirname(__DIR__, 2) . '/build/update/AuditEvidence.php';

function stop(int $code, string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit($code);
}

/**
 * @param list<string> $command
 *
 * @return array{output: string, error: string, code: int}
 */
function run(array $command): array
{
    $errors = tmpfile();
    $process = $errors !== false ? proc_open($command, [['file', '/dev/null', 'r'], ['pipe', 'w'], $errors], $pipes) : false;
    if ($errors === false || !\is_resource($process)) {
        return ['output' => '', 'error' => 'cannot start ' . $command[0], 'code' => 127];
    }
    stream_set_blocking($pipes[1], false);
    $output = '';
    $deadline = microtime(true) + TIME_LIMIT;
    while (!feof($pipes[1])) {
        $read = [$pipes[1]];
        $none = null;
        stream_select($read, $none, $none, 1);
        $output .= (string) stream_get_contents($pipes[1]);
        if (microtime(true) > $deadline) {
            proc_terminate($process);
            fclose($pipes[1]);
            proc_close($process);

            return ['output' => '', 'error' => sprintf('no answer within %d seconds', TIME_LIMIT), 'code' => 124];
        }
    }
    fclose($pipes[1]);
    $code = proc_close($process);
    rewind($errors);

    return ['output' => $output, 'error' => trim((string) stream_get_contents($errors)), 'code' => $code];
}

/**
 * Output of a Git command that has to work.
 */
function git(string ...$arguments): string
{
    $result = run(['git', ...array_values($arguments)]);

    return $result['code'] === 0 ? trim($result['output']) : stop(2, 'git ' . $arguments[0] . ': ' . $result['error']);
}

/**
 * Runs an audit until it gives a complete answer. Its exit code does not tell findings from errors, only the answer does.
 *
 * @param list<string>                                     $command
 * @param Closure(array<mixed>): (list<array<mixed>>|null) $read    findings, null if the answer is not complete
 *
 * @return list<array<mixed>>|string findings or why there is no answer
 */
function audit(array $command, Closure $read, int $wait): array|string
{
    $problem = '';
    for ($attempt = 1; $attempt <= ATTEMPTS; ++$attempt) {
        if ($attempt > 1) {
            sleep($wait);
        }
        $result = run($command);
        $answer = json_decode($result['output'], true);
        $findings = \is_array($answer) ? $read($answer) : null;
        if ($findings !== null) {
            return $findings;
        }
        $summary = \is_array($answer) ? ($answer['error']['summary'] ?? $answer['message'] ?? null) : null;
        $problem = \is_string($summary) && $summary !== '' ? $summary : ($result['error'] !== '' ? $result['error'] : sprintf('no usable answer (exit code %d)', $result['code']));
    }

    return mb_strimwidth($problem, 0, 500, '…');
}

/**
 * @param array<mixed> $answer
 *
 * @return list<array{ids: list<string>, package: string, severity: string, title: string}>|null
 */
function composerFindings(array $answer): ?array
{
    if (!\is_array($answer['advisories'] ?? null) || ($answer['unreachable-repositories'] ?? []) !== []) {
        return null;
    }
    $findings = [];
    // Advisories that composer.json ignores count as well: exceptions have only one place
    foreach ([$answer['advisories'], $answer['ignored-advisories'] ?? []] as $packages) {
        foreach ($packages as $package => $advisories) {
            foreach ($advisories as $advisory) {
                $ids = [$advisory['advisoryId'] ?? null, $advisory['cve'] ?? null, ...array_column($advisory['sources'] ?? [], 'remoteId')];
                $findings[] = [
                    'ids' => array_values(array_unique(array_filter($ids, static fn (mixed $id): bool => \is_string($id) && $id !== ''))),
                    'package' => (string) $package,
                    'severity' => (string) ($advisory['severity'] ?? 'unknown'),
                    'title' => (string) ($advisory['title'] ?? ''),
                ];
            }
        }
    }

    return $findings;
}

/**
 * @param array<mixed> $answer
 *
 * @return list<array{ids: list<string>, package: string, severity: string, title: string}>|null
 */
function npmFindings(array $answer): ?array
{
    // No packages at all: npm did not look at the lock file
    if (isset($answer['error']) || !\is_array($answer['vulnerabilities'] ?? null) || (int) ($answer['metadata']['dependencies']['total'] ?? 0) < 1) {
        return null;
    }
    $findings = [];
    foreach ($answer['vulnerabilities'] as $vulnerability) {
        // A text names another package of this list, which has the advisory
        foreach (array_filter($vulnerability['via'] ?? [], is_array(...)) as $advisory) {
            $id = preg_match('/GHSA(?:-[a-z0-9]{4}){3}/i', (string) ($advisory['url'] ?? ''), $match) === 1 ? $match[0] : 'npm-' . ($advisory['source'] ?? 'unknown');
            $findings[$id . $advisory['name']] = ['ids' => [$id], 'package' => (string) $advisory['name'], 'severity' => (string) ($advisory['severity'] ?? 'unknown'), 'title' => (string) ($advisory['title'] ?? '')];
        }
    }

    return array_values($findings);
}

/**
 * @return array{0: list<array{id: string, package: string, expires: string}>, 1: list<string>} exceptions, problems
 */
function readExceptions(string $file, string $today): array
{
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!\is_array($data) || !\is_array($data['exceptions'] ?? null) || !array_is_list($data['exceptions'])) {
        return [[], [sprintf('%s is missing or not valid.', $file)]];
    }
    $exceptions = [];
    $problems = [];
    foreach ($data['exceptions'] as $index => $entry) {
        $entry = \is_array($entry) ? $entry : [];
        $name = sprintf('Exception %d (%s)', $index + 1, \is_string($entry['id'] ?? null) ? $entry['id'] : '?');
        foreach (['id', 'package', 'reason', 'approvedBy', 'added', 'expires'] as $field) {
            if (!\is_string($entry[$field] ?? null) || trim($entry[$field]) === '') {
                $problems[] = sprintf('%s: "%s" is missing.', $name, $field);
                continue 2;
            }
        }
        foreach (['added', 'expires'] as $field) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $entry[$field]);
            if ($date === false || $date->format('Y-m-d') !== $entry[$field]) {
                $problems[] = sprintf('%s: "%s" is no date like 2027-01-31.', $name, $field);
                continue 2;
            }
        }
        if (mb_strlen(trim($entry['reason'])) < 20) {
            $problems[] = $name . ': the reason must say why the shop is not at risk or what protects it.';
        } elseif ($entry['added'] > $today || $entry['expires'] > (new DateTimeImmutable($entry['added']))->modify('+' . EXCEPTION_DAYS . ' days')->format('Y-m-d')) {
            $problems[] = sprintf('%s: it may last at most %d days from "added", which is not in the future.', $name, EXCEPTION_DAYS);
        } elseif ($entry['expires'] < $today) {
            $problems[] = sprintf('%s: expired on %s. Remove the vulnerability or decide again.', $name, $entry['expires']);
        } else {
            $exceptions[] = ['id' => $entry['id'], 'package' => $entry['package'], 'expires' => $entry['expires']];
        }
    }

    return [$exceptions, $problems];
}

// "--name=value" with an empty value: as if it was not there
$options = [];
$files = [];
foreach (\array_slice($argv, 1) as $argument) {
    if (preg_match('/^--(report|evidence|wait|bind)(?:=(.*))?$/Ds', $argument, $match) === 1) {
        $options[$match[1]] = $match[2] ?? '';
    } elseif (str_starts_with($argument, '-')) {
        stop(2, 'Unknown option ' . $argument);
    } else {
        $files[] = $argument;
    }
}

if (($options['bind'] ?? '') !== '') {
    $evidence = is_file($options['bind']) ? (string) file_get_contents($options['bind']) : '';
    $problem = AuditEvidence::problem($evidence, new DateTimeImmutable(), null);
    if ($problem !== null || $files === []) {
        stop(1, 'The proof of the audit does not count: ' . ($problem ?? 'no package given'));
    }
    $packages = [];
    foreach ($files as $file) {
        $packages[basename($file)] = is_file($file) ? (string) hash_file('sha256', $file) : stop(1, 'Cannot read ' . $file);
    }
    exit(file_put_contents($options['bind'], AuditEvidence::withPackages($evidence, $packages)) !== false ? 0 : 1);
}

chdir(git('-C', \dirname(__DIR__), 'rev-parse', '--show-toplevel'));
$isReport = isset($options['report']);
$target = $options['evidence'] ?? '';
$wait = max(0, (int) ($options['wait'] ?? 20));
$commit = git('rev-parse', 'HEAD');
$now = new DateTimeImmutable();

$isOffline = static fn (string $name): bool => !\in_array(strtolower((string) getenv($name)), ['', '0', 'false'], true);
if ($isOffline('COMPOSER_DISABLE_NETWORK') || $isOffline('npm_config_offline')) {
    $file = (string) getenv('NUEVO5_AUDIT_EVIDENCE');
    $evidence = is_file($file) ? (string) file_get_contents($file) : '';
    $problem = $file === '' ? 'NUEVO5_AUDIT_EVIDENCE names none' : AuditEvidence::problem($evidence, $now, $commit);
    if ($problem !== null) {
        stop($isReport ? 0 : 2, 'NOT CHECKED: without network the audit needs a proof for this commit, but ' . $problem . ".\n"
            . 'Run "php .github/scripts/dependency-audit.php --evidence=<file>" with network and name the file.');
    }
    if ($target !== '' && file_put_contents($target, AuditEvidence::withPackages($evidence, [])) === false) {
        stop(2, 'Cannot write ' . $target);
    }
    echo 'Dependencies were checked before, proof: ', $file, PHP_EOL;
    exit(0);
}

$lockFiles = explode("\n", git('ls-files', '--', '*composer.lock', '*package-lock.json'));
if ($target !== '' && git('status', '--porcelain', '--', EXCEPTIONS, ...$lockFiles) !== '') {
    stop(2, 'Lock files or exceptions have local changes, a proof is only possible for a commit.');
}

[$exceptions, $problems] = readExceptions(EXCEPTIONS, gmdate('Y-m-d', $now->getTimestamp()));
$composer = getenv('COMPOSER_BIN') ?: 'composer';
$npm = getenv('NPM_BIN') ?: 'npm';
$unchecked = [];
$used = [];
$report = [];
foreach ($lockFiles as $lockFile) {
    $directory = \dirname($lockFile);
    if (basename($lockFile) === 'composer.lock') {
        $findings = audit([$composer, 'audit', '--locked', '--abandoned=report', '--format=json', '--no-interaction', '-d', $directory], composerFindings(...), $wait);
        $runtime = null;
    } else {
        $command = [$npm, 'audit', '--json', '--package-lock-only', '--no-offline', '--prefix', $directory];
        $findings = audit([...$command, '--include=dev'], npmFindings(...), $wait);
        $runtime = \is_array($findings) && $findings !== [] && \in_array($directory, RUNTIME, true) ? audit([...$command, '--omit=dev'], npmFindings(...), $wait) : [];
    }
    if (\is_string($findings) || \is_string($runtime)) {
        $unchecked[$lockFile] = \is_string($findings) ? $findings : (string) $runtime;
        $report[] = sprintf('- `%s`: NOT CHECKED', $lockFile);
        continue;
    }
    $report[] = sprintf('- `%s`: %s', $lockFile, $findings === [] ? 'nothing found' : \count($findings) . ' finding(s)');
    foreach ($findings as $finding) {
        $exception = null;
        foreach ($exceptions as $number => $candidate) {
            if (\in_array(strtolower($candidate['id']), array_map(strtolower(...), $finding['ids']), true) && $candidate['package'] === $finding['package']) {
                $exception = $candidate;
                $used[$number] = $candidate;
            }
        }
        $blocks = $runtime === null || \in_array($finding['severity'], BLOCKING, true) || \in_array([$finding['ids'], $finding['package']], array_map(static fn (array $other): array => [$other['ids'], $other['package']], $runtime), true);
        $line = sprintf('%s: %s, %s, %s: %s', $lockFile, $finding['package'], implode(' / ', $finding['ids']), $finding['severity'], $finding['title']);
        $report[] = sprintf('    - %s, %s, %s: %s (%s)', $finding['package'], implode(' / ', $finding['ids']), $finding['severity'], $finding['title'], $exception !== null ? 'exception until ' . $exception['expires'] : ($blocks ? 'blocks' : 'does not block'));
        if ($blocks && $exception === null) {
            $problems[] = $line;
        }
    }
}
// Only a complete check shows that nobody needs an exception any more
if ($unchecked === []) {
    foreach (array_diff_key($exceptions, $used) as $exception) {
        $problems[] = sprintf('The exception for %s (%s) is not needed any more, remove it.', $exception['id'], $exception['package']);
    }
}

echo implode(PHP_EOL, $report), PHP_EOL;
$summary = getenv('GITHUB_STEP_SUMMARY');
if (\is_string($summary) && $summary !== '') {
    file_put_contents($summary, "### Known vulnerabilities in dependencies\n\n" . implode("\n", $report) . "\n", FILE_APPEND);
}
$level = $isReport ? 'warning' : 'error';
foreach ($problems as $problem) {
    echo '::', $level, '::', str_replace(["\r", "\n"], ' ', $problem), PHP_EOL;
}
foreach ($unchecked as $lockFile => $reason) {
    echo '::', $level, '::NOT CHECKED: ', $lockFile, ': ', str_replace(["\r", "\n"], ' ', $reason), PHP_EOL;
}
if ($isReport) {
    exit(0);
}
if ($problems !== []) {
    stop(1, 'BLOCKED: remove these problems first, or decide on a limited exception (SECURITY.md, section 7.2).');
}
if ($unchecked !== []) {
    stop(2, sprintf('NOT CHECKED: the advisory service gave no answer after %d attempts. That is no finding; run the same command again later.', ATTEMPTS));
}
if ($target !== '') {
    $hashes = [];
    foreach ($lockFiles as $lockFile) {
        $hashes[$lockFile] = (string) hash_file('sha256', $lockFile);
    }
    $before = is_file($target) ? (string) file_get_contents($target) : '';
    $isSameCommit = (json_decode($before, true)['commit'] ?? null) === $commit;
    $evidence = AuditEvidence::withPackages(AuditEvidence::create($commit, $now, $hashes, array_values($used)), $isSameCommit ? AuditEvidence::packages($before) : []);
    if (file_put_contents($target, $evidence) === false) {
        stop(2, 'Cannot write ' . $target);
    }
}
echo 'No finding that blocks.', PHP_EOL;
