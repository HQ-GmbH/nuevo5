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

/**
 * Element of the structure tree of a PDF (ISO 32000-1, 14.7): a role such as "P" or "TD" with its content.
 *
 * Not an interface for plugins.
 */
final class StructureElement
{
    /**
     * Content in reading order: elements, marked content of a page and link annotations of a page
     *
     * @var list<StructureElement|array{page: int, mcid: int}|array{page: int, annotation: int}>
     */
    public array $children = [];

    /**
     * Alternative text of a figure; null: missing
     */
    public ?string $alt = null;

    /**
     * Natural language, if it differs from the document
     */
    public ?string $language = null;

    /**
     * Scope of a header cell: "Column" or "Row"
     */
    public ?string $scope = null;

    public int $columnSpan = 1;

    public int $rowSpan = 1;

    /**
     * Value of ListNumbering of a list
     */
    public ?string $numbering = null;

    /**
     * Position of a figure on its page
     *
     * @var array{float, float, float, float}|null
     */
    public ?array $box = null;

    /**
     * Visible text of headings and links, for the title and the description of the link
     */
    public string $text = '';

    public function __construct(public string $role, public readonly ?self $parent = null)
    {
        if ($parent !== null) {
            $parent->children[] = $this;
        }
    }

    public function isHeading(): bool
    {
        return preg_match('/^H[1-6]$/', $this->role) === 1;
    }

    public function isCell(): bool
    {
        return $this->role === 'TD' || $this->role === 'TH';
    }

    /**
     * @return list<StructureElement>
     */
    public function elements(?string $role = null): array
    {
        $elements = [];
        foreach ($this->children as $child) {
            if ($child instanceof self && ($role === null || $child->role === $role)) {
                $elements[] = $child;
            }
        }

        return $elements;
    }

    /**
     * @return iterable<StructureElement> this element and all below it in reading order
     */
    public function all(): iterable
    {
        yield $this;
        foreach ($this->children as $child) {
            if ($child instanceof self) {
                yield from $child->all();
            }
        }
    }

    /**
     * Collects the text for the headings and links it belongs to.
     */
    public function addText(string $text): void
    {
        for ($element = $this; $element !== null; $element = $element->parent) {
            if ($element->role === 'Link' || $element->isHeading()) {
                $element->text .= $text;
            }
        }
    }
}
