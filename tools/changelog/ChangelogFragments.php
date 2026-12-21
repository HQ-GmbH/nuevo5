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

namespace Nuevo5\Tools\Changelog;

use RuntimeException;

/**
 * Transfers the fragments of changelog.d/ (format: changelog.d/README.md) to CHANGELOG.md, FEATURELISTE.md and
 * docs/handbuch/STICHPUNKTE.md. Works on strings; nothing is changed if one fragment is invalid.
 */
final class ChangelogFragments
{
    public const CHANGELOG = 'CHANGELOG.md';
    public const FEATURES = 'FEATURELISTE.md';
    public const HANDBOOK = 'docs/handbuch/STICHPUNKTE.md';

    private const TARGETS = ['CHANGELOG' => self::CHANGELOG, 'FEATURELISTE' => self::FEATURES, 'HANDBUCH' => self::HANDBOOK];

    private const CHANGELOG_SECTIONS = ['Hinzugefügt', 'Geändert', 'Veraltet', 'Sicherheit und Datenschutz', 'Behoben', 'Entfernt'];

    private const REPLACE = '/^<!-- ersetzt(?:: (.+))? -->$/u';

    /**
     * @var array<string, list<string>> file => lines
     */
    private array $lines = [];

    /**
     * @param array<string, string> $documents file => content, for the three targets
     */
    public function __construct(array $documents)
    {
        foreach (self::TARGETS as $file) {
            if (!isset($documents[$file])) {
                throw new RuntimeException(sprintf('%s is missing', $file));
            }
            $this->lines[$file] = explode("\n", rtrim($documents[$file], "\n"));
        }
    }

    /**
     * @return array<string, string> fragment name => file, sorted; without README.md
     */
    public static function files(string $directory): array
    {
        $files = [];
        foreach (glob($directory . '/*.md') ?: [] as $file) {
            if (basename($file) !== 'README.md') {
                $files[basename($file)] = $file;
            }
        }
        ksort($files);

        return $files;
    }

    /**
     * @return array<string, string> file => content
     */
    public function documents(): array
    {
        return array_map(static fn (array $lines): string => implode("\n", $lines) . "\n", $this->lines);
    }

    public function apply(string $name, string $fragment): void
    {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\.md$/', $name) !== 1) {
            throw new RuntimeException(sprintf('%s: use lower case letters, digits and hyphens, e.g. <module>.md', $name));
        }
        $sections = $this->sections($name, explode("\n", str_replace("\r\n", "\n", $fragment)));
        if ($sections === []) {
            throw new RuntimeException(sprintf('%s: no section, e.g. "## CHANGELOG: Hinzugefügt"', $name));
        }

