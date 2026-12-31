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
 * nuevo5-Umstiegs-Assistent: leads from Shopware 5.7 to nuevo5 and back, in the browser and on the console.
 *
 * Put this file and the package of nuevo5 (nuevo5-….zip) into the root directory of the shop, then open
 * https://your-shop/nuevo5-umstieg.php or run:
 *
 *     php nuevo5-umstieg.php hilfe
 *
 * Instructions (German): docs/handbuch/umstieg-von-shopware-5.md
 *
 * What it does, in this order: check (nuevo5-umstiegs-check.php from the package), close the shop, back up files and
 * database, read the backup again, count, disable the plugins that do not fit, unpack the package, hand over to the
 * updater of nuevo5. The way back is possible at any time from the backup of this file.
 *
 * Constraints, on purpose:
 *  - one file without shop code, PHP 7.4 to 8.5: it must also run when neither the old nor the new shop does,
 *  - every step works in short pieces and goes on where it stopped,
 *  - no network calls, no JavaScript,
 *  - access only for people who can read the files of the shop (nuevo5-umstieg-code.php).
 */

declare(strict_types=1);

namespace Nuevo5\Umstieg;

use FilesystemIterator;
use PDO;
use PDOException;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

const VERSION = '1.0.0';
/** Lowest PHP version of nuevo5. */
const TARGET_PHP = '8.3.0';
/** The backend of nuevo5 shows the report after the migration there, below the path of the backend. */
const REPORT_PATH = 'migration-report';

/**
 * A message for the operator: says what to do, not only what is wrong.
 */
final class Problem extends RuntimeException
{
}

final class Files
{
    public const DENY = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n";

    public static function write(string $file, string $content, int $mode = 0644): void
    {
        self::makeDirectory(\dirname($file));
        $temporary = $file . '.neu';
        if (@file_put_contents($temporary, $content) !== \strlen($content)) {
            @unlink($temporary);
            throw new Problem(sprintf('„%s“ kann nicht geschrieben werden. Ist der Speicherplatz voll, oder gehören die Dateien einem anderen Benutzer?', $file));
        }
        @chmod($temporary, $mode);
        if (!@rename($temporary, $file)) {
            @unlink($temporary);
            throw new Problem(sprintf('„%s“ kann nicht ersetzt werden. Prüfe die Schreibrechte.', $file));
        }
        if (\function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    public static function makeDirectory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new Problem(sprintf('Das Verzeichnis „%s“ kann nicht angelegt werden. Prüfe die Schreibrechte.', $directory));
        }
    }

    /**
     * Deletes a file or directory, never what a link points to; false if the deadline came first.
     */
    public static function remove(string $path, float $deadline = \INF): bool
    {
        if (is_link($path) || is_file($path)) {
            if (!@unlink($path)) {
                throw new Problem(sprintf('„%s“ kann nicht gelöscht werden. Prüfe die Schreibrechte.', $path));
            }

            return true;
        }
        if (!is_dir($path)) {
            return true;
        }
        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (microtime(true) > $deadline || !self::remove($path . '/' . $name, $deadline)) {
                return false;
            }
        }
        if (!@rmdir($path)) {
            throw new Problem(sprintf('Das Verzeichnis „%s“ kann nicht gelöscht werden. Prüfe die Schreibrechte.', $path));
        }

        return true;
    }

    /**
     * Contents of config.php. Some plugins let config.php load a class that needs classes of the shop: they are looked up
     * in the lists of Composer, without starting the autoloader of the shop, which stops on another PHP version.
     *
     * @return mixed whatever the file returns
     */
    public static function config(string $root)
    {
        $lists = [];
        $load = static function (string $class) use ($root, &$lists): void {
            foreach (['classmap', 'psr4'] as $name) {
                $file = $root . '/vendor/composer/autoload_' . $name . '.php';
                $lists[$name] = $lists[$name] ?? (is_file($file) ? (array) include $file : []);
            }
            $files = [$lists['classmap'][$class] ?? ''];
            foreach ($lists['psr4'] as $prefix => $directories) {
                if (strncmp($class, (string) $prefix, \strlen((string) $prefix)) === 0) {
                    foreach ((array) $directories as $directory) {
                        $files[] = $directory . '/' . str_replace('\\', '/', substr($class, \strlen((string) $prefix))) . '.php';
                    }
                }
            }
            foreach ($files as $file) {
                if ($file !== '' && is_file($file)) {
                    include_once $file;

                    return;
                }
            }
        };
        spl_autoload_register($load);
        ob_start();
        try {
            return include $root . '/config.php';
        } finally {
            ob_end_clean();
            spl_autoload_unregister($load);
        }
    }

    /**
     * Relative path without tricks, or null.
     */
    public static function safeName(string $name): ?string
    {
        if ($name === '' || $name[0] === '/' || strpos($name, '\\') !== false || strpos($name, "\0") !== false || preg_match('#(^|/)\.{1,2}(/|$)|//|^[a-z]:#i', $name)) {
            return null;
        }

        return $name;
    }

    public static function size(float $bytes): string
    {
        foreach (['Byte', 'KB', 'MB', 'GB', 'TB'] as $unit) {
            if ($bytes < 1024 || $unit === 'TB') {
                break;
            }
            $bytes /= 1024;
        }

        return number_format($bytes, $bytes < 10 && $unit !== 'Byte' ? 1 : 0, ',', '.') . ' ' . $unit;
    }
}

/**
 * A .gz file that grows in pieces. Every piece is a complete gzip member, so the usual programs read the whole file,
 * and this class reads or repeats a single piece. The index next to it has offset, length and checksum of each piece.
 */
final class PackedFile
{
    /**
     * @var string
     */
    private $file;

    /**
     * @var list<array{0: int, 1: int, 2: int, 3: mixed}>|null offset, packed length, checksum of the content, mark
     */
    private $index;

    public function __construct(string $file)
    {
        $this->file = $file;
    }

    /**
     * Forgets everything behind the given number of pieces: left over from a step that was interrupted.
     */
    public function truncate(int $pieces): void
    {
        $index = $pieces > 0 ? \array_slice($this->index(), 0, $pieces) : [];
        if (\count($index) !== $pieces) {
            throw new Problem(sprintf('„%s“ ist unvollständig. Beginne die Sicherung neu.', basename($this->file)));
        }
        $last = $pieces > 0 ? $index[$pieces - 1] : [0, 0];
        $length = max(0, $last[0] + $last[1]);
        $handle = @fopen($this->file, 'cb');
        if ($handle === false || !ftruncate($handle, $length)) {
            throw new Problem(sprintf('„%s“ kann nicht geschrieben werden.', $this->file));
        }
        fclose($handle);
        @chmod($this->file, 0600);
        $this->index = $index;
        $lines = '';
        foreach ($index as $piece) {
            $lines .= json_encode($piece) . "\n";
        }
        Files::write($this->file . '.index', $lines, 0600);
    }

    /**
     * @param mixed $mark kept in the index
     */
    public function append(string $content, $mark): void
    {
        $this->index();
        clearstatcache(true, $this->file);
        $offset = (int) filesize($this->file);
        $packed = (string) gzencode($content, 6);
        if (@file_put_contents($this->file, $packed, \FILE_APPEND) !== \strlen($packed)) {
            throw new Problem('Die Sicherung kann nicht geschrieben werden, vermutlich ist der Speicherplatz voll. Schaffe Platz und mache dann weiter.');
        }
        $piece = [$offset, \strlen($packed), crc32($content), $mark];
        $this->index[] = $piece;
        $line = json_encode($piece) . "\n";
        if (@file_put_contents($this->file . '.index', $line, \FILE_APPEND) !== \strlen($line)) {
            throw new Problem('Die Sicherung kann nicht geschrieben werden, vermutlich ist der Speicherplatz voll. Schaffe Platz und mache dann weiter.');
        }
    }

    public function count(): int
    {
        return \count($this->index());
    }

    /**
     * @return mixed what append() was given for this piece
     */
    public function mark(int $piece)
    {
        return $this->index()[$piece][3] ?? null;
    }

    public function read(int $piece): string
    {
        $entry = $this->index()[$piece] ?? null;
        $handle = $entry !== null ? @fopen($this->file, 'rb') : false;
        if ($entry === null || $handle === false) {
            throw new Problem(sprintf('Die Sicherung „%s“ fehlt oder ist nicht lesbar.', basename($this->file)));
        }
        fseek($handle, $entry[0]);
        $packed = '';
        while (\strlen($packed) < $entry[1] && !feof($handle)) {
            $packed .= (string) fread($handle, max(1, $entry[1] - \strlen($packed)));
        }
        fclose($handle);
        $content = @gzdecode($packed);
        if ($content === false || crc32($content) !== $entry[2]) {
            throw new Problem(sprintf('Die Sicherung „%s“ ist beschädigt (Stück %d von %d).', basename($this->file), $piece + 1, $this->count()));
        }

        return $content;
    }

    /**
     * @return list<array{0: int, 1: int, 2: int, 3: mixed}>
     */
    private function index(): array
    {
        if ($this->index === null) {
            $this->index = [];
            foreach (is_file($this->file . '.index') ? file($this->file . '.index', \FILE_IGNORE_NEW_LINES) ?: [] : [] as $line) {
                $piece = json_decode($line, true);
                if (!\is_array($piece) || \count($piece) < 4) {
                    break;
                }
                $this->index[] = [(int) $piece[0], (int) $piece[1], (int) $piece[2], $piece[3]];
            }
        }

        return $this->index;
    }
}

/**
 * Progress of the migration, one JSON file in the working directory. The backend of nuevo5 reads it for its report.
 */
final class State
{
    public const FILE = 'stand.json';

    /**
     * @var string
     */
    public $directory;

    /**
     * @var array<string, mixed>
     */
    public $data;

    /**
     * @param array<string, mixed> $data
     */
    private function __construct(string $directory, array $data)
    {
        $this->directory = $directory;
        $this->data = $data;
    }

    /**
     * The latest one, null if the migration has not begun.
     */
    public static function find(string $root): ?self
    {
        $latest = null;
        foreach (glob($root . '/files/backup/nuevo5-umstieg-*/' . self::FILE) ?: [] as $file) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (\is_array($data) && ($latest === null || $data['started'] > $latest->data['started'])) {
                $latest = new self(\dirname($file), $data);
            }
        }

        return $latest;
    }

    public static function create(string $root): self
    {
        // Contains a copy of the customer data later: the name cannot be guessed, whatever the web server allows
        $directory = $root . '/files/backup/nuevo5-umstieg-' . bin2hex(random_bytes(12));
        Files::makeDirectory($directory);
        @chmod($directory, 0700);
        Files::write($directory . '/.htaccess', Files::DENY);
        $state = new self($directory, [
            'format' => 1,
            'assistant' => VERSION,
            'started' => gmdate('Y-m-d\TH:i:s\Z'),
            'finished' => null,
            'phase' => 'checked',
            'php' => \PHP_SAPI === 'cli' ? null : \PHP_VERSION,
            'step' => 0,
            'progress' => [],
            'withMedia' => false,
            'plugins' => [],
            'disable' => [],
            'disabled' => [],
            'figures' => [],
            'package' => null,
            'check' => null,
            'versions' => null,
            'notes' => [],
        ]);
        $state->save();

        return $state;
    }

    public function save(): void
    {
        $json = json_encode($this->data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE);
        Files::write($this->directory . '/' . self::FILE, (string) $json, 0600);
    }

    public function note(string $text): void
    {
        if (!\in_array($text, $this->data['notes'], true)) {
            $this->data['notes'][] = $text;
        }
    }

    /**
     * Stored time for people: in the time zone of the server, which is named because it can differ.
     */
    public static function localTime(string $stored): string
    {
        $time = strtotime($stored);

        return $time === false ? $stored : date('d.m.Y, H:i', $time) . ' Uhr (' . date('T', $time) . ')';
    }
}

