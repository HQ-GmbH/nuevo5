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

namespace Nuevo5\AdminApi\SystemLog;

use Generator;
use Nuevo5\AdminApi\Http\ProblemException;
use RuntimeException;

/**
 * Reads log files piece by piece, so that the size of a file does not matter: a page starts at a byte position and
 * ends after the wanted number of entries or a fixed amount of data. Memory is limited as well; of a very long line
 * only the beginning is kept.
 */
class LogReader
{
    private const CHUNK = 65536;

    private const MAX_LINE = 1048576;

    /**
     * A search with few hits ends after this time; the next page goes on from there.
     */
    private const MAX_SECONDS = 3.0;

    public function __construct(
        private readonly LogRedactor $redactor,
        private readonly int $budget = 8388608,
    ) {
    }

    /**
     * @param int|null    $position start of the page, null for the beginning (or the end with $newestFirst)
     * @param string|null $level    lowest level of LogLine::LEVELS
     * @param string|null $search   searched in the text after making it unreadable, never in the original
     *
     * @return array{entries: list<array{position: int, date: string|null, level: string|null, message: string, context: list<array{name: string, value: string}>}>, next: int|null}
     */
    public function page(string $path, ?int $position, bool $newestFirst, int $limit, ?string $level = null, ?string $search = null): array
    {
        $handle = $this->open($path);
        try {
            $size = (int) (fstat($handle)['size'] ?? 0);
            $position ??= $newestFirst ? $size : 0;
            $this->assertLineStart($handle, $position, $size);
            $start = $position;
            $deadline = microtime(true) + self::MAX_SECONDS;
            $entries = [];
            $end = $newestFirst ? 0 : $size;
            foreach ($newestFirst ? $this->backwards($handle, $position) : $this->forwards($handle, $position) as [$from, $to, $text]) {
                $position = $newestFirst ? $from : $to;
                $entry = $this->entry($text, $level, $search);
                if ($entry !== null) {
                    $entries[] = ['position' => $from] + $entry;
                }
                if (\count($entries) >= $limit || abs($position - $start) >= $this->budget || microtime(true) > $deadline) {
                    break;
                }
            }

            return ['entries' => $entries, 'next' => $newestFirst ? ($position > $end ? $position : null) : ($position < $end ? $position : null)];
        } finally {
            fclose($handle);
        }
    }

    /**
     * All lines without personal data and secrets, for the download.
     *
     * @return Generator<int, string>
     */
    public function redactedLines(string $path): Generator
    {
        $handle = $this->open($path);
        try {
            foreach ($this->forwards($handle, 0) as [, , $text]) {
                yield $this->redactor->text($text) . "\n";
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array{date: string|null, level: string|null, message: string, context: list<array{name: string, value: string}>}|null
     */
    private function entry(string $text, ?string $level, ?string $search): ?array
    {
        if (trim($text) === '') {
            return null;
        }
        $line = LogLine::parse($text);
        if ($level !== null && !$line->isAtLeast($level)) {
            return null;
        }
        $entry = $line->present($this->redactor);
        if ($search !== null) {
            $shown = $entry['message'];
            foreach ($entry['context'] as $value) {
                $shown .= "\n" . $value['name'] . ' ' . $value['value'];
            }
            if (mb_stripos($shown, $search) === false) {
                return null;
            }
        }

        return $entry;
    }

    /**
     * @param resource $handle
     *
     * @return Generator<int, array{0: int, 1: int, 2: string}> start, end and text of the lines before $position
     */
    private function backwards($handle, int $position): Generator
    {
        $buffer = '';
        $lineEnd = $position;
        $offset = $position;
        while ($offset > 0) {
            $length = min(self::CHUNK, $offset);
            $offset -= $length;
            $buffer = $this->read($handle, $offset, $length) . $buffer;
            $stop = \strlen($buffer);
            // The line break at the end of a line belongs to it, therefore the search starts before it
            while ($stop > 1 && ($break = strrpos($buffer, "\n", $stop - 2 - \strlen($buffer))) !== false) {
                $from = $offset + $break + 1;
                yield [$from, $lineEnd, rtrim(substr($buffer, $break + 1, $stop - $break - 1), "\r\n")];
                $stop = $break + 1;
                $lineEnd = $from;
            }
            // Only the beginning of a very long line is kept
            $buffer = substr($buffer, 0, min($stop, self::MAX_LINE));
        }
        if ($lineEnd > 0) {
            yield [0, $lineEnd, rtrim($buffer, "\r\n")];
        }
    }

    /**
     * @param resource $handle
     *
     * @return Generator<int, array{0: int, 1: int, 2: string}> start, end and text of the lines from $position on
     */
    private function forwards($handle, int $position): Generator
    {
        $buffer = '';
        $from = $position;
        $offset = $position;
        while (($chunk = $this->read($handle, $offset, self::CHUNK)) !== '') {
            $start = 0;
            while (($break = strpos($chunk, "\n", $start)) !== false) {
                $to = $offset + $break + 1;
                yield [$from, $to, rtrim($buffer . substr($chunk, $start, $break - $start), "\r")];
                $buffer = '';
                $from = $to;
                $start = $break + 1;
            }
            if (\strlen($buffer) < self::MAX_LINE) {
                $buffer .= substr($chunk, $start);
            }
            $offset += \strlen($chunk);
        }
        if ($offset > $from) {
            yield [$from, $offset, $buffer];
        }
    }

    /**
     * A page must start with a complete line: from the middle of a line a secret could no longer be recognized by the
     * name before it.
     *
     * @param resource $handle
     */
    private function assertLineStart($handle, int $position, int $size): void
    {
        if ($position < 0 || $position > $size || ($position > 0 && $position < $size && $this->read($handle, $position - 1, 1) !== "\n")) {
            throw ProblemException::badRequest('"position" must be the "next" of the previous answer.');
        }
    }

    /**
     * @param resource $handle
     */
    private function read($handle, int $offset, int $length): string
    {
        fseek($handle, $offset);

        return $length > 0 ? (string) fread($handle, $length) : '';
    }

    /**
     * @return resource
     */
    private function open(string $path)
    {
        $handle = @fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('The log file cannot be opened.');
        }

        return $handle;
    }
}
