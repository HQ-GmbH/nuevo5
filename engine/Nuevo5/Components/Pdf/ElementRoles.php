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

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Reads the meaning of the HTML elements before the layout: Dompdf splits, copies and moves the nodes afterwards. Every
 * element gets a number in an attribute, which its copies on other lines and pages keep.
 *
 * Unknown elements have no role: their content belongs to the element around them.
 *
 * @phpstan-type Role array{role: ?string, inline: bool, hidden: bool, layout: bool, alt: ?string, href: string, language: ?string, scope: ?string, columnSpan: int, rowSpan: int, signature: bool}
 *
 * Not an interface for plugins.
 */
final class ElementRoles
{
    public const ATTRIBUTE = 'data-nuevo5-element';

    private const ROLES = [
        'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5', 'h6' => 'H6',
        'p' => 'P', 'ul' => 'L', 'ol' => 'L', 'li' => 'LI', 'blockquote' => 'BlockQuote', 'img' => 'Figure',
        'table' => 'Table', 'tr' => 'TR', 'td' => 'TD', 'th' => 'TH', 'caption' => 'Caption',
    ];

    private const INLINE = [
        'a', 'abbr', 'acronym', 'b', 'bdi', 'bdo', 'big', 'br', 'cite', 'code', 'del', 'dfn', 'em', 'font', 'i', 'img', 'ins', 'kbd',
        'label', 'mark', 'q', 's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'tt', 'u', 'var', 'wbr',
    ];

    /**
     * Boxes of the document templates that every page repeats. Own templates of older versions do not mark the
     * repetition with aria-hidden="true".
     */
    private const RUNNING_IDS = ['head_logo', 'header', 'head_right', 'head_bottom', 'footer'];

    /**
     * @var array<int, Role>
     */
    private array $roles = [];

    public function __construct(DOMDocument $document)
    {
        $number = 0;
        $tables = [];
        foreach ($document->getElementsByTagName('*') as $element) {
            $element->setAttribute(self::ATTRIBUTE, (string) ++$number);
            $this->roles[$number] = self::read($element);
            if (strtolower($element->nodeName) === 'table') {
                $tables[] = $element;
            }
        }
        foreach ($tables as $table) {
            if (self::isLayoutTable($table)) {
                $this->markAsLayout($table);
            }
        }
    }

    public static function number(DOMNode $node): ?int
    {
        return $node instanceof DOMElement && $node->hasAttribute(self::ATTRIBUTE) ? (int) $node->getAttribute(self::ATTRIBUTE) : null;
    }

    /**
     * @return Role
     */
    public function of(DOMElement $element): array
    {
        // Nodes made by the layout, e.g. the missing cell around content of a row
        return $this->roles[self::number($element) ?? 0] ?? self::read($element);
    }

    /**
     * @return Role
     */
    private static function read(DOMElement $element): array
    {
        $tag = strtolower($element->nodeName);
        $aria = strtolower(trim($element->getAttribute('role')));
        $presentation = $aria === 'presentation' || $aria === 'none';
        $role = self::ROLES[$tag] ?? null;
        $alt = null;
        if ($aria === 'heading') {
            $role = 'H' . min(6, max(1, (int) ($element->getAttribute('aria-level') ?: 2)));
        } elseif ($presentation && $tag !== 'table' && $tag !== 'img') {
            $role = null;
        }
        if ($tag === 'img' && $element->hasAttribute('alt')) {
            $alt = trim($element->getAttribute('alt'));
        }
        $href = $tag === 'a' ? $element->getAttribute('href') : '';
        if ($href !== '') {
            $role = 'Link';
        }
        $scope = null;
        if ($role === 'TD' || $role === 'TH') {
            $scope = self::scope($element, $aria);
            $role = $scope === null ? 'TD' : 'TH';
        }
        $id = $element->getAttribute('id');

        return [
            'role' => $role,
            'inline' => \in_array($tag, self::INLINE, true),
            'hidden' => strtolower($element->getAttribute('aria-hidden')) === 'true' || ($tag === 'img' && ($presentation || $alt === '')),
            'layout' => false,
            'alt' => $alt,
            'href' => $href,
            'language' => $tag === 'html' || $tag === 'body' ? null : DocumentLanguage::normalize($element->getAttribute('lang') ?: $element->getAttribute('xml:lang')),
            'scope' => $scope,
            'columnSpan' => max(1, (int) $element->getAttribute('colspan')),
            'rowSpan' => max(1, (int) $element->getAttribute('rowspan')),
            'signature' => \in_array($id, self::RUNNING_IDS, true),
        ];
    }

