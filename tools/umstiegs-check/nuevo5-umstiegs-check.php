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

/*
 * nuevo5 migration check ("Umstiegs-Check").
 *
 * Copy this single file into the root directory of an existing Shopware 5.6/5.7 shop and run it on the
 * command line:
 *
 *     php nuevo5-umstiegs-check.php [--json] [--bericht=DATEI] [--shop=PFAD] [--ohne-groesse] [--hilfe]
 *
 * Rules (see docs/handbuch/umstieg-von-shopware-5.md):
 *  - command line only, aborts in any other SAPI (no web-accessible check page),
 *  - runs on PHP 7.4 to 8.5 without Composer, without booting the Shopware kernel,
 *  - read-only: SELECT/SHOW queries only, no file is written except the report file given with --bericht,
 *  - no network access; other PHP binaries on the PATH are only called with -v and -m,
 *  - the database password from config.php is never printed or written.
 *
 * Exit codes: 0 = migration possible, 1 = possible with warnings, 2 = not recommended or check not possible.
 *
 * Keep the syntax compatible with PHP 7.4 (no union types, match, nullsafe operator, named arguments,
 * str_contains() and the like).
 */

namespace Nuevo5\UmstiegsCheck;

use DOMDocument;
use DOMElement;
use FilesystemIterator;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;
use UnexpectedValueException;

const CHECK_VERSION = '1.0.0';

/** Upstream base of nuevo5 and its highest upstream migration (see _sql/migrations in the nuevo5 repository). */
const BASE_VERSION = '5.7.20';
const BASE_LAST_MIGRATION = 1726;
/** Migrations 1700 and later belong to Shopware 5.7 (1700-add-sitemap-tables.php, sitemap UI added in 5.7.0). */
const FIRST_MIGRATION_57 = 1700;
/** Migrations of the nuevo5 project start at 3000. */
const FIRST_NUEVO5_MIGRATION = 3000;

/** PHP versions supported by nuevo5 (composer.json: ~8.3.0 || ~8.4.0 || ~8.5.0). */
const TARGET_PHP_VERSIONS = ['8.3', '8.4', '8.5'];

/** Database requirements of nuevo5 (engine/Shopware/Components/Check/Data/System.xml). */
const MIN_MYSQL = '8.0';
const MIN_MARIADB = '10.6';
/** Recommended for the shop (docs/SYSTEMANFORDERUNGEN.md). */
const RECOMMENDED_MYSQL = '8.4';
const RECOMMENDED_MARIADB = '10.11';
/** Versions the project runs its automated tests with (.github/workflows/ci.yml and database-minimum.yml). */
const TESTED_MYSQL = ['8.0', '8.4'];
const TESTED_MARIADB = ['10.6', '10.11'];

const STATUS_OK = 'OK';
const STATUS_WARNING = 'WARNUNG';
const STATUS_ERROR = 'FEHLER';

final class Result
{
    /**
     * @var string
     */
    public $section;

    /**
     * @var string
     */
    public $status;

    /**
     * @var string
     */
    public $title;

    /**
     * @var string
     */
    public $message;

    /**
     * @var string
     */
    public $advice;

    /**
     * @var list<string>
     */
    public $details;

    /**
     * @param list<string> $details
     */
    public function __construct(string $section, string $status, string $title, string $message, string $advice = '', array $details = [])
    {
        $this->section = $section;
        $this->status = $status;
        $this->title = $title;
        $this->message = $message;
        $this->advice = $advice;
        $this->details = $details;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'bereich' => $this->section,
            'status' => $this->status,
            'titel' => $this->title,
            'meldung' => $this->message,
            'empfehlung' => $this->advice,
            'details' => $this->details,
        ];
    }
}

final class Report
{
    /**
     * @var list<Result>
     */
    private $results = [];

    /**
     * @param list<string> $details
     */
    public function add(string $section, string $status, string $title, string $message, string $advice = '', array $details = []): void
    {
        $this->results[] = new Result($section, $status, $title, $message, $advice, $details);
    }

    /**
     * @return list<Result>
     */
    public function getResults(): array
    {
        return $this->results;
    }

    /**
     * Results grouped by section, sections in the order of their first result.
     *
     * @return array<string, list<Result>>
     */
    public function grouped(): array
    {
        $grouped = [];
        foreach ($this->results as $result) {
            $grouped[$result->section][] = $result;
        }

        return $grouped;
    }

    public function count(string $status): int
    {
        $count = 0;
        foreach ($this->results as $result) {
            if ($result->status === $status) {
                ++$count;
            }
        }

        return $count;
    }

    public function exitCode(): int
    {
        if ($this->count(STATUS_ERROR) > 0) {
            return 2;
        }

        return $this->count(STATUS_WARNING) > 0 ? 1 : 0;
    }

    public function summary(): string
    {
        switch ($this->exitCode()) {
            case 0:
                return 'Umstieg möglich: Der Check hat keine Probleme gefunden.';
            case 1:
                return 'Umstieg mit Warnungen möglich: Bitte jede Warnung lesen und vor dem Umstieg klären.';
            default:
                return 'Umstieg derzeit nicht empfohlen: Erst die Fehler beheben und den Check erneut ausführen.';
        }
    }
}

final class Util
{
    public static function startsWith(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, \strlen($needle)) === 0;
    }

    public static function contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }

    /**
     * Normalises a version string such as "v5.7.20", "8.4.1-1+ubuntu" or "10.11.6-MariaDB-0+deb12u1" to "x.y.z".
     */
    public static function normalizeVersion(string $version): ?string
    {
        if (!preg_match('/(\d+)(?:\.(\d+))?(?:\.(\d+))?/', $version, $match)) {
            return null;
        }

        return $match[1] . '.' . ($match[2] ?? '0') . '.' . ($match[3] ?? '0');
    }

    /**
     * Evaluates the result of SELECT VERSION(). MariaDB 10 and later may put "5.5.5-" in front of the real version
     * ("5.5.5-10.6.12-MariaDB-log"); MySQL never does, so the prefix identifies MariaDB even without its suffix.
     *
     * @return array{0: bool, 1: string} MariaDB or not, version as "x.y.z"
     */
    public static function databaseVersion(string $raw): array
    {
        $version = (string) preg_replace('/^5\.5\.5-(?=\D*\d+\.\d+)/', '', $raw, 1, $prefixes);

        return [$prefixes > 0 || stripos($raw, 'mariadb') !== false, self::normalizeVersion($version) ?? '0.0.0'];
    }

    public static function formatBytes(float $bytes): string
    {
        $units = ['Byte', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < \count($units) - 1) {
            $bytes /= 1024;
            ++$i;
        }

        return number_format($bytes, $i === 0 ? 0 : 1, ',', '.') . ' ' . $units[$i];
    }

    public static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;
        switch (strtolower(substr($value, -1))) {
            case 'g':
                return $number * 1024 * 1024 * 1024;
            case 'm':
                return $number * 1024 * 1024;
            case 'k':
                return $number * 1024;
            default:
                return $number;
        }
    }
}

/**
 * Minimal evaluation of Composer version constraints, sufficient for "require.php" of plugins:
 * "||" and "|" (or), "," and spaces (and), ^, ~, >=, >, <=, <, !=, =, wildcards (8.*), "*" and ranges "a - b".
 */
final class Constraint
{
    /**
     * Returns true or false, or null if the constraint cannot be evaluated.
     */
    public static function satisfies(string $version, string $constraint): ?bool
    {
        $constraint = trim($constraint);
        if ($constraint === '') {
            return null;
        }
        $orParts = preg_split('/\s*\|\|?\s*/', $constraint);
        if ($orParts === false) {
            return null;
        }
        foreach ($orParts as $orPart) {
            $result = self::satisfiesAnd($version, $orPart);
            if ($result === null) {
                return null;
            }
            if ($result) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the target PHP versions (8.3, 8.4, 8.5) the constraint allows, or null if it cannot be evaluated.
     *
     * @return list<string>|null
     */
    public static function allowedTargetVersions(string $constraint): ?array
    {
        $allowed = [];
        foreach (TARGET_PHP_VERSIONS as $target) {
            $result = self::satisfies($target . '.0', $constraint);
            if ($result === null) {
                return null;
            }
            if ($result) {
                $allowed[] = $target;
            }
        }

        return $allowed;
    }

    private static function satisfiesAnd(string $version, string $constraint): ?bool
    {
        $constraint = trim($constraint);
        if (preg_match('/^(\S+)\s+-\s+(\S+)$/', $constraint, $range)) {
            $low = Util::normalizeVersion($range[1]);
            $high = Util::normalizeVersion($range[2]);
            if ($low === null || $high === null) {
                return null;
            }

            return version_compare($version, $low, '>=') && version_compare($version, $high, '<=');
        }
        // Remove spaces between an operator and its version (">= 7.4" → ">=7.4").
        $constraint = (string) preg_replace('/(>=|<=|!=|==|>|<|=|\^|~)\s+/', '$1', $constraint);
        $parts = preg_split('/\s*,\s*|\s+/', $constraint);
        if ($parts === false) {
            return null;
        }
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $result = self::satisfiesSingle($version, $part);
            if ($result === null) {
                return null;
            }
            if (!$result) {
                return false;
            }
        }

        return true;
    }

    private static function satisfiesSingle(string $version, string $part): ?bool
    {
        if ($part === '*') {
            return true;
        }
        $part = (string) preg_replace('/@\w+$/', '', $part);
        if (!preg_match('/^(\^|~|>=|<=|!=|==|>|<|=)?v?(\d+(?:\.(?:\d+|\*|x))*)$/i', $part, $match)) {
            return null;
        }
        $operator = $match[1];
        $raw = strtolower($match[2]);
        $segments = explode('.', $raw);

        if (\in_array('*', $segments, true) || \in_array('x', $segments, true)) {
            $fixed = [];
            foreach ($segments as $segment) {
                if ($segment === '*' || $segment === 'x') {
                    break;
                }
                $fixed[] = (int) $segment;
            }
            if ($fixed === []) {
                return true;
            }
            $low = implode('.', array_pad($fixed, 3, 0));
            $upperFixed = $fixed;
            ++$upperFixed[\count($upperFixed) - 1];
            $high = implode('.', array_pad($upperFixed, 3, 0));

            return version_compare($version, $low, '>=') && version_compare($version, $high, '<');
        }

        $numbers = array_map('intval', $segments);
        $target = implode('.', array_pad($numbers, 3, 0));

        switch ($operator) {
            case '^':
                $upper = self::caretUpper($numbers);

                return version_compare($version, $target, '>=') && version_compare($version, $upper, '<');
            case '~':
                if (\count($numbers) === 1) {
                    $upper = ($numbers[0] + 1) . '.0.0';
                } else {
                    $upperNumbers = \array_slice($numbers, 0, \count($numbers) - 1);
                    ++$upperNumbers[\count($upperNumbers) - 1];
                    $upper = implode('.', array_pad($upperNumbers, 3, 0));
                }

                return version_compare($version, $target, '>=') && version_compare($version, $upper, '<');
            case '>=':
            case '<=':
            case '>':
            case '<':
            case '!=':
                return version_compare($version, $target, $operator);
            default:
                // "=", "==" or no operator: exact version, missing segments act as wildcard (Composer: "8.3" = "8.3.0").
                return version_compare($version, $target, '==');
        }
    }

    /**
     * @param list<int> $numbers
     */
    private static function caretUpper(array $numbers): string
    {
        $numbers = array_pad($numbers, 3, 0);
        if ($numbers[0] > 0) {
            return ($numbers[0] + 1) . '.0.0';
        }
        if ($numbers[1] > 0) {
            return '0.' . ($numbers[1] + 1) . '.0';
        }

        return '0.0.' . ($numbers[2] + 1);
    }
}

/**
 * Detects files protected by a PHP encoder; such files only run with the matching loader for the new PHP version.
 */
final class EncoderDetector
{
    /**
     * Number of bytes read from the start of a file.
     */
    public const HEAD_BYTES = 4096;