final class Database
{
    /**
     * Types whose content is written as hexadecimal number.
     */
    private const BINARY = ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'bit', 'geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geometrycollection'];
    /**
     * Types of a primary key that can be continued with "greater than".
     */
    private const SORTED = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'char', 'varchar', 'binary', 'varbinary', 'date', 'datetime'];
    private const PIECE = 2097152;
    private const PREPARE = [
        'SET NAMES utf8mb4',
        "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'",
        "SET SESSION time_zone = '+00:00'",
        'SET SESSION foreign_key_checks = 0',
        'SET SESSION unique_checks = 0',
    ];

    /**
     * @var PDO
     */
    private $pdo;

    /**
     * @var array<string, mixed>
     */
    private $config;

    /**
     * @param array<string, mixed> $config contents of config.php
     */
    public function __construct(array $config)
    {
        $db = isset($config['db']) && \is_array($config['db']) ? $config['db'] : [];
        $this->config = $db;
        $dsn = 'mysql:host=' . (!empty($db['host']) ? $db['host'] : 'localhost');
        $dsn .= !empty($db['port']) ? ';port=' . (int) $db['port'] : '';
        // The shop itself calls it "socket"
        $socket = !empty($db['socket']) ? $db['socket'] : ($db['unix_socket'] ?? '');
        $dsn .= $socket !== '' ? ';unix_socket=' . $socket : '';
        $dsn .= ';dbname=' . ($db['dbname'] ?? '') . ';charset=utf8mb4';
        try {
            $this->pdo = new PDO($dsn, (string) ($db['username'] ?? ''), (string) ($db['password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 10,
            ]);
        } catch (Throwable $e) {
            throw new Problem('Keine Verbindung zur Datenbank: ' . $this->clean($e->getMessage()) . ' Prüfe, ob die Datenbank läuft und die Zugangsdaten in config.php stimmen.');
        }
        foreach (self::PREPARE as $statement) {
            $this->pdo->exec($statement);
        }
        try {
            // Tables of old versions may have rows that are longer than new servers allow for new tables
            $this->pdo->exec('SET SESSION innodb_strict_mode = 0');
        } catch (Throwable $e) {
            // Needs a privilege on some servers
        }
    }

    /**
     * Message of the database server without the access data.
     */
    public function clean(string $message): string
    {
        foreach (['password', 'username', 'dbname', 'host'] as $key) {
            if (!empty($this->config[$key]) && \strlen((string) $this->config[$key]) > 2) {
                $message = str_replace((string) $this->config[$key], '…', $message);
            }
        }

        return rtrim($message, '.') . '.';
    }

    /**
     * @param list<string> $parameters
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $parameters = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return array_values($statement->fetchAll());
    }

    /**
     * @param list<string> $parameters
     */
    public function value(string $sql, array $parameters = []): ?string
    {
        $row = $this->rows($sql, $parameters)[0] ?? [];
        $value = reset($row);

        return $value === false || $value === null ? null : (string) $value;
    }

    /**
     * @param list<string> $parameters
     */
    public function change(string $sql, array $parameters): void
    {
        $this->pdo->prepare($sql)->execute($parameters);
    }

    /**
     * @return array<string, string> type (BASE TABLE or VIEW) by name
     */
    public function tables(): array
    {
        $tables = [];
        foreach ($this->rows('SELECT TABLE_NAME AS n, TABLE_TYPE AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME') as $row) {
            $tables[(string) $row['n']] = $row['t'] === 'VIEW' ? 'VIEW' : 'BASE TABLE';
        }

        return $tables;
    }

    public function bytes(): float
    {
        return (float) $this->value('SELECT SUM(DATA_LENGTH) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
    }

    /**
     * Statements that every dump begins with.
     */
    public static function head(): string
    {
        return implode(";\n", self::PREPARE) . ";\n";
    }

    /**
     * @return string statements that create the empty table, one per line
     */
    public function createTable(string $table): string
    {
        $row = $this->rows('SHOW CREATE TABLE ' . self::name($table))[0];

        // Line breaks within texts are written as \n there, the others are only layout
        return 'DROP TABLE IF EXISTS ' . self::name($table) . ";\n" . str_replace(["\r", "\n"], ' ', (string) $row['Create Table']) . ";\n";
    }

    /**
     * Views and triggers for the end of the dump.
     *
     * @return list<string>
     */
    public function viewsAndTriggers(): array
    {
        $statements = [];
        foreach (array_keys($this->tables(), 'VIEW', true) as $view) {
            $row = $this->rows('SHOW CREATE VIEW ' . self::name((string) $view))[0];
            $statements[] = 'DROP VIEW IF EXISTS ' . self::name((string) $view);
            $statements[] = (string) preg_replace('/ DEFINER=\S+ SQL SECURITY DEFINER/', '', (string) $row['Create View'], 1);
        }
        foreach ($this->rows('SHOW TRIGGERS') as $trigger) {
            $statements[] = 'DROP TRIGGER IF EXISTS ' . self::name((string) $trigger['Trigger']);
            $statements[] = sprintf('CREATE TRIGGER %s %s %s ON %s FOR EACH ROW %s', self::name((string) $trigger['Trigger']), $trigger['Timing'], $trigger['Event'], self::name((string) $trigger['Table']), $trigger['Statement']);
        }

        return $statements;
    }

    /**
     * Next piece of the rows of a table.
     *
     * @param array{rows: int, last: string|null} $position
     *
     * @return array{0: string, 1: array{rows: int, last: string|null}, 2: bool} statements, new position, whether this was the end
     */
    public function dumpRows(string $table, array $position): array
    {
        $columns = [];
        $select = [];
        $isBinary = [];
        $types = [];
        foreach ($this->rows('SELECT COLUMN_NAME AS n, DATA_TYPE AS t, EXTRA AS e FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$table]) as $column) {
            // DEFAULT_GENERATED only marks a default value
            if (preg_match('/\b(VIRTUAL|STORED|PERSISTENT)\b/i', (string) $column['e'])) {
                continue;
            }
            $name = (string) $column['n'];
            $types[$name] = strtolower((string) $column['t']);
            $columns[] = self::name($name);
            $isBinary[] = \in_array($types[$name], self::BINARY, true);
            $select[] = end($isBinary) ? 'HEX(' . self::name($name) . ') AS ' . self::name($name) : self::name($name);
        }
        $keys = array_column($this->rows('SELECT COLUMN_NAME AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = \'PRIMARY\' ORDER BY SEQ_IN_INDEX', [$table]), 'n');
        $length = max(50, (int) $this->value('SELECT AVG_ROW_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]));
        $limit = max(1, min(5000, intdiv(self::PIECE, $length)));

        $isContinued = \count($keys) === 1 && \in_array($types[$keys[0]] ?? '', self::SORTED, true);
        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . self::name($table);
        if ($isContinued && $position['last'] !== null) {
            $sql .= ' WHERE ' . self::name($table) . '.' . self::name($keys[0]) . ' > ' . $position['last'];
        }
        // Without a key all columns decide, otherwise the order could change from piece to piece
        $sql .= ' ORDER BY ' . implode(', ', $keys !== [] ? array_map([self::class, 'name'], $keys) : range(1, \count($columns)));
        $sql .= ' LIMIT ' . $limit . ($isContinued ? '' : ' OFFSET ' . $position['rows']);

        $statement = $this->pdo->query($sql);
        $keyIndex = $isContinued ? array_search(self::name($keys[0]), $columns, true) : null;
        $head = 'INSERT INTO ' . self::name($table) . ' (' . implode(', ', $columns) . ') VALUES ';
        $packet = (int) $this->value('SELECT @@max_allowed_packet');
        $dump = '';
        $values = [];
        $size = 0;
        $count = 0;
        while ($statement !== false && ($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            foreach ($row as $i => $value) {
                if ($value === null) {
                    $row[$i] = 'NULL';
                } elseif ($isBinary[$i]) {
                    $row[$i] = $value === '' ? "''" : '0x' . $value;
                } else {
                    $row[$i] = $this->pdo->quote((string) $value);
                }
            }
            if ($keyIndex !== null) {
                $position['last'] = $row[$keyIndex];
            }
            $line = '(' . implode(',', $row) . ')';
            if ($packet > 0 && \strlen($head) + \strlen($line) > $packet - 1024) {
                throw new Problem(sprintf('Ein Eintrag in der Tabelle „%s“ ist mit %s größer, als die Datenbank beim Zurückspielen annimmt (max_allowed_packet: %s). Bitte deinen Hoster, den Wert zu erhöhen, und mache dann weiter.', $table, Files::size((float) \strlen($line)), Files::size((float) $packet)));
            }
            if ($values !== [] && $size + \strlen($line) > 524288) {
                $dump .= $head . implode(',', $values) . ";\n";
                $values = [];
                $size = 0;
            }
            $values[] = $line;
            $size += \strlen($line);
            ++$count;
        }
        if ($values !== []) {
            $dump .= $head . implode(',', $values) . ";\n";
        }
        $position['rows'] += $count;

        return [$dump, $position, $count < $limit];
    }

    public function countRows(string $table): int
    {
        return (int) $this->value('SELECT COUNT(*) FROM ' . self::name($table));
    }

    /**
     * Runs a piece of a dump: one statement per line, rows in one transaction.
     */
    public function import(string $dump): void
    {
        $isRows = strncmp($dump, 'INSERT', 6) === 0;
        try {
            if ($isRows) {
                $this->pdo->beginTransaction();
            }
            foreach (explode(";\n", $dump) as $statement) {
                if ($statement !== '') {
                    $this->pdo->exec($statement);
                }
            }
            if ($isRows) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new Problem('Die Datenbank hat einen Teil der Sicherung nicht angenommen: ' . $this->clean(substr($e->getMessage(), 0, 300)));
        }
    }

    public function execute(string $statement): void
    {
        $this->pdo->exec($statement);
    }

    public static function name(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }
}

/**
 * What must be the same before and after the migration. The report in the backend of nuevo5 counts the same
 * (Nuevo5\AdminApi\Migration\KeyFigures; a unit test compares both lists).
 */
final class Figures
{
    public const QUERIES = [
        'articles' => ['Artikel', 'SELECT COUNT(*) FROM s_articles'],
        'variants' => ['Varianten', 'SELECT COUNT(*) FROM s_articles_details'],
        'stock' => ['Lagerbestand, Summe', 'SELECT SUM(instock) FROM s_articles_details'],
        'prices' => ['Preise, Summe', 'SELECT ROUND(SUM(price), 2) FROM s_articles_prices'],
        'categories' => ['Kategorien', 'SELECT COUNT(*) FROM s_categories'],
        'manufacturers' => ['Hersteller', 'SELECT COUNT(*) FROM s_articles_supplier'],
        'customers' => ['Kunden', 'SELECT COUNT(*) FROM s_user'],
        'addresses' => ['Adressen', 'SELECT COUNT(*) FROM s_user_addresses'],
        'orders' => ['Bestellungen', 'SELECT COUNT(*) FROM s_order'],
        'order_total' => ['Bestellungen, Summe', 'SELECT ROUND(SUM(invoice_amount), 2) FROM s_order'],
        'order_items' => ['Positionen in Bestellungen', 'SELECT COUNT(*) FROM s_order_details'],
        'documents' => ['Belege', 'SELECT COUNT(*) FROM s_order_documents'],
        'media' => ['Medien', 'SELECT COUNT(*) FROM s_media'],
        'pages' => ['Shopseiten', 'SELECT COUNT(*) FROM s_cms_static'],
        'shops' => ['Shops und Sprachshops', 'SELECT COUNT(*) FROM s_core_shops'],
        'settings' => ['Gespeicherte Einstellungen', 'SELECT COUNT(*) FROM s_core_config_values'],
        'seo_urls' => ['SEO-Adressen', 'SELECT COUNT(*) FROM s_core_rewrite_urls WHERE main = 1'],
        'newsletter' => ['Newsletter-Empfänger', 'SELECT COUNT(*) FROM s_campaigns_mailaddresses'],
        'vouchers' => ['Gutscheine', 'SELECT COUNT(*) FROM s_emarketing_vouchers'],
    ];

    /**
     * nuevo5 adds entries of its own: more than before is right, less is not.
     */
    public const GROWING = ['pages', 'settings', 'seo_urls'];

    public const DIFFERENT = '„anders“ ist normal, wenn seit dem Umstieg bestellt oder im Backend gearbeitet wurde. Direkt nach dem Umstieg müssen die Zahlen gleich sein.';

    public static function judge(string $key, ?string $before, ?string $after): string
    {
        if ($before === $after) {
            return 'gleich';
        }

        return \in_array($key, self::GROWING, true) && $before !== null && (int) $after > (int) $before ? 'mehr, von nuevo5 ergänzt' : 'anders';
    }

    /**
     * @return array<string, string|null>
     */
    public static function read(Database $database): array
    {
        $figures = [];
        foreach (self::QUERIES as $key => [, $sql]) {
            try {
                $figures[$key] = $database->value($sql) ?? '0';
            } catch (Throwable $e) {
                $figures[$key] = null;
            }
        }

        return $figures;
    }
}

/**
 * The package of nuevo5 in the root directory of the shop.
 */
final class Package
{
    private const REQUIRED = ['shopware.php', 'recovery/update/index.php', 'vendor/autoload.php', 'update-assets/version', 'engine/Nuevo5/Components/Update/Nuevo5Version.php', Assistant::CHECK];
    /**
     * Settings, plugins and data of the shop: a package that brings them would overwrite them. Same as PackageContents of nuevo5.
     */
    private const FOREIGN = '#^(?:config(?:_[^/]*)?\.php|files/update/.*|var/updates/.*|custom/plugins/[^/]+/.*|engine/Shopware/Plugins/(?:Community|Local)/[^/]+/[^/]+/.*)$#iD';

    /**
     * @return list<string> names of the zip files that look like a package
     */
    public static function find(string $root): array
    {
        $found = [];
        foreach (glob($root . '/*.[zZ][iI][pP]') ?: [] as $file) {
            $zip = new ZipArchive();
            if ($zip->open($file) === true) {
                if ($zip->locateName('update-assets/version') !== false) {
                    $found[] = basename($file);
                }
                $zip->close();
            }
        }

        return $found;
    }

    /**
     * @return array{file: string, version: string, sha256: string, files: int, bytes: int}
     */
    public static function check(string $file): array
    {
        $zip = self::open($file);
        $names = [];
        $bytes = 0;
        $hasMigration = false;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $stat = $zip->statIndex($i);
            $name = $stat !== false ? (string) $stat['name'] : '';
            if (Files::safeName(rtrim($name, '/')) === null || preg_match(self::FOREIGN, $name)) {
                throw new Problem(sprintf('„%s“ ist kein Paket von nuevo5: Es enthält „%s“.', basename($file), substr($name, 0, 100)));
            }
            if ($stat !== false && substr($name, -1) !== '/') {
                $names[$name] = true;
                $bytes += (int) $stat['size'];
                $hasMigration = $hasMigration || preg_match('#^update-assets/migrations/\d+-[^/]+\.php$#D', $name) === 1;
            }
        }
        foreach (self::REQUIRED as $required) {
            if (!isset($names[$required])) {
                throw new Problem(sprintf('„%s“ ist kein vollständiges Paket von nuevo5: „%s“ fehlt. Lade das Paket neu herunter und wieder hoch (Übertragungsart „binär“).', basename($file), $required));
            }
        }
        if (!$hasMigration) {
            throw new Problem(sprintf('„%s“ enthält keine Änderungen für die Datenbank. Nimm das Umstiegs-Paket, nicht den Quelltext.', basename($file)));
        }
        $version = trim((string) $zip->getFromName('update-assets/version'));
        $zip->close();

        return ['file' => basename($file), 'version' => $version, 'sha256' => (string) hash_file('sha256', $file), 'files' => \count($names), 'bytes' => $bytes];
    }

    /**
     * @return list<string>
     */
    public static function names(string $file): array
    {
        $zip = self::open($file);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $name = (string) $zip->getNameIndex($i);
            if (substr($name, -1) !== '/') {
                $names[] = $name;
            }
        }
        $zip->close();

        return $names;
    }

    public static function open(string $file): ZipArchive
    {
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            throw new Problem(sprintf('„%s“ ist nicht lesbar. Vermutlich ist die Übertragung abgebrochen; lade die Datei noch einmal hoch.', basename($file)));
        }

        return $zip;
    }
}

/**
 * The steps of the migration and of the way back. run() works for some seconds and is called until it is done; all
 * progress is in the state, so a step that was cut off goes on or begins its last piece again.
 */
final class Assistant
{
    public const CHECK = 'tools/umstiegs-check/nuevo5-umstiegs-check.php';
    public const CODE_FILE = 'nuevo5-umstieg-code.php';
    public const UPDATE_FILE = 'files/update/update.json';

    /**
     * Steps with the name the operator sees.
     */
    public const FORWARD = [
        'close' => 'Shop schließen (Wartungsseite)',
        'files' => 'Dateien sichern',
        'databaseBackup' => 'Datenbank sichern',
        'verify' => 'Sicherung prüfen',
        'disablePlugins' => 'Plugins abschalten',
        'unpack' => 'Paket entpacken',
    ];
    public const BACK = [
        'backVerify' => 'Sicherung prüfen',
        'backStart' => 'Shop schließen (Wartungsseite)',
        'backFiles' => 'Dateien zurückspielen',
        'backNewFiles' => 'Neue Dateien entfernen',
        'backDatabase' => 'Datenbank zurückspielen',
        'backCaches' => 'Zwischenspeicher leeren',
    ];

    private const PIECE = 8388608;
    /**
     * Entry points that stand closed during the migration.
     */
    private const ENTRIES = ['shopware.php', 'bin/console'];
    private const FILES = 'dateien.tar.gz';
    private const DATABASE = 'datenbank.sql.gz';
    private const LATER = 'datenbank-ansichten.json';
    private const LIST = 'dateien.txt';
    private const PACKAGE_LIST = 'paket.txt';

    /**
     * @var string
     */
    public $root;

    /**
     * @var State|null
     */
    public $state;

    /**
     * @var Database|null
     */
    private $database;

    public function __construct(string $root)
    {
        $this->root = $root;
        $this->state = State::find($root);
    }

    public function database(): Database
    {
        if ($this->database === null) {
            $this->database = new Database($this->config());
        }

        return $this->database;
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        try {
            $config = is_file($this->root . '/config.php') ? Files::config($this->root) : null;
        } catch (Throwable $e) {
            throw new Problem(sprintf('config.php enthält einen Fehler (%s). Hat ein Plugin die Datei geändert? Prüfe sie oder schalte das Plugin im Backend ab.', $e->getMessage()));
        }
        if (!\is_array($config)) {
            throw new Problem('config.php fehlt oder ist nicht lesbar. Die Datei des Assistenten muss im selben Verzeichnis liegen wie shopware.php und config.php des Shops.');
        }

        return $config;
    }

    /**
     * Looks at shop and package without changing the shop, and creates the working directory.
     *
     * @param string|null $package name of the package if there are several
     */
    public function check(?string $package = null): void
    {
        foreach (['zip' => ZipArchive::class, 'pdo_mysql' => PDO::class] as $extension => $class) {
            if (!class_exists($class) || !\extension_loaded($extension)) {
                throw new Problem(sprintf('In diesem PHP fehlt die Erweiterung „%s“. Schalte sie in der Verwaltung deines Hosters ein, oder frage dort nach.', $extension));
            }
        }
        if (!is_file($this->root . '/shopware.php')) {
            throw new Problem('Hier ist kein Shop. Lege die Datei des Assistenten in das Verzeichnis, in dem shopware.php und config.php liegen.');
        }
        if ($this->state !== null && $this->state->data['phase'] === 'restored') {
            // Only this state knows the original entry points
            throw new Problem('Der alte Stand ist zurück, der Shop aber noch geschlossen. Öffne ihn zuerst: im Browser mit „Shop öffnen“, auf der Konsole mit dem Befehl „zurueck“.');
        }
        if (is_file($this->root . '/engine/Nuevo5/Components/Update/Nuevo5Version.php') && !$this->isPrepared()) {
            throw new Problem('In diesem Shop läuft schon nuevo5. Neue Versionen spielst du im Backend ein, nicht mit diesem Assistenten.');
        }
        $config = $this->config();
        $packages = Package::find($this->root);
        if ($package !== null && !\in_array($package, $packages, true)) {
            throw new Problem(sprintf('Das Paket „%s“ liegt nicht neben dem Assistenten oder ist kein Paket von nuevo5.', $package));
        }
        if ($packages === []) {
            throw new Problem('Das Paket von nuevo5 fehlt. Lade die Datei „nuevo5-….zip“ unverändert (nicht entpackt) neben den Assistenten hoch.');
        }
        if ($package === null && \count($packages) > 1) {
            throw new Problem('Es liegen mehrere Pakete hier: ' . implode(', ', $packages) . '. Lösche die alten, so dass nur eines übrig bleibt.');
        }
        $file = $this->root . '/' . ($package ?? $packages[0]);
        $information = Package::check($file);
        if ($this->isPrepared()) {
            throw new Problem('Ein Umstieg ist im Gange. Mache ihn fertig oder nimm den Rückweg.');
        }

        if ($this->state !== null && !$this->hasBackup()) {
            Files::remove($this->state->directory);
        }
        $this->state = null;
        $state = State::create($this->root);
        $state->data['package'] = $information;
        $zip = Package::open($file);
        Files::write($state->directory . '/check.php', (string) $zip->getFromName(self::CHECK), 0600);
        $zip->close();
        Files::write($state->directory . '/' . self::PACKAGE_LIST, implode("\n", Package::names($file)) . "\n", 0600);

        $check = $this->runCheck($state->directory . '/check.php');
        $state->data['check'] = $check['results'];
        $state->data['plugins'] = $check['plugins'];
        $state->data['core'] = $check['core'];
        $state->data['versions'] = $check['versions'];
        $state->data['disable'] = array_values(array_map(static function (array $plugin): string {
            return $plugin['name'];
        }, array_filter($check['plugins'], static function (array $plugin): bool {
            return $plugin['active'] && $plugin['disable'];
        })));
        $state->data['space'] = $this->space($information);
        $state->data['shop'] = isset($config['admin']['path']) && \is_string($config['admin']['path']) ? $config['admin']['path'] : 'admin';
        $state->save();
        $this->state = $state;
    }

    /**
     * Reasons why the migration cannot begin, from the check and the file system.
     *
     * @return list<string>
     */
    public function obstacles(): array
    {
        $obstacles = [];
        foreach ($this->state()->data['check'] ?? [] as $result) {
            if ($result['status'] === 'FEHLER') {
                $obstacles[] = $result['title'] . ': ' . $result['message'] . ' ' . $result['advice'];
            }
        }
        $space = $this->state()->data['space'];
        if ($this->isSpaceMissing()) {
            $obstacles[] = sprintf('Zu wenig Speicherplatz: Für Sicherung und Paket werden bis zu %s gebraucht, frei sind %s. Lösche nicht mehr benötigte Dateien oder buche Speicher dazu.', Files::size($space['needed']), Files::size($space['free']));
        }

        return array_merge($obstacles, $this->unwritable());
    }

    /**
     * Voluntary feedback for the project as text of a file. The check builds it from lists of allowed values, so that nothing
     * of the shop gets in; the assistant sends nothing.
     */
    public function feedback(string $outcome = '', string $problem = '', string $success = ''): string
    {
        $data = $this->state()->data;
        $this->loadCheck();
        $obstacles = [];
        if ($data['phase'] === 'checked') {
            $obstacles = array_merge($this->isSpaceMissing() ? ['speicherplatz-sicherung'] : [], $this->unwritable() !== [] ? ['nicht-beschreibbar'] : []);
        }
        $isUpdated = $this->isUpdated();
        $stages = ['checked' => 'geprueft', 'forward' => 'vorbereitung', 'ready' => 'vorbereitung', 'updating' => $isUpdated ? 'umgestellt' : 'updater', 'back' => 'rueckweg', 'restored' => 'rueckweg', 'returned' => 'zurueck', 'cancelled' => 'abgebrochen'];

        return \Nuevo5\UmstiegsCheck\Feedback::render($data['check'] ?? null, $data['plugins'] ?? null, $data['core'] ?? null, $data['versions'] ?? null, [
            'tool' => 'umstiegs-assistent',
            'toolVersion' => VERSION,
            'stage' => $stages[$data['phase']] ?? null,
            'target' => $data['package']['version'] ?? null,
            // The console may still run with the old version
            'phpNew' => $isUpdated ? ($data['phpNew'] ?? (version_compare(\PHP_VERSION, TARGET_PHP, '>=') ? \PHP_VERSION : null)) : null,
            'obstacles' => $obstacles,
            'outcome' => $outcome,
            'problem' => $problem,
            'success' => $success,
        ]);
    }

    /**
     * @param list<string> $disable names of plugins
     */
    public function start(array $disable, bool $withMedia): void
    {
        $this->exclusive(function () use ($disable, $withMedia): void {
            $this->begin($disable, $withMedia);
        });
    }

    public function startBack(): void
    {
        $this->exclusive(function (): void {
            $this->beginBack();
        });
    }

    /**
     * Whether files and database are backed up completely. Before that, nothing of the shop is changed except the
     * closed entry points.
     */
    public function hasBackup(): bool
    {
        return !empty($this->state()->data['backup']['complete']);
    }

    public function isPrepared(): bool
    {
        return $this->state !== null && \in_array($this->state->data['phase'], ['forward', 'ready', 'updating', 'back'], true);
    }

    /**
     * Opens the shop again as long as nothing else was changed.
     */
    public function cancel(): void
    {
        $this->exclusive(function (): void {
            $this->giveUp();
        });
    }

    /**
     * Works on the current step until the deadline; false if nothing is left to do.
     */
    public function run(float $deadline): bool
    {
        $state = $this->state();
        $steps = $this->steps();
        $names = array_keys($steps);
        if (!isset($names[$state->data['step']])) {
            return false;
        }
        $lock = @fopen($state->directory . '/sperre', 'cb');
        if ($lock === false || !flock($lock, \LOCK_EX | \LOCK_NB)) {
            // The step of an interrupted page is still at work
            sleep(1);

            return true;
        }
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');
        ignore_user_abort(true);
        try {
            // Someone else may have finished it in the meantime
            $this->state = State::find($this->root);
            $state = $this->state();
            while (isset($names[$state->data['step']]) && microtime(true) < $deadline) {
                $isDone = $this->{$names[$state->data['step']]}($deadline);
                if ($isDone) {
                    ++$state->data['step'];
                    $state->data['progress'] = [];
                    if ($state->data['step'] === \count($names)) {
                        $state->data['phase'] = $state->data['phase'] === 'back' ? 'restored' : 'ready';
                    }
                }
                $state->save();
            }
        } finally {
            flock($lock, \LOCK_UN);
            fclose($lock);
        }

        return isset($names[$state->data['step']]);
    }

    /**
     * @return array<string, string>
     */
    public function steps(): array
    {
        $phase = $this->state()->data['phase'];

        return $phase === 'forward' ? self::FORWARD : ($phase === 'back' ? self::BACK : []);
    }

    /**
     * What is missing in this PHP for nuevo5.
     *
     * @return list<string>
     */
    public function missingForUpdate(): array
    {
        $missing = [];
        $this->loadCheck();
        if (!\in_array(\PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION, \Nuevo5\UmstiegsCheck\TARGET_PHP_VERSIONS, true)) {
            $missing[] = sprintf('PHP 8.3, 8.4 oder 8.5 (hier läuft %s)', \PHP_VERSION);
        }
        foreach (\Nuevo5\UmstiegsCheck\Checker::requiredExtensions() as $extension) {
            if (!\extension_loaded($extension)) {
                $missing[] = 'die Erweiterung „' . $extension . '“';
            }
        }

        return $missing;
    }

    /**
     * Hands over to the updater of nuevo5, which lets in who has the code.
     *
     * @param string $php version that the updater runs with
     */
    public function handOver(string $code, string $php = \PHP_VERSION): void
    {
        $state = $this->state();
        if (!\in_array($state->data['phase'], ['ready', 'updating'], true)) {
            throw new Problem('Der Shop ist noch nicht vorbereitet.');
        }
        if ($state->data['phase'] === 'updating' && !is_file($this->root . '/' . self::UPDATE_FILE)) {
            throw new Problem('Der Updater ist schon fertig.');
        }
        Files::write($this->root . '/' . self::UPDATE_FILE, (string) json_encode([
            'locale' => 'de_DE',
            'version' => $state->data['package']['version'],
            'returnPath' => $state->data['shop'] . '/' . REPORT_PATH,
            'accessHash' => hash('sha256', $code),
            // After the way back, the updater must not go on where it was in an earlier run
            'run' => $state->data['started'],
        ]));
        $state->data['phase'] = 'updating';
        $state->data['phpNew'] = $php;
        $state->save();
    }

    /**
     * After the updater: nuevo5 is there and its updater has opened the shop.
     */
    public function isUpdated(): bool
    {
        clearstatcache();

        return $this->state !== null && $this->state->data['phase'] === 'updating'
            && !is_file($this->root . '/' . self::UPDATE_FILE)
            && is_file($this->root . '/engine/Nuevo5/Components/Update/Nuevo5Version.php');
    }

    public function finish(): void
    {
        $state = $this->state();
        if ($state->data['finished'] === null) {
            $state->data['finished'] = gmdate('Y-m-d\TH:i:s\Z');
            $state->data['figures']['after'] = Figures::read($this->database());
            $state->save();
        }
    }

    /**
     * @return list<array{label: string, before: string|null, after: string|null, result: string}>
     */
    public function comparison(): array
    {
        $before = $this->state()->data['figures']['before'] ?? [];
        $after = Figures::read($this->database());
        $rows = [];
        foreach (Figures::QUERIES as $key => [$label]) {
            $rows[] = ['label' => $label, 'before' => $before[$key] ?? null, 'after' => $after[$key] ?? null, 'result' => Figures::judge($key, $before[$key] ?? null, $after[$key] ?? null)];
        }

        return $rows;
    }

    /**
     * Opens the old shop after the way back.
     */
    public function reopen(): void
    {
        $state = $this->state();
        if ($state->data['phase'] !== 'restored') {
            throw new Problem('Der Rückweg ist noch nicht fertig.');
        }
        $this->open();
        $documents = $this->lostDocuments();
        if ($documents > 0) {
            $state->note(sprintf('In files/documents %s seit der Sicherung, zu %s es keine Bestellung mehr gibt. %s neu zu erfassen, und als Beleg.', $documents === 1 ? 'liegt 1 PDF' : 'liegen ' . $documents . ' PDF', $documents === 1 ? 'dem' : 'denen', $documents === 1 ? 'Bewahre es auf: Du brauchst es, um diese Bestellung' : 'Bewahre sie auf: Du brauchst sie, um diese Bestellungen'));
        }
        $state->data['phase'] = 'returned';
        $state->data['finished'] = gmdate('Y-m-d\TH:i:s\Z');
        $state->save();
    }

    /**
     * Deletes the assistant, its code and the package, on request also the backup.
     */
    public function cleanUp(bool $withBackup): void
    {
        if ($this->state !== null && \in_array($this->state->data['phase'], ['forward', 'ready', 'updating', 'back', 'restored'], true) && !$this->isUpdated()) {
            throw new Problem('Der Umstieg ist noch nicht abgeschlossen. Aufräumen geht erst danach.');
        }
        if ($this->state !== null && isset($this->state->data['package']['file'])) {
            Files::remove($this->root . '/' . basename((string) $this->state->data['package']['file']));
        }
        if ($withBackup) {
            foreach (glob($this->root . '/files/backup/nuevo5-umstieg-*') ?: [] as $directory) {
                Files::remove($directory);
            }
        }
        Files::remove($this->root . '/' . self::CODE_FILE);
        Files::remove(__FILE__);
    }

    /**
     * Progress of the current step for the operator.
     */
    public function progress(): string
    {
        $progress = $this->state()->data['progress'];

        return isset($progress['total']) && $progress['total'] > 0 ? sprintf('%d %%', min(100, (int) floor(100 * ($progress['done'] ?? 0) / $progress['total']))) : '';
    }

    public function state(): State
    {
        if ($this->state === null) {
            throw new Problem('Prüfe zuerst den Shop.');
        }

        return $this->state;
    }

    /**
     * Plugins of others that are active now. After the change, one of them can stop the whole shop.
     *
     * @return array<string, string> label by name
     */
    public function activePlugins(): array
    {
        $plugins = [];
        foreach ($this->database()->rows("SELECT name, label FROM s_core_plugins WHERE active = 1 AND installation_date IS NOT NULL AND (namespace IN ('ShopwarePlugins', 'ProjectPlugins') OR source IN ('Community', 'Local')) ORDER BY label") as $row) {
            $plugins[$row['name']] = $row['label'] !== '' ? $row['label'] : $row['name'];
        }

        return $plugins;
    }

    /**
     * First aid if the shop shows errors after the change. Only in the database: the code of the plugin does not run.
     *
     * @return list<string> names of the plugins
     */
    public function disableActivePlugins(): array
    {
        $state = $this->state();
        if (!$this->isUpdated()) {
            throw new Problem('Das geht erst nach dem Umstieg.');
        }
        $names = array_map('strval', array_keys($this->activePlugins()));
        foreach ($names as $name) {
            $this->database()->change('UPDATE s_core_plugins SET active = 0 WHERE name = ?', [$name]);
            $this->disablePaymentMethods($name);
            if (!\in_array($name, $state->data['disabled'], true)) {
                $state->data['disabled'][] = $name;
            }
        }
        if ($names !== []) {
            $state->note('Nach dem Umstieg auf einmal abgeschaltet: ' . implode(', ', $names) . '. Schalte sie einzeln wieder ein und rufe nach jedem Plugin den Shop auf.');
            $state->save();
        }
        $this->emptyCache();
        $loaded = array_filter(array_merge($names, $state->data['disabled']), function (string $name): bool {
            return $this->configLoads($name);
        });
        if ($loaded !== []) {
            throw new Problem(sprintf('Die Plugins sind abgeschaltet, aber config.php lädt noch eine Datei von „%s“. Damit startet der Shop nicht. Entferne den Eintrag (require und die Klasse des Plugins) aus config.php.', implode('“, „', array_unique($loaded))));
        }

        return $names;
    }

    /**
     * Documents that nuevo5 has created: their orders are gone, the files are not.
     */
    private function lostDocuments(): int
    {
        $started = (int) strtotime((string) $this->state()->data['started']);
        $count = 0;
        try {
            foreach (glob($this->root . '/files/documents/*.pdf') ?: [] as $file) {
                if (filemtime($file) >= $started && $this->database()->value('SELECT COUNT(*) FROM s_order_documents WHERE hash = ?', [basename($file, '.pdf')]) === '0') {
                    ++$count;
                }
            }
        } catch (Throwable $e) {
            // Only a hint: the shop is back in any case
            return 0;
        }

        return $count;
    }

    private function isSpaceMissing(): bool
    {
        $space = $this->state()->data['space'] ?? null;

        return $space !== null && $space['free'] !== null && $space['free'] < $space['needed'];
    }

    /**
     * @param list<string> $disable
     */
    private function begin(array $disable, bool $withMedia): void
    {
        $state = $this->state();
        if ($state->data['phase'] !== 'checked') {
            throw new Problem('Der Umstieg hat schon begonnen.');
        }
        if ((int) strtotime($state->data['started']) < time() - 86400) {
            throw new Problem('Die Prüfung ist älter als einen Tag. Prüfe den Shop noch einmal: Plugins und Speicherplatz können sich geändert haben.');
        }
        if ($this->obstacles() !== []) {
            throw new Problem('Der Umstieg geht noch nicht. Prüfe den Shop noch einmal und behebe, was dort steht.');
        }
        // From now on the shop is closed: the report counts the orders after this time
        $state->data['started'] = gmdate('Y-m-d\TH:i:s\Z');
        $names = array_column($state->data['plugins'], 'name');
        $state->data['disable'] = array_values(array_intersect($names, $disable));
        $state->data['withMedia'] = $withMedia;
        $state->data['phase'] = 'forward';
        $state->data['step'] = 0;
        $state->data['progress'] = [];
        $state->save();
    }

    private function beginBack(): void
    {
        $state = $this->state();
        if (!$this->hasBackup()) {
            throw new Problem('Es gibt noch keine vollständige Sicherung, also auch nichts zurückzuspielen. Der Assistent öffnet den Shop einfach wieder: im Browser mit „Abbrechen“, auf der Konsole mit dem Befehl „abbrechen“.');
        }
        if ($state->data['phase'] === 'back') {
            return;
        }
        $state->data['before'] = array_intersect_key($state->data, ['phase' => 1, 'step' => 1, 'progress' => 1]);
        $state->data['phase'] = 'back';
        $state->data['step'] = 0;
        $state->data['progress'] = [];
        $state->save();
    }

    private function giveUp(): void
    {
        $state = $this->state();
        if ($this->hasBackup() && $state->data['phase'] !== 'checked') {
            throw new Problem('Es wurde schon mehr geändert als die Wartungsseite. Nimm den Rückweg.');
        }
        // First of all room on the disk: if it is full, the shop could not be opened either
        foreach ([self::FILES, self::FILES . '.index', self::DATABASE, self::DATABASE . '.index', self::LIST] as $file) {
            Files::remove($state->directory . '/' . $file);
        }
        $this->open();
        $state->data['phase'] = 'cancelled';
        $state->data['finished'] = gmdate('Y-m-d\TH:i:s\Z');
        $state->save();
    }

    /**
     * Waits until a step that is still at work has saved its state: it would overwrite the new one.
     *
     * @param callable(): void $change
     */
    private function exclusive(callable $change): void
    {
        $lock = @fopen($this->state()->directory . '/sperre', 'cb');
        $end = microtime(true) + 60;
        while ($lock === false || !flock($lock, \LOCK_EX | \LOCK_NB)) {
            if ($lock === false || microtime(true) > $end) {
                throw new Problem('Der Assistent arbeitet gerade noch. Warte eine Minute und versuche es noch einmal.');
            }
            usleep(200000);
        }
        try {
            $this->state = State::find($this->root);
            $change();
        } finally {
            flock($lock, \LOCK_UN);
            fclose($lock);
        }
    }

    // ---- check

    private function loadCheck(): void
    {
        if (!class_exists(\Nuevo5\UmstiegsCheck\Checker::class, false)) {
            if (!is_file($this->state()->directory . '/check.php')) {
                throw new Problem('Im Arbeitsverzeichnis des Assistenten fehlt „check.php“. Prüfe den Shop noch einmal.');
            }
            require $this->state()->directory . '/check.php';
        }
    }

    /**
     * @return array{results: list<array<string, mixed>>, plugins: list<array<string, mixed>>, core: array<string, list<string>>|null, versions: array<string, string|null>}
     */
    private function runCheck(string $file): array
    {
        if (!class_exists(\Nuevo5\UmstiegsCheck\Checker::class, false)) {
            require $file;
        }
        @set_time_limit(300);
        $report = new \Nuevo5\UmstiegsCheck\Report();
        (new \Nuevo5\UmstiegsCheck\Checker($this->root, $report))->run();
        $results = [];
        foreach ($report->getResults() as $result) {
            $results[] = [
                'section' => $result->section,
                'status' => $result->status,
                'title' => $result->title,
                'message' => $result->message,
                'advice' => $result->advice,
                'details' => $result->details,
            ];
        }

        return ['results' => $results, 'plugins' => $report->plugins, 'core' => $report->core, 'versions' => $report->versions];
    }

    /**
     * @param array{bytes: int, ...} $package
     *
     * @return array{needed: float, free: float|null, media: float}
     */
    private function space(array $package): array
    {
        $files = 0.0;
        foreach ($this->shopFiles(false) as $path) {
            $files += (float) @filesize($this->root . '/' . $path);
        }
        $media = 0.0;
        $end = microtime(true) + 10;
        foreach (['media', 'files'] as $directory) {
            foreach ($this->walk($directory) as $path) {
                $media += (float) @filesize($this->root . '/' . $path);
                if (microtime(true) > $end) {
                    break;
                }
            }
        }
        $free = \function_exists('disk_free_space') ? @disk_free_space($this->root) : false;

        // Upper limit: the backup is packed, the database smaller without its indexes; the package is unpacked once
        return ['needed' => $files + $this->database()->bytes() + $package['bytes'] * 1.1, 'free' => $free === false ? null : (float) $free, 'media' => $media];
    }

    /**
     * Directories the updater has to write to but cannot, and links it would write through.
     *
     * @return list<string>
     */
    private function unwritable(): array
    {
        $directories = ['' => true];
        foreach ($this->lines(self::PACKAGE_LIST) as $path) {
            for ($directory = \dirname($path); $directory !== '.' && !isset($directories[$directory]); $directory = \dirname($directory)) {
                $directories[$directory] = true;
            }
        }
        $unwritable = [];
        $links = [];
        foreach (array_keys($directories) as $directory) {
            $path = rtrim($this->root . '/' . $directory, '/');
            if ($directory !== '' && is_link($path)) {
                $links[] = (string) $directory;
            } elseif (is_dir($path) && !is_writable($path)) {
                $unwritable[] = $directory === '' ? 'das Hauptverzeichnis' : (string) $directory;
            }
        }
        $problems = [];
        if ($unwritable !== []) {
            sort($unwritable);
            $problems[] = sprintf('Diese Verzeichnisse sind für PHP nicht beschreibbar: %s%s. Setze in deinem FTP-Programm oder beim Hoster die Rechte so, dass der Shop dort schreiben darf.', implode(', ', \array_slice($unwritable, 0, 10)), \count($unwritable) > 10 ? sprintf(' und %d weitere', \count($unwritable) - 10) : '');
        }
        if ($links !== []) {
            $problems[] = sprintf('Diese Verzeichnisse sind Verknüpfungen auf andere Orte: %s. Der Assistent kann sie nicht sichern. Das richtet deine Agentur oder dein Hoster.', implode(', ', \array_slice($links, 0, 10)));
        }

        return $problems;
    }

    // ---- steps of the migration

    private function close(): bool
    {
        $directory = $this->state()->directory . '/original';
        foreach (self::ENTRIES as $entry) {
            $file = $this->root . '/' . $entry;
            $original = $directory . '/' . basename($entry) . '.txt';
            if (is_file($file) && !$this->isClosed($file)) {
                Files::write($original, (string) file_get_contents($file), 0600);
                $this->state()->data['modes'][$entry] = (int) fileperms($file) & 0777;
            }
            if (is_file($original)) {
                Files::write($file, $this->closedEntry($entry), $entry === 'bin/console' ? 0755 : 0644);
            }
        }

        return true;
    }

    private function open(): void
    {
        foreach (self::ENTRIES as $entry) {
            $original = $this->state()->directory . '/original/' . basename($entry) . '.txt';
            if (is_file($original) && $this->isClosed($this->root . '/' . $entry)) {
                Files::write($this->root . '/' . $entry, (string) file_get_contents($original), $this->state()->data['modes'][$entry] ?? 0755);
            }
        }
    }

    private function isClosed(string $file): bool
    {
        return strpos((string) @file_get_contents($file, false, null, 0, 300), 'nuevo5-umstieg: closed') !== false;
    }

    private function closedEntry(string $entry): string
    {
        if ($entry === 'bin/console') {
            return "#!/usr/bin/env php\n<?php\n// nuevo5-umstieg: closed\nfwrite(STDERR, \"Der Shop wird gerade umgestellt, siehe nuevo5-umstieg.php.\\n\");\nexit(1);\n";
        }

        return <<<'PHP'
<?php
// nuevo5-umstieg: closed. The assistant nuevo5-umstieg.php puts the original file back.
header('Content-Type: text/html; charset=utf-8', true, 503);
header('Retry-After: 1800');
header('Cache-Control: no-store');
if (is_file(__DIR__ . '/maintenance.html')) {
    readfile(__DIR__ . '/maintenance.html');
    exit;
}
echo '<!DOCTYPE html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Wartung</title>'
    . '<body style="font-family:sans-serif;max-width:40em;margin:15vh auto;padding:0 1em"><h1>Wir sind bald wieder da</h1>'
    . '<p>Dieser Shop wird gerade gewartet. Bitte versuche es später noch einmal.</p>'
    . '<p lang="en">This shop is being maintained. Please try again later.</p></body></html>';

PHP;
    }

    private function files(float $deadline): bool
    {
        $state = $this->state();
        $progress = &$state->data['progress'];
        $archive = new PackedFile($state->directory . '/' . self::FILES);
        if (!isset($progress['pieces'])) {
            $lines = '';
            $count = 0;
            $unreadable = [];
            $inPackage = array_fill_keys($this->lines(self::PACKAGE_LIST), true);
            foreach ($this->shopFiles($state->data['withMedia']) as $path) {
                if (!is_link(rtrim($this->root . '/' . $path, '/')) && !is_readable($this->root . '/' . $path)) {
                    if (isset($inPackage[$path])) {
                        throw new Problem(sprintf('„%s“ ist nicht lesbar und kann nicht gesichert werden. Setze die Rechte der Datei so, dass der Shop sie lesen darf, und mache dann weiter.', $path));
                    }
                    $unreadable[] = $path;
                    continue;
                }
                $lines .= rawurlencode($path) . "\n";
                ++$count;
            }
            Files::write($state->directory . '/' . self::LIST, $lines, 0600);
            if ($unreadable !== []) {
                $state->note(sprintf('Nicht lesbar und deshalb nicht gesichert (der Umstieg ändert sie nicht): %s%s', implode(', ', \array_slice($unreadable, 0, 20)), \count($unreadable) > 20 ? sprintf(' und %d weitere', \count($unreadable) - 20) : ''));
            }
            $progress = ['pieces' => 0, 'done' => 0, 'total' => $count, 'offset' => 0];
        }
        $archive->truncate($progress['pieces']);
        $files = $this->lines(self::LIST);
        while ($progress['done'] < $progress['total']) {
            if (microtime(true) > $deadline) {
                return false;
            }
            $begin = [$progress['done'], $progress['offset']];
            $piece = '';
            while ($progress['done'] < $progress['total'] && \strlen($piece) < self::PIECE) {
                $piece .= $this->pack(rawurldecode($files[$progress['done']]), $progress);
            }
            $archive->append($piece, $begin);
            ++$progress['pieces'];
        }
        // End of a tar archive
        $archive->append(str_repeat("\0", 1024), null);
        $state->data['backup'] = ['files' => $progress['total'], 'filePieces' => $archive->count(), 'complete' => false];

        return true;
    }

    /**
     * Next part of a file for the tar archive; moves the position in the progress on.
     *
     * @param array<string, mixed> $progress
     */
    private function pack(string $path, array &$progress): string
    {
        $file = $this->root . '/' . $path;
        $original = $this->state()->directory . '/original/' . basename($path) . '.txt';
        if (\in_array($path, self::ENTRIES, true) && is_file($original)) {
            $source = $original;
        } else {
            $source = $file;
        }
        clearstatcache(true, $source);
        $stat = @lstat($source);
        if ($stat === false) {
            // Deleted since the list was made, for example a log file
            ++$progress['done'];
            $progress['offset'] = 0;

            return '';
        }
        if (is_link($source)) {
            ++$progress['done'];

            return $this->tarHeader($path, 0, 0777, $stat['mtime'], '2', (string) readlink($source));
        }
        if (is_dir($source)) {
            ++$progress['done'];

            return $this->tarHeader($path, 0, $stat['mode'] & 0777, $stat['mtime'], '5');
        }
        $header = '';
        if ($progress['offset'] === 0) {
            $progress['size'] = $stat['size'];
            $header = $this->tarHeader($path, $stat['size'], $source === $file ? $stat['mode'] & 0777 : ($this->state()->data['modes'][$path] ?? 0755), $stat['mtime'], '0');
        }
        $length = (int) min(self::PIECE, $progress['size'] - $progress['offset']);
        $content = '';
        if ($length > 0) {
            $handle = @fopen($source, 'rb');
            if ($handle === false) {
                throw new Problem(sprintf('„%s“ ist nicht lesbar.', $path));
            }
            fseek($handle, $progress['offset']);
            while (\strlen($content) < $length && !feof($handle)) {
                $content .= (string) fread($handle, max(1, $length - \strlen($content)));
            }
            fclose($handle);
            // A log file that became shorter meanwhile: the header has promised the length
            $content = str_pad($content, $length, "\0");
        }
        $progress['offset'] += $length;
        if ($progress['offset'] >= $progress['size']) {
            $content .= str_repeat("\0", (512 - $progress['size'] % 512) % 512);
            ++$progress['done'];
            $progress['offset'] = 0;
        }

        return $header . $content;
    }

    private function tarHeader(string $path, int $size, int $mode, int $time, string $type, string $link = ''): string
    {
        $long = '';
        foreach (['L' => $path, 'K' => $link] as $kind => $name) {
            if (\strlen($name) > 100) {
                $long .= $this->tarHeader('././@LongLink', \strlen($name) + 1, 0644, 0, (string) $kind) . str_pad($name . "\0", (int) (ceil((\strlen($name) + 1) / 512) * 512), "\0");
            }
        }
        $sizeField = $size < 8589934592 ? sprintf('%011o', $size) . "\0" : "\x80" . str_pad(pack('J', $size), 11, "\0", \STR_PAD_LEFT);
        $header = pack('a100a8a8a8a12a12A8a1a100a6a2a32a32a8a8a155a12', substr($path, 0, 100), sprintf('%07o', $mode), '0000000', '0000000', $sizeField, sprintf('%011o', max(0, $time)), '', $type, substr($link, 0, 100), 'ustar', '00', '', '', '0000000', '0000000', '', '');

        return $long . substr_replace($header, sprintf("%06o\0 ", array_sum(unpack('C*', $header) ?: [])), 148, 8);
    }

    /**
     * @return list<string>
     */
    private function databaseTables(): array
    {
        return array_map('strval', array_keys($this->database()->tables(), 'BASE TABLE', true));
    }

    /**
     * One piece is either the empty table or rows of one table.
     */
    private function databaseBackup(float $deadline): bool
    {
        $state = $this->state();
        $progress = &$state->data['progress'];
        $archive = new PackedFile($state->directory . '/' . self::DATABASE);
        if (!isset($progress['pieces'])) {
            $progress = ['pieces' => 0, 'done' => 0, 'tables' => $this->databaseTables(), 'position' => null];
            $progress['total'] = \count($progress['tables']);
        }
        $archive->truncate($progress['pieces']);
        if ($progress['pieces'] === 0) {
            $archive->append(Database::head(), null);
            ++$progress['pieces'];
        }
        while ($progress['done'] < $progress['total']) {
            if (microtime(true) > $deadline) {
                return false;
            }
            $table = $progress['tables'][$progress['done']];
            if ($progress['position'] === null) {
                $archive->append($this->database()->createTable($table), $table);
                ++$progress['pieces'];
                $progress['position'] = ['rows' => 0, 'last' => null];
            }
            [$dump, $progress['position'], $isEnd] = $this->database()->dumpRows($table, $progress['position']);
            if ($dump !== '') {
                $archive->append($dump, $table);
                ++$progress['pieces'];
            }
            if ($isEnd) {
                $progress['rows'][$table] = $progress['position']['rows'];
                $progress['position'] = null;
                ++$progress['done'];
            }
        }
        $later = $this->database()->viewsAndTriggers();
        Files::write($state->directory . '/' . self::LATER, (string) json_encode($later), 0600);
        if ($later !== []) {
            Files::write($state->directory . '/datenbank-ansichten.sql', "DELIMITER ;;\n" . implode("\n;;\n", $later) . "\n;;\n", 0600);
        }
        if ($this->database()->value('SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()') !== '0') {
            $state->note('Die Datenbank enthält eigene Funktionen oder Prozeduren. Shopware bringt keine mit; der Assistent sichert und ändert sie nicht.');
        }
        $state->data['backup']['databasePieces'] = $progress['pieces'];
        $state->data['backup']['tables'] = $progress['rows'] ?? [];
        $state->data['figures']['before'] = Figures::read($this->database());

        return true;
    }

    private function verify(float $deadline): bool
    {
        if (!$this->readBackup($deadline)) {
            return false;
        }
        $state = $this->state();
        foreach ($state->data['backup']['tables'] as $table => $rows) {
            $now = $this->database()->countRows((string) $table);
            if ($now !== $rows) {
                throw new Problem(sprintf('Die Tabelle „%s“ hat sich während der Sicherung geändert (%d statt %d Zeilen gesichert). Greift noch ein anderes Programm auf die Datenbank zu, zum Beispiel eine Warenwirtschaft oder ein Cronjob? Halte es an, brich ab und beginne neu.', $table, $rows, $now));
            }
        }
        $state->data['backup']['complete'] = true;
        $state->data['backup']['bytes'] = (int) filesize($state->directory . '/' . self::FILES) + (int) filesize($state->directory . '/' . self::DATABASE);
        Files::write($state->directory . '/LIESMICH.txt', $this->instructions(), 0600);

        return true;
    }

    /**
     * Reads every piece of the backup once; false if the deadline came first.
     */
    private function readBackup(float $deadline): bool
    {
        $state = $this->state();
        $progress = &$state->data['progress'];
        $backup = $state->data['backup'];
        $progress += ['done' => 0, 'total' => $backup['filePieces'] + $backup['databasePieces']];
        $files = new PackedFile($state->directory . '/' . self::FILES);
        $database = new PackedFile($state->directory . '/' . self::DATABASE);
        if ($files->count() !== $backup['filePieces'] || $database->count() !== $backup['databasePieces']) {
            throw new Problem('Die Sicherung ist unvollständig: Es fehlen Teile.');
        }
        while ($progress['done'] < $progress['total']) {
            if (microtime(true) > $deadline) {
                return false;
            }
            $done = $progress['done'];
            $done < $backup['filePieces'] ? $files->read($done) : $database->read($done - $backup['filePieces']);
            ++$progress['done'];
        }

        return true;
    }

    /**
     * Disables through the plugin manager of the old shop, so that plugins can do their part (payment methods, cron
     * jobs). If that fails or ends PHP, the database entry alone keeps the plugin from being loaded.
     */
    private function disablePlugins(float $deadline): bool
    {
        $state = $this->state();
        $progress = &$state->data['progress'];
        $progress += ['done' => 0, 'total' => \count($state->data['disable']), 'trying' => null];
        while ($progress['done'] < $progress['total']) {
            if (microtime(true) > $deadline) {
                return false;
            }
            $name = $state->data['disable'][$progress['done']];
            $isActive = $this->database()->value('SELECT active FROM s_core_plugins WHERE name = ?', [$name]) === '1';
            $hasAnswered = false;
            if ($isActive && $progress['trying'] !== $name && version_compare(\PHP_VERSION, TARGET_PHP, '<')) {
                $progress['trying'] = $name;
                $state->save();
                $hasAnswered = $this->disableWithShop($name);
            }
            if ($isActive) {
                // Also after an answer: the plugin manager of another process may have failed silently
                $this->database()->change('UPDATE s_core_plugins SET active = 0 WHERE name = ?', [$name]);
                if (!\in_array($name, $state->data['disabled'], true)) {
                    $state->data['disabled'][] = $name;
                }
                if (!$hasAnswered) {
                    $state->note(sprintf('Das Plugin „%s“ wurde nur in der Datenbank abgeschaltet, sein eigener Ablauf dafür lief nicht. Prüfe nach dem Umstieg Cronjobs und andere Einträge, die es angelegt hat.', $name));
                }
                $this->disablePaymentMethods($name);
            }
            if ($this->configLoads($name)) {
                throw new Problem(sprintf('config.php lädt noch eine Datei des abgeschalteten Plugins „%s“. Damit startet nuevo5 nicht. Entferne den Eintrag (require und die Klasse des Plugins) aus config.php und mache dann weiter, oder nimm den Rückweg.', $name));
            }
            ++$progress['done'];
        }
        $this->emptyCache();

        return true;
    }

    /**
     * Whether config.php names the directory of a plugin, comments aside.
     */
    private function configLoads(string $plugin): bool
    {
        return preg_match('#/' . preg_quote($plugin, '#') . '/#', (string) @php_strip_whitespace($this->root . '/config.php')) === 1;
    }

    /**
     * Without their plugin, customers could still choose these payment methods, but not pay.
     */
    private function disablePaymentMethods(string $plugin): void
    {
        $condition = 'active = 1 AND pluginID IN (SELECT id FROM s_core_plugins WHERE name = ?)';
        $methods = array_column($this->database()->rows('SELECT description FROM s_core_paymentmeans WHERE ' . $condition . ' ORDER BY position, id', [$plugin]), 'description');
        if ($methods !== []) {
            $this->database()->change('UPDATE s_core_paymentmeans SET active = 0 WHERE ' . $condition, [$plugin]);
            $this->state()->note(sprintf('Mit dem Plugin „%s“ abgeschaltete Zahlungsarten: %s. Schalte sie wieder ein, wenn eine passende Fassung des Plugins läuft.', $plugin, implode(', ', $methods)));
        }
    }

    private function emptyCache(): void
    {
        Files::remove($this->root . '/var/cache');
        Files::makeDirectory($this->root . '/var/cache');
    }

    private function disableWithShop(string $name): bool
    {
        $level = ob_get_level();
        ob_start();
        try {
            chdir($this->root);
            require_once $this->root . '/autoload.php';
            $kernelClass = 'Shopware\Kernel';
            static $kernel = null;
            if ($kernel === null) {
                $kernel = new $kernelClass(getenv('SHOPWARE_ENV') ?: 'production', false);
                $kernel->boot();
            }
            $manager = $kernel->getContainer()->get('shopware_plugininstaller.plugin_manager');
            $manager->deactivatePlugin($manager->getPluginByName($name));

            return true;
        } catch (Throwable $e) {
            return false;
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    private function unpack(float $deadline): bool
    {
        $state = $this->state();
        $progress = &$state->data['progress'];
        $target = $this->root . '/files/update';
        $names = $this->lines(self::PACKAGE_LIST);
        if (!isset($progress['total'])) {
            if (is_link($target)) {
                throw new Problem('„files/update“ ist eine Verknüpfung. Entferne sie und mache dann weiter.');
            }
            if (!Files::remove($target, $deadline)) {
                return false;
            }
            Files::write($target . '/.htaccess', Files::DENY);
            $progress = ['done' => 0, 'total' => \count($names)];
        }
        $file = $this->root . '/' . $state->data['package']['file'];
        if (!is_file($file) || ($progress['done'] === 0 && hash_file('sha256', $file) !== $state->data['package']['sha256'])) {
            throw new Problem(sprintf('Das Paket „%s“ fehlt oder wurde ausgetauscht. Lade genau dieses Paket wieder hoch und mache dann weiter.', $state->data['package']['file']));
        }
        $zip = Package::open($file);
        while ($progress['done'] < $progress['total']) {
            if (microtime(true) > $deadline) {
                $zip->close();

                return false;
            }
            $name = $names[$progress['done']];
            // Beside the files of the shop: the updater reads them there
            $path = $target . '/' . (strncmp($name, 'update-assets/', 14) === 0 ? '' : 'files/') . $name;
            Files::makeDirectory(\dirname($path));
            $stat = $zip->statName($name);
            // PHP 7.4 opens the package again for every getStream(), about 0.1 s per file: only for files too large for the memory
            $content = $stat !== false && $stat['size'] > 16777216 ? $zip->getStream($name) : $zip->getFromName($name);
            $written = $content !== false ? @file_put_contents($path, $content) : false;
            if ($stat === false || $written !== $stat['size']) {
                throw new Problem(sprintf('„%s“ konnte nicht entpackt werden. Vermutlich ist der Speicherplatz voll. Schaffe Platz und mache dann weiter.', $name));
            }
            ++$progress['done'];
        }
        $zip->close();
        $this->replaceUpdater($target . '/files/recovery');

        return true;
    }

    /**
     * The updater of nuevo5 takes the place of the old one before it starts.
     */
    private function replaceUpdater(string $source): void
    {
        $lock = $this->root . '/recovery/install/data/install.lock';
        if (is_dir($source . '/install') && !is_file($lock)) {
            // A deleted installer comes back closed, never open
            Files::write($lock, date('YmdHi'));
        }
        foreach ($this->walk('files/update/files/recovery') as $path) {
            if (substr($path, -1) === '/') {
                continue;
            }
            $target = 'recovery' . substr($path, \strlen('files/update/files/recovery'));
            Files::write($this->root . '/' . $target, (string) file_get_contents($this->root . '/' . $path));
        }
    }

    // ---- steps of the way back

    private function backStart(): bool
    {
        // What the way forward noted no longer applies to the restored shop
        $this->state()->data['notes'] = [];
        foreach (self::ENTRIES as $entry) {
            Files::write($this->root . '/' . $entry, $this->closedEntry($entry), $entry === 'bin/console' ? 0755 : 0644);
        }
        Files::remove($this->root . '/' . self::UPDATE_FILE);

        return true;
    }

    private function backVerify(float $deadline): bool
    {
        // Before the shop is closed or anything replaced: a damaged backup must not make things worse
        try {
            return $this->readBackup($deadline);
        } catch (Problem $e) {
            $state = $this->state();
            unset($state->data['progress']);
            $state->data = $state->data['before'] + $state->data;
            $state->save();
            throw new Problem($e->getMessage() . ' Der Rückweg wurde nicht begonnen, am Shop ist nichts geändert. Hast du eine heruntergeladene Kopie der Sicherung, lade ihren Ordner wieder nach files/backup hoch und versuche es noch einmal.');
        }
    }

    private function backFiles(float $deadline): bool
    {
        $state = $this->state();
        $progress = &$state->data['progress'];
        $progress += ['done' => 0, 'total' => $state->data['backup']['filePieces'], 'file' => null];
        $archive = new PackedFile($state->directory . '/' . self::FILES);
        while ($progress['done'] < $progress['total']) {
            if (microtime(true) > $deadline) {
                return false;
            }
            $this->unpackPiece($archive->read($progress['done']), $progress);
            ++$progress['done'];
        }

        return true;
    }

    /**
     * @param array<string, mixed> $progress "file" is the file whose content goes on in the next piece
     */
    private function unpackPiece(string $piece, array &$progress): void
    {
        $length = \strlen($piece);
        $position = 0;
        $longName = null;
        $longLink = null;
        while ($position < $length) {
            if ($progress['file'] === null) {
                $header = substr($piece, $position, 512);
                $position += 512;
                if (trim($header, "\0") === '') {
                    continue;
                }
                $size = $header[124] === "\x80" ? (int) (unpack('J', substr($header, 128, 8)) ?: [1 => 0])[1] : (int) octdec(trim(substr($header, 124, 12), "\0 "));
                $type = $header[156];
                if ($type === 'L' || $type === 'K') {
                    $name = rtrim(substr($piece, $position, $size), "\0");
                    $type === 'L' ? $longName = $name : $longLink = $name;
                    $position += (int) (ceil($size / 512) * 512);
                    continue;
                }
                $path = $longName ?? rtrim(substr($header, 0, 100), "\0");
                $link = $longLink ?? rtrim(substr($header, 157, 100), "\0");
                $longName = $longLink = null;
                if (Files::safeName($path) === null) {
                    throw new Problem('Die Sicherung enthält einen unzulässigen Dateinamen und wird nicht zurückgespielt.');
                }
                if ($type === '5') {
                    Files::makeDirectory($this->root . '/' . rtrim($path, '/'));
                    continue;
                }
                if ($type === '2') {
                    if (!is_link($this->root . '/' . $path) && !file_exists($this->root . '/' . $path)) {
                        Files::makeDirectory(\dirname($this->root . '/' . $path));
                        @symlink($link, $this->root . '/' . $path);
                    }
                    continue;
                }
                $progress['file'] = ['path' => $path, 'size' => $size, 'offset' => 0, 'mode' => (int) octdec(trim(substr($header, 100, 8), "\0 ")), 'time' => (int) octdec(trim(substr($header, 136, 12), "\0 "))];
            }
            $file = $progress['file'];
            $content = substr($piece, $position, min($length - $position, $file['size'] - $file['offset']));
            $position += \strlen($content);
            $isEntry = \in_array($file['path'], self::ENTRIES, true);
            $target = $isEntry ? $this->state()->directory . '/original/' . basename($file['path']) . '.txt' : $this->root . '/' . $file['path'];
            Files::makeDirectory(\dirname($target));
            if ($file['offset'] > 0 && !is_file($target . '.neu')) {
                // Finished before the last step was cut off; what comes now overwrites the same content
                @copy($target, $target . '.neu');
            }
            $handle = @fopen($target . '.neu', $file['offset'] === 0 ? 'wb' : 'cb');
            if ($handle === false || fseek($handle, $file['offset']) !== 0 || fwrite($handle, $content) !== \strlen($content)) {
                throw new Problem(sprintf('„%s“ kann nicht geschrieben werden. Prüfe Speicherplatz und Schreibrechte und mache dann weiter.', $file['path']));
            }
            fclose($handle);
            $progress['file']['offset'] += \strlen($content);
            if ($progress['file']['offset'] >= $file['size']) {
                $position += (512 - $file['size'] % 512) % 512;
                @chmod($target . '.neu', $isEntry ? 0600 : $file['mode']);
                @touch($target . '.neu', $file['time']);
                if (is_dir($target) || !@rename($target . '.neu', $target)) {
                    throw new Problem(sprintf('„%s“ kann nicht ersetzt werden. Prüfe die Schreibrechte und mache dann weiter.', $file['path']));
                }
                $progress['file'] = null;
            }
        }
    }

    private function backNewFiles(float $deadline): bool
    {
        $state = $this->state();
        $old = array_fill_keys(array_map('rawurldecode', $this->lines(self::LIST)), true);
        $directories = [];
        foreach ($this->lines(self::PACKAGE_LIST) as $path) {
            if (!isset($old[$path]) && strncmp($path, 'update-assets/', 14) !== 0 && Files::safeName($path) !== null) {
                Files::remove($this->root . '/' . $path);
                $directories[\dirname($path)] = true;
            }
        }
        krsort($directories);
        foreach (array_keys($directories) as $directory) {
            // Only empty ones disappear, and none that was there before
            for ($directory = (string) $directory; $directory !== '.' && !preg_match('#^(?:media|files|var)(?:/|$)#', $directory) && !isset($old[$directory . '/']) && @rmdir($this->root . '/' . $directory); $directory = \dirname($directory)) {
                continue;
            }
        }
        // Key for the passwords that nuevo5 has encrypted: useless with the old database, but never deleted unasked
        if (is_file($this->root . '/config_secrets.php') && !isset($old['config_secrets.php'])) {
            @rename($this->root . '/config_secrets.php', $state->directory . '/config_secrets.php');
        }

        return Files::remove($this->root . '/files/update', $deadline);
    }

    private function backDatabase(float $deadline): bool
    {
        $state = $this->state();
        $progress = &$state->data['progress'];
        $archive = new PackedFile($state->directory . '/' . self::DATABASE);
        if (!isset($progress['total'])) {
            foreach ($this->database()->rows('SHOW TRIGGERS') as $trigger) {
                $this->database()->execute('DROP TRIGGER ' . Database::name((string) $trigger['Trigger']));
            }
            $foreign = [];
            foreach ($this->databaseTables() as $table) {
                if (isset($state->data['backup']['tables'][$table])) {
                    continue;
                }
                if (strncmp($table, 's_', 2) === 0) {
                    $this->database()->execute('DROP TABLE ' . Database::name($table));
                } else {
                    $foreign[] = $table;
                }
            }
            if ($foreign !== []) {
                $state->note('Diese Tabellen gab es bei der Sicherung noch nicht; der Assistent hat sie nicht gelöscht: ' . implode(', ', $foreign));
            }
            $progress = ['done' => 0, 'total' => $archive->count(), 'table' => 0, 'isClean' => true];
        }
        if (!$progress['isClean']) {
            // Cut off within a table: begin this table again, so that no row is there twice
            $progress['done'] = $progress['table'];
        }
        $progress['isClean'] = false;
        $state->save();
        while ($progress['done'] < $progress['total']) {
            if (microtime(true) > $deadline) {
                $progress['isClean'] = true;

                return false;
            }
            $dump = $archive->read($progress['done']);
            if (strncmp($dump, 'DROP TABLE', 10) === 0) {
                $progress['table'] = $progress['done'];
                $state->save();
            }
            $this->database()->import($dump);
            ++$progress['done'];
        }
        foreach (json_decode((string) file_get_contents($state->directory . '/' . self::LATER), true) ?: [] as $statement) {
            $this->database()->execute((string) $statement);
        }
        foreach ($state->data['backup']['tables'] as $table => $rows) {
            if ($this->database()->countRows((string) $table) !== $rows) {
                throw new Problem(sprintf('Die Tabelle „%s“ ist nach dem Zurückspielen unvollständig. Wiederhole den Rückweg.', $table));
            }
        }
        $state->data['figures']['back'] = Figures::read($this->database());

        return true;
    }

    private function backCaches(float $deadline): bool
    {
        if (!Files::remove($this->root . '/var/cache', $deadline)) {
            return false;
        }
        Files::makeDirectory($this->root . '/var/cache');
        if (\function_exists('opcache_reset')) {
            @opcache_reset();
        }

        return true;
    }

    // ---- files

    /**
     * Files for the backup: everything the migration can change. Media and uploaded files only on request, it does not
     * touch them; a few files in there belong to the package.
     *
     * @return iterable<string>
     */
    private function shopFiles(bool $withMedia): iterable
    {
        $skip = array_fill_keys(['.git', self::CODE_FILE, basename(__FILE__), (string) ($this->state !== null ? $this->state->data['package']['file'] : '')], true);
        foreach (scandir($this->root) ?: [] as $name) {
            $path = $this->root . '/' . $name;
            if ($name === '.' || $name === '..' || isset($skip[$name]) || (preg_match('/\.zip$/i', $name) && \in_array($name, Package::find($this->root), true))) {
                continue;
            }
            if (is_file($path) || is_link($path)) {
                yield $name;
            } elseif ($withMedia || ($name !== 'media' && $name !== 'files')) {
                if (!is_readable($path) || \count(scandir($path) ?: []) === 2) {
                    yield $name . '/';
                }
                yield from $this->walk($name);
            }
        }
        if (!$withMedia) {
            foreach ($this->state !== null ? $this->lines(self::PACKAGE_LIST) : [] as $path) {
                if (preg_match('#^(media|files)/#', $path) && is_file($this->root . '/' . $path)) {
                    yield $path;
                }
            }
        }
    }

    /**
     * @return iterable<string> paths relative to the shop; links are named, not followed; empty and unreadable directories end with "/"
     */
    private function walk(string $directory): iterable
    {
        $base = \strlen($this->root) + 1;
        if (!is_dir($this->root . '/' . $directory) || is_link($this->root . '/' . $directory) || !is_readable($this->root . '/' . $directory)) {
            return;
        }
        $filter = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($this->root . '/' . $directory, FilesystemIterator::SKIP_DOTS),
            static function (SplFileInfo $file) use ($base): bool {
                $path = substr($file->getPathname(), $base);

                return !preg_match('#^(?:var/cache/.|files/(?:backup|update)$)#', $path) && $file->getFilename() !== '.git';
            }
        );
        foreach (new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::SELF_FIRST, RecursiveIteratorIterator::CATCH_GET_CHILD) as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), $base));
            if ($file->isLink() || $file->isFile()) {
                yield $path;
            } elseif ($file->isDir() && (!$file->isReadable() || \count(@scandir($file->getPathname()) ?: ['', '', '']) === 2)) {
                yield $path . '/';
            }
        }
    }

    /**
     * @return list<string>
     */
    private function lines(string $name): array
    {
        $lines = @file($this->state()->directory . '/' . $name, \FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new Problem(sprintf('Im Arbeitsverzeichnis des Assistenten fehlt „%s“. Beginne neu.', $name));
        }

        return $lines;
    }

    private function instructions(): string
    {
        $state = $this->state();

        return 'Sicherung vor dem Umstieg auf nuevo5, angelegt am ' . $state->data['started'] . " (UTC)\n"
            . "Enthält Kundendaten und Zugangsdaten. Nicht weitergeben, nicht öffentlich ablegen.\n\n"
            . 'dateien.tar.gz     Dateien des Shops' . ($state->data['withMedia'] ? '' : ' ohne media/ und files/ (der Umstieg ändert sie nicht)') . "\n"
            . "datenbank.sql.gz   Datenbank\n"
            . "datenbank-ansichten.sql  nur falls es Ansichten oder Trigger gab\n\n"
            . "Zurück geht es am einfachsten mit dem Assistenten: nuevo5-umstieg.php im Browser oeffnen\n"
            . "oder auf der Konsole: php nuevo5-umstieg.php zurueck\n\n"
            . "Von Hand auf der Konsole, im Verzeichnis des Shops:\n"
            . "  tar -xzf <diese Ablage>/dateien.tar.gz\n"
            . "  zcat <diese Ablage>/datenbank.sql.gz | mysql <Datenbank>\n"
            . "  mysql <Datenbank> < <diese Ablage>/datenbank-ansichten.sql   (falls vorhanden)\n"
            . "Danach var/cache leeren und PHP auf die alte Version zurückstellen.\n";
    }
}

