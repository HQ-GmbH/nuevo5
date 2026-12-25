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
use DOMNode;
use Dompdf\Frame;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\FrameDecorator\Text;
use DOMText;
use ReflectionProperty;
use WeakMap;

/**
 * Finds the structure element for every box of a page before Dompdf draws it. The order is that of the HTML document:
 * Dompdf draws floating and positioned boxes later.
 *
 * @phpstan-import-type Role from ElementRoles
 *
 * Not an interface for plugins.
 */
final class PageStructure
{
    /**
     * Roles in which text needs a paragraph of its own
     */
    private const CONTAINERS = ['Document', 'Div', 'LBody', 'BlockQuote'];

    private const LIST_NUMBERING = [
        'disc' => 'Disc', 'circle' => 'Circle', 'square' => 'Square', 'none' => 'None', 'decimal' => 'Decimal', 'decimal-leading-zero' => 'Decimal',
        'upper-roman' => 'UpperRoman', 'lower-roman' => 'LowerRoman', 'upper-alpha' => 'UpperAlpha', 'upper-latin' => 'UpperAlpha',
        'lower-alpha' => 'LowerAlpha', 'lower-latin' => 'LowerAlpha',
    ];

    /**
     * Elements of the boxes on the current page
     *
     * @var WeakMap<Frame, StructureElement>
     */
    private WeakMap $elements;

    /**
     * Boxes of the current page that are decoration or a repetition
     *
     * @var WeakMap<Frame, true>
     */
    private WeakMap $artifacts;

    /**
     * Texts of the current page after which a word ends
     *
     * @var WeakMap<Frame, true>
     */
    private WeakMap $wordEnds;

    private int $page = 0;

    /**
     * @var array<int, array{element: StructureElement, inner: StructureElement}> number of the HTML element => element
     */
    private array $known = [];

    /**
     * @var array<int, int> number of a repeated HTML element => page of the first appearance
     */
    private array $seen = [];

    /**
     * Content of a repeated box => page of the first appearance
     *
     * @var array<string, int>
     */
    private array $signatures = [];

    /**
     * Paragraphs that go on after a page break, by the number of the HTML element around them
     *
     * @var array<int, StructureElement|null>
     */
    private array $open = [];

    /**
     * @var array<string, StructureElement> address => first link to it
     */
    private array $links = [];

    private ?Frame $lastText = null;

    private bool $separated = false;

    /**
     * Space that Dompdf removed at the end of a line; there is no public access to it
     */
    private readonly ReflectionProperty $removedSpace;

    public function __construct(private readonly StructureTree $tree, private readonly ElementRoles $roles)
    {
        $this->removedSpace = new ReflectionProperty(Text::class, 'trailingWs');
        $this->reset();
    }

    public function reset(): void
    {
        $this->elements = new WeakMap();
        $this->artifacts = new WeakMap();
        $this->wordEnds = new WeakMap();
    }

    /**
     * @param Frame $body the content of one page after its layout
     */
    public function plan(Frame $body, float $height): void
    {
        $this->reset();
        ++$this->page;
        $top = $flow = $bottom = [];
        foreach (self::children($body) as $child) {
            if ($child->get_style()->position !== 'fixed') {
                $flow[] = $child;
            } elseif ((float) $child->get_position('y') < $height / 2) {
                $top[] = $child;
            } else {
                $bottom[] = $child;
            }
        }

        $document = $this->tree->document;
        foreach ([$top, $flow, $bottom] as $group => $frames) {
            $number = $group === 1 ? ElementRoles::number($body->get_node()) : null;
            $paragraph = $this->open[$number ?? 0] ?? null;
            $this->open = $group === 1 ? array_diff_key($this->open, [$number ?? 0 => true]) : $this->open;
            foreach ($frames as $frame) {
                $this->walk($frame, $group === 2 ? $this->tree->footer : $document, $paragraph, $group !== 1);
            }
            if ($number !== null) {
                $this->open[$number] = $paragraph;
            }
        }
        $this->endWord();
    }

    public static function isBlank(string $text): bool
    {
        return preg_match('/^[\s\x{A0}]*$/Du', $text) === 1;
    }

    public function elementOf(Frame $frame): ?StructureElement
    {
        return $this->elements[$frame] ?? null;
    }

    public function isArtifact(Frame $frame): bool
    {
        return isset($this->artifacts[$frame]);
    }

    public function endsWord(Frame $frame): bool
    {
        return isset($this->wordEnds[$frame]);
    }

    /**
     * Element for a link that lies in a repeated area: the link with the same address that was read out before.
     */
    public function knownLink(string $address): ?StructureElement
    {
        return $this->links[$address] ?? null;
    }