    /**
     * Direction of a header cell, null for a data cell. Cells of the templates stay <td>, so that the styles of a shop
     * still apply, and get role="columnheader" or role="rowheader".
     */
    private static function scope(DOMElement $cell, string $aria): ?string
    {
        if ($aria === 'columnheader' || $aria === 'rowheader') {
            return $aria === 'rowheader' ? 'Row' : 'Column';
        }
        if (strtolower($cell->nodeName) !== 'th') {
            return null;
        }
        $scope = strtolower($cell->getAttribute('scope'));
        if ($scope !== '') {
            return str_starts_with($scope, 'row') ? 'Row' : 'Column';
        }
        $row = $cell->parentNode;
        if ($row === null || strtolower((string) $row->parentNode?->nodeName) === 'thead') {
            return 'Column';
        }
        $first = true;
        for ($sibling = $cell->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
            $first = $first && !$sibling instanceof DOMElement;
        }
        $data = false;
        foreach ($row->childNodes as $sibling) {
            $data = $data || ($sibling instanceof DOMElement && strtolower($sibling->nodeName) === 'td' && !str_ends_with(strtolower($sibling->getAttribute('role')), 'header'));
        }

        return $first && $data ? 'Row' : 'Column';
    }

    /**
     * A table with one row or one column and without header cells only arranges its content, e.g. the footer.
     */
    private static function isLayoutTable(DOMElement $table): bool
    {
        $role = strtolower(trim($table->getAttribute('role')));
        if ($role !== '') {
            return $role === 'presentation' || $role === 'none';
        }
        $rows = $columns = 0;
        foreach (self::cells($table) as $cells) {
            $rows += $cells === [] ? 0 : 1;
            $columns = max($columns, \count($cells));
            foreach ($cells as $cell) {
                if (self::read($cell)['role'] === 'TH') {
                    return false;
                }
            }
        }

        return $rows <= 1 || $columns <= 1;
    }

    private function markAsLayout(DOMElement $table): void
    {
        $elements = [$table];
        foreach (self::rows($table) as $row) {
            $elements[] = $row;
        }
        foreach (self::cells($table) as $cells) {
            array_push($elements, ...$cells);
        }
        foreach ($elements as $element) {
            $number = (int) self::number($element);
            if (isset($this->roles[$number])) {
                $this->roles[$number]['role'] = null;
                $this->roles[$number]['layout'] = true;
            }
        }
    }

    /**
     * @return list<list<DOMElement>>
     */
    private static function cells(DOMElement $table): array
    {
        $result = [];
        foreach (self::rows($table) as $row) {
            $cells = [];
            foreach ($row->childNodes as $cell) {
                if ($cell instanceof DOMElement && \in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                    $cells[] = $cell;
                }
            }
            $result[] = $cells;
        }

        return $result;
    }

    /**
     * Rows of this table without those of tables inside its cells
     *
     * @return list<DOMElement>
     */
    private static function rows(DOMElement $table): array
    {
        $rows = [];
        foreach ($table->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if ($tag === 'tr') {
                $rows[] = $child;
            } elseif (\in_array($tag, ['thead', 'tbody', 'tfoot'], true)) {
                array_push($rows, ...self::rows($child));
            }
        }

        return $rows;
    }
}