    public static function detect(string $head): ?string
    {
        if (!Util::contains($head, '<?php') && !Util::contains($head, '<?PHP')) {
            return null;
        }
        $lower = strtolower($head);
        if (Util::contains($lower, 'ioncube loader') || Util::contains($lower, 'ioncube_loader') || preg_match('/^<\?php\s*\/\/0[0-9a-f]{3,}/i', $head)) {
            return 'ionCube';
        }
        if (Util::contains($lower, 'sourceguardian') || Util::contains($lower, 'sg_load(')) {
            return 'SourceGuardian';
        }
        if (Util::startsWith($head, '<?php @Zend;') || Util::contains($head, 'Zend Optimizer') || Util::contains($head, 'Zend Guard')) {
            return 'Zend Guard';
        }
        if (Util::contains($lower, 'bolt_decrypt(')) {
            return 'phpBolt';
        }

        return null;
    }

    /**
     * Returns the PHP extension name of the loader for an encoder, or null if unknown.
     */
    public static function loaderExtension(string $encoder): ?string
    {
        switch ($encoder) {
            case 'ionCube':
                return 'ionCube Loader';
            case 'SourceGuardian':
                return 'SourceGuardian';
            case 'Zend Guard':
                return 'Zend Guard Loader';
            case 'phpBolt':
                return 'bolt';
            default:
                return null;
        }
    }
}

/**
 * Reads the information relevant for the check from plugin.xml (new plugin system), plugin.json (legacy plugins)
 * and composer.json of a plugin.
 */
final class PluginMetaParser
{
    /**
     * @return array{version: ?string, label: ?string, author: ?string, minVersion: ?string, maxVersion: ?string, blacklist: list<string>}|null
     */
    public static function parsePluginXml(string $xml): ?array
    {
        if (trim($xml) === '' || preg_match('/<!DOCTYPE/i', $xml)) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || !$document->documentElement instanceof DOMElement || $document->documentElement->localName !== 'plugin') {
            return null;
        }
        $root = $document->documentElement;
        $result = [
            'version' => null,
            'label' => null,
            'author' => null,
            'minVersion' => null,
            'maxVersion' => null,
            'blacklist' => [],
        ];
        foreach ($root->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            switch ($child->localName) {
                case 'version':
                    $result['version'] = trim($child->textContent);
                    break;
                case 'label':
                    if ($result['label'] === null || $child->getAttribute('lang') === 'de') {
                        $result['label'] = trim($child->textContent);
                    }
                    break;
                case 'author':
                    $result['author'] = trim($child->textContent);
                    break;
                case 'compatibility':
                    $min = trim($child->getAttribute('minVersion'));
                    $max = trim($child->getAttribute('maxVersion'));
                    $result['minVersion'] = $min !== '' ? $min : null;
                    $result['maxVersion'] = $max !== '' ? $max : null;
                    foreach ($child->childNodes as $entry) {
                        if ($entry instanceof DOMElement && $entry->localName === 'blacklist') {
                            $result['blacklist'][] = trim($entry->textContent);
                        }
                    }
                    break;
            }
        }

        return $result;
    }

    /**
     * @return array{version: ?string, label: ?string, author: ?string, minVersion: ?string, maxVersion: ?string, blacklist: list<string>}|null
     */
    public static function parsePluginJson(string $json): ?array
    {
        $data = json_decode($json, true);
        if (!\is_array($data)) {
            return null;
        }
        $compatibility = isset($data['compatibility']) && \is_array($data['compatibility']) ? $data['compatibility'] : [];
        $label = null;
        if (isset($data['label']) && \is_array($data['label'])) {
            $label = isset($data['label']['de']) ? (string) $data['label']['de'] : (string) reset($data['label']);
        } elseif (isset($data['label']) && \is_string($data['label'])) {
            $label = $data['label'];
        }
        $blacklist = [];
        if (isset($compatibility['blacklist']) && \is_array($compatibility['blacklist'])) {
            foreach ($compatibility['blacklist'] as $entry) {
                $blacklist[] = (string) $entry;
            }
        }

        return [
            'version' => isset($data['currentVersion']) ? (string) $data['currentVersion'] : null,
            'label' => $label,
            'author' => isset($data['author']) ? (string) $data['author'] : null,
            'minVersion' => isset($compatibility['minimumVersion']) && $compatibility['minimumVersion'] !== '' ? (string) $compatibility['minimumVersion'] : null,
            'maxVersion' => isset($compatibility['maximumVersion']) && $compatibility['maximumVersion'] !== '' ? (string) $compatibility['maximumVersion'] : null,
            'blacklist' => $blacklist,
        ];
    }

    /**
     * Returns the PHP constraint from "require.php" of a composer.json, or null.
     */
    public static function phpConstraintFromComposerJson(string $json): ?string
    {
        $data = json_decode($json, true);
        if (!\is_array($data) || !isset($data['require']) || !\is_array($data['require']) || !isset($data['require']['php'])) {
            return null;
        }

        return \is_string($data['require']['php']) ? $data['require']['php'] : null;
    }

    /**
     * Returns true if a maximum Shopware version excludes the nuevo5 base version 5.7.20.
     * "5.7.99" and wildcards allow it; versions without patch level are compared as written ("5.7" < "5.7.20").
     */
    public static function maxVersionExcludesBase(string $maxVersion): bool
    {
        $max = trim($maxVersion);
        if ($max === '') {
            return false;
        }
        if (preg_match('/^(\d+(?:\.\d+)*)\.(\*|x)$/i', $max, $match)) {
            return !Util::startsWith(BASE_VERSION . '.', $match[1] . '.');
        }
        $normalized = Util::normalizeVersion($max);

        return $normalized !== null && version_compare(BASE_VERSION, $normalized, '>');
    }
}

/**
 * Evaluates the output of "SHOW GRANTS" for the privileges the migrations need.
 */
final class GrantParser
{
    public const REQUIRED = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX'];

    /**
     * @param list<string> $grants
     *
     * @return list<string> missing privileges
     */
    public static function missingPrivileges(array $grants, string $database): array
    {
        $have = [];
        foreach ($grants as $grant) {
            if (!preg_match('/^GRANT\s+(.+?)\s+ON\s+(\S+)\s+TO\s/i', $grant, $match)) {
                continue;
            }
            if (!self::appliesTo($match[2], $database)) {
                continue;
            }
            $privileges = strtoupper($match[1]);
            if (Util::contains($privileges, 'ALL PRIVILEGES') || preg_match('/^ALL\b/', $privileges)) {
                return [];
            }
            foreach (preg_split('/\s*,\s*/', $privileges) ?: [] as $privilege) {
                $have[trim(preg_replace('/\(.*\)/', '', $privilege) ?? $privilege)] = true;
            }
        }
        $missing = [];
        foreach (self::REQUIRED as $required) {
            if (!isset($have[$required])) {
                $missing[] = $required;
            }
        }

        return $missing;
    }

    private static function appliesTo(string $target, string $database): bool
    {
        if (!preg_match('/^(`(?:[^`]|``)*`|\*|[^.]+)\.(`(?:[^`]|``)*`|\*|\S+)$/', $target, $match)) {
            return false;
        }
        $db = $match[1];
        $table = $match[2];
        if ($table !== '*') {
            return false;
        }
        if ($db === '*') {
            return true;
        }
        $db = str_replace('``', '`', trim($db, '`'));
        if ($db === $database) {
            return true;
        }
        // Database patterns with % and _; escaped \_ and \% are literal.
        $regex = '';
        $length = \strlen($db);
        for ($i = 0; $i < $length; ++$i) {
            $char = $db[$i];
            if ($char === '\\' && $i + 1 < $length) {
                $regex .= preg_quote($db[++$i], '/');
            } elseif ($char === '%') {
                $regex .= '.*';
            } elseif ($char === '_') {
                $regex .= '.';
            } else {
                $regex .= preg_quote($char, '/');
            }
        }

        return (bool) preg_match('/^' . $regex . '$/', $database);
    }
}

/**
 * Removes connection data from error messages before they are shown.
 */
final class Redactor
{
    /**
     * @var list<string>
     */
    private $secrets = [];

    /**
     * @param array<string, mixed> $db
     */
    public function __construct(array $db)
    {
        foreach (['password', 'username', 'host', 'dbname', 'unix_socket'] as $key) {
            if (isset($db[$key]) && \is_scalar($db[$key]) && (string) $db[$key] !== '') {
                $this->secrets[] = (string) $db[$key];
            }
        }
        usort($this->secrets, static function (string $a, string $b): int {
            return \strlen($b) - \strlen($a);
        });
    }

    public function redact(string $text): string
    {
        foreach ($this->secrets as $secret) {
            $text = str_replace($secret, '***', $text);
        }

        return $text;
    }
}

/**
 * Input fields of Smarty templates that have a placeholder but no label (WCAG 2.1, 1.3.1 and 3.3.2: a placeholder
 * disappears while typing and is not a label). Heuristic over the text of the template: a field counts as labelled
 * with aria-label or aria-labelledby, when a label with for="<its id>" is in the same file, or when it stands inside
 * an open label element. Smarty expressions inside tags are kept as text.
 */
