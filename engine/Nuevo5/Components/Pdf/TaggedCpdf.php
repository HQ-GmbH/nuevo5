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

use Dompdf\Cpdf;
use RuntimeException;

/**
 * The PDF writer of Dompdf (3.1) with the parts it has no code for: marked content, structure elements, links that belong
 * to the structure, language, and Unicode maps that name every character. Relies on protected methods of Cpdf, whose
 * signatures have to match. composer.json therefore names one exact version of Dompdf; run AccessiblePdfTest before an update.
 *
 * Not an interface for plugins.
 */
class TaggedCpdf extends Cpdf
{
    /**
     * @var list<string>
     */
    private array $catalogEntries = [];

    /**
     * @var array<int, int> page => key in the parent tree
     */
    private array $pageKeys = [];

    /**
     * @var array<int, array{key: int, text: string}>
     */
    private array $annotations = [];

    /**
     * @var array<string, array<int, true>> font file => characters
     */
    private array $characters = [];

    private bool $accessible = false;

    /**
     * End of the last marked content: contents object, its length and the element
     *
     * @var array{int, int, StructureElement|null}|null
     */
    private ?array $lastMark = null;

    /**
     * Page that receives the drawing now; null inside a loose object, which can belong to several pages.
     */
    public function drawingPage(): ?int
    {
        return isset($this->objects[$this->currentContents]['onPage']) ? (int) $this->currentPage : null;
    }

    /**
     * @param StructureElement|null $element null: decoration
     */
    public function beginMark(?StructureElement $element, StructureTree $tree): void
    {
        $content = &$this->objects[$this->currentContents]['c'];
        if ($this->lastMark === [(int) $this->currentContents, \strlen($content), $element]) {
            // Nothing in between: continue the content before instead of a new one
            $content = substr($content, 0, -4);

            return;
        }
        $page = $this->drawingPage();
        $content .= $element === null || $page === null
            ? "\n/Artifact BMC"
            : sprintf("\n/%s<</MCID %d>>BDC", $element->role, $tree->addContent($element, $page));
    }

    public function endMark(?StructureElement $element): void
    {
        $content = &$this->objects[$this->currentContents]['c'];
        $content .= "\nEMC";
        $this->lastMark = [(int) $this->currentContents, \strlen($content), $element];
    }

    /**
     * Number of the link added last to the current page
     */
    public function lastAnnotation(): ?int
    {
        $annotations = $this->objects[$this->currentPage]['info']['annot'] ?? [];

        return $annotations === [] ? null : (int) end($annotations);
    }

    public function hasForm(): bool
    {
        // @phpstan-ignore isset.property (without a default value)
        return isset($this->acroFormId);
    }

    /**
     * Whether a link leads anywhere: links to a missing part of the document do nothing.
     */
    public function hasTarget(int $annotation): bool
    {
        $info = $this->objects[$annotation]['info'];

        return $info['type'] !== 'ilink' || isset($this->destinations[(string) $info['label']]);
    }

    public function removeAnnotation(int $page, int $annotation): void
    {
        $annotations = array_values(array_diff($this->objects[$page]['info']['annot'], [$annotation]));
        if ($annotations === []) {
            unset($this->objects[$page]['info']['annot']);
        } else {
            $this->objects[$page]['info']['annot'] = $annotations;
        }
    }

    public function describeAnnotation(int $annotation, int $key, string $text): void
    {
        $this->annotations[$annotation] = ['key' => $key, 'text' => $text];
    }

    public function setPageKey(int $page, int $key): void
    {
        $this->pageKeys[$page] = $key;
    }

    public function newObject(): int
    {
        $this->objects[++$this->numObj] = ['t' => 'nuevo5Structure', 'c' => ''];

        return $this->numObj;
    }

    public function setObject(int $id, string $content): void
    {
        $this->objects[$id]['c'] = $content;
    }

    public function addCatalogEntry(string $entry): void
    {
        $this->catalogEntries[] = $entry;
    }

