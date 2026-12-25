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

namespace Shopware\Tests\Unit\Components\Pdf;

use Nuevo5\Components\Pdf\PdfObjects;

/**
 * Structure tree of a PDF as text, one element per line, as a screen reader gets it.
 */
final class PdfOutline
{
    private readonly PdfObjects $pdf;

    /**
     * @var array<string, string> "page/number" => text
     */
    private array $texts = [];

    private string $artifacts = '';

    private string $unmarked = '';

    public function __construct(string $pdf)
    {
        $this->pdf = PdfObjects::read($pdf);
        preg_match_all('~^(\d+) 0 obj\n<<\s*/Type /Page\b~m', $pdf, $pages);
        foreach ($pages[1] as $page) {
            $this->readPage((int) $page);
        }
    }

    public function structure(): string
    {
        $root = $this->pdf->get($this->match('~/StructTreeRoot (\d+) 0 R~', $this->pdf->get($this->pdf->root)));

        return $this->element($this->match('~/K \[(\d+) 0 R\]~', $root), 0);
    }

    /**
     * Text that is not read out
     */
    public function artifacts(): string
    {
        return $this->artifacts;
    }

    public function unmarked(): string
    {
        return $this->unmarked;
    }

    private function element(int $id, int $depth): string
    {
        $object = $this->pdf->get($id);
        preg_match('~/S /(\w+)~', $object, $role);
        $line = str_repeat('  ', $depth) . ($role[1] ?? '?');
        foreach (['Scope /(\w+)', 'ColSpan (\d+)', 'RowSpan (\d+)', 'ListNumbering /(\w+)', 'Lang \(([^)]+)\)', 'Alt \(([^)]*)\)'] as $attribute) {
            if (preg_match('~/' . $attribute . '~', $object, $match) === 1) {
                $line .= ' [' . $match[1] . ']';
            }
        }
        preg_match('~/Pg (\d+)~', $object, $page);
        $text = $below = '';
        if (preg_match('~/K (.*?)(?= /Alt| /Lang| /A |>>$)~s', $object, $children) === 1) {
            preg_match_all('~<</Type /OBJR(?: /Pg \d+ 0 R)? /Obj (\d+) 0 R>>|<</Type /MCR /Pg (\d+) 0 R /MCID (\d+)>>|(\d+) 0 R|(\d+)~', $children[1], $matches, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
            foreach ($matches as $match) {
                if ($match[1] !== null) {
                    preg_match('~/Contents \((.*?)\)~', $this->pdf->get((int) $match[1]), $contents);
                    $text .= '<' . ($contents[1] ?? '') . '>';
                } elseif ($match[2] !== null) {
                    $text .= $this->texts[$match[2] . '/' . $match[3]] ?? '';
                } elseif ($match[4] !== null) {
                    $below .= $this->element((int) $match[4], $depth + 1);
                } else {
                    $text .= $this->texts[($page[1] ?? '') . '/' . $match[5]] ?? '';
                }
            }
        }

        return $line . (trim($text) === '' ? '' : ': ' . trim($text)) . "\n" . $below;
    }

    private function readPage(int $page): void
    {
        preg_match('~/Contents\s*(\[[^\]]*\]|\d+ 0 R)~', $this->pdf->get($page), $contents);
        preg_match_all('~(\d+) 0 R~', $contents[1] ?? '', $streams);
        $current = null;
        foreach ($streams[1] as $stream) {
            preg_match_all('~<</MCID (\d+)>>BDC|(/Artifact BMC)|\b(EMC)\b|\(((?:\\\\.|[^\\\\)])*)\)~s', $this->pdf->stream((int) $stream), $matches, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
            foreach ($matches as $match) {
                if ($match[1] !== null) {
                    $current = $page . '/' . $match[1];
                } elseif ($match[2] !== null) {
                    $current = 'artifact';
                } elseif ($match[3] !== null) {
                    $current = null;
                } else {
                    $text = mb_convert_encoding(stripcslashes(strtr((string) $match[4], ['\r' => "\r", '\n' => "\n"])), 'UTF-8', 'UTF-16BE');
                    if ($current === null) {
                        $this->unmarked .= $text;
                    } elseif ($current === 'artifact') {
                        $this->artifacts .= $text;
                    } else {
                        $this->texts[$current] = ($this->texts[$current] ?? '') . $text;
                    }
                }
            }
        }
    }

    private function match(string $pattern, string $subject): int
    {
        return preg_match($pattern, $subject, $match) === 1 ? (int) $match[1] : 0;
    }
}