/**
 * Pages in the browser: plain HTML, so that nothing but PHP has to work.
 */
final class Pages
{
    private const COOKIE = 'nuevo5_umstieg';
    private const SECONDS = 6;

    /**
     * @var Assistant
     */
    private $assistant;

    /**
     * @var string
     */
    private $code = '';

    /**
     * @var bool false while a step is at work
     */
    private $isFinished = true;

    public function __construct(Assistant $assistant)
    {
        $this->assistant = $assistant;
    }

    public function handle(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        try {
            if (!$this->isAllowed()) {
                return;
            }
            $this->route();
        } catch (Problem $e) {
            $this->problem($e->getMessage());
        } catch (Throwable $e) {
            $this->problem(self::unexpected($e));
        }
    }

    /**
     * Text of an error nobody has thought of, without access data.
     */
    public static function unexpected(Throwable $e): string
    {
        $message = $e instanceof PDOException ? 'Die Datenbank meldet einen Fehler (' . $e->getCode() . ').' : $e->getMessage();

        return sprintf('Unerwarteter Fehler: %s (%s, Zeile %d)', $message, basename($e->getFile()), $e->getLine());
    }

    public static function readCode(string $file): string
    {
        $content = (string) @file_get_contents($file);
        if (preg_match('/\n([0-9a-f]{40})\s*$/', $content, $match)) {
            return $match[1];
        }
        $code = bin2hex(random_bytes(20));
        // Readable for the FTP user, who is often another one than that of PHP; web servers run the file and show nothing
        Files::write($file, "<?php exit; ?>\nCode für den Umstiegs-Assistenten (letzte Zeile):\n" . $code . "\n");

        return $code;
    }

