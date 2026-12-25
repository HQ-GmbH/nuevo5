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

use DOMElement;
use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Dompdf\Frame;
use LogicException;

/**
 * Drawing surface of Dompdf that marks everything it draws: text and images belong to an element of the structure tree,
 * lines, borders and backgrounds are decoration. The drawing itself stays the same.
 *
 * Not an interface for plugins.
 */
class TaggedCanvas extends CPDF
{
    private readonly TaggedCpdf $pdf;

    private readonly StructureTree $tree;

    private ?PageStructure $structure = null;

    private ?Frame $current = null;

    private int $depth = 0;

    /**
     * @var array<string, bool> font => has a space; without one, e.g. in icon fonts, a box would be drawn
     */
    private array $spaces = [];

    public function __construct($paper = 'letter', string $orientation = 'portrait', ?Dompdf $dompdf = null)
    {
        parent::__construct($paper, $orientation, $dompdf);

        // The adapter has no way to replace the writer it has created
        $options = $this->get_dompdf()->getOptions();
        $pdf = new TaggedCpdf([0, 0, $this->_width, $this->_height], true, $options->getFontCache(), $options->getTempDir());
        $pdf->addInfo($this->_pdf->objects[$this->_pdf->infoObject]['info']);
        if ($options->isPdfAEnabled()) {
            $pdf->enablePdfACompliance();
        }
        $this->_pdf = $this->pdf = $pdf;
        $this->_pages = [$pdf->getFirstPageId()];
        $this->tree = new StructureTree();
    }

    /**
     * Calls of Dompdf while it draws the pages
     *
     * @return list<array{event: string, f: callable}>
     */
    public static function callbacks(ElementRoles $roles): array
    {
        return [
            ['event' => 'begin_page_render', 'f' => static function (Frame $frame, self $canvas) use ($roles): void {
                $canvas->structure ??= new PageStructure($canvas->tree, $roles);
                $canvas->structure->plan($frame, (float) $canvas->_height);
            }],
            ['event' => 'begin_frame', 'f' => static function (Frame $frame, self $canvas): void {
                $canvas->current = $frame;
            }],
            ['event' => 'end_page_render', 'f' => static function (Frame $frame, self $canvas): void {
                $canvas->current = null;
                $canvas->structure?->reset();
            }],
        ];
    }

    /**
     * Writes the structure after the last page.
     *
     * @return list<string> findings; without any the document announces PDF/UA-1
     */
    public function finish(?string $language): array
    {
        if ($this->depth !== 0) {
            throw new LogicException('Marked content is not closed');
        }
        $this->tree->tidy($this->pdf);
        $title = $this->pdf->title();
        if ($title === '') {
            foreach ($this->tree->document->all() as $element) {
                if ($element->isHeading() && $title === '') {
                    $title = trim((string) preg_replace('/\s+/u', ' ', $element->text));
                }
            }
            $this->pdf->addInfo('Title', $title);
        }
        $findings = StructureCheck::findings($this->tree, $this->pdf, $language, $title);
        $this->tree->write($this->pdf, $language);
        if ($findings === []) {
            $this->pdf->declareAccessible();
        }

        return $findings;
    }

    /**
     * @param array<int|string, mixed> $color
     */
    public function text($x, $y, $text, $font, $size, $color = [0, 0, 0], $word_space = 0.0, $char_space = 0.0, $angle = 0.0): void
    {
        $element = $this->currentElement();
        if ($element !== null) {
            if ($element->role !== 'Figure' && $this->current !== null && $this->structure?->endsWord($this->current) && !str_ends_with($text, ' ') && $this->hasSpace((string) $font)) {
                $text .= ' ';
            }
            $element->addText($text);
        } elseif ($this->current !== null && !PageStructure::isBlank($text) && !$this->structure?->isArtifact($this->current)) {
            $this->tree->lost[] = trim($text);
        }
        $this->begin($element);
        parent::text($x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle);
        $this->end($element);
    }

