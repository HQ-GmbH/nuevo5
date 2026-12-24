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

namespace Shopware\Tests\Parallel;

use DOMDocument;
use DOMElement;
use DOMXPath;
use FilesystemIterator;
use InvalidArgumentException;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Runs a PHPUnit configuration in several parts at the same time. Every part has its own copy of the installed shop
 * (files and database) and its own temporary directory, so tests that change data, caches or media cannot disturb the
 * other parts. Whole test files are distributed by their known running times (tests/phpunit-parallel.json); the order
 * of the configuration stays.
 *
 * The result is only OK if every part reached its end without failures and if all parts together ran exactly the
 * tests that PHPUnit lists for the whole suite.
 */
final class SuiteRunner
{
    private const TIMES_FILE = 'tests/phpunit-parallel.json';

    /**
     * Files that take less time are not kept in the times file; they and new files count DEFAULT_TIME.
     */
    private const SHORT = 0.5;
    private const DEFAULT_TIME = 0.1;

    private const PART_CONFIG = 'tests/phpunit-part.xml';

    /**
     * @var list<string>
     */
    private array $databases = [];

    /**
     * @var array<int, resource>
     */
    private array $processes = [];

    private readonly float $started;

    /**
     * @var array<string, mixed>
     */
    private readonly array $db;

    /**
     * @param list<string> $php
     * @param list<string> $arguments
     */
    private function __construct(
        private readonly string $root,
        private readonly string $work,
        private readonly int $parts,
        private readonly string $config,
        private readonly array $php,
        private readonly array $arguments
    ) {
        $this->started = microtime(true);
        $config = is_file($root . '/config.php') ? require $root . '/config.php' : null;
        if (!\is_array($config) || !isset($config['db']['dbname'])) {
            throw new RuntimeException('config.php fehlt: Die Tests brauchen einen installierten Shop.');
        }
        $this->db = $config['db'];
    }

    /**
     * @param list<string> $argv
     */
    public static function main(string $root, array $argv): int
    {
        $separator = array_search('--', $argv, true);
        $arguments = $separator === false ? [] : \array_slice($argv, $separator + 1);
        $options = ['parts' => '3', 'config' => 'tests/phpunit.xml.dist', 'php' => \PHP_BINARY, 'work' => '', 'keep' => '', 'write-times' => ''];
        foreach ($separator === false ? $argv : \array_slice($argv, 0, $separator) as $option) {
            if (preg_match('/^--(parts|config|php|work)=(.+)$/', $option, $match) === 1) {
                $options[$match[1]] = $match[2];
            } elseif ($option === '--keep' || $option === '--write-times') {
                $options[substr($option, 2)] = '1';
            } else {
                throw new InvalidArgumentException('Unbekannte Option: ' . $option);
            }
        }

        $work = $options['work'] !== '' ? $options['work'] : sys_get_temp_dir() . '/nuevo5-tests-' . bin2hex(random_bytes(4));
        if (!mkdir($work, 0700)) {
            throw new RuntimeException('Ordner für die Teile nicht angelegt: ' . $work);
        }
        $work = (string) realpath($work);
        // One of the terminating signals must not leave processes, databases or copies behind
        if (\function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            foreach ([\SIGINT, \SIGTERM, \SIGHUP] as $signal) {
                pcntl_signal($signal, static function () use ($signal): never {
                    throw new RuntimeException('Abgebrochen durch Signal ' . $signal);
                });
            }
        }

        $runner = null;
        try {
            $php = preg_split('/\s+/', trim($options['php'])) ?: [];
            $runner = new self($root, $work, max(1, (int) $options['parts']), $options['config'], $php, $arguments);

            return $runner->run($options['write-times'] !== '');
        } catch (RuntimeException $exception) {
            echo \PHP_EOL, 'FEHLER: ', $exception->getMessage(), \PHP_EOL;

            return 2;
        } finally {
            $runner?->cleanUp($options['keep'] !== '');
            if ($options['keep'] === '') {
                self::command(['rm', '-rf', $work]);
            }
        }
    }

