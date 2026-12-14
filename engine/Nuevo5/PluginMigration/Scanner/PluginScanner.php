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

namespace Nuevo5\PluginMigration\Scanner;

use FilesystemIterator;
use InvalidArgumentException;
use Nuevo5\PluginMigration\Plugin\PluginInfoReader;
use Nuevo5\PluginMigration\Report\Finding;
use Nuevo5\PluginMigration\Report\ScanReport;
use Nuevo5\PluginMigration\Rule\RuleSet;
use Nuevo5\PluginMigration\Scanner\Php\PhpFileAnalyzer;
use Nuevo5\PluginMigration\Support\UmstiegsCheckLibrary;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Scans an extracted plugin directory with the rules: PHP files, Smarty templates, XML files and metadata. Reads files
 * only; plugin code is never included or executed, symbolic links are never followed.
 */
final class PluginScanner
{
    public const DEFAULT_MAX_FILES = 20000;
    public const DEFAULT_MAX_FILE_BYTES = 2097152;

    /**
     * Directories of bundled third-party code: checked for encoded files only.
     */
    public const THIRD_PARTY_DIRECTORIES = ['vendor', 'node_modules'];

    private const PHP_EXTENSIONS = ['php', 'phtml', 'inc'];

    /**
     * @param array{services?: array<string, string>, servicePatterns?: array<string, string>, returns?: array<string, array<string, string>>, functions?: array<string, string>, parents?: array<string, list<string>>} $types static type knowledge (Resources/types.php)
     */
    public function __construct(
        private readonly RuleSet $rules,
        private readonly array $types,
        private readonly int $maxFiles = self::DEFAULT_MAX_FILES,
        private readonly int $maxFileBytes = self::DEFAULT_MAX_FILE_BYTES,
    ) {
    }

    public static function createDefault(): self
    {
        return new self(RuleSet::createDefault(), require __DIR__ . '/../Resources/types.php');
    }

    /**
     * Scans a plugin. The directory may also contain the plugin root one or more levels down (e.g. the top folder of
     * an extracted ZIP file).
     */
    public function scan(string $directory): ScanReport
    {
        if (!is_dir($directory) || is_link($directory)) {
            throw new InvalidArgumentException('Not a directory: ' . $directory);
        }
        $root = PluginInfoReader::findRoot($directory);
        $plugin = (new PluginInfoReader())->read($root);

        [$files, $skipped, $complete] = $this->collectFiles($root);

        $findings = [];
        $php = [];
        $phpMatchers = $this->entries(RuleSet::PHP_MATCHER_TYPES);
        $analyzer = new PhpFileAnalyzer($phpMatchers, $this->types);
        $templates = new TemplateAnalyzer($this->entries(['template']));
        $xml = new XmlAnalyzer($this->entries(['xml']));

        foreach ($files as $relative => $thirdParty) {
            $path = $root . '/' . $relative;
            $extension = strtolower(pathinfo($relative, \PATHINFO_EXTENSION));
            if (\in_array($extension, self::PHP_EXTENSIONS, true)) {
                $encoder = UmstiegsCheckLibrary::detectEncoder((string) file_get_contents($path, false, null, 0, UmstiegsCheckLibrary::headBytes()));
                if ($encoder !== null) {
                    $findings = array_merge($findings, $this->findings('encoded_file', $relative, 1, $encoder, ''));
                    continue;
                }
                if (!$thirdParty) {
                    $code = (string) file_get_contents($path);
                    $php[$relative] = $code;
                    $analyzer->collect($code);
                }
                continue;
            }
            if ($thirdParty) {
                continue;
            }
            $content = (string) file_get_contents($path);
            if ($extension === 'tpl') {
                $findings = array_merge($findings, $this->hitsToFindings($templates->analyze($content), $relative, $content));
            } elseif ($extension === 'xml') {
                $findings = array_merge($findings, $this->hitsToFindings($xml->analyze($content), $relative, $content));
            }
            if ($relative === 'plugin.xml' || $relative === 'plugin.json') {
                $result = MetaAnalyzer::compatibility($relative, $content);
                if ($result !== null) {
                    $findings = array_merge($findings, $this->findings('plugin_compatibility', $relative, $result['line'], $result['subject'], self::line($content, $result['line'])));
                }
            } elseif ($relative === 'composer.json') {
                $result = MetaAnalyzer::composerPhp($content);
                if ($result !== null) {
                    $findings = array_merge($findings, $this->findings('composer_php', $relative, $result['line'], $result['subject'], self::line($content, $result['line'])));
                }
            }
        }

        foreach ($php as $relative => $code) {
            $hits = $analyzer->analyze($code, $relative);
            if (\is_int($hits)) {
                $findings = array_merge($findings, $this->findings('parse_error', $relative, $hits, null, self::line($code, $hits)));
                continue;
            }
            $findings = array_merge($findings, $this->hitsToFindings($hits, $relative, $code));
        }

        usort($findings, static fn (Finding $a, Finding $b): int => [$a->file, $a->line, $a->rule->id, (string) $a->subject] <=> [$b->file, $b->line, $b->rule->id, (string) $b->subject]);

        return new ScanReport($plugin, $findings, \count($files), $skipped, $complete, array_map('strval', array_keys($php)));
    }