    /**
     * The code is in a file that only people with access to the files of the shop can read.
     */
    private function isAllowed(): bool
    {
        $file = $this->assistant->root . '/' . Assistant::CODE_FILE;
        $this->code = self::readCode($file);
        $given = isset($_POST['code']) && \is_string($_POST['code']) ? trim($_POST['code']) : null;
        if ($given !== null && hash_equals($this->code, $given)) {
            setcookie(self::COOKIE, $this->token('cookie'), ['expires' => 0, 'path' => (string) parse_url((string) $_SERVER['REQUEST_URI'], \PHP_URL_PATH), 'secure' => $this->isSecure(), 'httponly' => true, 'samesite' => 'Strict']);
            $this->redirect();

            return false;
        }
        if (isset($_COOKIE[self::COOKIE]) && \is_string($_COOKIE[self::COOKIE]) && hash_equals($this->token('cookie'), $_COOKIE[self::COOKIE])) {
            return true;
        }
        if ($given !== null) {
            http_response_code(403);
        }
        $this->page('Zugang', ($given !== null ? '<p class="bad" role="alert">Dieser Code stimmt nicht.</p>' : '')
            . '<p>Willkommen beim Umstieg auf nuevo5. Damit niemand sonst deinen Shop umstellt, brauchst du einen Code.</p>'
            . '<ol><li>Öffne den Shop mit deinem FTP-Programm oder im Dateimanager deines Hosters.</li>'
            . '<li>Im selben Verzeichnis wie dieser Assistent liegt jetzt die Datei <strong>' . Assistant::CODE_FILE . '</strong>. Öffne sie.</li>'
            . '<li>Kopiere den Code aus der letzten Zeile hierher.</li></ol>'
            . '<form method="post"><label for="code">Code</label><input id="code" name="code" autocomplete="off" required><button>Weiter</button></form>'
            . ($this->isSecure() ? '' : '<p class="warn">Diese Seite ist nicht verschlüsselt (http). Öffne sie mit https, wenn dein Shop ein Zertifikat hat.</p>'));

        return false;
    }