    /**
     * Cuts the list of files into consecutive blocks of about the same time. Consecutive on purpose: every file keeps
     * the predecessors it has in a run of the whole suite, and a new file moves only the cuts, not all other files.
     *
     * @param list<string>         $files
     * @param array<string, float> $times    seconds by file
     * @param list<list<string>>   $together files that have to run in the same part; they follow the first one
     *
     * @return list<list<string>>
     */
    public static function distribute(array $files, int $parts, array $times, array $together = []): array
    {
        $first = [];
        foreach ($together as $group) {
            $group = array_values(array_intersect($files, $group));
            foreach ($group as $file) {
                $first[$file] = $group[0];
            }
        }

        $total = array_sum(array_map(static fn (string $file): float => $times[$file] ?? self::DEFAULT_TIME, $files));
        $partOf = [];
        $before = 0.0;
        foreach ($files as $file) {
            $time = $times[$file] ?? self::DEFAULT_TIME;
            // The part in which the middle of the file lies
            $partOf[$file] = $partOf[$first[$file] ?? ''] ?? min($parts - 1, (int) floor(($before + $time / 2) / $total * $parts));
            $before += $time;
        }

        $selected = [];
        for ($part = 0; $part < $parts; ++$part) {
            $selected[] = array_values(array_filter($files, static fn (string $file): bool => $partOf[$file] === $part));
        }

        return array_values(array_filter($selected));
    }

    /**
     * All test files of the default test suite, whether PHPUnit finds tests in them or not.
     *
     * @return list<string> paths relative to the root
     */
    public static function configuredFiles(string $root, string $config): array
    {
        $document = new DOMDocument();
        if (!$document->load($root . '/' . $config)) {
            throw new RuntimeException('Konfiguration nicht lesbar: ' . $config);
        }
        $default = $document->documentElement?->getAttribute('defaultTestSuite') ?? '';
        $base = realpath(\dirname($root . '/' . $config)) . '/';
        $start = \strlen((string) realpath($root)) + 1;

        $files = [];
        foreach ($document->getElementsByTagName('testsuite') as $suite) {
            if ($default !== '' && $suite->getAttribute('name') !== $default) {
                continue;
            }
            $excluded = [];
            foreach ($suite->getElementsByTagName('exclude') as $element) {
                $excluded[] = (string) realpath($base . trim($element->textContent));
            }
            foreach ($suite->getElementsByTagName('directory') as $element) {
                $suffix = $element->getAttribute('suffix') ?: 'Test.php';
                $directory = $base . trim($element->textContent);
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string) realpath($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                    \assert($file instanceof SplFileInfo);
                    $path = $file->getPathname();
                    $isExcluded = array_filter($excluded, static fn (string $exclude): bool => $path === $exclude || str_starts_with($path, $exclude . '/'));
                    if (str_ends_with($path, $suffix) && $isExcluded === []) {
                        $files[substr($path, $start)] = true;
                    }
                }
            }
            foreach ($suite->getElementsByTagName('file') as $element) {
                $files[substr((string) realpath($base . trim($element->textContent)), $start)] = true;
            }
        }
        $files = array_keys($files);
        sort($files);

