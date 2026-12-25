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

use SplObjectStorage;

/**
 * Structure tree of a document: collects elements and their content while Dompdf draws and writes them at the end.
 *
 * Not an interface for plugins.
 */
final class StructureTree
{
    public readonly StructureElement $document;

    /**
     * Boxes at the bottom of the pages: read out after the content, which can go on over several pages
     */
    public readonly StructureElement $footer;

    /**
     * Texts that were drawn without a place in the structure
     *
     * @var list<string>
     */
    public array $lost = [];

    /**
     * @var array<int, list<StructureElement>> page => element of every marked content
     */
    private array $contents = [];

    /**
     * @var array<int, StructureElement> link annotation => element
     */
    private array $annotations = [];

    public function __construct()
    {
        $this->document = new StructureElement('Document');
        $this->footer = new StructureElement('Div', $this->document);
    }

    /**
     * @return int number of the marked content on the page
     */
    public function addContent(StructureElement $element, int $page): int
    {
        $id = \count($this->contents[$page] ?? []);
        $this->contents[$page][] = $element;
        $element->children[] = ['page' => $page, 'mcid' => $id];

        return $id;
    }

    public function addAnnotation(StructureElement $link, int $page, int $annotation): void
    {
        $this->annotations[$annotation] = $link;
        $link->children[] = ['page' => $page, 'annotation' => $annotation];
    }

    /**
     * Removes what was planned but not drawn, and links without a target; gives headings levels without gaps.
     */
    public function tidy(TaggedCpdf $pdf): void
    {
        foreach ($this->annotations as $annotation => $link) {
            if ($pdf->hasTarget($annotation)) {
                continue;
            }
            unset($this->annotations[$annotation]);
            $children = [];
            foreach ($link->children as $child) {
                if (\is_array($child) && ($child['annotation'] ?? null) === $annotation) {
                    $pdf->removeAnnotation($child['page'], $annotation);
                } else {
                    $children[] = $child;
                }
            }
            $link->children = $children;
        }
        $this->removeEmpty($this->document);
        foreach ($this->document->all() as $element) {
            // Without a target, e.g. href="#"
            if ($element->role === 'Link' && !\in_array($element, $this->annotations, true)) {
                $element->role = 'Span';
            }
        }
        $this->document->children = array_values(array_filter($this->document->children, fn (mixed $child): bool => $child !== $this->footer));
        if ($this->footer->children !== []) {
            $this->document->children[] = $this->footer;
        }

        $levels = [];
        foreach ($this->document->all() as $element) {
            if (!$element->isHeading()) {
                continue;
            }
            $level = (int) substr($element->role, 1);
            while ($levels !== [] && end($levels) >= $level) {
                array_pop($levels);
            }
            $levels[] = $level;
            $element->role = 'H' . \count($levels);
        }
    }

    public function write(TaggedCpdf $pdf, ?string $language): void
    {
        $root = $pdf->newObject();
        $parents = $pdf->newObject();
        /** @var SplObjectStorage<StructureElement, int> $ids */
        $ids = new SplObjectStorage();
        foreach ($this->document->all() as $element) {
            $ids[$element] = $pdf->newObject();
        }
        foreach ($ids as $element) {
            $pdf->setObject($ids[$element], $this->dictionary($element, $element->parent === null ? $root : $ids[$element->parent], $ids));
        }

        $numbers = '';
        $key = 0;
        foreach ($this->contents as $page => $elements) {
            $pdf->setPageKey($page, $key);
            $numbers .= $key++ . ' [' . implode(' ', array_map(static fn (StructureElement $element): string => $ids[$element] . ' 0 R', $elements)) . "]\n";
        }
        foreach ($this->annotations as $annotation => $link) {
            $pdf->describeAnnotation($annotation, $key, self::describe($link));
            $numbers .= $key++ . ' ' . $ids[$link] . " 0 R\n";
        }
        $pdf->setObject($parents, "<</Nums [\n$numbers]>>");
        $pdf->setObject($root, sprintf('<</Type /StructTreeRoot /K [%d 0 R] /ParentTree %d 0 R /ParentTreeNextKey %d>>', $ids[$this->document], $parents, $key));

        $pdf->addCatalogEntry('/MarkInfo <</Marked true>>');
        $pdf->addCatalogEntry("/StructTreeRoot $root 0 R");
        if ($language !== null) {
            $pdf->addCatalogEntry("/Lang ($language)");
        }
        $pdf->setPreferences('DisplayDocTitle', 1);
    }

    /**
     * Description of a link: its text, otherwise the alternative text of its image
     */
    private static function describe(StructureElement $link): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $link->text));
        if ($text !== '') {
            return $text;
        }
        foreach ($link->all() as $element) {
            if ((string) $element->alt !== '') {
                return (string) $element->alt;
            }
        }

        return 'Link';
    }

    private function removeEmpty(StructureElement $parent): void
    {
        $children = [];
        foreach ($parent->children as $child) {
            if ($child instanceof StructureElement) {
                $this->removeEmpty($child);
                // An empty cell keeps its place in the row
                if ($child->children === [] && !$child->isCell()) {
                    continue;
                }
            }
            $children[] = $child;
        }
        $parent->children = $children;
    }

    /**
     * @param SplObjectStorage<StructureElement, int> $ids
     */
    private function dictionary(StructureElement $element, int $parent, SplObjectStorage $ids): string
    {
        $page = null;
        $children = [];
        foreach ($element->children as $child) {
            if ($child instanceof StructureElement) {
                $children[] = $ids[$child] . ' 0 R';
                continue;
            }
            $page ??= $child['page'];
            $other = $child['page'] === $page ? '' : ' /Pg ' . $child['page'] . ' 0 R';
            if (isset($child['annotation'])) {
                $children[] = '<</Type /OBJR' . $other . ' /Obj ' . $child['annotation'] . ' 0 R>>';
            } else {
                $children[] = $other === '' ? (string) $child['mcid'] : '<</Type /MCR' . $other . ' /MCID ' . $child['mcid'] . '>>';
            }
        }

        $dictionary = "<</S /$element->role /P $parent 0 R";
        if ($page !== null) {
            $dictionary .= " /Pg $page 0 R";
        }
        if ($children !== []) {
            $dictionary .= ' /K ' . (\count($children) === 1 ? $children[0] : '[' . implode(' ', $children) . ']');
        }
        if ($element->alt !== null) {
            $dictionary .= ' /Alt ' . TaggedCpdf::textString($element->alt);
        }
        if ($element->language !== null) {
            $dictionary .= " /Lang ($element->language)";
        }

        return $dictionary . $this->attributes($element) . '>>';
    }

    private function attributes(StructureElement $element): string
    {
        $table = ($element->scope === null ? '' : " /Scope /$element->scope")
            . ($element->columnSpan > 1 ? " /ColSpan $element->columnSpan" : '')
            . ($element->rowSpan > 1 ? " /RowSpan $element->rowSpan" : '');
        if ($element->isCell() && $table !== '') {
            return " /A <</O /Table$table>>";
        }
        if ($element->numbering !== null) {
            return " /A <</O /List /ListNumbering /$element->numbering>>";
        }
        if ($element->box !== null) {
            return vsprintf(' /A <</O /Layout /Placement /Block /BBox [%.2F %.2F %.2F %.2F]>>', $element->box);
        }

        return '';
    }
}
