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

namespace Nuevo5\Components\Pdf;

use RuntimeException;

/**
 * Objects of a PDF written by TaggedCpdf, to add something without losing the structure. Reads no other files: they can
 * have several revisions, compressed objects or encryption.
 *
 * Not an interface for plugins.
 */
final class PdfObjects
{
    /**
     * @param array<int, string> $objects
     */
    private function __construct(
        private readonly string $header,
        private array $objects,
        private readonly string $trailer,
        public readonly int $root,
    ) {
    }

    public static function read(string $pdf): self
    {
        if (preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/D', substr($pdf, -64), $match) !== 1
            || preg_match('/\Gxref\n0 (\d+)\n/', $pdf, $table, 0, min((int) $match[1], \strlen($pdf))) !== 1) {
            throw new RuntimeException('The PDF was not created by the shop');
        }
        $position = (int) $match[1];
        $start = $position + \strlen($table[0]);
        $count = (int) $table[1];
        $offsets = [];
        for ($id = 1; $id < $count; ++$id) {
            $entry = substr($pdf, $start + $id * 20, 20);
            if (preg_match('/^(\d{10}) 00000 n/', $entry, $offset) !== 1) {
                throw new RuntimeException('The cross-reference table of the PDF is not readable');
            }
            $offsets[$id] = (int) $offset[1];
        }
        $trailer = substr($pdf, $start + $count * 20, 1024);
        if (preg_match('/^trailer\s*<<(.*?)>>\s*startxref/s', $trailer, $match) !== 1 || preg_match('~/(?:Prev|Encrypt|XRefStm)\b~', $match[1]) === 1
            || preg_match('~/Root (\d+) 0 R~', $match[1], $root) !== 1) {
            throw new RuntimeException('The trailer of the PDF is not readable');
        }

        asort($offsets);
        $ids = array_keys($offsets);
        $objects = [];
        foreach ($ids as $index => $id) {
            $end = isset($ids[$index + 1]) ? $offsets[$ids[$index + 1]] : $position;
            $object = rtrim(substr($pdf, $offsets[$id], $end - $offsets[$id]), "\n");
            $begin = "$id 0 obj\n";
            if (!str_starts_with($object, $begin) || !str_ends_with($object, 'endobj')) {
                throw new RuntimeException('Object ' . $id . ' of the PDF is not readable');
            }
            $objects[$id] = rtrim(substr($object, \strlen($begin), -6), "\n");
        }

        $header = substr($pdf, 0, (int) reset($offsets));
        ksort($objects);

        return new self($header, $objects, trim((string) preg_replace('~/Size \d+~', '', $match[1])), (int) $root[1]);
    }

    public function get(int $id): string
    {
        return $this->objects[$id] ?? throw new RuntimeException('Object ' . $id . ' is missing in the PDF');
    }

    public function set(int $id, string $content): void
    {
        $this->objects[$id] = $content;
    }

    public function add(string $content): int
    {
        $id = (int) array_key_last($this->objects) + 1;
        $this->objects[$id] = $content;

        return $id;
    }

    /**
     * Content of a stream object without its compression
     */
    public function stream(int $id): string
    {
        $object = $this->get($id);
        if (preg_match('~^(<<.*?/Length (\d+)\s*>>)\nstream\n~s', $object, $match) !== 1) {
            throw new RuntimeException('Object ' . $id . ' of the PDF is no stream');
        }
        $content = substr($object, \strlen($match[0]), (int) $match[2]);
        if (str_contains($match[1], '/FlateDecode')) {
            $content = gzuncompress($content);
        }

        return \is_string($content) ? $content : throw new RuntimeException('Stream ' . $id . ' of the PDF is not readable');
    }

    /**
     * Adds entries at the end of a dictionary.
     */
    public function extend(int $id, string $entries): void
    {
        $object = rtrim($this->get($id));
        if (!str_ends_with($object, '>>')) {
            throw new RuntimeException('Object ' . $id . ' of the PDF is no dictionary');
        }
        $this->objects[$id] = substr($object, 0, -2) . $entries . '>>';
    }

    public function write(): string
    {
        $pdf = $this->header;
        $table = "0000000000 65535 f \n";
        foreach ($this->objects as $id => $object) {
            $table .= sprintf("%010d 00000 n \n", \strlen($pdf));
            $pdf .= "$id 0 obj\n$object\nendobj\n";
        }
        $size = \count($this->objects) + 1;

        return $pdf . "xref\n0 $size\n{$table}trailer\n<<\n/Size $size\n$this->trailer\n>>\nstartxref\n" . \strlen($pdf) . "\n%%EOF\n";
    }
}