final class TemplateLabelScanner
{
    /**
     * Fields with placeholder and without label: "line: tag" (tag shortened to 120 characters).
     *
     * @return list<string>
     */
    public static function unlabelledFields(string $template): array
    {
        $found = [];
        if (!preg_match_all('/<(input|textarea)\b(?:[^>{]|\{[^}]*\})*>/i', $template, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        foreach ($matches[0] as $match) {
            $tag = (string) $match[0];
            $offset = (int) $match[1];
            if (!preg_match('/\splaceholder\s*=/i', $tag) || preg_match('/\saria-label(ledby)?\s*=/i', $tag)) {
                continue;
            }
            if (preg_match('/\stype\s*=\s*["\']?(hidden|submit|button|image|reset|checkbox|radio)\b/i', $tag)) {
                continue;
            }
            if (preg_match('/\sid\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $id)) {
                // Only one of the two alternatives (double or single quotes) is set.
                $value = ($id[2] ?? '') . ($id[3] ?? '');
                if ($value !== '' && preg_match('/\sfor\s*=\s*["\']' . preg_quote($value, '/') . '["\']/i', $template)) {
                    continue;
                }
            }
            $before = substr($template, 0, $offset);
            $open = strripos($before, '<label');
            if ($open !== false && stripos(substr($before, $open), '</label') === false) {
                continue;
            }
            $line = substr_count($before, "\n") + 1;
            $text = (string) preg_replace('/\s+/', ' ', $tag);
            $found[] = $line . ': ' . (\strlen($text) > 120 ? substr($text, 0, 117) . '...' : $text);
        }

        return $found;
    }
}

final class Checker
{
    /**
     * @var string
     */
    private $root;

    /**
     * @var Report
     */
    private $report;

    /**
     * @var bool
     */
    private $measureSize;

    /**
     * @var array<string, mixed> contents of config.php, empty if it could not be read
     */
    private $config = [];

    /**
     * @var PDO|null
     */
    private $pdo;

    /**
     * @var array<string, mixed>
     */
    private $db = [];

    /**
     * @var Redactor
     */
    private $redactor;

    /**
     * @var list<string> encoders found in active plugins
     */
    private $encodersInUse = [];

    public function __construct(string $root, Report $report, bool $measureSize = true)
    {
        $this->root = rtrim($root, '/\\');
        $this->report = $report;
        $this->measureSize = $measureSize;
        $this->redactor = new Redactor([]);
    }

    public function run(): void
    {
        $this->checkEnvironment();
        if (!$this->checkShopRoot()) {
            return;
        }
        $this->connectDatabase();
        $this->checkShopwareVersion();
        $this->checkDatabase();
        $this->checkPhp();
        $this->checkPlugins();
        $this->checkPhpBinaries();
        $this->checkThemes();
        $this->checkAdminPaths();
        $this->checkDiskAndPermissions();
        $this->checkChangedFeatures();
        $this->report->add(
            'Kern',
            STATUS_OK,
            'Eigene Änderungen an Kerndateien',
            'Dieser Check vergleicht die Kerndateien noch nicht mit dem Auslieferungsstand. Wer Dateien unter engine/, themes/Frontend/Bare oder themes/Frontend/Responsive direkt geändert hat, verliert diese Änderungen beim Umstieg.',
            'Direkte Änderungen am Kern vorher in ein Plugin oder ein eigenes Theme übertragen. Ein Abgleich mit Prüfsummen ist als späterer Ausbau vorgesehen.'
        );
    }

    /**
     * Whether the database server fits: too old, tested by the project, or neither.
     *
     * @return array{0: string, 1: string, 2: string} status, text and advice
     */
    public static function databaseServer(bool $isMaria, string $version): array
    {
        $server = ($isMaria ? 'MariaDB ' : 'MySQL ') . $version;
        $minimum = sprintf('MySQL %s oder MariaDB %s', MIN_MYSQL, MIN_MARIADB);
        if (version_compare($version, $isMaria ? MIN_MARIADB : MIN_MYSQL, '<')) {
            return [STATUS_ERROR, sprintf('%s ist zu alt. nuevo5 braucht mindestens %s.', $server, $minimum), 'Den Datenbank-Server vor dem Umstieg aktualisieren (beim Hoster nachfragen).'];
        }
        $recommended = sprintf('MySQL %s oder MariaDB %s', RECOMMENDED_MYSQL, RECOMMENDED_MARIADB);
        $isOlder = version_compare($version, $isMaria ? RECOMMENDED_MARIADB : RECOMMENDED_MYSQL, '<');
        $advice = $isOlder ? sprintf('Empfohlen ist eine neuere Version, zum Beispiel %s. Beim nächsten Wechsel des Servers einplanen (beim Hoster nachfragen).', $recommended) : '';
        foreach ($isMaria ? TESTED_MARIADB : TESTED_MYSQL as $tested) {
            if (Util::startsWith($version . '.', $tested . '.')) {
                return [STATUS_OK, sprintf('%s erfüllt die Anforderungen (mindestens %s). Mit %s %s testet auch das Projekt.', $server, $minimum, $isMaria ? 'MariaDB' : 'MySQL', $tested), $advice];
            }
        }

        return [
            STATUS_WARNING,
            sprintf('%s erfüllt die Mindestanforderung (%s). Das Projekt testet mit MySQL %s und MariaDB %s; diese Version ist nicht geprüft.', $server, $minimum, implode(' und ', TESTED_MYSQL), implode(' und ', TESTED_MARIADB)),
            'Den Umstieg unbedingt zuerst in einer Testkopie des Shops ausprobieren.' . ($advice !== '' ? ' ' . $advice : ''),
        ];
    }

    /**
     * Extensions required by nuevo5 (composer.json, its packages and engine/Shopware/Components/Check/Data/System.xml).
     *
     * @return list<string>
     */
    public static function requiredExtensions(): array
    {
        return ['ctype', 'curl', 'date', 'dom', 'fileinfo', 'filter', 'ftp', 'gd', 'hash', 'iconv', 'intl', 'json', 'libxml', 'mbstring', 'openssl', 'pdo', 'pdo_mysql', 'session', 'SimpleXML', 'tokenizer', 'xml', 'xmlreader', 'xmlwriter', 'zip', 'zlib'];
    }

    /**
     * Returns service IDs of the core that a services.xml redefines without "decorates".
     *
     * @return list<string>
     */
    public static function coreServiceOverrides(string $xml): array
    {
        $ids = [];
        if (!preg_match_all('/<service\b([^>]*)>|<service\b([^>]*)\/>/i', $xml, $matches, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($matches as $match) {
            $attributes = ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '');
            if (!preg_match('/\bid\s*=\s*"([^"]+)"/', $attributes, $id)) {
                continue;
            }
            if (preg_match('/\bdecorates\s*=/', $attributes)) {
                continue;
            }
            if (preg_match('/^shopware[._]|^Shopware\\\\/', $id[1])) {
                $ids[] = $id[1];
            }
        }

        return $ids;
    }

    /**
     * Path segments that nuevo5 uses for the new backend (docs/BACKEND-ARCHITEKTUR.md): the backend, the Admin API
     * (both configurable in config.php under "admin") and the source directory "admin-app".
     *
     * @param array<string, mixed> $config contents of config.php
     *
     * @return list<string>
     */
    public static function adminPathSegments(array $config): array
    {
        $admin = isset($config['admin']) && \is_array($config['admin']) ? $config['admin'] : [];
        $segments = [];
        foreach ([$admin['path'] ?? 'admin', $admin['api_path'] ?? 'admin-api', 'admin-app'] as $segment) {
            $segment = trim((string) $segment, '/');
            if ($segment !== '' && !\in_array($segment, $segments, true)) {
                $segments[] = $segment;
            }
        }

        return $segments;
    }

    /**
     * SEO paths (s_core_rewrite_urls.path, without leading slash) that start with one of the segments. Requests
     * below these paths go to the new backend in nuevo5, so the shop pages behind them become unreachable.
     * Exact comparison: nuevo5 matches the segments case-sensitively.
     *
     * @param list<string> $seoPaths
     * @param list<string> $segments
     *
     * @return list<string>
     */
    public static function adminPathCollisions(array $seoPaths, array $segments): array
    {
        $collisions = [];
        foreach ($seoPaths as $path) {
            $path = ltrim($path, '/');
            foreach ($segments as $segment) {
                if ($path === $segment || Util::startsWith($path, $segment . '/')) {
                    $collisions[] = $path;
                    break;
                }
            }
        }

        return $collisions;
    }

    private function checkEnvironment(): void
    {
        $user = $this->currentUser();
        $this->report->add(
            'Prüfumgebung',
            STATUS_OK,
            'Prüflauf',
            sprintf('nuevo5-Umstiegs-Check %s, PHP %s (%s), Benutzer %s.', CHECK_VERSION, PHP_VERSION, PHP_SAPI, $user),
            'Den Check als derselbe Benutzer ausführen, dem die Shop-Dateien gehören, sonst stimmen die Schreibrechte nicht.'
        );
    }

    private function checkShopRoot(): bool
    {
        $missing = [];
        foreach (['config.php', 'shopware.php', 'engine/Shopware'] as $path) {
            if (!file_exists($this->root . '/' . $path)) {
                $missing[] = $path;
            }
        }
        if ($missing !== []) {
            $advice = 'Die Datei in das Wurzelverzeichnis des Shops legen (dort, wo config.php und shopware.php liegen) oder den Pfad mit --shop=PFAD angeben.';
            if (is_dir($this->root . '/vendor/shopware/shopware')) {
                $advice = 'Das sieht nach einer Installation über das Composer-Projekt aus. Der Umstieg über den Updater ist dafür nicht beschrieben (zu verifizieren); bitte im Projekt nachfragen.';
            }
            $this->report->add('Shop', STATUS_ERROR, 'Shop-Verzeichnis', sprintf('Im Verzeichnis %s fehlt: %s.', $this->root, implode(', ', $missing)), $advice);

            return false;
        }
        $this->report->add('Shop', STATUS_OK, 'Shop-Verzeichnis', sprintf('Shop gefunden in %s.', $this->root));

        if (is_dir($this->root . '/update-assets') || is_file($this->root . '/files/update/update.json')) {
            $this->report->add(
                'Shop',
                STATUS_WARNING,
                'Unfertiges Update',
                'Es liegen Dateien eines Updates im Shop (update-assets/ oder files/update/update.json). Solange sie da sind, zeigt der Shop die Wartungsseite.',
                'Erst das laufende Update abschließen oder die Reste entfernen, dann den Check wiederholen.'
            );
        }

        return true;
    }

    private function connectDatabase(): void
    {
        $config = $this->readConfig();
        if ($config === null) {
            return;
        }
        $this->config = $config;
        $db = isset($config['db']) && \is_array($config['db']) ? $config['db'] : [];
        $this->db = $db;
        $this->redactor = new Redactor($db);

        if (!\extension_loaded('pdo_mysql')) {
            $this->report->add('Datenbank', STATUS_ERROR, 'Datenbankverbindung', 'Die PHP-Erweiterung pdo_mysql fehlt in dieser PHP-Version; der Check kann die Datenbank nicht lesen.', 'pdo_mysql für die PHP-Version auf der Kommandozeile installieren.');

            return;
        }

        $dsn = 'mysql:host=' . (isset($db['host']) && $db['host'] !== '' ? $db['host'] : 'localhost');
        if (!empty($db['port'])) {
            $dsn .= ';port=' . (int) $db['port'];
        }
        if (!empty($db['unix_socket'])) {
            $dsn .= ';unix_socket=' . $db['unix_socket'];
        }
        $dsn .= ';dbname=' . ($db['dbname'] ?? '') . ';charset=utf8mb4';

        try {
            $this->pdo = new PDO($dsn, (string) ($db['username'] ?? ''), (string) ($db['password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 10,
            ]);
            // Read-only session where the server supports it (MySQL 5.6.5+, MariaDB 10.0+).
            try {
                $this->pdo->exec('SET SESSION TRANSACTION READ ONLY');
            } catch (Throwable $e) {
                // Older servers: the check only sends SELECT and SHOW statements anyway.
            }
            $this->report->add('Datenbank', STATUS_OK, 'Datenbankverbindung', 'Verbindung mit den Zugangsdaten aus config.php hergestellt (nur lesend).');
        } catch (Throwable $e) {
            $this->pdo = null;
            $this->report->add(
                'Datenbank',
                STATUS_ERROR,
                'Datenbankverbindung',
                'Keine Verbindung zur Datenbank: ' . $this->redactor->redact($e->getMessage()),
                'Prüfen, ob die Datenbank läuft und der Check auf demselben Server wie der Shop ausgeführt wird.'
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readConfig(): ?array
    {
        $file = $this->root . '/config.php';
        try {
            $config = (static function (string $file) {
                ob_start();
                try {
                    return include $file;
                } finally {
                    ob_end_clean();
                }
            })($file);
        } catch (Throwable $e) {
            $this->report->add('Datenbank', STATUS_ERROR, 'config.php', 'config.php konnte nicht gelesen werden (' . \get_class($e) . ').', 'Die Datei muss ein PHP-Array mit dem Schlüssel "db" zurückgeben.');

            return null;
        }
        if (!\is_array($config) || !isset($config['db']) || !\is_array($config['db'])) {
            $this->report->add('Datenbank', STATUS_ERROR, 'config.php', 'config.php enthält keinen Abschnitt "db" mit den Datenbank-Zugangsdaten.', 'Die Datei muss ein PHP-Array mit dem Schlüssel "db" zurückgeben.');

            return null;
        }

        return $config;
    }

    private function checkShopwareVersion(): void
    {
        $codeVersion = null;
        $kernel = @file_get_contents($this->root . '/engine/Shopware/Kernel.php');
        if (\is_string($kernel) && preg_match("/'version'\s*=>\s*'([^']+)'/", $kernel, $match)) {
            $codeVersion = $match[1];
        }

        $schemaMax = null;
        $nuevo5Max = null;
        if ($this->pdo !== null) {
            $schemaMax = $this->scalarInt('SELECT MAX(version) FROM s_schema_version WHERE version < ' . FIRST_NUEVO5_MIGRATION);
            $nuevo5Max = $this->scalarInt('SELECT MAX(version) FROM s_schema_version WHERE version >= ' . FIRST_NUEVO5_MIGRATION);
        }

        if ($nuevo5Max !== null) {
            $this->report->add('Shop', STATUS_WARNING, 'nuevo5 bereits eingespielt', sprintf('Die Datenbank enthält schon Migrationen von nuevo5 (bis %d). Der Shop läuft also bereits mit nuevo5 oder wurde schon einmal umgestellt.', $nuevo5Max), 'Dieser Check ist für den Umstieg von Shopware 5. Für Updates innerhalb von nuevo5 gilt die Anleitung des jeweiligen Release.');
        }

        $details = [];
        if ($codeVersion !== null) {
            $details[] = 'Version laut engine/Shopware/Kernel.php: ' . $codeVersion;
        }
        if ($schemaMax !== null) {
            $details[] = 'Höchste Shopware-Migration in der Datenbank: ' . $schemaMax . ' (Shopware ' . BASE_VERSION . ': ' . BASE_LAST_MIGRATION . ')';
        }

        $version = $codeVersion !== null && $codeVersion !== '___VERSION___' ? Util::normalizeVersion($codeVersion) : null;
        if ($version === null && $schemaMax !== null) {
            // Installation from Git without version in Kernel.php: derive the major line from the migrations.
            $version = $schemaMax >= FIRST_MIGRATION_57 ? ($schemaMax >= BASE_LAST_MIGRATION ? BASE_VERSION : '5.7.0') : '5.6.0';
            $details[] = 'Keine Versionsnummer im Code (Installation aus Git?), Stand aus den Migrationen abgeleitet.';
        }

        if ($version === null) {
            $this->report->add('Shop', STATUS_ERROR, 'Shopware-Version', 'Die Shopware-Version ließ sich weder aus dem Code noch aus der Datenbank ermitteln.', 'Sicherstellen, dass dies ein Shopware-5-Shop ist und die Datenbank erreichbar ist.', $details);

            return;
        }

        if (version_compare($version, '5.7.0', '<')) {
            $status = STATUS_ERROR;
            $message = sprintf('Shopware %s gefunden. nuevo5 baut auf Shopware %s auf; der Umstieg ist nur von Shopware 5.7 aus vorgesehen.', $version, BASE_VERSION);
            $advice = 'Den Shop zuerst mit dem Updater von Shopware auf 5.7.20 bringen (eigene Sicherung vorher), dann den Check wiederholen.';
        } elseif (version_compare($version, '5.8.0', '>=')) {
            $status = STATUS_ERROR;
            $message = sprintf('Version %s gefunden. Das ist kein Shopware-5.7-Stand.', $version);
            $advice = 'Der Check ist nur für Shopware 5.6 und 5.7 gedacht.';
        } elseif (version_compare($version, BASE_VERSION, '<')) {
            $status = STATUS_WARNING;
            $message = sprintf('Shopware %s gefunden. nuevo5 baut auf %s auf. Ob der Umstieg auch direkt von älteren 5.7-Ständen sauber läuft, ist noch zu verifizieren.', $version, BASE_VERSION);
            $advice = 'Empfohlen: zuerst mit dem Updater von Shopware auf 5.7.20 aktualisieren.';
        } else {
            $status = STATUS_OK;
            $message = sprintf('Shopware %s – das ist die Basis von nuevo5.', $version);
            $advice = '';
        }
        if ($schemaMax !== null && version_compare($version, '5.7.0', '>=') && $schemaMax < FIRST_MIGRATION_57) {
            $status = STATUS_ERROR;
            $message .= ' Die Datenbank hat aber noch den Stand vor Shopware 5.7 (Migrationen fehlen).';
            $advice = 'Das letzte Update ist nicht vollständig gelaufen. Update von Shopware abschließen, dann den Check wiederholen.';
        }
        $this->report->add('Shop', $status, 'Shopware-Version', $message, $advice, $details);

        if ($this->pdo !== null) {
            $broken = $this->rows('SELECT version, name FROM s_schema_version WHERE complete_date IS NULL OR (error_msg IS NOT NULL AND error_msg <> \'\') ORDER BY version');
            if ($broken !== []) {
                $list = [];
                foreach ($broken as $row) {
                    $list[] = $row['version'] . ' ' . $row['name'];
                }
                $this->report->add('Datenbank', STATUS_WARNING, 'Unvollständige Migrationen', 'In der Datenbank sind Migrationen als abgebrochen oder fehlerhaft vermerkt.', 'Die Ursache vor dem Umstieg klären, sonst kann auch der Umstieg an dieser Stelle hängen.', $list);
            }
        }
    }

    private function checkDatabase(): void
    {
        if ($this->pdo === null) {
            return;
        }
        $raw = $this->scalar('SELECT VERSION()');
        if ($raw === null) {
            return;
        }
        [$isMaria, $version] = Util::databaseVersion($raw);
        [$status, $text, $advice] = self::databaseServer($isMaria, $version);
        $this->report->add('Datenbank', $status, 'Datenbank-Server', $text, $advice);

        $grants = [];
        try {
            $statement = $this->pdo->query('SHOW GRANTS FOR CURRENT_USER()');
            if ($statement !== false) {
                foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
                    $grants[] = (string) $row[0];
                }
            }
        } catch (Throwable $e) {
            $grants = [];
        }
        if ($grants !== []) {
            $missing = GrantParser::missingPrivileges($grants, (string) ($this->db['dbname'] ?? ''));
            if ($missing === []) {
                $this->report->add('Datenbank', STATUS_OK, 'Rechte des Datenbank-Benutzers', 'Der Benutzer aus config.php darf Tabellen lesen, schreiben und ändern; das brauchen die Migrationen beim Umstieg.');
            } else {
                $this->report->add('Datenbank', STATUS_WARNING, 'Rechte des Datenbank-Benutzers', 'Dem Benutzer aus config.php fehlen offenbar Rechte, die die Migrationen brauchen: ' . implode(', ', $missing) . '. (Die Auswertung von SHOW GRANTS kann bei Rollen oder ungewöhnlichen Rechten danebenliegen.)', 'Beim Hoster die fehlenden Rechte für die Shop-Datenbank freischalten lassen.');
            }
        }

        $size = $this->scalar('SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = DATABASE()');
        if ($size !== null) {
            $this->report->add('Datenbank', STATUS_OK, 'Größe der Datenbank', 'Etwa ' . Util::formatBytes((float) $size) . ' (Tabellen und Indizes). So viel Platz braucht ungefähr auch die Sicherung der Datenbank (gepackt meist deutlich weniger).');
        }
    }

    private function checkPhp(): void
    {
        $current = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        if (\in_array($current, TARGET_PHP_VERSIONS, true)) {
            $this->report->add('PHP', STATUS_OK, 'PHP-Version', sprintf('Der Check läuft mit PHP %s. nuevo5 braucht PHP 8.3, 8.4 oder 8.5 (empfohlen 8.4).', PHP_VERSION), 'Achtung: Der Shop selbst kann im Webserver mit einer anderen PHP-Version laufen als die Kommandozeile. Shopware 5.7.20 ist offiziell nur bis PHP 8.2 freigegeben.');
        } else {
            $this->report->add('PHP', STATUS_OK, 'PHP-Version', sprintf('Der Check läuft mit PHP %s. nuevo5 braucht PHP 8.3, 8.4 oder 8.5 (empfohlen 8.4). Shopware 5.7.20 läuft offiziell nur bis PHP 8.2; deshalb werden Software und PHP-Version beim Umstieg in einem Schritt gewechselt.', PHP_VERSION), 'Vor dem Umstieg klären, wie beim Hoster bzw. auf dem Server auf PHP 8.3, 8.4 oder 8.5 umgeschaltet wird (siehe Anleitung).');
        }

        $missing = [];
        $present = [];
        foreach ($this->requiredExtensions() as $extension) {
            if (\extension_loaded($extension)) {
                $present[] = $extension;
            } else {
                $missing[] = $extension;
            }
        }
        if (\function_exists('gd_info') && \extension_loaded('gd')) {
            $gd = gd_info();
            if (empty($gd['JPEG Support']) && empty($gd['JPG Support'])) {
                $missing[] = 'gd mit JPEG-Unterstützung';
            }
            if (empty($gd['FreeType Support'])) {
                $missing[] = 'gd mit FreeType-Unterstützung';
            }
        }
        if ($missing === []) {
            $this->report->add('PHP', STATUS_OK, 'PHP-Erweiterungen', 'Alle Erweiterungen, die nuevo5 braucht, sind in dieser PHP-Version vorhanden.', 'Sie müssen auch in der neuen PHP-Version (8.3, 8.4 oder 8.5) installiert sein.', [implode(', ', $present)]);
        } else {
            $this->report->add('PHP', STATUS_WARNING, 'PHP-Erweiterungen', 'In dieser PHP-Version fehlen Erweiterungen, die nuevo5 braucht: ' . implode(', ', $missing) . '.', 'Entscheidend ist die neue PHP-Version: Dort müssen alle Erweiterungen installiert sein (beim Hoster meist per Auswahl in der Verwaltungsoberfläche).');
        }

        $recommended = [];
        if (!\extension_loaded('Zend OPcache')) {
            $recommended[] = 'Zend OPcache';
        }
        if (!\extension_loaded('apcu')) {
            $recommended[] = 'apcu';
        }
        if ($recommended !== []) {
            $this->report->add('PHP', STATUS_OK, 'Empfohlene PHP-Erweiterungen', 'Nicht geladen (empfohlen für Geschwindigkeit, nicht zwingend): ' . implode(', ', $recommended) . '. Auf der Kommandozeile ist OPcache oft abgeschaltet, im Webserver aber aktiv.');
        }

        $settings = [];
        $memory = Util::iniBytes((string) ini_get('memory_limit'));
        if ($memory !== -1 && $memory < 256 * 1024 * 1024) {
            $settings[] = 'memory_limit = ' . ini_get('memory_limit') . ' (mindestens 256M)';
        }
        $upload = Util::iniBytes((string) ini_get('upload_max_filesize'));
        if ($upload !== -1 && $upload < 6 * 1024 * 1024) {
            $settings[] = 'upload_max_filesize = ' . ini_get('upload_max_filesize') . ' (mindestens 6M)';
        }
        $post = Util::iniBytes((string) ini_get('post_max_size'));
        if ($post > 0 && $post < 8 * 1024 * 1024) {
            $settings[] = 'post_max_size = ' . ini_get('post_max_size') . ' (mindestens 8M)';
        }
        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            $settings[] = 'allow_url_fopen ist aus (muss an sein)';
        }
        if (filter_var(ini_get('session.auto_start'), FILTER_VALIDATE_BOOLEAN)) {
            $settings[] = 'session.auto_start ist an (muss aus sein)';
        }
        if ($settings === []) {
            $this->report->add('PHP', STATUS_OK, 'PHP-Einstellungen', 'Die geprüften Einstellungen (memory_limit, upload_max_filesize, post_max_size, allow_url_fopen, session.auto_start) passen.', 'Die Kommandozeile hat oft eigene Einstellungen; für den Shop zählen die Einstellungen der neuen PHP-Version im Webserver.');
        } else {
            $this->report->add('PHP', STATUS_WARNING, 'PHP-Einstellungen', 'Abweichende Einstellungen in dieser PHP-Version gefunden.', 'In der neuen PHP-Version für den Webserver passend einstellen. Die Kommandozeile hat oft eigene Werte.', $settings);
        }
    }

    private function checkPlugins(): void
    {
        if ($this->pdo === null) {
            return;
        }
        $plugins = $this->rows('SELECT name, label, namespace, source, version, author, active, installation_date FROM s_core_plugins WHERE installation_date IS NOT NULL ORDER BY active DESC, source, name');
        if ($plugins === []) {
            return;
        }

        $list = [];
        $active = 0;
        $default = 0;
        foreach ($plugins as $plugin) {
            if ((int) $plugin['active'] === 1) {
                ++$active;
            }
            if ($plugin['source'] === 'Default' && !\in_array($plugin['namespace'], ['ShopwarePlugins', 'ProjectPlugins'], true)) {
                // Plugins shipped with the core are replaced together with the core.
                ++$default;
                continue;
            }
            $list[] = sprintf(
                '%s %s (%s) – Version %s, Hersteller: %s, Quelle: %s',
                (int) $plugin['active'] === 1 ? '[aktiv]  ' : '[inaktiv]',
                $plugin['name'],
                $plugin['label'],
                $plugin['version'],
                $plugin['author'] !== null && $plugin['author'] !== '' ? $plugin['author'] : 'unbekannt',
                $this->pluginSourceLabel((string) $plugin['namespace'], (string) $plugin['source'])
            );
        }
        $this->report->add('Plugins', STATUS_OK, 'Installierte Plugins', sprintf('%d Plugins installiert, davon %d aktiv. %d davon sind mitgelieferte Standard-Plugins, die mit dem Kern ausgetauscht werden; die übrigen stehen unten.', \count($plugins), $active, $default), 'Für Plugins, die nicht von „shopware AG“ stammen, beim Hersteller nachfragen, ob sie mit PHP 8.3+ und nuevo5 laufen. Plugins, die nicht passen, vor dem Umstieg deaktivieren.', $list);

        foreach ($plugins as $plugin) {
            $this->checkPlugin($plugin);
        }

        if ($this->encodersInUse !== []) {
            $loaders = [];
            foreach (array_unique($this->encodersInUse) as $encoder) {
                $extension = EncoderDetector::loaderExtension($encoder);
                $loaders[] = $encoder . ($extension !== null ? ' (Erweiterung „' . $extension . '“, in diesem PHP ' . (\extension_loaded($extension) ? 'geladen' : 'nicht geladen') . ')' : '');
            }
            $this->report->add('Plugins', STATUS_WARNING, 'Loader für verschlüsselte Plugins', 'Aktive Plugins sind verschlüsselt. Sie laufen nur, wenn der passende Loader auch für die neue PHP-Version installiert ist und der Hersteller eine für diese PHP-Version verschlüsselte Fassung liefert.', 'Nicht mehr benötigte verschlüsselte Plugins vor dem Umstieg entfernen. Für die übrigen beim Hersteller eine aktuelle Fassung anfordern (möglichst unverschlüsselt, sonst für PHP 8.3, 8.4 oder 8.5) und beim Hoster klären, ob der Loader für die neue PHP-Version verfügbar ist.', $loaders);
        }
    }

    /**
     * @param array<string, mixed> $plugin
     */
    private function checkPlugin(array $plugin): void
    {
        $name = (string) $plugin['name'];
        $isActive = (int) $plugin['active'] === 1;
        $source = (string) $plugin['source'];
        if ($source === 'Default') {
            return;
        }
        $path = $this->pluginPath((string) $plugin['namespace'], $source, $name);
        $title = 'Plugin ' . $name;
        $suffix = $isActive ? '' : ' Das Plugin ist inaktiv und wird nicht geladen; die Hinweise gelten, wenn es wieder aktiviert wird.';
        $warn = $isActive ? STATUS_WARNING : STATUS_OK;

        if ($path === null || !is_dir($path)) {
            $this->report->add('Plugins', $warn, $title, 'Das Plugin ist in der Datenbank installiert, seine Dateien wurden aber nicht gefunden.' . $suffix, 'Plugin neu hochladen oder sauber deinstallieren.');

            return;
        }

        $findings = [];
        $advice = [];

        $meta = null;
        if (is_file($path . '/plugin.xml')) {
            $meta = PluginMetaParser::parsePluginXml((string) file_get_contents($path . '/plugin.xml'));
        } elseif (is_file($path . '/plugin.json')) {
            $meta = PluginMetaParser::parsePluginJson((string) file_get_contents($path . '/plugin.json'));
        }
        if ($meta !== null) {
            if ($meta['maxVersion'] !== null && PluginMetaParser::maxVersionExcludesBase($meta['maxVersion'])) {
                $findings[] = sprintf('Laut Hersteller nur bis Shopware %s freigegeben (nuevo5 baut auf %s auf).', $meta['maxVersion'], BASE_VERSION);
                $advice[] = 'Neuere Fassung des Plugins beim Hersteller besorgen.';
            }
            if (\in_array(BASE_VERSION, $meta['blacklist'], true)) {
                $findings[] = sprintf('Der Hersteller schließt Shopware %s ausdrücklich aus.', BASE_VERSION);
            }
        }

        if (is_file($path . '/composer.json')) {
            $constraint = PluginMetaParser::phpConstraintFromComposerJson((string) file_get_contents($path . '/composer.json'));
            if ($constraint !== null) {
                $allowed = Constraint::allowedTargetVersions($constraint);
                if ($allowed === []) {
                    $findings[] = sprintf('composer.json verlangt PHP „%s“ – das schließt PHP 8.3, 8.4 und 8.5 aus.', $constraint);
                    $advice[] = 'Beim Hersteller eine Fassung für PHP 8.3+ anfordern.';
                } elseif ($allowed === null) {
                    $findings[] = sprintf('composer.json verlangt PHP „%s“ (nicht automatisch auswertbar, bitte selbst prüfen).', $constraint);
                }
            }
        }

        $scan = $this->scanPluginFiles($path);
        if ($scan['encoded'] !== []) {
            $encoders = array_keys($scan['encoded']);
            $findings[] = sprintf('Verschlüsselte Dateien gefunden (%s, Anzahl: %d).', implode(', ', $encoders), array_sum($scan['encoded']));
            $advice[] = 'Verschlüsselte Plugins sind eine Altlast: Shopware hat die ionCube-Prüfung mit Version 5.5 aus dem Plugin-Manager entfernt (UPGRADE-5.5.md), und niemand außer dem Hersteller kann sie anpassen. Das Plugin entfernen, wenn es nicht mehr gebraucht wird, sonst beim Hersteller eine aktuelle, unverschlüsselte Fassung oder eine Fassung für die neue PHP-Version anfordern.';
            if ($isActive) {
                foreach ($encoders as $encoder) {
                    $this->encodersInUse[] = $encoder;
                }
            }
        }
        if ($scan['mpdf']) {
            $findings[] = 'Nutzt die PDF-Bibliothek mPDF direkt. nuevo5 liefert mPDF nicht mehr mit (Belege entstehen mit Dompdf).';
            $advice[] = 'Beim Hersteller nachfragen; das Plugin muss mPDF selbst mitbringen.';
        }
        if ($scan['coreNamespace'] !== []) {
            $findings[] = 'Legt Klassen im Namensraum des Kerns an (z. B. ' . $scan['coreNamespace'][0] . '). Das kann Kernklassen ersetzen und nach dem Umstieg brechen.';
        }
        if ($scan['coreServices'] !== []) {
            $findings[] = 'Ersetzt Dienste des Kerns ohne „decorates“ (z. B. ' . $scan['coreServices'][0] . ').';
        }
        if ($scan['truncated']) {
            $findings[] = 'Sehr viele Dateien; nur die ersten ' . $scan['limit'] . ' wurden geprüft.';
        }

        if ($findings === []) {
            return;
        }
        $hasProblem = $scan['encoded'] !== [] || $scan['mpdf'] || $advice !== [] || $scan['coreNamespace'] !== [] || $scan['coreServices'] !== [];
        $this->report->add(
            'Plugins',
            $hasProblem ? $warn : STATUS_OK,
            $title,
            trim(implode(' ', $findings) . $suffix),
            $advice !== [] ? implode(' ', array_unique($advice)) : 'Plugin nach dem Umstieg in der Testkopie gezielt ausprobieren.'
        );
    }

    /**
     * @return array{encoded: array<string, int>, mpdf: bool, coreNamespace: list<string>, coreServices: list<string>, truncated: bool, limit: int}
     */
    private function scanPluginFiles(string $path): array
    {
        $limit = 3000;
        $result = ['encoded' => [], 'mpdf' => false, 'coreNamespace' => [], 'coreServices' => [], 'truncated' => false, 'limit' => $limit];
        $count = 0;
        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $filePath = $file->getPathname();
                if (Util::contains($filePath, \DIRECTORY_SEPARATOR . 'vendor' . \DIRECTORY_SEPARATOR) && substr($filePath, -4) !== '.php') {
                    continue;
                }
                $extension = strtolower($file->getExtension());
                if ($extension === 'xml' && basename($filePath) === 'services.xml') {
                    foreach ($this->coreServiceOverrides((string) @file_get_contents($filePath)) as $id) {
                        $result['coreServices'][] = $id;
                    }
                    continue;
                }
                if ($extension !== 'php') {
                    continue;
                }
                if (++$count > $limit) {
                    $result['truncated'] = true;
                    break;
                }
                $handle = @fopen($filePath, 'rb');
                if ($handle === false) {
                    continue;
                }
                $head = (string) fread($handle, EncoderDetector::HEAD_BYTES);
                fclose($handle);
                $encoder = EncoderDetector::detect($head);
                if ($encoder !== null) {
                    $result['encoded'][$encoder] = ($result['encoded'][$encoder] ?? 0) + 1;
                    continue;
                }
                if (Util::contains($filePath, \DIRECTORY_SEPARATOR . 'vendor' . \DIRECTORY_SEPARATOR)) {
                    continue;
                }
                $content = (string) @file_get_contents($filePath, false, null, 0, 262144);
                if (!$result['mpdf'] && preg_match('/\\\\?Mpdf\\\\Mpdf\b|new\s+\\\\?mPDF\s*\(/', $content)) {
                    $result['mpdf'] = true;
                }
                if (\count($result['coreNamespace']) < 3 && preg_match('/^\s*namespace\s+(Shopware\\\\(?:Bundle|Components|Models|Core|Controllers|Kernel)[\w\\\\]*)\s*;/m', $content, $match)) {
                    $result['coreNamespace'][] = $match[1];
                }
            }
        } catch (UnexpectedValueException $e) {
            // Unreadable directory: report what was found so far.
        }

        return $result;
    }

    private function checkPhpBinaries(): void
    {
        if (!\function_exists('proc_open') || !\function_exists('escapeshellarg')) {
            return;
        }
        $path = (string) getenv('PATH');
        if ($path === '') {
            return;
        }
        $found = [];
        foreach (TARGET_PHP_VERSIONS as $version) {
            foreach (['php' . $version, 'php' . str_replace('.', '', $version)] as $binary) {
                foreach (explode(\PATH_SEPARATOR, $path) as $dir) {
                    $candidate = rtrim($dir, '/') . '/' . $binary;
                    if (is_file($candidate) && is_executable($candidate)) {
                        $found[$version] = $candidate;
                        break 2;
                    }
                }
            }
        }
        if ($found === []) {
            $this->report->add('PHP', STATUS_OK, 'Neue PHP-Version auf der Kommandozeile', 'Im Suchpfad wurde kein php8.3, php8.4 oder php8.5 gefunden. Das ist kein Fehler: Viele Hoster stellen die PHP-Version nur über ihre Verwaltungsoberfläche um.');

            return;
        }
        foreach ($found as $version => $binary) {
            $versionOutput = $this->runCommand($binary, '-v');
            $modules = $this->runCommand($binary, '-m');
            if ($versionOutput === null || $modules === null) {
                continue;
            }
            $firstLine = strtok($versionOutput, "\n");
            $loaded = array_map('strtolower', array_map('trim', explode("\n", $modules)));
            $missing = [];
            foreach (self::requiredExtensions() as $extension) {
                if (!\in_array(strtolower($extension), $loaded, true)) {
                    $missing[] = $extension;
                }
            }
            foreach (array_unique($this->encodersInUse) as $encoder) {
                $loader = EncoderDetector::loaderExtension($encoder);
                if ($loader !== null && !\in_array(strtolower($loader), $loaded, true)) {
                    $missing[] = $loader . ' (für verschlüsselte Plugins)';
                }
            }
            if ($missing === []) {
                $this->report->add('PHP', STATUS_OK, 'PHP ' . $version . ' auf der Kommandozeile', sprintf('%s (%s): alle benötigten Erweiterungen vorhanden.', basename($binary), $firstLine !== false ? trim($firstLine) : ''));
            } else {
                $this->report->add('PHP', STATUS_WARNING, 'PHP ' . $version . ' auf der Kommandozeile', sprintf('%s (%s): es fehlen %s.', basename($binary), $firstLine !== false ? trim($firstLine) : '', implode(', ', $missing)), 'Fehlende Erweiterungen für diese PHP-Version installieren, wenn der Shop damit laufen soll. Ob gd JPEG und FreeType kann, zeigt diese Abfrage nicht.');
            }
        }
    }

    private function runCommand(string $binary, string $argument): ?string
    {
        $process = @proc_open(escapeshellarg($binary) . ' ' . $argument, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!\is_resource($process)) {
            return null;
        }
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return $output;
    }

    private function checkThemes(): void
    {
        if ($this->pdo === null) {
            return;
        }
        $themes = $this->rows('SELECT t.id, t.template, t.name, t.author, t.version, t.parent_id, t.plugin_id, p.template AS parent FROM s_core_templates t LEFT JOIN s_core_templates p ON p.id = t.parent_id ORDER BY t.id');
        $shops = $this->rows('SELECT s.name, t.template, t.version FROM s_core_shops s LEFT JOIN s_core_templates t ON t.id = s.template_id WHERE s.main_id IS NULL');
        $byId = [];
        foreach ($themes as $theme) {
            $byId[(int) $theme['id']] = $theme;
        }

        $custom = [];
        foreach ($themes as $theme) {
            if (\in_array($theme['template'], ['Bare', 'Responsive'], true) || (int) $theme['version'] < 3) {
                continue;
            }
            $chain = [];
            $current = $theme;
            $guard = 0;
            while ($current !== null && $current['parent_id'] !== null && $guard++ < 20) {
                $chain[] = (string) $current['parent'];
                $current = $byId[(int) $current['parent_id']] ?? null;
            }
            $custom[] = sprintf('%s (%s), Hersteller: %s, erbt von: %s%s', $theme['name'], $theme['template'], $theme['author'] ?: 'unbekannt', $chain !== [] ? implode(' → ', $chain) : 'nichts', $theme['plugin_id'] !== null ? ', gehört zu einem Plugin' : '');
        }

        $old = [];
        $used = [];
        foreach ($shops as $shop) {
            $used[] = $shop['name'] . ': ' . ($shop['template'] ?? 'kein Theme');
            if ($shop['version'] !== null && (int) $shop['version'] < 3) {
                $old[] = $shop['name'] . ': ' . $shop['template'];
            }
        }

        if ($old !== []) {
            $this->report->add('Themes', STATUS_WARNING, 'Alte Templates', 'Shops nutzen Templates aus Shopware 4 (vor dem Theme-System von Shopware 5).', 'Auf ein Theme auf Basis von „Responsive“ umstellen.', $old);
        }
        $this->report->add('Themes', STATUS_OK, 'Themes der Shops', 'Verwendete Themes je Hauptshop.', '', $used);
        if ($custom !== []) {
            $this->report->add('Themes', STATUS_OK, 'Eigene Themes', 'Anzahl eigener Themes: ' . \count($custom) . '. Themes, die von „Responsive“ erben und nur Vorlagen und LESS anpassen, laufen in der Regel weiter; mit dem ersten Release kommt aber Smarty 4, dann können Vorlagen Anpassungen brauchen (siehe Roadmap).', 'Nach dem Umstieg die Themes neu kompilieren lassen und die Storefront in der Testkopie durchklicken.', $custom);
        }
        $this->checkThemeLabels();
    }

    /**
     * Fields with a placeholder but without a label in the templates of own themes (accessibility of the storefront).
     */
    private function checkThemeLabels(): void
    {
        $directories = array_merge(
            glob($this->root . '/themes/Frontend/*', GLOB_ONLYDIR) ?: [],
            glob($this->root . '/custom/plugins/*/Resources/Themes/Frontend/*', GLOB_ONLYDIR) ?: [],
            glob($this->root . '/engine/Shopware/Plugins/{Community,Local}/*/*/Themes/Frontend/*', GLOB_ONLYDIR | GLOB_BRACE) ?: []
        );
        $found = [];
        $files = 0;
        foreach ($directories as $directory) {
            if (\in_array(basename($directory), ['Bare', 'Responsive'], true) && strpos($directory, $this->root . '/themes/') === 0) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || $file->getExtension() !== 'tpl' || ++$files > 5000) {
                    continue;
                }
                $content = @file_get_contents($file->getPathname(), false, null, 0, 1048576);
                if (!\is_string($content)) {
                    continue;
                }
                foreach (TemplateLabelScanner::unlabelledFields($content) as $field) {
                    $found[] = substr($file->getPathname(), \strlen($this->root) + 1) . ':' . $field;
                }
            }
        }
        if ($found !== []) {
            $count = \count($found);
            $this->report->add('Themes', STATUS_WARNING, 'Eingabefelder ohne Label', sprintf('%d Eingabefeld(er) in eigenen Themes haben nur einen Platzhalter und kein Label. Der Platzhalter verschwindet bei der Eingabe und wird von Hilfsmitteln nicht zuverlässig vorgelesen (WCAG 2.1, 1.3.1 und 3.3.2). Prüfung nach dem Text der Vorlagen, Treffer bitte ansehen.', $count), 'Ein Label ergänzen (sichtbar oder nur für Screenreader, z. B. Klasse „is--visually-hidden“, mit for=„<id>“) oder aria-label setzen; der Platzhalter kann als Beispiel bleiben.', \array_slice($found, 0, 50));
        }
    }

    private function checkAdminPaths(): void
    {
        $segments = self::adminPathSegments($this->config);
        $advice = 'Die SEO-URL ändern (z. B. Kategorie oder Einkaufswelt umbenennen) oder in config.php einen anderen Pfad für das neue Backend einstellen: \'admin\' => [\'path\' => \'verwaltung\', \'api_path\' => \'verwaltung-api\'].';

        $entries = [];
        foreach ($segments as $segment) {
            if (file_exists($this->root . '/' . $segment)) {
                $entries[] = $segment;
            }
        }
        if ($entries !== []) {
            $this->report->add('Shop-Pfade', STATUS_WARNING, 'Verzeichnisse mit Pfaden des neuen Backends', 'Im Shop-Verzeichnis gibt es Dateien oder Verzeichnisse mit Namen, die nuevo5 für das neue Backend nutzt. Der Webserver liefert sie direkt aus; das neue Backend wäre unter diesem Pfad nicht erreichbar.', 'Die Einträge umbenennen oder verschieben, oder in config.php einen anderen Pfad einstellen.', $entries);
        }

        if ($this->pdo === null) {
            return;
        }
        $conditions = [];
        foreach ($segments as $segment) {
            $conditions[] = 'r.path LIKE ' . $this->pdo->quote(addcslashes($segment, '%_\\') . '%');
        }
        $rows = $this->rows('SELECT r.path, s.name AS shop FROM s_core_rewrite_urls r LEFT JOIN s_core_shops s ON s.id = r.subshopID WHERE r.main = 1 AND (' . implode(' OR ', $conditions) . ') ORDER BY r.path LIMIT 500');
        $shops = [];
        foreach ($rows as $row) {
            $shops[(string) $row['path']][] = (string) ($row['shop'] ?? '?');
        }
        $collisions = self::adminPathCollisions(array_keys($shops), $segments);
        if ($collisions === []) {
            $this->report->add('Shop-Pfade', STATUS_OK, 'Pfade des neuen Backends', 'Keine SEO-URL beginnt mit einem Pfad des neuen Backends (' . implode(', ', $segments) . ').');

            return;
        }
        $details = [];
        foreach ($collisions as $path) {
            $details[] = '/' . $path . ' (Shop: ' . implode(', ', array_unique($shops[$path])) . ')';
        }
        $this->report->add('Shop-Pfade', STATUS_WARNING, 'SEO-URLs auf Pfaden des neuen Backends', 'Diese SEO-URLs beginnen mit einem Pfad, den nuevo5 für das neue Backend nutzt (' . implode(', ', $segments) . '). Die Pfade des Backends haben Vorrang; die Seiten wären unter diesen Adressen nicht mehr erreichbar. Betroffen sind Shops ohne eigenen Unterpfad.', $advice, $details);
    }

    private function checkDiskAndPermissions(): void
    {
        $free = @disk_free_space($this->root);
        $size = null;
        $complete = true;
        if ($this->measureSize) {
            [$size, $complete] = $this->directorySize($this->root, 30.0);
        }
        $dbSize = $this->pdo !== null ? $this->scalar('SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = DATABASE()') : null;

        if ($free === false) {
            $this->report->add('Speicherplatz', STATUS_WARNING, 'Freier Speicherplatz', 'Der freie Speicherplatz ließ sich nicht ermitteln.', 'Selbst prüfen, ob Platz für eine vollständige Sicherung und das neue Paket da ist.');
        } else {
            // Backup of files and database on the same disk plus room for the new code (rough estimate: 1 GB).
            $needed = ($size ?? 0) + (float) ($dbSize ?? 0) + 1024 * 1024 * 1024;
            $details = ['frei: ' . Util::formatBytes((float) $free)];
            if ($size !== null) {
                $details[] = 'Shop-Dateien: ' . ($complete ? '' : 'mindestens ') . Util::formatBytes((float) $size) . ($complete ? '' : ' (Messung nach 30 Sekunden abgebrochen)');
            }
            if ($dbSize !== null) {
                $details[] = 'Datenbank: ' . Util::formatBytes((float) $dbSize);
            }
            if ($size === null) {
                $this->report->add('Speicherplatz', STATUS_OK, 'Freier Speicherplatz', 'Größe der Shop-Dateien nicht gemessen (--ohne-groesse).', 'Für eine Sicherung im selben Speicher braucht es etwa so viel freien Platz wie Shop-Dateien und Datenbank zusammen, plus rund 1 GB für das neue Paket.', $details);
            } elseif ($free < $needed) {
                $this->report->add('Speicherplatz', STATUS_WARNING, 'Freier Speicherplatz', 'Vermutlich zu wenig Platz, um Sicherung und neues Paket auf demselben Speicher abzulegen (geschätzt nötig: ' . Util::formatBytes($needed) . ').', 'Platz schaffen oder die Sicherung auf einem anderen Speicher ablegen (empfohlen ohnehin: eine Kopie außerhalb des Servers).', $details);
            } else {
                $this->report->add('Speicherplatz', STATUS_OK, 'Freier Speicherplatz', 'Genug Platz für eine Sicherung und das neue Paket (geschätzt nötig: ' . Util::formatBytes($needed) . ').', 'Zusätzlich eine Kopie der Sicherung außerhalb des Servers aufbewahren.', $details);
            }
        }

        $paths = ['.', 'engine', 'engine/Shopware', 'engine/Library', 'vendor', 'recovery', 'themes', 'themes/Frontend', 'web', 'web/cache', 'var', 'var/cache', 'var/log', 'files', 'media', 'custom/plugins', 'engine/Shopware/Plugins/Community', 'shopware.php', 'engine/Shopware/Kernel.php', '.htaccess'];
        $notWritable = [];
        foreach ($paths as $relative) {
            $full = $relative === '.' ? $this->root : $this->root . '/' . $relative;
            if (!file_exists($full)) {
                continue;
            }
            if (!is_writable($full)) {
                $notWritable[] = $relative === '.' ? '(Wurzelverzeichnis)' : $relative;
            }
        }
        $ownerHint = '';
        if (\function_exists('posix_geteuid')) {
            $owner = @fileowner($this->root . '/shopware.php');
            if ($owner !== false && $owner !== posix_geteuid()) {
                $ownerHint = ' Die Shop-Dateien gehören einem anderen Benutzer als dem, der den Check ausführt; das Ergebnis gilt nur für den aktuellen Benutzer.';
            }
        }
        if ($notWritable === []) {
            $this->report->add('Schreibrechte', STATUS_OK, 'Schreibrechte', 'Die geprüften Verzeichnisse und Dateien sind beschreibbar. Der Umstieg ersetzt fast alle Programmdateien.' . $ownerHint);
        } else {
            $this->report->add('Schreibrechte', STATUS_WARNING, 'Schreibrechte', 'Nicht beschreibbar für den aktuellen Benutzer: ' . implode(', ', $notWritable) . '.' . $ownerHint, 'Den Umstieg als Eigentümer der Shop-Dateien ausführen oder die Rechte anpassen (beim Hoster nachfragen).');
        }
    }

    /**
     * @return array{0: float, 1: bool} size in bytes and whether the measurement is complete
     */
    private function directorySize(string $path, float $seconds): array
    {
        $start = microtime(true);
        $size = 0.0;
        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
            $i = 0;
            foreach ($iterator as $file) {
                if ($file->isFile() && !$file->isLink()) {
                    $size += (float) $file->getSize();
                }
                if ((++$i % 2000) === 0 && microtime(true) - $start > $seconds) {
                    return [$size, false];
                }
            }
        } catch (Throwable $e) {
            return [$size, false];
        }

        return [$size, true];
    }

    private function checkChangedFeatures(): void
    {
        $details = [
            'Plugin-Store und Shopware-Konto sind abgeschaltet: Plugins werden als ZIP-Datei über „Plugin hochladen“ installiert, Store-Updates und Lizenzabgleich entfallen.',
            'Das Update über das Backend (Update-Assistent) ist abgeschaltet; Updates von nuevo5 kommen als Paket aus dem Projekt.',
            'Kein Nutzungs-Tracking mehr an die shopware AG.',
            'Das Dashboard-Widget „nuevo5 News“ lädt Nachrichten von nuevo5.de (höchstens alle 8 Stunden, abschaltbar unter Einstellungen > Grundeinstellungen > System > Backend: „nuevo5-News von nuevo5.de abrufen“).',
            'Belege (Rechnung, Lieferschein, Gutschrift, Storno) entstehen mit Dompdf statt mPDF. Eigene Belegvorlagen nach dem Umstieg mit einer Probe-Rechnung prüfen.',
            'Texte, Links und Logos der shopware AG sind ersetzt; die Migrationen ändern nur Texte, die noch genau dem Auslieferungsstand entsprechen. Eigene Texte bleiben.',
            'Die Grundeinstellung „Shopware-Lizenz“ entfällt; kommerzielle Editionen der shopware AG werden nicht unterstützt.',
        ];
        $this->report->add('Änderungen in nuevo5', STATUS_OK, 'Was sich für Betreiber ändert', 'Diese Änderungen von nuevo5 gegenüber Shopware 5.7.20 sollten Betreiber kennen (vollständig in CHANGELOG.md).', '', $details);

        if ($this->pdo === null) {
            return;
        }
        $licenses = $this->rows('SELECT module, label, active FROM s_core_licenses ORDER BY module');
        if ($licenses !== []) {
            $list = [];
            foreach ($licenses as $license) {
                $list[] = $license['module'] . ($license['label'] !== '' ? ' (' . $license['label'] . ')' : '') . ((int) $license['active'] === 1 ? '' : ' – inaktiv');
            }
            $this->report->add('Änderungen in nuevo5', STATUS_OK, 'Lizenzen in s_core_licenses', 'Im Shop sind Lizenzeinträge hinterlegt. Sie bleiben beim Umstieg unverändert erhalten, und der lokale Lizenzmechanismus von Shopware 5 (Auswertung dieser Einträge im Shop) läuft in nuevo5 unverändert weiter. Der Abgleich mit dem Store der shopware AG ist in nuevo5 standardmäßig abgeschaltet (config.php: store.enabled); kommerzielle Editionen der shopware AG werden nicht unterstützt.', 'Nach dem Umstieg prüfen, ob lizenzierte Plugins wie gewohnt laufen.', $list);
        }
    }

    private function pluginSourceLabel(string $namespace, string $source): string
    {
        if ($namespace === 'ShopwarePlugins') {
            return 'custom/plugins';
        }
        if ($namespace === 'ProjectPlugins') {
            return 'custom/project';
        }
        switch ($source) {
            case 'Default':
                return 'Standard (mitgeliefert)';
            case 'Community':
                return 'Community (meist aus dem Store)';
            case 'Local':
                return 'Local (eigene oder lokal installierte Plugins)';
            default:
                return $source !== '' ? $source : 'unbekannt';
        }
    }

    private function pluginPath(string $namespace, string $source, string $name): ?string
    {
        if ($namespace === 'ShopwarePlugins') {
            return $this->root . '/custom/plugins/' . $name;
        }
        if ($namespace === 'ProjectPlugins') {
            return $this->root . '/custom/project/' . $name;
        }
        if ($source === '' || !preg_match('/^\w+$/', $source . $namespace . $name)) {
            return null;
        }

        return $this->root . '/engine/Shopware/Plugins/' . $source . '/' . $namespace . '/' . $name;
    }

    private function currentUser(): string
    {
        if (\function_exists('posix_geteuid') && \function_exists('posix_getpwuid')) {
            $info = posix_getpwuid(posix_geteuid());
            if (\is_array($info)) {
                return (string) $info['name'];
            }
        }
        $user = getenv('USER') ?: getenv('USERNAME');

        return \is_string($user) && $user !== '' ? $user : 'unbekannt';
    }

    private function scalar(string $sql): ?string
    {
        if ($this->pdo === null) {
            return null;
        }
        try {
            $statement = $this->pdo->query($sql);
            $value = $statement !== false ? $statement->fetchColumn() : false;
        } catch (Throwable $e) {
            return null;
        }

        return $value === false || $value === null ? null : (string) $value;
    }

    private function scalarInt(string $sql): ?int
    {
        $value = $this->scalar($sql);

        return $value === null ? null : (int) $value;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql): array
    {
        if ($this->pdo === null) {
            return [];
        }
        try {
            $statement = $this->pdo->query($sql);

            return $statement !== false ? array_values($statement->fetchAll(PDO::FETCH_ASSOC)) : [];
        } catch (Throwable $e) {
            $this->report->add('Datenbank', STATUS_WARNING, 'Abfrage nicht möglich', 'Eine Abfrage ist fehlgeschlagen: ' . $this->redactor->redact($e->getMessage()), 'Möglicherweise fehlt eine Tabelle oder Spalte; der Shop ist dann nicht auf dem erwarteten Stand.');

            return [];
        }
    }
}

final class Renderer
{
    public static function text(Report $report): string
    {
        $out = 'nuevo5-Umstiegs-Check ' . CHECK_VERSION . "\n";
        $out .= str_repeat('=', 60) . "\n";
        $out .= "Nur lesend: Der Check ändert nichts an Dateien oder Datenbank.\n";
        $open = [];
        foreach ($report->grouped() as $section => $results) {
            $out .= "\n## " . $section . "\n\n";
            foreach ($results as $result) {
                $out .= sprintf("[%s] %s\n", $result->status, $result->title);
                $out .= self::wrap($result->message, '    ');
                foreach ($result->details as $detail) {
                    $out .= self::wrap('- ' . $detail, '      ');
                }
                if ($result->advice !== '') {
                    $out .= self::wrap('Empfehlung: ' . $result->advice, '    ');
                }
                $out .= "\n";
                if ($result->status !== STATUS_OK) {
                    $open[] = sprintf('[%s] %s: %s', $result->status, $section, $result->title);
                }
            }
        }
        $out .= str_repeat('=', 60) . "\n";
        $out .= sprintf("Zusammenfassung: %d OK, %d Warnungen, %d Fehler\n", $report->count(STATUS_OK), $report->count(STATUS_WARNING), $report->count(STATUS_ERROR));
        foreach ($open as $line) {
            $out .= self::wrap($line, '  ');
        }
        $out .= $report->summary() . "\n";
        $out .= "Hinweis: nuevo5 ist eine Vorabversion und nicht für den Produktivbetrieb freigegeben.\n";
        $out .= "Den Umstieg immer zuerst in einer Testkopie des Shops ausprobieren. Diese Datei danach löschen.\n";

        return $out;
    }