    private function token(string $purpose): string
    {
        return hash_hmac('sha256', $purpose, $this->code);
    }

    private function isSecure(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    private function redirect(string $query = ''): void
    {
        header('Location: ' . basename(__FILE__) . $query, true, 303);
    }

    private function route(): void
    {
        $action = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!isset($_POST['token']) || !\is_string($_POST['token']) || !hash_equals($this->token('form'), $_POST['token'])) {
                throw new Problem('Die Seite war zu lange offen. Lade sie neu und versuche es noch einmal.');
            }
            $action = \is_string($_POST['do'] ?? null) ? $_POST['do'] : '';
        }
        $assistant = $this->assistant;
        switch ($action) {
            case 'check':
                $assistant->check();
                $this->redirect();

                return;
            case 'start':
                $disable = isset($_POST['disable']) && \is_array($_POST['disable']) ? array_values(array_filter($_POST['disable'], 'is_string')) : [];
                $assistant->start($disable, isset($_POST['media']));
                $this->redirect('?weiter');

                return;
            case 'back':
                if (!isset($_POST['sure'])) {
                    $this->confirmBack();

                    return;
                }
                $assistant->startBack();
                $this->redirect('?weiter');

                return;
            case 'cancel':
                $assistant->cancel();
                $this->redirect();

                return;
            case 'reopen':
                $assistant->reopen();
                $this->redirect();

                return;
            case 'update':
                if ($assistant->missingForUpdate() !== []) {
                    $this->redirect();

                    return;
                }
                $assistant->handOver($this->code);
                $this->updaterPage(true);

                return;
            case 'plugins':
                $names = $assistant->disableActivePlugins();
                $this->page('Plugins abgeschaltet', '<p class="good">Abgeschaltet: ' . self::e($names !== [] ? implode(', ', $names) : 'keine') . '.</p><p>Rufe jetzt den Shop auf. Schalte die Plugins danach im neuen Backend einzeln wieder ein.</p><p><a class="button" href="./">Zum Shop</a></p><p><a href="' . self::e(basename(__FILE__)) . '">Zurück zur Übersicht</a></p>');

                return;
            case 'feedback':
                $this->feedbackPage();

                return;
            case 'cleanup':
                $assistant->cleanUp(isset($_POST['backup']));
                $this->page('Aufgeräumt', '<p>Der Assistent und das Paket sind gelöscht' . (isset($_POST['backup']) ? ', die Sicherung auch' : '; die Sicherung liegt noch in files/backup') . '.</p><p><a href="./">Zum Shop</a></p>');

                return;
        }