    private function walk(Frame $frame, StructureElement $parent, ?StructureElement &$paragraph, bool $fixed = false): void
    {
        $node = $frame->get_node();
        if ($node instanceof DOMText) {
            $this->text($frame, $node->data, $parent, $paragraph);

            return;
        }
        if (!$node instanceof DOMElement || !$frame instanceof AbstractFrameDecorator) {
            return;
        }
        $style = $frame->get_style();
        if ($style->display === 'none') {
            return;
        }
        if ($style->display === '-dompdf-list-bullet') {
            $this->bullet($frame, (string) $style->list_style_type, $parent);

            return;
        }

        if (strtolower($node->nodeName) === 'br') {
            $this->endWord();

            return;
        }

        $role = $this->roles->of($node);
        $number = ElementRoles::number($node);
        if ($this->isRepetition($frame, $role, $number, $fixed)) {
            $this->skip($frame);
            $this->endWord();

            return;
        }

        $inline = $role['inline'] && $frame->is_inline_level() && $style->float === 'none';
        if (!$inline) {
            $this->endWord();
        }

        $known = $number === null ? null : ($this->known[$number] ?? null);
        if ($known !== null) {
            $element = $known['element'];
            $inner = $known['inner'];
        } else {
            [$element, $inner] = $this->create($frame, $role, $inline, $parent, $paragraph);
            if ($element !== null && $number !== null) {
                $this->known[$number] = ['element' => $element, 'inner' => $inner];
            }
        }

        if ($element !== null) {
            $this->elements[$frame] = $element;
            if ($role['href'] !== '') {
                $this->links[$role['href']] ??= $element;
            }
        }
        if (\in_array($style->visibility, ['hidden', 'collapse'], true) || ($element !== null && $element->role === 'Figure')) {
            return;
        }

        if ($element === null && $inline) {
            foreach (self::children($frame) as $child) {
                $this->walk($child, $parent, $paragraph);
            }

            return;
        }

        // Content of its own: a paragraph around it ends here, one inside can go on from the page before
        $inside = $number === null ? null : ($this->open[$number] ?? null);
        unset($this->open[$number ?? 0]);
        foreach (self::children($frame) as $child) {
            $this->walk($child, $inner, $inside);
        }
        if ($number !== null && $frame->is_split) {
            $this->open[$number] = $inside;
        }
        if (!$inline) {
            $paragraph = null;
            $this->endWord();
        }
    }

    /**
     * Creates the element of an HTML element, if it has a role that fits to the element around it.
     *
     * @param Role $role
     *
     * @return array{StructureElement|null, StructureElement} the element and the one its content belongs to
     */
    private function create(Frame $frame, array $role, bool $inline, StructureElement $parent, ?StructureElement &$paragraph): array
    {
        $name = $role['role'];
        $fits = match ($name) {
            null => false,
            'TR', 'Caption' => $parent->role === 'Table',
            'TD', 'TH' => $parent->role === 'TR',
            'LI' => $parent->role === 'L',
            'P', 'BlockQuote' => !self::isWithin($parent, ['P', 'Link', 'Span']) && !$parent->isHeading(),
            default => true,
        };
        if (!$fits) {
            $name = $role['language'] === null ? null : ($inline ? 'Span' : 'Div');
        }
        if ($name === null) {
            return [null, $parent];
        }

        if ($parent->role === 'L' && $name !== 'LI' && $name !== 'L') {
            $parent = new StructureElement('LBody', new StructureElement('LI', $parent));
        }
        if (\in_array($name, ['Link', 'Span', 'Figure'], true) && $inline && \in_array($parent->role, self::CONTAINERS, true)) {
            $parent = $paragraph ??= new StructureElement('P', $parent);
        }
        $element = new StructureElement($name, $parent);
        $element->language = $role['language'];
        if ($name === 'TD' || $name === 'TH') {
            $element->scope = $role['scope'];
            $element->columnSpan = $role['columnSpan'];
            $element->rowSpan = $role['rowSpan'];
        } elseif ($name === 'L') {
            $element->numbering = self::LIST_NUMBERING[(string) $frame->get_style()->list_style_type] ?? 'None';
        } elseif ($name === 'LI') {
            return [$element, new StructureElement('LBody', $element)];
        } elseif ($name === 'Figure') {
            $element->alt = $role['alt'];
            $box = array_values($frame->get_border_box());
            $element->box = [(float) $box[0], (float) $box[1], (float) $box[2], (float) $box[3]];
        }

        return [$element, $element];
    }