    public function image($img, $x, $y, $w, $h, $resolution = 'normal'): void
    {
        $element = $this->currentElement();
        $element = $element !== null && \in_array($element->role, ['Figure', 'Lbl'], true) ? $element : null;
        if ($element?->role === 'Figure') {
            $element->box = [(float) $x, $this->_height - $y - $h, $x + $w, $this->_height - (float) $y];
        }
        $this->begin($element);
        parent::image($img, $x, $y, $w, $h, $resolution);
        $this->end($element);
    }

    /**
     * @param array<int|string, mixed> $color
     * @param array<int, float>        $style
     */
    public function line($x1, $y1, $x2, $y2, $color, $width, $style = [], $cap = 'butt'): void
    {
        $this->begin(null);
        parent::line($x1, $y1, $x2, $y2, $color, $width, $style, $cap);
        $this->end(null);
    }

    /**
     * @param array<int|string, mixed> $color
     * @param array<int, float>        $style
     */
    public function arc($x, $y, $r1, $r2, $astart, $aend, $color, $width, $style = [], $cap = 'butt'): void
    {
        $this->begin(null);
        parent::arc($x, $y, $r1, $r2, $astart, $aend, $color, $width, $style, $cap);
        $this->end(null);
    }

    /**
     * @param array<int|string, mixed> $color
     * @param array<int, float>        $style
     */
    public function rectangle($x1, $y1, $w, $h, $color, $width, $style = [], $cap = 'butt'): void
    {
        $this->begin(null);
        parent::rectangle($x1, $y1, $w, $h, $color, $width, $style, $cap);
        $this->end(null);
    }

    /**
     * @param array<int|string, mixed> $color
     */
    public function filled_rectangle($x1, $y1, $w, $h, $color): void
    {
        $this->begin(null);
        parent::filled_rectangle($x1, $y1, $w, $h, $color);
        $this->end(null);
    }

    /**
     * @param array<int, float>        $points
     * @param array<int|string, mixed> $color
     * @param array<int, float>        $style
     */
    public function polygon($points, $color, $width = null, $style = [], $fill = false): void
    {
        $this->begin(null);
        parent::polygon($points, $color, $width, $style, $fill);
        $this->end(null);
    }

    /**
     * @param array<int|string, mixed> $color
     * @param array<int, float>        $style
     */
    public function circle($x, $y, $r, $color, $width = null, $style = [], $fill = false): void
    {
        $this->begin(null);
        parent::circle($x, $y, $r, $color, $width, $style, $fill);
        $this->end(null);
    }

    public function add_link($url, $x, $y, $width, $height): void
    {
        $before = $this->pdf->lastAnnotation();
        parent::add_link($url, $x, $y, $width, $height);
        $annotation = $this->pdf->lastAnnotation();
        $page = $this->pdf->drawingPage();
        if ($annotation === null || $annotation === $before || $page === null) {
            return;
        }
        $element = $this->currentElement();
        $node = $this->current?->get_node();
        if ($element?->role !== 'Link' && $node instanceof DOMElement) {
            $element = $this->structure?->knownLink($node->getAttribute('href'));
        }
        if ($element === null) {
            $element = new StructureElement('Link', new StructureElement('P', $this->tree->document));
            $element->addText($url);
        }
        $this->tree->addAnnotation($element, $page, $annotation);
    }

    private function hasSpace(string $font): bool
    {
        return $this->spaces[$font] ??= $this->font_supports_char($font, ' ');
    }

    private function currentElement(): ?StructureElement
    {
        return $this->current === null ? null : $this->structure?->elementOf($this->current);
    }

    private function begin(?StructureElement $element): void
    {
        if ($this->depth++ === 0) {
            $this->pdf->beginMark($element, $this->tree);
        }
    }

    private function end(?StructureElement $element): void
    {
        if (--$this->depth === 0) {
            $this->pdf->endMark($element);
        }
    }
}