        $phase = $assistant->state !== null ? $assistant->state->data['phase'] : '';
        if ($assistant->isUpdated()) {
            $assistant->finish();
            $this->donePage();
        } elseif ($phase === 'forward' || $phase === 'back') {
            if (isset($_GET['weiter'])) {
                $this->workPage();
            } else {
                $this->pausePage();
            }
        } elseif ($phase === 'checked' && !isset($_GET['neu'])) {
            $this->checkPage();
        } elseif ($phase === 'ready' || $phase === 'updating') {
            $this->updaterPage(false);
        } elseif ($phase === 'restored') {
            $this->restoredPage();
        } elseif ($phase === 'returned' && !isset($_GET['neu'])) {
            $this->returnedPage();
        } else {
            $this->startPage();
        }
    }

    private function startPage(): void
    {
        $isCancelled = $this->assistant->state !== null && $this->assistant->state->data['phase'] === 'cancelled';
        $this->page('Willkommen', ($isCancelled ? '<p class="good">Abgebrochen. Der Shop ist wieder offen, sonst wurde nichts geändert. <a href="./">Zum Shop</a></p>' : '') . '<p>Der Assistent führt dich von Shopware 5.7 zu nuevo5. Er prüft zuerst den Shop und ändert dabei nichts.</p>'
            . '<h2>Das brauchst du</h2><ul><li>das Paket von nuevo5 (Datei „nuevo5-….zip“), unverändert neben dem Assistenten hochgeladen</li>'
            . '<li>Zugang zur Verwaltung deines Hosters, um die PHP-Version umzustellen</li>'
            . '<li>eine ruhige Stunde: Der Shop ist während des Umstiegs geschlossen</li></ul>'
            . '<p>Probiere den Umstieg zuerst mit einer Kopie deines Shops aus.</p>'
            . $this->form('check', 'Shop prüfen') . '<p>Die Prüfung dauert bis zu einer Minute.</p>' . ($isCancelled ? $this->feedbackHint() : ''));
    }

    private function checkPage(): void
    {
        $data = $this->assistant->state()->data;
        $obstacles = $this->assistant->obstacles();
        $html = '<p>Paket: ' . self::e($data['package']['file']) . ', Version ' . self::e($data['package']['version']) . '<br>Prüfsumme (SHA-256): <code>' . self::e($data['package']['sha256']) . '</code><br>Vergleiche sie mit der Angabe auf der Downloadseite.</p>';
        if ($obstacles !== []) {
            $html .= '<div class="bad" role="alert"><p>Der Umstieg geht noch nicht. Zu erledigen:</p><ul>';
            foreach ($obstacles as $obstacle) {
                $html .= '<li>' . self::e($obstacle) . '</li>';
            }
            $html .= '</ul></div>';
        } else {
            $html .= '<p class="good">Es gibt kein Hindernis für den Umstieg.</p>';
        }
        $html .= '<h2>Ergebnis der Prüfung</h2>';
        foreach (['FEHLER' => 'Fehler', 'WARNUNG' => 'Warnungen', 'OK' => 'In Ordnung'] as $status => $label) {
            $results = array_filter($data['check'], static function (array $result) use ($status): bool {
                return $result['status'] === $status;
            });
            if ($results === []) {
                continue;
            }
            $html .= '<details' . ($status === 'OK' ? '' : ' open') . '><summary>' . $label . ': ' . \count($results) . '</summary>';
            foreach ($results as $result) {
                $html .= '<h3>' . self::e($result['title']) . '</h3><p>' . self::e($result['message']) . '</p>' . ($result['advice'] !== '' ? '<p>' . self::e($result['advice']) . '</p>' : '') . self::items($result['details']);
            }
            $html .= '</details>';
        }
        $again = $this->form('check', 'Noch einmal prüfen', '', 'quiet');
        if ($obstacles !== []) {
            $this->page('Prüfung', $html . $again . $this->feedbackHint());

            return;
        }
        $fields = '<h2>Plugins</h2>';
        $active = array_filter($data['plugins'], static function (array $plugin): bool {
            return $plugin['active'];
        });
        if ($active === []) {
            $fields .= '<p>Es sind keine eigenen Plugins aktiv.</p>';
        } else {
            $fields .= '<p>Angehakte Plugins schaltet der Assistent ab. Sie bleiben installiert, ihre Daten auch. Was nicht zu nuevo5 passt, ist schon angehakt: Es kann sonst den ganzen Shop lahmlegen. „geht“ heißt nur: Die Prüfung hat nichts gefunden, was dagegen spricht. Im Zweifel lieber abschalten und nach dem Umstieg einzeln wieder einschalten.</p>'
                . '<table class="stack" role="table"><caption>Aktive Plugins</caption><thead role="rowgroup"><tr role="row"><th role="columnheader">Abschalten</th><th role="columnheader">Plugin</th><th role="columnheader">Ergebnis</th><th role="columnheader">Lizenz</th></tr></thead><tbody role="rowgroup">';
            foreach ($active as $plugin) {
                $id = 'p-' . $plugin['name'];
                $fields .= '<tr role="row"><td role="cell" data-label="Abschalten"><input type="checkbox" name="disable[]" id="' . self::e($id) . '" value="' . self::e($plugin['name']) . '"' . (\in_array($plugin['name'], $data['disable'], true) ? ' checked' : '') . '></td>'
                    . '<td role="cell"><label for="' . self::e($id) . '">' . self::e($plugin['label'] !== '' ? $plugin['label'] : $plugin['name']) . '</label><br><small>' . self::e($plugin['name'] . ' ' . $plugin['version'] . ($plugin['author'] !== '' ? ', ' . $plugin['author'] : '')) . '</small></td>'
                    . '<td role="cell" data-label="Ergebnis">' . self::e($plugin['outcome']) . self::items($plugin['reasons']) . '</td><td role="cell" data-label="Lizenz">' . self::e($plugin['license']) . '</td></tr>';
            }
            $fields .= '</tbody></table>';
        }
        $space = $data['space'];
        $fields .= '<h2>Sicherung</h2><p>Der Assistent sichert Dateien und Datenbank in ein geschütztes Verzeichnis unter files/backup und prüft die Sicherung. Damit kannst du jederzeit zurück.</p>'
            . '<p><input type="checkbox" name="media" id="media"> <label for="media">Auch Bilder und hochgeladene Dateien sichern (media/ und files/, ' . Files::size((float) $space['media']) . ' oder mehr). Für den Rückweg ist das nicht nötig, der Umstieg ändert sie nicht.</label></p>'
            . '<p>Platzbedarf ohne diese Dateien: bis zu ' . Files::size((float) $space['needed']) . ($space['free'] !== null ? ', frei: ' . Files::size((float) $space['free']) . ' (das Kontingent deines Pakets kann kleiner sein)' : '') . '.</p>'
            . '<h2>Los geht es</h2><p>Ab jetzt sehen deine Kunden eine Wartungsseite. Halte Programme an, die auf den Shop zugreifen, zum Beispiel die Warenwirtschaft.</p>';
        $this->page('Prüfung', $html . $this->form('start', 'Umstieg starten', $fields) . $again);
    }

    /**
     * Works for some seconds, then the browser asks again by itself.
     */
    private function workPage(): void
    {
        $limit = (int) ini_get('max_execution_time');
        $seconds = $limit > 0 ? min(self::SECONDS, max(2, intdiv($limit, 3))) : self::SECONDS;
        $this->isFinished = false;
        // A plugin of the old shop may end PHP while it is disabled: the next request goes on without it
        register_shutdown_function(function (): void {
            if (!$this->isFinished) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                echo '<!DOCTYPE html><html lang="de"><meta charset="utf-8"><meta http-equiv="refresh" content="2"><title>Umstieg</title><p>Es geht gleich weiter …</p></html>';
            }
        });
        try {
            $isOpen = $this->assistant->run(microtime(true) + $seconds);
        } finally {
            $this->isFinished = true;
        }
        if (!$isOpen) {
            $this->redirect();

            return;
        }
        $this->page('Bitte warten', '<p role="status">Lass diese Seite offen, sie lädt sich selbst neu. Wenn sie stehen bleibt: neu laden, es geht dort weiter.</p>' . $this->stepList(), '<meta http-equiv="refresh" content="1">');
    }

    private function pausePage(): void
    {
        $this->page('Unterbrochen', '<p>Der Assistent wartet. Er macht dort weiter, wo er aufgehört hat.</p>' . $this->stepList()
            . '<p><a class="button" href="?weiter">Weitermachen</a></p>' . $this->ways());
    }

    private function updaterPage(bool $isHandedOver): void
    {
        $missing = $this->assistant->missingForUpdate();
        $html = '<p class="good">Die Sicherung ist fertig und geprüft (' . Files::size((float) $this->assistant->state()->data['backup']['bytes']) . '), das Paket liegt bereit.</p>' . $this->notes();
        if ($missing !== []) {
            $html .= '<h2>Jetzt PHP umstellen</h2><p>nuevo5 läuft mit PHP 8.3, 8.4 oder 8.5. Stelle in der Verwaltung deines Hosters für diese Domain eine dieser Versionen ein. Wenn du die Wahl hast: 8.3 oder 8.4, dafür gibt es die meisten Plugins.</p>'
                . '<p>Es fehlt noch: ' . self::e(implode(', ', $missing)) . '.</p><p>Die Umstellung kann einige Minuten dauern. Danach:</p><p><a class="button" href="' . self::e(basename(__FILE__)) . '">Noch einmal prüfen</a></p>';
        } elseif (!$isHandedOver && $this->assistant->state()->data['phase'] === 'updating') {
            $html .= '<h2>Der Updater ist noch nicht fertig</h2><p>Hast du ihn unterbrochen, öffne ihn wieder: Er macht dort weiter, wo er aufgehört hat. Bist du bei „Update abgeschlossen“ angekommen, klicke dort auf „Zum Backend“. Erst damit öffnet der Shop wieder.</p>'
                . $this->form('update', 'Updater fortsetzen');
        } elseif (!$isHandedOver) {
            $html .= '<h2>Jetzt umstellen</h2><p>PHP ' . \PHP_VERSION . ' passt. Als Nächstes tauscht der Updater von nuevo5 die Dateien aus und ändert die Datenbank. Am Ende öffnet er den Shop und bringt dich ins neue Backend zum Bericht. Dort meldest du dich mit deinem gewohnten Benutzer an.</p>'
                . $this->form('update', 'Updater vorbereiten');
        } else {
            $html .= '<h2>Jetzt umstellen</h2><p>Der Updater ist bereit. Folge seinen Schritten bis zum Ende.</p>'
                . '<form method="post" action="recovery/update/"><input type="hidden" name="accessCode" value="' . self::e($this->code) . '"><button>Updater öffnen</button></form>';
        }
        $this->page('Bereit für nuevo5', $html . '<h2>Wenn etwas schiefgeht</h2><p>Öffne wieder diese Adresse (nuevo5-umstieg.php). Du kannst von hier aus weitermachen oder zurück zum alten Stand.</p>' . $this->ways() . $this->feedbackHint());
    }

    private function donePage(): void
    {
        $data = $this->assistant->state()->data;
        $this->page('nuevo5 läuft', '<p class="good">Der Umstieg auf ' . self::e($data['package']['version']) . ' ist fertig, der Shop ist wieder offen.</p>'
            . '<p><a class="button" href="' . self::e($data['shop'] . '/' . REPORT_PATH) . '">Bericht im neuen Backend öffnen</a></p>'
            . '<h2>Vorher und nachher</h2>' . $this->comparison() . $this->notes()
            . $this->firstAid()
            . $this->feedbackHint()
            . '<h2>Danach aufräumen</h2><p>Wenn alles läuft, lösche Assistent und Paket. Die Sicherung enthält Kundendaten: Lade sie herunter oder lösche sie, sobald du sicher nicht mehr zurück willst. Ohne sie geht der Rückweg nicht mehr.</p>'
            . $this->form('cleanup', 'Assistent und Paket löschen', '<p><input type="checkbox" name="backup" id="backup"> <label for="backup">auch die Sicherung endgültig löschen</label></p>', 'quiet')
            . $this->ways());
    }

    private function firstAid(): string
    {
        $plugins = $this->assistant->activePlugins();

        return $plugins === [] ? '' : '<h2>Der Shop oder das Backend zeigt einen Fehler?</h2><p>Meist ist ein Plugin schuld, das noch eingeschaltet ist: ' . self::e(implode(', ', $plugins)) . '. Schalte alle auf einmal ab; danach kannst du sie im Backend einzeln wieder einschalten und siehst, welches den Fehler macht.</p>'
            . $this->form('plugins', 'Alle Plugins abschalten', '', 'quiet');
    }

    private function feedbackHint(): string
    {
        return '<h2>Wie lief es?</h2><p>Sag uns, was geklappt hat und was nicht. Das ist freiwillig. Der Assistent erstellt dafür eine kurze Datei und sendet nichts.</p>'
            . $this->form('feedback', 'Rückmeldung ansehen', '', 'quiet');
    }

    /**
     * Shows the feedback before the operator downloads it; nothing is stored on the server.
     */
    private function feedbackPage(): void
    {
        $values = [];
        foreach (['outcome', 'problem', 'success'] as $name) {
            $values[$name] = \is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
        }
        $feedback = $this->assistant->feedback($values['outcome'], $values['problem'], $values['success']);
        if (isset($_POST['load'])) {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="nuevo5-rueckmeldung.json"');
            echo $feedback;

            return;
        }
        $fields = '<fieldset><legend>Ergebnis</legend>';
        foreach (['geklappt' => 'hat geklappt', 'problem' => 'Problem', 'blockiert' => 'kommt nicht weiter'] as $outcome => $label) {
            $fields .= '<p><input type="radio" name="outcome" id="o-' . $outcome . '" value="' . $outcome . '"' . ($values['outcome'] === $outcome ? ' checked' : '') . '> <label for="o-' . $outcome . '">' . $label . '</label></p>';
        }
        $fields .= '</fieldset>';
        foreach (['problem' => 'Was ging nicht?', 'success' => 'Was hat gut geklappt?'] as $name => $label) {
            $fields .= '<p><label for="' . $name . '">' . $label . ' (freiwillig)</label><textarea name="' . $name . '" id="' . $name . '" rows="5" maxlength="' . \Nuevo5\UmstiegsCheck\Feedback::MAX_TEXT . '" aria-describedby="private">' . self::e($values[$name]) . '</textarea></p>';
        }
        $fields .= '<p id="private" class="warn">Schreibe keine Zugangsdaten, Kundendaten, Namen oder Adressen in die Felder, auch nicht in kopierten Fehlermeldungen.</p>'
            . '<h2>Das steht in der Datei</h2><p>Deine Texte siehst du hier nach „Vorschau erneuern“, in der Datei stehen sie immer. Plugins, die nicht allgemein bekannt sind, stehen nur mit einer Nummer darin. Name und Adresse des Shops, Pfade, Zugangsdaten, Kunden und Bestellungen fügt der Assistent nicht ein.</p>'
            . '<pre>' . self::e($feedback) . '</pre>'
            . '<p>' . self::e(\Nuevo5\UmstiegsCheck\Feedback::SUBMIT) . '</p>'
            . '<button name="load" value="1">Datei herunterladen</button> ';
        $this->page('Rückmeldung', '<p>Freiwillig: So hilfst du uns, den Umstieg zu verbessern.</p>' . $this->form('feedback', 'Vorschau erneuern', $fields, 'quiet')
            . '<p><a href="' . self::e(basename(__FILE__)) . '">Zurück zur Übersicht</a></p>');
    }

    private function restoredPage(): void
    {
        $php = $this->assistant->state()->data['php'];
        // Checked on the console, whose version need not be the one of the shop
        $isUnknown = $php === null;
        $isSame = $isUnknown ? version_compare(\PHP_VERSION, TARGET_PHP, '<') : strncmp($php, \PHP_VERSION, 3) === 0;
        $this->page('Der alte Stand ist zurück', '<p class="good">Dateien und Datenbank sind wieder auf dem Stand der Sicherung. Auch die Plugins sind wieder ein- oder ausgeschaltet wie vorher.</p>' . $this->notes()
            . ($isSame ? '<p>PHP ' . \PHP_VERSION . ($isUnknown ? ' passt zu Shopware 5.7.' : ' ist wieder die Version von vorher.') . '</p>' . $this->form('reopen', 'Shop öffnen')
                : '<h2>Jetzt PHP zurückstellen</h2><p>' . ($isUnknown ? 'Hier läuft PHP ' . \PHP_VERSION : 'Vorher lief der Shop mit PHP ' . self::e((string) $php) . ', jetzt mit ' . \PHP_VERSION) . '. Shopware 5.7 läuft offiziell nur bis PHP 8.2. Stelle in der Verwaltung deines Hosters wieder die alte Version ein.</p><p><a class="button" href="' . self::e(basename(__FILE__)) . '">Noch einmal prüfen</a></p>') . $this->feedbackHint());
    }

    private function returnedPage(): void
    {
        $this->page('Shopware 5.7 läuft wieder', '<p class="good">Der Shop ist wieder offen. <a href="./">Zum Shop</a></p>' . $this->notes()
            . '<p>Siehst du noch Bilder von nuevo5, zum Beispiel das Logo? Dein Browser hat sie gespeichert: Lade die Seite neu mit Strg+F5 (Mac: Cmd+Shift+R).</p>'
            . '<p>Du kannst den Umstieg jederzeit neu beginnen. Die Sicherung bleibt liegen, bis du sie löschst.</p><p><a class="button" href="?neu">Neu beginnen</a></p>'
            . $this->feedbackHint()
            . $this->form('cleanup', 'Assistent und Paket löschen', '<p><input type="checkbox" name="backup" id="backup"> <label for="backup">auch die Sicherung endgültig löschen</label></p>', 'quiet'));
    }

    private function confirmBack(): void
    {
        $this->page('Zurück zum alten Stand', '<p>Der Assistent spielt Dateien und Datenbank aus der Sicherung vom ' . self::e(State::localTime($this->assistant->state()->data['started'])) . ' zurück.</p>'
            . '<p class="warn">Alles, was seitdem im Shop passiert ist, geht verloren: Bestellungen, Kunden, Änderungen im Backend. Schreibe dir neue Bestellungen vorher auf. Auch die Nummern für Bestellungen, Rechnungen und Kunden springen zurück: Damit keine Nummer zweimal vergeben wird, setze danach in den Grundeinstellungen unter „Nummernkreise“ jeden Kreis über die letzte vergebene Nummer.</p>'
            . $this->form('back', 'Ja, alten Stand zurückspielen', '<input type="hidden" name="sure" value="1">') . '<p><a href="' . self::e(basename(__FILE__)) . '">Nein, zurück zur Übersicht</a></p>');
    }

    private function ways(): string
    {
        $phase = $this->assistant->state()->data['phase'];
        if ($phase === 'back') {
            return '';
        }

        return $this->assistant->hasBackup()
            ? $this->form('back', 'Zurück zum alten Stand …', '', 'quiet')
            : '<p>Bisher ist nur die Wartungsseite eingeschaltet.</p>' . $this->form('cancel', 'Abbrechen und Shop wieder öffnen', '', 'quiet');
    }

    private function stepList(): string
    {
        $current = $this->assistant->state()->data['step'];
        $html = '<ol class="steps">';
        foreach (array_values($this->assistant->steps()) as $index => $label) {
            $status = $index < $current ? 'fertig' : ($index === $current ? 'läuft ' . $this->assistant->progress() : 'offen');
            $html .= '<li' . ($index === $current ? ' aria-current="step"' : '') . '>' . self::e($label) . ' – ' . $status . '</li>';
        }

        return $html . '</ol>';
    }

    private function comparison(): string
    {
        $isDifferent = false;
        $html = '<table class="numbers"><thead><tr><th>Was</th><th>Vorher</th><th>Nachher</th><th></th></tr></thead><tbody>';
        foreach ($this->assistant->comparison() as $row) {
            $isDifferent = $isDifferent || $row['result'] === 'anders';
            $html .= '<tr><td>' . self::e($row['label']) . '</td><td>' . self::e($row['before'] ?? '–') . '</td><td>' . self::e($row['after'] ?? '–') . '</td><td>' . ($row['result'] === 'anders' ? '<strong>anders</strong>' : $row['result']) . '</td></tr>';
        }

        return $html . '</tbody></table>' . ($isDifferent ? '<p>' . self::e(Figures::DIFFERENT) . '</p>' : '');
    }

    private function notes(): string
    {
        $notes = $this->assistant->state()->data['notes'];

        return $notes === [] ? '' : '<div class="warn"><p>Zur Kenntnis:</p>' . self::items($notes) . '</div>';
    }

    private function problem(string $message): void
    {
        $canGoOn = $this->assistant->state !== null && \in_array($this->assistant->state()->data['phase'], ['forward', 'back'], true);
        $this->page('Das ging nicht', '<p class="bad" role="alert">' . self::e($message) . '</p><p><a class="button" href="' . self::e(basename(__FILE__) . ($canGoOn ? '?weiter' : '')) . '">' . ($canGoOn ? 'Weitermachen' : 'Zurück') . '</a></p>'
            . ($canGoOn ? $this->ways() . $this->feedbackHint() : ''));
    }

    private function form(string $action, string $button, string $fields = '', string $class = ''): string
    {
        return '<form method="post" action="' . self::e(basename(__FILE__)) . '"><input type="hidden" name="token" value="' . $this->token('form') . '"><input type="hidden" name="do" value="' . $action . '">' . $fields . '<button class="' . $class . '">' . self::e($button) . '</button></form>';
    }

    /**
     * @param list<string> $items
     */
    private static function items(array $items): string
    {
        $html = '';
        foreach ($items as $item) {
            $html .= '<li>' . self::e($item) . '</li>';
        }

        return $html !== '' ? '<ul>' . $html . '</ul>' : '';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    private function page(string $title, string $content, string $head = ''): void
    {
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' . $head . '<title>' . self::e($title) . ' – Umstieg auf nuevo5</title><style>'
            . ':root{color-scheme:light dark}body{font:1rem/1.5 system-ui,sans-serif;max-width:52rem;margin:0 auto;padding:1.5rem}h1{font-size:1.6rem}h2{font-size:1.25rem;margin-top:2rem}h3{font-size:1rem;margin-bottom:0}'
            . '.good,.warn,.bad{border-left:.3rem solid;padding:.5rem 1rem}.good{border-color:#187a3c}.warn{border-color:#a15c00}.bad{border-color:#c0262d}'
            . 'button,.button{display:inline-block;font:inherit;font-weight:600;padding:.6rem 1.2rem;border:2px solid #1b5fc1;border-radius:.3rem;background:#1b5fc1;color:#fff;text-decoration:none;cursor:pointer;margin:1rem 0}.quiet{background:transparent;color:inherit}'
            . 'button:focus-visible,a:focus-visible,input:focus-visible,textarea:focus-visible,summary:focus-visible{outline:3px solid;outline-offset:2px}textarea{display:block;font:inherit;width:100%;box-sizing:border-box}pre{white-space:pre-wrap;overflow-wrap:anywhere;border:1px solid #8886;padding:.5rem 1rem}input:not([type=checkbox]):not([type=radio]):not([type=hidden]){display:block;font:inherit;padding:.5rem;width:100%;max-width:30rem;box-sizing:border-box}'
            . 'table{border-collapse:collapse;width:100%}caption{text-align:left}th,td{text-align:left;vertical-align:top;padding:.4rem .6rem;border-bottom:1px solid #8886}summary{cursor:pointer;font-weight:600;padding:.4rem 0}code{overflow-wrap:anywhere}li,td,p{overflow-wrap:anywhere}[aria-current]{font-weight:600}'
            . '@media(max-width:37.5rem){.stack thead{position:absolute;clip-path:inset(50%);width:1px;height:1px;overflow:hidden}.stack,.stack caption,.stack tbody,.stack tr,.stack td{display:block}.stack tr{border-bottom:1px solid #8886;padding:.5rem 0}.stack td{border:0;padding:.2rem 0}.stack [data-label]::before{content:attr(data-label) ": ";font-weight:600}.numbers{font-size:.875rem}.numbers th,.numbers td{padding:.4rem .3rem;overflow-wrap:normal}.numbers td:first-child{overflow-wrap:anywhere;hyphens:auto}}'
            . '</style></head><body><main><p>Umstieg auf nuevo5 · Assistent ' . VERSION . '</p><h1>' . self::e($title) . '</h1>' . $content . '</main></body></html>';
    }
}