    private function text(Frame $frame, string $text, StructureElement $parent, ?StructureElement &$paragraph): void
    {
        if ($text === '' || (self::isBlank($text) && $paragraph === null && \in_array($parent->role, [...self::CONTAINERS, 'L', 'Table', 'TR'], true))) {
            return;
        }
        if ($this->lastText !== null && !$this->separated && $this->isWordEnd($this->lastText, $frame)) {
            $this->wordEnds[$this->lastText] = true;
        }
        $this->lastText = $frame;
        $this->separated = false;
        if ($parent->role === 'L') {
            $parent = new StructureElement('LBody', new StructureElement('LI', $parent));
        }
        $this->elements[$frame] = \in_array($parent->role, self::CONTAINERS, true) ? $paragraph ??= new StructureElement('P', $parent) : $parent;
    }

    /**
     * Dompdf removes the space at the end of a line. Without it, readers join the words of two lines.
     */
    private function isWordEnd(Frame $text, Frame $next): bool
    {
        if (!$text instanceof Text || !$next instanceof Text || $text->get_containing_line() === $next->get_containing_line()) {
            return false;
        }
        if ($this->removedSpace->getValue($text) !== null) {
            return true;
        }

        return preg_match('/[-\x{AD}\x{2010}]$/u', $text->get_text()) !== 1
            && !\in_array($text->get_style()->overflow_wrap, ['anywhere', 'break-word'], true);
    }

    private function endWord(): void
    {
        if ($this->lastText !== null) {
            $this->wordEnds[$this->lastText] = true;
        }
        $this->lastText = null;
        $this->separated = true;
    }

    private function bullet(AbstractFrameDecorator $frame, string $type, StructureElement $body): void
    {
        if ($body->role !== 'LBody' || $body->parent === null || \in_array($type, ['disc', 'circle', 'square', 'none'], true) || $frame->get_parent()->is_split_off) {
            $this->artifacts[$frame] = true;

            return;
        }
        $item = $body->parent;
        $label = new StructureElement('Lbl', $item);
        $item->children = [$label, ...array_values(array_filter($item->children, static fn (mixed $child): bool => $child !== $label))];
        $this->elements[$frame] = $label;
    }

    /**
     * @param Role $role
     */
    private function isRepetition(AbstractFrameDecorator $frame, array $role, ?int $number, bool $fixed): bool
    {
        if ($role['hidden']) {
            return true;
        }
        $display = $frame->get_style()->display;
        if ($number !== null && ($display === 'table-header-group' || $display === 'table-footer-group')) {
            // Dompdf copies the head of a table to every page
            $this->seen[$number] ??= $this->page;

            return $this->seen[$number] !== $this->page && !$frame->is_split_off;
        }
        if (!$fixed && !$role['signature']) {
            return false;
        }
        // Dompdf copies fixed boxes to every page; templates put header and footer into every page themselves
        $signature = self::signature($frame->get_node());
        $first = $this->signatures[$signature] ?? null;
        $this->signatures[$signature] ??= $this->page;

        // Two fixed boxes with the same text on one page are no repetition, except the footers of all pages that
        // the templates put on top of each other
        return $first !== null && ($first !== $this->page || $role['signature']);
    }

    private static function signature(DOMNode $node): string
    {
        $signature = $node->textContent;
        if ($node instanceof DOMElement) {
            foreach ($node->getElementsByTagName('img') as $image) {
                $signature .= '|' . $image->getAttribute('src');
            }
        }

        return md5((string) preg_replace('/\s+/u', '', $signature) . '|' . ($node instanceof DOMElement ? $node->getAttribute('id') : ''));
    }

    /**
     * Decoration and repetitions are not read out. Links in them stay usable: they belong to the link with the same
     * address, or are read out if there is none.
     */
    private function skip(Frame $frame): void
    {
        $this->artifacts[$frame] = true;
        $node = $frame->get_node();
        if ($node instanceof DOMElement) {
            $address = $this->roles->of($node)['href'];
            if ($address !== '' && !isset($this->links[$address])) {
                $paragraph = null;
                unset($this->artifacts[$frame]);
                $this->walk($frame, $this->tree->document, $paragraph);

                return;
            }
        }
        foreach (self::children($frame) as $child) {
            $this->skip($child);
        }
    }

    /**
     * @return list<Frame>
     */
    private static function children(Frame $frame): array
    {
        return array_values(array_filter(iterator_to_array($frame->get_children(), false), static fn (?Frame $child): bool => $child !== null));
    }

    /**
     * @param list<string> $roles
     */
    private static function isWithin(StructureElement $element, array $roles): bool
    {
        for ($parent = $element; $parent !== null; $parent = $parent->parent) {
            if (\in_array($parent->role, $roles, true)) {
                return true;
            }
            if ($parent->isCell()) {
                return false;
            }
        }

        return false;
    }
}