    /**
     * Files below the root, sorted, without following symbolic links.
     *
     * @return array{0: array<string, bool>, 1: array<string, string>, 2: bool} files (relative path => third-party
     *                                                                          code), skipped files with reason, complete
     */
    private function collectFiles(string $root): array
    {
        $files = [];
        $skipped = [];
        $complete = true;
        $prefixLength = \strlen($root) + 1;
        $filter = static function (SplFileInfo $file) use (&$skipped, $prefixLength): bool {
            if ($file->isDir() && !$file->isLink() && str_starts_with($file->getFilename(), '.')) {
                // .git, .idea …: not part of the plugin.
                $skipped[str_replace('\\', '/', substr($file->getPathname(), $prefixLength)) . '/'] = 'verstecktes Verzeichnis (nicht geprüft)';

                return false;
            }

            return true;
        };
        $iterator = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO),
                $filter
            )
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), $prefixLength));
            if ($file->isLink()) {
                $skipped[$relative] = 'symbolische Verknüpfung (nicht verfolgt)';
                continue;
            }
            if (!$file->isFile()) {
                $skipped[$relative] = 'keine reguläre Datei (nicht geprüft)';
                continue;
            }
            if (\count($files) >= $this->maxFiles) {
                $complete = false;
                break;
            }
            if ($file->getSize() > $this->maxFileBytes) {
                $skipped[$relative] = sprintf('größer als %d KB (nicht geprüft)', intdiv($this->maxFileBytes, 1024));
                continue;
            }
            $files[$relative] = self::isThirdParty($relative);
        }
        ksort($files, \SORT_STRING);
        ksort($skipped, \SORT_STRING);

        return [$files, $skipped, $complete];
    }

    private static function isThirdParty(string $relative): bool
    {
        $parts = explode('/', $relative);
        array_pop($parts);

        return array_intersect($parts, self::THIRD_PARTY_DIRECTORIES) !== [];
    }

    /**
     * @param list<string> $types
     *
     * @return list<array{rule: string, matcher: array<string, mixed>}>
     */
    private function entries(array $types): array
    {
        return array_map(
            static fn (array $entry): array => ['rule' => $entry['rule']->id, 'matcher' => $entry['matcher']],
            $this->rules->matchersOfType($types)
        );
    }

    /**
     * Findings of all rules with a matcher of the given (file-level) type.
     *
     * @return list<Finding>
     */
    private function findings(string $type, string $file, int $line, ?string $subject, string $code): array
    {
        $findings = [];
        foreach ($this->rules->matchersOfType([$type]) as $entry) {
            $findings[$entry['rule']->id] = new Finding($entry['rule'], $file, $line, $subject, $code);
        }

        return array_values($findings);
    }

    /**
     * @param list<array{rule: string, line: int, subject: ?string}> $hits
     *
     * @return list<Finding>
     */
    private function hitsToFindings(array $hits, string $file, string $content): array
    {
        $findings = [];
        foreach ($hits as $hit) {
            $findings[] = new Finding($this->rules->get($hit['rule']), $file, $hit['line'], $hit['subject'], self::line($content, $hit['line']));
        }

        return $findings;
    }

    private static function line(string $content, int $line): string
    {
        $lines = explode("\n", $content, $line + 1);
        $text = trim($lines[$line - 1] ?? '');

        return mb_strlen($text) > 160 ? mb_substr($text, 0, 157) . '...' : $text;
    }
}