/**
 * The same on the console, for people with SSH.
 */
final class Console
{
    /**
     * @var Assistant
     */
    private $assistant;

    /**
     * @var string version of the PHP that findPhp() has found
     */
    private $phpVersion = \PHP_VERSION;

    public function __construct(Assistant $assistant)
    {
        $this->assistant = $assistant;
    }

    /**
     * @param list<string> $arguments
     */
    public function run(array $arguments): int
    {
        $command = array_shift($arguments) ?? 'hilfe';
        $options = [];
        foreach ($arguments as $argument) {
            if (!preg_match('/^--(paket|abschalten|behalten|php|mit-medien|mit-sicherung|datei|ja)(?:=(.*))?$/D', $argument, $match)) {
                fwrite(\STDERR, 'Unbekannte Angabe: ' . $argument . "\n");

                return 2;
            }
            $options[$match[1]] = $match[2] ?? '';
        }
        if (\in_array($command, ['hilfe', '--help', '-h'], true)) {
            $this->help();

            return 0;
        }
        try {
            $this->assertOwner();
            switch ($command) {
                case 'pruefen':
                    return $this->check($options);
                case 'umstieg':
                    return $this->migrate($options);
                case 'zurueck':
                    return $this->back($options);
                case 'abbrechen':
                    $this->assistant->cancel();
                    $this->line('Der Shop ist wieder offen, sonst wurde nichts geändert.');

                    return 0;
                case 'plugins-aus':
                    $names = $this->assistant->disableActivePlugins();
                    $this->line('Abgeschaltet: ' . ($names !== [] ? implode(', ', $names) : 'keine Plugins'));

                    return 0;
                case 'vergleich':
                    return $this->compare();
                case 'rueckmeldung':
                    return $this->feedback($options['datei'] ?? '');
                case 'aufraeumen':
                    if (!$this->confirm('Assistent und Paket löschen' . (isset($options['mit-sicherung']) ? ', dazu ENDGÜLTIG die Sicherung' : '') . '?', $options)) {
                        return 1;
                    }
                    $this->assistant->cleanUp(isset($options['mit-sicherung']));
                    $this->line('Gelöscht.');

                    return 0;
            }
            fwrite(\STDERR, 'Unbekannter Befehl: ' . $command . "\n\n");
            $this->help();

            return 2;
        } catch (Problem $e) {
            fwrite(\STDERR, "\n" . $e->getMessage() . "\n");
            $this->feedbackHintAfterFailure($command);

            return 1;
        } catch (Throwable $e) {
            fwrite(\STDERR, "\n" . Pages::unexpected($e) . "\n");
            $this->feedbackHintAfterFailure($command);

            return 1;
        }
    }