        foreach ($sections as [$target, $title, $lines]) {
            try {
                match ($target) {
                    'CHANGELOG' => $this->addChangelog($title, $lines),
                    'FEATURELISTE' => $this->addFeatures($title, $lines),
                    default => $this->addHandbook($title, $lines),
                };
            } catch (RuntimeException $exception) {
                throw new RuntimeException(sprintf('%s, "## %s: %s": %s', $name, $target, $title, $exception->getMessage()), 0, $exception);
            }
        }
    }

    /**
     * @param list<string> $lines
     *
     * @return list<array{0: string, 1: string, 2: list<string>}>
     */
    private function sections(string $name, array $lines): array
    {
        $sections = [];
        $headings = self::headings($lines, 2);
        $first = array_key_first($headings) ?? \count($lines);
        foreach (\array_slice($lines, 0, $first) as $line) {
            if (trim($line) !== '' && !str_starts_with($line, '# ')) {
                throw new RuntimeException(sprintf('%s: text before the first section: "%s"', $name, $line));
            }
        }
        foreach ($headings as $start => $heading) {
            if (preg_match('/^(' . implode('|', array_keys(self::TARGETS)) . '): (.+)$/', $heading, $match) !== 1) {
                throw new RuntimeException(sprintf('%s: unknown section "## %s"', $name, $heading));
            }
            $content = self::trim(\array_slice($lines, $start + 1, self::end($headings, $start, \count($lines)) - $start - 1));
            if ($content === []) {
                throw new RuntimeException(sprintf('%s: section "## %s" is empty', $name, $heading));
            }
            $sections[] = [$match[1], trim($match[2]), $content];
        }

        return $sections;
    }

    /**
     * New entries go to the top of their section in "[Unreleased]".
     *
     * @param list<string> $entry
     */
    private function addChangelog(string $section, array $entry): void
    {
        if (!\in_array($section, self::CHANGELOG_SECTIONS, true)) {
            throw new RuntimeException('allowed are ' . implode(', ', self::CHANGELOG_SECTIONS));
        }
        if (!str_starts_with($entry[0], '- ') || self::headings($entry, null) !== []) {
            throw new RuntimeException('expected a list ("- …") without headings');
        }

        $lines = $this->lines[self::CHANGELOG];
        $releases = self::headings($lines, 2);
        $start = array_key_first(array_filter($releases, static fn (string $title): bool => str_starts_with($title, '[Unreleased]')));
        if ($start === null) {
            throw new RuntimeException('CHANGELOG.md has no section "## [Unreleased]"');
        }
        $end = self::end($releases, $start, \count($lines));
        foreach (self::headings($lines, 3) as $position => $title) {
            if ($position > $start && $position < $end && $title === $section) {
                array_splice($this->lines[self::CHANGELOG], $position + 1, 0, $entry);

                return;
            }
        }
        $end = self::contentEnd($lines, $start, $end);
        array_splice($this->lines[self::CHANGELOG], $end, 0, array_merge(['', '### ' . $section], $entry));
    }

    /**
     * New rows go to the end of the table; "<!-- ersetzt: … -->" replaces the row that starts with this text.
     *
     * @param list<string> $rows
     */
    private function addFeatures(string $area, array $rows): void
    {
        $replace = null;
        foreach ($rows as $row) {
            if (trim($row) === '') {
                continue;
            }
            if (preg_match(self::REPLACE, $row, $match) === 1) {
                if ($replace !== null || ($match[1] ?? '') === '') {
                    throw new RuntimeException('"<!-- ersetzt: … -->" needs the beginning of the old row and stands directly above the new one');
                }
                $replace = $match[1];
                continue;
            }
            if (!str_starts_with($row, '| ') || !str_ends_with($row, ' |') || preg_match_all('/(?<!\\\\)\|/', $row) !== 6) {
                throw new RuntimeException(sprintf('expected a table row with five columns (Funktion, Status, Zielgruppe, seit, Handbuch): "%s"', mb_substr($row, 0, 80)));
            }

            [$start, $end] = $this->section(self::FEATURES, 2, $area);
            $table = array_filter(
                \array_slice($this->lines[self::FEATURES], $start, $end - $start, true),
                static fn (string $line): bool => str_starts_with($line, '|')
            );
            if (\count($table) < 2) {
                throw new RuntimeException('this section of FEATURELISTE.md has no table');
            }
            if ($replace === null) {
                array_splice($this->lines[self::FEATURES], (int) array_key_last($table) + 1, 0, [$row]);
                continue;
            }
            $found = array_keys(array_filter($table, static fn (string $line): bool => str_starts_with($line, '| ' . $replace)));
            if (\count($found) !== 1) {
                throw new RuntimeException(sprintf('%d rows start with "%s", expected one', \count($found), $replace));
            }
            array_splice($this->lines[self::FEATURES], $found[0], 1, [$row]);
            $replace = null;
        }
        if ($replace !== null) {
            throw new RuntimeException('the new row below "<!-- ersetzt: … -->" is missing');
        }
    }

    /**
     * A new heading becomes a new section at the end of the chapter. For an existing heading the text is added to the
     * end of the section, or replaces it with "<!-- ersetzt -->" as the first line.
     *
     * @param list<string> $content
     */
    private function addHandbook(string $chapter, array $content): void
    {
        $headings = self::headings($content, 3);
        if (array_key_first($headings) !== 0) {
            throw new RuntimeException('expected "### <heading>" as the first line');
        }
        foreach ($headings as $start => $title) {
            $text = self::trim(\array_slice($content, $start + 1, self::end($headings, $start, \count($content)) - $start - 1));
            $replace = $text !== [] && preg_match(self::REPLACE, $text[0], $match) === 1;
            if ($replace) {
                if (isset($match[1])) {
                    throw new RuntimeException('in the handbook "<!-- ersetzt -->" stands without a text');
                }
                $text = self::trim(\array_slice($text, 1));
            }
            if ($text === []) {
                throw new RuntimeException(sprintf('"### %s" is empty', $title));
            }

            [$chapterStart, $chapterEnd] = $this->section(self::HANDBOOK, 2, $chapter);
            $lines = $this->lines[self::HANDBOOK];
            $all = array_filter(self::headings($lines, 3), static fn (int $position): bool => $position > $chapterStart && $position < $chapterEnd, \ARRAY_FILTER_USE_KEY);
            $known = array_keys($all, $title, true);
            if (\count($known) > 1) {
                throw new RuntimeException(sprintf('"### %s" exists %d times in this chapter', $title, \count($known)));
            }
            if ($known === []) {
                if ($replace) {
                    throw new RuntimeException(sprintf('"### %s" does not exist in this chapter and cannot be replaced', $title));
                }
                $end = self::contentEnd($lines, $chapterStart, $chapterEnd);
                array_splice($this->lines[self::HANDBOOK], $end, 0, array_merge(['', '### ' . $title, ''], $text));
                continue;
            }
            $end = self::contentEnd($lines, $known[0], self::end($all, $known[0], $chapterEnd));
            if ($replace) {
                array_splice($this->lines[self::HANDBOOK], $known[0] + 1, $end - $known[0] - 1, array_merge([''], $text));
            } else {
                array_splice($this->lines[self::HANDBOOK], $end, 0, $text);
            }
        }
    }

    /**
     * @return array{0: int, 1: int} line of the heading and line behind the section
     */
    private function section(string $file, int $level, string $title): array
    {
        $headings = self::headings($this->lines[$file], $level);
        $names = array_map(static fn (string $heading): string => (string) preg_replace('/^\d+\. /', '', $heading), $headings);
        $start = array_search($title, $names, true);
        if ($start === false) {
            throw new RuntimeException(sprintf('%s has no section "%s"; it has %s', $file, $title, implode(', ', $names)));
        }

        return [$start, self::end($headings, $start, \count($this->lines[$file]))];
    }

    /**
     * Headings outside of code blocks.
     *
     * @param list<string> $lines
     *
     * @return array<int, string> line => text
     */
    private static function headings(array $lines, ?int $level): array
    {
        $headings = [];
        $fence = null;
        foreach ($lines as $number => $line) {
            if (preg_match('/^\s*(```+|~~~+)/', $line, $match) === 1) {
                if ($fence === null) {
                    $fence = $match[1];
                } elseif (str_starts_with($match[1], $fence)) {
                    $fence = null;
                }
                continue;
            }
            if ($fence === null && preg_match('/^(#{1,6}) (.+)$/', $line, $match) === 1 && ($level === null || \strlen($match[1]) === $level)) {
                $headings[$number] = trim($match[2]);
            }
        }

        return $headings;
    }

    /**
     * @param array<int, string> $headings
     */
    private static function end(array $headings, int $start, int $default): int
    {
        foreach (array_keys($headings) as $position) {
            if ($position > $start) {
                return $position;
            }
        }

        return $default;
    }

    /**
     * Line behind the last text of a section: empty lines, rulers and the anchor of the next heading stay behind it.
     *
     * @param list<string> $lines
     */
    private static function contentEnd(array $lines, int $start, int $end): int
    {
        while ($end > $start + 1 && preg_match('/^(?:\s*|---|<a id="[^"]*"><\/a>)$/', $lines[$end - 1]) === 1) {
            --$end;
        }

        return $end;
    }

    /**
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private static function trim(array $lines): array
    {
        while ($lines !== [] && trim($lines[0]) === '') {
            array_shift($lines);
        }
        while ($lines !== [] && trim($lines[\count($lines) - 1]) === '') {
            array_pop($lines);
        }

        return $lines;
    }
}