    /**
     * Text string for a dictionary
     */
    public static function textString(string $text): string
    {
        if (preg_match('/^[\x20-\x7E]*$/D', $text) === 1) {
            return '(' . addcslashes($text, '()\\') . ')';
        }

        return '<' . strtoupper(bin2hex("\xFE\xFF" . mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'))) . '>';
    }

    public function title(): string
    {
        return trim((string) ($this->objects[$this->infoObject]['info']['Title'] ?? ''));
    }

    /**
     * Announces PDF/UA-1 in the metadata; only for documents that passed StructureCheck.
     */
    public function declareAccessible(): void
    {
        $this->accessible = true;
    }

    /**
     * Fonts that are not embedded, and characters no font has
     *
     * @return array{fonts: list<string>, characters: list<string>}
     */
    public function missingGlyphs(): array
    {
        $fonts = $characters = [];
        foreach ($this->characters as $file => $codes) {
            $font = $this->fonts[$file] ?? [];
            if (empty($font['isUnicode']) || strtolower((string) ($font['fileSuffix'] ?? '')) !== 'ttf') {
                $fonts[] = basename($file);
                continue;
            }
            foreach (array_keys($codes) as $code) {
                // Dompdf draws characters above U+FFFF as two empty glyphs, also if the font has them
                if ($code > 0xFFFF || !isset($font['C'][$code])) {
                    $characters[$code] = mb_chr($code, 'UTF-8') ?: '?';
                }
            }
        }

        return ['fonts' => $fonts, 'characters' => array_values($characters)];
    }

    public function addText($x, $y, $size, $text, $angle = 0, $wordSpaceAdjust = 0, $charSpaceAdjust = 0, $smallCaps = false): void
    {
        parent::addText($x, $y, $size, $text, $angle, $wordSpaceAdjust, $charSpaceAdjust, $smallCaps);
        $text = str_replace(["\r", "\n"], '', (string) $text);
        foreach ($this->utf8toCodePointsArray($text) as $code) {
            $this->characters[$this->currentFont][$code] = true;
        }
    }

    /**
     * Dompdf always announces PDF/A-3b. The documents of the shop claim it only as an e-invoice (ZugferdPdfWriter).
     */
    public function getXmpMetadata(): string
    {
        $metadata = (string) preg_replace('~<rdf:Description xmlns:pdfaid=.*?</rdf:Description>\s*~s', '', parent::getXmpMetadata(), -1, $count);
        if ($count !== 1) {
            throw new RuntimeException('Unknown metadata of the PDF writer');
        }

        return $this->accessible ? XmpMetadata::withPdfUa($metadata) : $metadata;
    }

    protected function o_nuevo5Structure(int $id, string $action, mixed $options = ''): string
    {
        return "\n$id 0 obj\n" . $this->objects[$id]['c'] . "\nendobj";
    }

    /**
     * @param int                         $id
     * @param string                      $action
     * @param array<string, mixed>|string $options
     */
    protected function o_catalog($id, $action, $options = '')
    {
        return $this->extended(parent::o_catalog($id, $action, $options), $action, $this->catalogEntries);
    }

    /**
     * The metadata stay readable for programs that do not unpack streams.
     *
     * @param int                         $id
     * @param string                      $action
     * @param array<string, mixed>|string $options
     */
    protected function o_contents($id, $action, $options = '')
    {
        if ($action !== 'out' || ($this->objects[$id]['info']['Type'] ?? '') !== '/Metadata') {
            return parent::o_contents($id, $action, $options);
        }
        $metadata = (string) $this->objects[$id]['c'];

        return "\n$id 0 obj\n<</Type /Metadata /Subtype /XML /Length " . \strlen($metadata) . ">>\nstream\n" . $metadata . "\nendstream\nendobj";
    }

    /**
     * @param int    $id
     * @param string $action
     */
    protected function o_page($id, $action, $options = '')
    {
        $entries = ['/Tabs /S'];
        if (isset($this->pageKeys[$id])) {
            $entries[] = '/StructParents ' . $this->pageKeys[$id];
        }

        return $this->extended(parent::o_page($id, $action, $options), $action, $entries);
    }

    /**
     * @param int    $id
     * @param string $action
     */
    protected function o_annotation($id, $action, $options = '')
    {
        $entries = [];
        if (isset($this->annotations[$id])) {
            $entries = ['/StructParent ' . $this->annotations[$id]['key'], '/Contents ' . self::textString($this->annotations[$id]['text'])];
        }

        return $this->extended(parent::o_annotation($id, $action, $options), $action, $entries);
    }

    /**
     * Cpdf maps all 65536 codes with one range. A range must not cross the last byte of the code (ISO 32000-1, 9.10.3),
     * so readers find no text for most of them. Here only the characters of the document are listed, one by one.
     *
     * @param int    $id
     * @param string $action
     */
    protected function o_toUnicode($id, $action)
    {
        if ($action !== 'out') {
            return parent::o_toUnicode($id, $action);
        }
        $codes = [];
        foreach ($this->objects as $object) {
            if ($object['t'] === 'font' && ($object['info']['toUnicode'] ?? null) === $id) {
                $codes = array_keys($this->characters[$object['info']['fontFileName']] ?? []);
            }
        }
        $codes[] = 32;
        $codes = array_unique(array_filter($codes, static fn (int $code): bool => $code > 0 && $code < 0xFFFE));
        sort($codes);
        $map = '';
        foreach (array_chunk($codes, 100) as $chunk) {
            $map .= \count($chunk) . " beginbfchar\n";
            foreach ($chunk as $code) {
                // A byte order mark is no valid target; U+2060 is the character with the same meaning in a text
                $map .= sprintf("<%04X> <%04X>\n", $code, $code === 0xFEFF ? 0x2060 : $code);
            }
            $map .= "endbfchar\n";
        }
        $stream = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n"
            . "/CIDSystemInfo <</Registry (Adobe) /Ordering (UCS) /Supplement 0>> def\n"
            . "/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n"
            . "1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n" . $map
            . "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
        $stream = (string) gzcompress($stream, 6);

        return "\n$id 0 obj\n<</Filter /FlateDecode /Length " . \strlen($stream) . ">>\nstream\n" . $stream . "\nendstream\nendobj";
    }

    /**
     * Adds entries at the end of the dictionary of a written object.
     *
     * @param list<string> $entries
     */
    private function extended(?string $object, string $action, array $entries): ?string
    {
        if ($action !== 'out' || $entries === []) {
            return $object;
        }
        $extended = preg_replace('/>>\s*endobj$/D', implode("\n", array_map(static fn (string $entry): string => strtr($entry, ['\\' => '\\\\', '$' => '\\$']), $entries)) . "\n>>\nendobj", (string) $object, 1, $count);
        if ($count !== 1 || !\is_string($extended)) {
            throw new RuntimeException('Unknown format of the PDF writer');
        }

        return $extended;
    }
}