    public static function json(Report $report): string
    {
        $results = [];
        foreach ($report->getResults() as $result) {
            $results[] = $result->toArray();
        }
        $json = json_encode([
            'check' => 'nuevo5-umstiegs-check',
            'version' => CHECK_VERSION,
            'php' => PHP_VERSION,
            'ergebnis' => ['exit_code' => $report->exitCode(), 'zusammenfassung' => $report->summary(), 'ok' => $report->count(STATUS_OK), 'warnungen' => $report->count(STATUS_WARNING), 'fehler' => $report->count(STATUS_ERROR)],
            'pruefungen' => $results,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return ($json !== false ? $json : '{}') . "\n";
    }

    private static function wrap(string $text, string $indent): string
    {
        return $indent . wordwrap($text, 100 - \strlen($indent), "\n" . $indent, false) . "\n";
    }
}

/**
 * @param list<string> $argv
 *
 * @return array{json: bool, report: ?string, shop: ?string, size: bool, help: bool, unknown: list<string>}
 */
function parseArguments(array $argv): array
{
    $options = ['json' => false, 'report' => null, 'shop' => null, 'size' => true, 'help' => false, 'unknown' => []];
    foreach (\array_slice($argv, 1) as $argument) {
        if ($argument === '--json') {
            $options['json'] = true;
        } elseif ($argument === '--ohne-groesse') {
            $options['size'] = false;
        } elseif ($argument === '--hilfe' || $argument === '--help' || $argument === '-h') {
            $options['help'] = true;
        } elseif (Util::startsWith($argument, '--bericht=')) {
            $options['report'] = substr($argument, \strlen('--bericht='));
        } elseif (Util::startsWith($argument, '--shop=')) {
            $options['shop'] = substr($argument, \strlen('--shop='));
        } else {
            $options['unknown'][] = $argument;
        }
    }

    return $options;
}

/**
 * @param list<string> $argv
 */
function main(array $argv): int
{
    if (\PHP_SAPI !== 'cli') {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo "Der nuevo5-Umstiegs-Check läuft nur auf der Kommandozeile: php nuevo5-umstiegs-check.php\n";
        echo "Bitte diese Datei aus dem öffentlich erreichbaren Verzeichnis löschen.\n";

        return 2;
    }

    $options = parseArguments($argv);
    if ($options['help'] || $options['unknown'] !== []) {
        if ($options['unknown'] !== []) {
            fwrite(\STDERR, 'Unbekannte Angabe: ' . implode(' ', $options['unknown']) . "\n\n");
        }
        echo 'nuevo5-Umstiegs-Check ' . CHECK_VERSION . " – prüft einen Shopware-5-Shop vor dem Umstieg auf nuevo5 (nur lesend).\n\n";
        echo "Aufruf (im Wurzelverzeichnis des Shops):\n  php nuevo5-umstiegs-check.php [Optionen]\n\n";
        echo "Optionen:\n";
        echo "  --json            Ergebnis als JSON ausgeben\n";
        echo "  --bericht=DATEI   Ergebnis zusätzlich in DATEI schreiben (wird nicht überschrieben, wenn sie existiert)\n";
        echo "  --shop=PFAD       Shop-Verzeichnis, falls die Datei nicht im Wurzelverzeichnis liegt\n";
        echo "  --ohne-groesse    Größe der Shop-Dateien nicht messen (schneller)\n";
        echo "  --hilfe           Diese Hilfe\n\n";
        echo "Exit-Code: 0 = Umstieg möglich, 1 = mit Warnungen, 2 = nicht empfohlen oder Check nicht möglich.\n";

        return $options['unknown'] !== [] ? 2 : 0;
    }

    $root = $options['shop'] !== null ? $options['shop'] : __DIR__;
    $real = realpath($root);
    $report = new Report();
    $checker = new Checker($real !== false ? $real : $root, $report, $options['size']);
    try {
        $checker->run();
    } catch (Throwable $e) {
        $report->add('Prüfumgebung', STATUS_ERROR, 'Unerwarteter Fehler', 'Der Check ist abgebrochen (' . \get_class($e) . ' in Zeile ' . $e->getLine() . ').', 'Bitte als Fehler im Projekt melden, ohne Zugangsdaten oder Kundendaten.');
    }

    $output = $options['json'] ? Renderer::json($report) : Renderer::text($report);
    echo $output;

    if ($options['report'] !== null && $options['report'] !== '') {
        if (file_exists($options['report'])) {
            fwrite(\STDERR, 'Berichtsdatei existiert bereits und wird nicht überschrieben: ' . $options['report'] . "\n");
        } elseif (@file_put_contents($options['report'], $output) === false) {
            fwrite(\STDERR, 'Berichtsdatei konnte nicht geschrieben werden: ' . $options['report'] . "\n");
        } else {
            fwrite(\STDERR, 'Bericht gespeichert: ' . $options['report'] . "\n");
        }
    }

    return $report->exitCode();
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(main($argv ?? []));
}