    private function help(): void
    {
        $this->line('nuevo5-Umstiegs-Assistent ' . VERSION . "\n\nAufruf im Verzeichnis des Shops:\n"
            . "  php nuevo5-umstieg.php pruefen      Shop und Paket prüfen, ändert nichts am Shop\n"
            . "  php nuevo5-umstieg.php umstieg      sichern und auf nuevo5 umstellen; nach einem Abbruch weitermachen\n"
            . "  php nuevo5-umstieg.php zurueck      den Stand der Sicherung zurückspielen\n"
            . "  php nuevo5-umstieg.php abbrechen    Shop wieder öffnen, solange die Sicherung nicht fertig ist\n"
            . "  php nuevo5-umstieg.php plugins-aus  nach dem Umstieg alle Plugins abschalten, wenn der Shop Fehler zeigt\n"
            . "  php nuevo5-umstieg.php vergleich    Zahlen vorher und nachher\n"
            . "  php nuevo5-umstieg.php rueckmeldung freiwillige Rückmeldung an das Projekt anzeigen, mit --datei=PFAD auch speichern; gesendet wird nichts\n"
            . "  php nuevo5-umstieg.php aufraeumen   Assistent und Paket löschen (--mit-sicherung: auch die Sicherung)\n\n"
            . "Angaben für „umstieg“:\n"
            . "  --abschalten=A,B   weitere Plugins abschalten; was nicht passt, schaltet der Assistent immer ab …\n"
            . "  --behalten=A,B     … außer diese\n"
            . "  --mit-medien       auch media/ und files/ sichern\n"
            . "  --php=PFAD         PHP ab 8.3 für den Updater, z. B. /usr/bin/php8.3; sonst sucht der Assistent selbst\n"
            . "  --paket=DATEI      Name des Pakets, wenn mehrere hier liegen\n"
            . '  --ja               ohne Rückfrage');
    }

    /**
     * As root, the files would belong to the wrong user afterwards.
     */
    private function assertOwner(): void
    {
        if (!is_file($this->assistant->root . '/shopware.php')) {
            throw new Problem('Hier liegt kein Shop. Lege nuevo5-umstieg.php in das Hauptverzeichnis des Shops, neben shopware.php, und rufe es dort auf.');
        }
        if (!\function_exists('posix_geteuid')) {
            return;
        }
        $owner = (int) @fileowner($this->assistant->root . '/shopware.php');
        if ($owner !== posix_geteuid()) {
            $information = \function_exists('posix_getpwuid') ? posix_getpwuid($owner) : false;
            throw new Problem(sprintf('Die Dateien des Shops gehören dem Benutzer „%1$s“. Führe den Assistenten als dieser Benutzer aus, zum Beispiel: sudo -u %1$s php nuevo5-umstieg.php …', \is_array($information) ? $information['name'] : (string) $owner));
        }
    }

    /**
     * @param array<string, string> $options
     */
    private function check(array $options): int
    {
        $this->assistant->check(isset($options['paket']) ? basename($options['paket']) : null);
        $data = $this->assistant->state()->data;
        foreach ($data['check'] as $result) {
            $this->line(sprintf("\n[%s] %s\n    %s", $result['status'], $result['title'], $result['message']));
            foreach ($result['details'] as $detail) {
                $this->line('      - ' . $detail);
            }
            if ($result['advice'] !== '') {
                $this->line('    ' . $result['advice']);
            }
        }
        $this->line(sprintf("\nPaket: %s, Version %s\nPrüfsumme (SHA-256): %s", $data['package']['file'], $data['package']['version'], $data['package']['sha256']));
        $this->line('Abgeschaltet würden: ' . ($data['disable'] !== [] ? implode(', ', $data['disable']) : 'keine Plugins'));
        $obstacles = $this->assistant->obstacles();
        foreach ($obstacles as $obstacle) {
            $this->line("\nHindernis: " . $obstacle);
        }
        $this->line($obstacles === [] ? "\nEs gibt kein Hindernis für den Umstieg." : "\nDer Umstieg geht noch nicht.");

        if ($obstacles !== []) {
            $this->feedbackHint();
        }

        return $obstacles === [] ? 0 : 2;
    }

    private function feedbackHint(): void
    {
        $this->line("\nWie lief es? Freiwillig, gesendet wird nichts: php nuevo5-umstieg.php rueckmeldung");
    }

    /**
     * Only where a migration or the way back got stuck, not after a mistyped option.
     */
    private function feedbackHintAfterFailure(string $command): void
    {
        // Without a check there is nothing to report yet
        if ($this->assistant->state !== null && \in_array($command, ['umstieg', 'zurueck'], true)) {
            $this->feedbackHint();
        }
    }

    private function feedback(string $file): int
    {
        $feedback = $this->assistant->feedback();
        $this->line($feedback);
        if ($file === '') {
            $this->line('Speichern, am besten außerhalb des Shop-Verzeichnisses: php nuevo5-umstieg.php rueckmeldung --datei=../nuevo5-rueckmeldung.json');

            return 0;
        }
        $handle = @fopen($file, 'xb');
        if ($handle === false) {
            throw new Problem(sprintf('„%s“ gibt es schon oder lässt sich nicht anlegen. Nimm einen anderen Namen.', $file));
        }
        $written = fwrite($handle, $feedback);
        fclose($handle);
        if ($written !== \strlen($feedback)) {
            @unlink($file);
            throw new Problem(sprintf('„%s“ kann nicht geschrieben werden. Ist der Speicherplatz voll?', $file));
        }
        $this->line('Gespeichert: ' . $file . "\n" . \Nuevo5\UmstiegsCheck\Feedback::SUBMIT);

        return 0;
    }

    /**
     * @param array<string, string> $options
     */
    private function migrate(array $options): int
    {
        if ($this->assistant->isUpdated()) {
            return $this->compare();
        }
        $php = $this->findPhp($options['php'] ?? null);
        if (!$this->assistant->isPrepared()) {
            if ($this->check($options) !== 0) {
                return 2;
            }
            $data = $this->assistant->state()->data;
            $names = array_column($data['plugins'], 'name');
            $more = $this->plugins($options['abschalten'] ?? '', $names);
            $keep = $this->plugins($options['behalten'] ?? '', $names);
            $disable = array_values(array_diff(array_unique(array_merge($data['disable'], $more)), $keep));
            $this->line("\nAbschalten: " . ($disable !== [] ? implode(', ', $disable) : 'keine Plugins') . "\nPHP für den Updater: " . $php);
            if (!$this->confirm('Der Shop zeigt ab jetzt eine Wartungsseite. Umstieg starten?', $options)) {
                return 1;
            }
            $this->assistant->start($disable, isset($options['mit-medien']));
        }
        if ($this->assistant->state()->data['phase'] === 'back') {
            throw new Problem('Der Rückweg hat begonnen. Mache ihn mit „zurueck“ fertig.');
        }
        $this->work();
        $this->assistant->handOver(Pages::readCode($this->assistant->root . '/' . Assistant::CODE_FILE), $this->phpVersion);
        $this->line("\nDer Updater von nuevo5 arbeitet …");
        if (!\function_exists('passthru')) {
            throw new Problem('Der Assistent darf hier keine Programme starten. Führe selbst aus: ' . $php . ' recovery/update/index.php -n');
        }
        passthru(escapeshellarg($php) . ' ' . escapeshellarg($this->assistant->root . '/recovery/update/index.php') . ' -n', $exit);
        if ($exit !== 0 || !$this->assistant->isUpdated()) {
            throw new Problem("Der Updater ist nicht fertig geworden, der Grund steht darüber. Der Shop bleibt geschlossen.\nBehebe den Grund und rufe „umstieg“ noch einmal auf, oder gehe mit „zurueck“ zum alten Stand.");
        }
        $this->assistant->finish();
        $this->compare();
        $this->line("\nJetzt noch zwei Dinge:\n1. Stelle für die Domain PHP 8.3, 8.4 oder 8.5 ein, falls noch nicht geschehen. Vorher zeigt der Shop nur eine Fehlermeldung.\n2. Öffne im neuen Backend den Bericht zum Umstieg: https://<dein Shop>/" . $this->assistant->state()->data['shop'] . '/' . REPORT_PATH);
        $this->feedbackHint();

        return 0;
    }

    /**
     * @param array<string, string> $options
     */
    private function back(array $options): int
    {
        $state = $this->assistant->state;
        if ($state === null) {
            throw new Problem('Hier gibt es keine Sicherung des Assistenten.');
        }
        if ($state->data['phase'] === 'returned') {
            $this->line('Der alte Stand ist schon zurück.');

            return 0;
        }
        if ($state->data['phase'] !== 'back' && $state->data['phase'] !== 'restored') {
            if ($this->assistant->hasBackup() && !$this->confirm('Alles seit der Sicherung vom ' . State::localTime($state->data['started']) . ' geht verloren, auch neue Bestellungen. Auch die Nummernkreise springen zurück: Setze sie danach über die letzten vergebenen Nummern. Alten Stand zurückspielen?', $options)) {
                return 1;
            }
            $this->assistant->startBack();
        }
        $this->work();
        $this->assistant->reopen();
        foreach ($this->assistant->state()->data['notes'] as $note) {
            $this->line('Hinweis: ' . $note);
        }
        $this->line("\nDer alte Stand ist zurück und der Shop offen. Stelle für die Domain wieder die alte PHP-Version ein" . ($this->assistant->state()->data['php'] !== null ? ' (' . $this->assistant->state()->data['php'] . ')' : '') . ', falls du sie geändert hast.');
        $this->feedbackHint();

        return 0;
    }

    private function work(): void
    {
        $steps = array_values($this->assistant->steps());
        $next = $this->assistant->state()->data['step'];
        do {
            // Some steps are over at once: name every one
            for (; $next <= $this->assistant->state()->data['step'] && isset($steps[$next]); ++$next) {
                $this->line('– ' . $steps[$next]);
            }
        } while ($this->assistant->run(microtime(true) + 1));
        for (; isset($steps[$next]); ++$next) {
            $this->line('– ' . $steps[$next]);
        }
    }

    private function compare(): int
    {
        $this->line(sprintf("\n%-32s %16s %16s", 'Zahlen', 'vorher', 'nachher'));
        $isSame = true;
        foreach ($this->assistant->comparison() as $row) {
            $isSame = $isSame && $row['result'] !== 'anders';
            // sprintf() counts bytes, not letters
            $this->line($row['label'] . str_repeat(' ', max(1, 33 - \strlen((string) preg_replace('/[\x80-\xBF]/', '', $row['label'])))) . sprintf('%16s %16s %s', $row['before'] ?? '-', $row['after'] ?? '-', $row['result']));
        }
        if (!$isSame) {
            $this->line(Figures::DIFFERENT);
        }
        foreach ($this->assistant->state()->data['notes'] ?? [] as $note) {
            $this->line('Hinweis: ' . $note);
        }

        return $isSame ? 0 : 1;
    }

    /**
     * @param list<string> $known
     *
     * @return list<string>
     */
    private function plugins(string $list, array $known): array
    {
        $names = array_values(array_filter(array_map('trim', explode(',', $list))));
        foreach (array_diff($names, $known) as $unknown) {
            throw new Problem(sprintf('Ein Plugin „%s“ ist nicht installiert.', $unknown));
        }

        return $names;
    }

    private function findPhp(?string $given): string
    {
        $candidates = $given !== null ? [$given] : array_merge([\PHP_BINARY], glob('/usr/bin/php8.[3-5]') ?: [], glob('/usr/local/bin/php8.[3-5]') ?: [], glob('/opt/*/php/8.[3-5]/bin/php') ?: [], glob('/opt/plesk/php/8.[3-5]/bin/php') ?: []);
        foreach ($candidates as $candidate) {
            if ($candidate !== '' && \function_exists('exec')) {
                $lines = [];
                @exec(escapeshellarg($candidate) . ' -r ' . escapeshellarg('echo PHP_VERSION;') . ' 2>/dev/null', $lines);
                $version = (string) end($lines);
                if (version_compare($version, TARGET_PHP, '>=') && version_compare($version, '8.6.0', '<')) {
                    $this->phpVersion = $version;

                    return $candidate;
                }
            }
        }
        throw new Problem(sprintf('%s Gib den Pfad mit --php=… an, zum Beispiel --php=/usr/bin/php8.3. Dein Hoster nennt ihn dir.', $given !== null ? sprintf('„%s“ ist kein PHP 8.3, 8.4 oder 8.5.', $given) : 'Auf der Konsole wurde kein PHP 8.3, 8.4 oder 8.5 gefunden.'));
    }

    /**
     * @param array<string, string> $options
     */
    private function confirm(string $question, array $options): bool
    {
        if (isset($options['ja'])) {
            return true;
        }
        echo $question . ' [ja/nein] ';

        return \in_array(strtolower(trim((string) fgets(\STDIN))), ['ja', 'j'], true);
    }

    private function line(string $text): void
    {
        echo $text . "\n";
    }
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    error_reporting(\E_ALL & ~\E_DEPRECATED & ~\E_USER_DEPRECATED);
    if (\PHP_SAPI === 'cli') {
        exit((new Console(new Assistant(__DIR__)))->run(\array_slice($argv ?? [], 1)));
    }
    ini_set('display_errors', '0');
    (new Pages(new Assistant(__DIR__)))->handle();
}