        return $files;
    }

    /**
     * @param list<string> $expected tests of the whole suite
     * @param list<string> $executed tests of all parts
     *
     * @return list<string> messages, empty if every test ran exactly once
     */
    public static function compare(array $expected, array $executed): array
    {
        $messages = [];
        $expected = array_count_values($expected);
        $executed = array_count_values($executed);
        foreach ($expected as $test => $count) {
            $real = $executed[$test] ?? 0;
            if ($real < $count) {
                $messages[] = 'Nicht gelaufen: ' . $test;
            } elseif ($real > $count) {
                $messages[] = 'Mehrfach gelaufen: ' . $test;
            }
        }
        foreach (array_diff_key($executed, $expected) as $test => $count) {
            $messages[] = 'Nicht in der Liste der Testsuite: ' . $test;
        }

        return $messages;
    }

    /**
     * Reads the file of {@see ResultRecorder}.
     *
     * @return array{tests: list<array{test: string, status: string, assertions: int, seconds: float}>, complete: bool, running: ?string}
     */
    public static function readResults(string $file): array
    {
        $result = ['tests' => [], 'complete' => false, 'running' => null];
        foreach (is_file($file) ? (file($file, \FILE_IGNORE_NEW_LINES) ?: []) : [] as $line) {
            $entry = json_decode($line, true);
            if (isset($entry['start'])) {
                $result['running'] = $entry['start'];
            } elseif (isset($entry['test'])) {
                $result['tests'][] = $entry;
                $result['running'] = null;
            } elseif (isset($entry['end'])) {
                $result['complete'] = true;
            }
        }

        return $result;
    }

    /**
     * Adds up the result lines of PHPUnit ("Tests: 3, Assertions: 5, Skipped: 1." or "OK (3 tests, 5 assertions)").
     *
     * @param list<string> $outputs
     *
     * @return array<string, int>
     */
    public static function totals(array $outputs): array
    {
        $totals = ['Tests' => 0, 'Assertions' => 0];
        foreach ($outputs as $output) {
            if (preg_match('/^OK \((\d+) tests?, (\d+) assertions?\)$/m', $output, $match) === 1) {
                $totals['Tests'] += (int) $match[1];
                $totals['Assertions'] += (int) $match[2];
            } elseif (preg_match('/^Tests: \d+, .*$/m', $output, $line) === 1) {
                preg_match_all('/([A-Z][A-Za-z ]+): (\d+)/', $line[0], $matches, \PREG_SET_ORDER);
                foreach ($matches as $match) {
                    $totals[$match[1]] = ($totals[$match[1]] ?? 0) + (int) $match[2];
                }
            }
        }

        return $totals;
    }

    private function run(bool $writeTimes): int
    {
        $this->prepare();
        $this->log(sprintf('%d Kopien des Shops angelegt', $this->parts));

        [$expected, $files] = $this->listTests();
        $plan = self::readPlan($this->root . '/' . self::TIMES_FILE);
        $distribution = self::distribute($files, $this->parts, $plan['times'], $plan['together']);
        $this->log(sprintf('%d Tests in %d Dateien, verteilt auf %d Teile', \count($expected), \count($files), \count($distribution)));
        // The list leaves out files in which PHPUnit finds no test (excluded groups, but also a wrong class name). The
        // last part loads them, so that PHPUnit reports them and fails as in a run of the whole suite.
        $unlisted = array_values(array_diff(self::configuredFiles($this->root, $this->config), $files));

        $ended = [];
        foreach ($distribution as $index => $selected) {
            $part = $index + 1;
            $this->writeConfiguration($part, $part === \count($distribution) ? [...$selected, ...$unlisted] : $selected);
            $this->processes[$part] = $this->start($part, [
                ...$this->php, 'tests/phpunit.php', '--config', self::PART_CONFIG, '--colors=never', ...$this->arguments,
            ], $this->logFile($part));
        }
        while ($this->processes !== []) {
            usleep(200000);
            foreach ($this->processes as $part => $process) {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    // Killed by a signal (e.g. out of memory): shown like in a shell
                    $ended[$part] = $status['signaled'] ? 128 + $status['termsig'] : $status['exitcode'];
                    proc_close($process);
                    unset($this->processes[$part]);
                    $this->log(sprintf('Teil %d beendet, Exit-Code %d', $part, $ended[$part]));
                }
            }
        }

        return $this->report($distribution, $ended, $expected, $writeTimes);
    }

    /**
     * @param list<list<string>> $distribution
     * @param array<int, int>    $ended
     * @param list<string>       $expected
     */
    private function report(array $distribution, array $ended, array $expected, bool $writeTimes): int
    {
        $problems = [];
        $outputs = [];
        $executed = [];
        $seconds = [];
        foreach (array_keys($distribution) as $index) {
            $part = $index + 1;
            $output = str_replace($this->directory($part), $this->root, (string) file_get_contents($this->logFile($part)));
            $results = self::readResults($this->work . '/results-' . $part);
            $outputs[] = $output;
            foreach ($results['tests'] as $test) {
                $executed[] = $test['test'];
                $class = (string) strstr($test['test'], '::', true);
                $seconds[$class] = ($seconds[$class] ?? 0) + $test['seconds'];
            }
            if (!$results['complete']) {
                $problems[] = sprintf('Teil %d endete ohne Ergebnis (Exit-Code %d)%s', $part, $ended[$part], $results['running'] === null ? '' : ', zuletzt lief ' . $results['running']);
            } elseif ($ended[$part] !== 0) {
                $problems[] = sprintf('Teil %d: Exit-Code %d', $part, $ended[$part]);
            } elseif (array_intersect(['error', 'failure'], array_column($results['tests'], 'status')) !== []) {
                // e.g. exit(0) in a shutdown function of a test
                $problems[] = sprintf('Teil %d: Exit-Code 0 trotz Fehlern', $part);
            }
            echo \PHP_EOL, sprintf('== Teil %d von %d (%d Dateien, %d s Testzeit)', $part, \count($distribution), \count($distribution[$index]), array_sum(array_column($results['tests'], 'seconds'))), \PHP_EOL;
            // Without the progress; the result lines are marked, so that only the common ones below start with "Tests:"/"OK"
            echo trim((string) preg_replace(['/^\S+\s+\d+ \/ \d+ \([ \d]+%\)\n/m', '/^(Tests: |OK)/m'], ['', 'Teil ' . $part . ': $1'], $output)), \PHP_EOL;
        }
        $this->collectErrorLog(\count($distribution));

        $differences = self::compare($expected, $executed);
        $totals = self::totals($outputs);
        if ($differences === [] && $totals['Tests'] !== \count($expected)) {
            $differences[] = sprintf('PHPUnit zählt %d Tests, die Testsuite hat %d', $totals['Tests'], \count($expected));
        }

        echo \PHP_EOL, '== Alle Teile zusammen', \PHP_EOL;
        foreach (\array_slice($differences, 0, 50) as $difference) {
            echo $difference, \PHP_EOL;
        }
        if ($differences !== []) {
            $problems[] = sprintf('%d Abweichungen von der Liste der Testsuite', \count($differences));
        }
        foreach ($problems as $problem) {
            echo getenv('GITHUB_ACTIONS') === 'true' ? '::error::' : 'FEHLER: ', $problem, \PHP_EOL;
        }
        echo $problems === [] ? 'Vollständig: jeder Test der Testsuite lief genau einmal.' : 'FAILURES!', \PHP_EOL;
        echo implode(', ', array_map(static fn (string $name, int $count): string => $name . ': ' . $count, array_keys($totals), $totals)), '.', \PHP_EOL;
        $this->log('Fertig');

        if ($writeTimes && $problems === []) {
            $this->writeTimes($seconds);
        }

        return $problems === [] ? 0 : 1;
    }

    private function prepare(): void
    {
        $credentials = $this->work . '/mysql.cnf';
        touch($credentials);
        chmod($credentials, 0600);
        $lines = ['[client]'];
        foreach (['user' => 'username', 'password' => 'password', 'host' => 'host', 'port' => 'port', 'socket' => 'unix_socket'] as $name => $key) {
            if ((string) ($this->db[$key] ?? '') !== '') {
                $lines[] = $name . '="' . addcslashes((string) $this->db[$key], '\\"') . '"';
            }
        }
        file_put_contents($credentials, implode("\n", $lines) . "\n");

        $connection = $this->connect();
        $charset = $connection->query('SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()');
        $charset = $charset === false ? false : $charset->fetch(PDO::FETCH_NUM);
        [$characterSet, $collation] = \is_array($charset) ? $charset : ['utf8mb4', 'utf8mb4_unicode_ci'];
        for ($part = 1; $part <= $this->parts; ++$part) {
            $name = $this->database($part);
            $connection->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $name));
            $connection->exec(sprintf('CREATE DATABASE `%s` DEFAULT CHARACTER SET %s COLLATE %s', $name, $characterSet, $collation));
            $this->databases[] = $name;
        }

        // mysqldump of MySQL 8 reads column statistics that MariaDB does not have
        $statistics = str_contains(self::command(['mysqldump', '--help']), 'column-statistics') ? '--column-statistics=0 ' : '';
        $dump = sprintf(
            'set -o pipefail; mysqldump --defaults-file=%s %s--no-tablespaces --skip-lock-tables --routines --triggers --skip-comments %s > %s',
            escapeshellarg($credentials),
            $statistics,
            escapeshellarg((string) $this->db['dbname']),
            escapeshellarg($this->work . '/dump.sql')
        );
        $jobs = ['dump' => $dump];
        for ($part = 1; $part <= $this->parts; ++$part) {
            mkdir($this->directory($part), 0700, true);
            mkdir($this->temporary($part), 0700);
            // Not needed by the tests or created by them: history, caches, tools of other checks, packages of the frontend builds.
            // Up to three tries: tar fails if a check that runs beside the tests creates or removes a file meanwhile.
            $jobs['copy ' . $part] = sprintf(
                "set -o pipefail; for try in 1 2 3; do tar -C %s --exclude=./.git --exclude='./var/cache/*/*' --exclude='./vendor-bin/*/vendor' --exclude=node_modules -cf - . | tar -C %s -xf - && exit 0; done; exit 1",
                escapeshellarg($this->root),
                escapeshellarg($this->directory($part))
            );
        }
        $this->together($jobs);

        $jobs = [];
        for ($part = 1; $part <= $this->parts; ++$part) {
            $jobs['import ' . $part] = sprintf('mysql --defaults-file=%s %s < %s', escapeshellarg($credentials), escapeshellarg($this->database($part)), escapeshellarg($this->work . '/dump.sql'));
            file_put_contents($this->directory($part) . '/config.php', sprintf(
                "<?php\n\$config = require %s;\n\$config['db']['dbname'] = %s;\n\nreturn \$config;\n",
                var_export($this->root . '/config.php', true),
                var_export($this->database($part), true)
            ));
            $errorLog = (string) \ini_get('error_log');
            file_put_contents($this->temporary($part) . '/part.ini', $errorLog === '' ? '' : sprintf("error_log=\"%s\"\n", $this->work . '/errors-' . $part . '.log'));
        }
        $this->together($jobs);
    }

    /**
     * Whole suite as PHPUnit lists it with the same options, from the copy of the first part.
     *
     * @return array{list<string>, list<string>} IDs of the tests; files in the order of the configuration
     */
    private function listTests(): array
    {
        $list = $this->work . '/tests.xml';
        $log = $this->work . '/list.log';
        $process = $this->start(1, [...$this->php, 'tests/phpunit.php', '--config', $this->config, '--list-tests-xml', $list, ...$this->arguments], $log);
        $exitCode = proc_close($process);
        $document = new DOMDocument();
        if ($exitCode !== 0 || !is_file($list) || !$document->load($list)) {
            throw new RuntimeException('PHPUnit konnte die Tests nicht auflisten:' . \PHP_EOL . file_get_contents($log));
        }
        // The parts start with an empty cache, like a run of the whole suite after the installation
        self::command(['bash', '-c', 'rm -rf ' . escapeshellarg($this->directory(1)) . '/var/cache/testing_*']);

        $tests = [];
        $files = [];
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('t', 'https://xml.phpunit.de/testSuite');
        if ($xpath->evaluate('count(//t:phpt)') > 0) {
            throw new RuntimeException('PHPT-Tests werden nicht unterstützt.');
        }
        foreach ($xpath->query('//t:testClass') ?: [] as $class) {
            \assert($class instanceof DOMElement);
            $files[substr($class->getAttribute('file'), \strlen($this->directory(1)) + 1)] = true;
            foreach ($xpath->query('t:testMethod', $class) ?: [] as $method) {
                \assert($method instanceof DOMElement);
                $tests[] = $method->getAttribute('id');
            }
        }
        if ($tests === []) {
            throw new RuntimeException('Die Auswahl enthält keine Tests.');
        }

        return [$tests, array_keys($files)];
    }

    /**
     * Configuration of the suite with the files of one part instead of the test suites.
     *
     * @param list<string> $files
     */
    private function writeConfiguration(int $part, array $files): void
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;
        $document->load($this->root . '/' . $this->config);
        $root = $document->documentElement;
        \assert($root instanceof DOMElement);
        $root->removeAttribute('defaultTestSuite');
        foreach (['testsuites', 'extensions'] as $name) {
            foreach (iterator_to_array($document->getElementsByTagName($name)) as $element) {
                if ($name === 'extensions') {
                    throw new RuntimeException('Eine Konfiguration mit eigenen Erweiterungen wird nicht unterstützt.');
                }
                $element->parentNode?->removeChild($element);
            }
        }
        $extensions = $document->createElement('extensions');
        $bootstrap = $document->createElement('bootstrap');
        $bootstrap->setAttribute('class', ResultRecorder::class);
        $extensions->appendChild($bootstrap);
        $suite = $document->createElement('testsuite');
        $suite->setAttribute('name', 'part' . $part);
        foreach ($files as $file) {
            $suite->appendChild($document->createElement('file', htmlspecialchars('../' . $file, \ENT_XML1)));
        }
        $suites = $document->createElement('testsuites');
        $suites->appendChild($suite);
        $root->insertBefore($suites, $root->firstChild);
        $root->insertBefore($extensions, $suites);
        $document->save($this->directory($part) . '/' . self::PART_CONFIG);
    }

    /**
     * @param list<string> $command
     *
     * @return resource
     */
    private function start(int $part, array $command, string $log)
    {
        $environment = [
            'TMPDIR' => $this->temporary($part),
            'NUEVO5_TEST_RESULTS' => $this->work . '/results-' . $part,
            // Empty entry: the directory of this PHP installation stays in use; applies to processes started by tests, too
            'PHP_INI_SCAN_DIR' => getenv('PHP_INI_SCAN_DIR') . ':' . $this->temporary($part),
        ] + getenv();
        $process = proc_open($command, [['file', '/dev/null', 'r'], ['file', $log, 'a'], ['file', $log, 'a']], $pipes, $this->directory($part), $environment);
        if (!\is_resource($process)) {
            throw new RuntimeException('Prozess nicht gestartet: ' . implode(' ', $command));
        }

        return $process;
    }

    /**
     * @param array<string, string> $jobs shell commands by name
     */
    private function together(array $jobs): void
    {
        $processes = [];
        foreach ($jobs as $name => $job) {
            $process = proc_open(['bash', '-c', $job], [['file', '/dev/null', 'r'], \STDOUT, \STDERR], $pipes);
            if (!\is_resource($process)) {
                throw new RuntimeException('Prozess nicht gestartet: ' . $name);
            }
            $processes[$name] = $process;
        }
        $failed = [];
        foreach ($processes as $name => $process) {
            if (proc_close($process) !== 0) {
                $failed[] = $name;
            }
        }
        if ($failed !== []) {
            throw new RuntimeException('Vorbereitung fehlgeschlagen: ' . implode(', ', $failed));
        }
    }

    /**
     * PHP error log of the parts: added to the common one with the paths of the shop, for the report on deprecations.
     */
    private function collectErrorLog(int $parts): void
    {
        $target = (string) \ini_get('error_log');
        for ($part = 1; $part <= $parts; ++$part) {
            $file = $this->work . '/errors-' . $part . '.log';
            $source = $target !== '' && is_file($file) ? fopen($file, 'rb') : false;
            while ($source !== false && ($line = fgets($source)) !== false) {
                file_put_contents($target, str_replace($this->directory($part), $this->root, $line), \FILE_APPEND);
            }
        }
    }

    /**
     * @param array<string, float> $seconds by class
     */
    private function writeTimes(array $seconds): void
    {
        $times = [];
        $document = new DOMDocument();
        $document->load($this->work . '/tests.xml');
        foreach ($document->getElementsByTagName('testClass') as $class) {
            $file = substr($class->getAttribute('file'), \strlen($this->directory(1)) + 1);
            $times[$file] = ($times[$file] ?? 0) + ($seconds[$class->getAttribute('name')] ?? 0);
            unset($seconds[$class->getAttribute('name')]);
        }
        $times = array_map(static fn (float $time): float => round($time, 1), array_filter($times, static fn (float $time): bool => $time >= self::SHORT));
        ksort($times);
        $target = $this->root . '/' . self::TIMES_FILE;
        $plan = is_file($target) ? json_decode((string) file_get_contents($target), true) : [];
        file_put_contents($target, json_encode(
            ['together' => $plan['together'] ?? [], 'times' => $times],
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR
        ) . "\n");
    }

    /**
     * @return array{times: array<string, float>, together: list<list<string>>}
     */
    private static function readPlan(string $file): array
    {
        if (!is_file($file)) {
            return ['times' => [], 'together' => []];
        }
        $plan = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);

        return ['times' => $plan['times'], 'together' => array_column($plan['together'], 'files')];
    }

    private function connect(): PDO
    {
        $server = (string) ($this->db['unix_socket'] ?? '') !== ''
            ? 'unix_socket=' . $this->db['unix_socket']
            : 'host=' . ($this->db['host'] ?? 'localhost') . ';port=' . ($this->db['port'] ?? 3306);

        return new PDO('mysql:' . $server . ';dbname=' . $this->db['dbname'], $this->db['username'], $this->db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    private function cleanUp(bool $keep): void
    {
        foreach ($this->processes as $process) {
            proc_terminate($process);
            proc_close($process);
        }
        if ($keep) {
            echo 'Kopien und Protokolle: ', $this->work, \PHP_EOL;

            return;
        }
        $connection = $this->databases === [] ? null : $this->connect();
        foreach ($this->databases as $database) {
            $connection?->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $database));
        }
    }

    /**
     * @param list<string> $command
     */
    private static function command(array $command): string
    {
        $output = [];
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $output);

        return implode("\n", $output);
    }

    private function log(string $message): void
    {
        echo sprintf('[%4d s] %s', microtime(true) - $this->started, $message), \PHP_EOL;
    }

    private function database(int $part): string
    {
        return $this->db['dbname'] . '_part' . $part;
    }

    private function directory(int $part): string
    {
        return $this->work . '/part-' . $part;
    }

    private function temporary(int $part): string
    {
        return $this->work . '/tmp-' . $part;
    }

    private function logFile(int $part): string
    {
        return $this->work . '/part-' . $part . '.log';
    }
}
