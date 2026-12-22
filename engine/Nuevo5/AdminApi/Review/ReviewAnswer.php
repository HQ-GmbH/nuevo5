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

namespace Nuevo5\AdminApi\Review;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Checks the shop's answer to a review. The shop shows it as HTML, so only simple formatting is accepted: anything else
 * is refused instead of silently removed.
 */
final class ReviewAnswer
{
    private const ELEMENTS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'a', 'h2', 'h3', 'h4'];

    private const LINK_ATTRIBUTES = ['href', 'target', 'rel', 'title'];

    /**
     * True if the answer has only allowed elements and links.
     */
    public static function isAllowed(string $html): bool
    {
        if (!str_contains($html, '<')) {
            return true;
        }
        // Comments, doctypes and the like, which a parser would move out of the text
        if (preg_match('/<[!?]/', $html) === 1) {
            return false;
        }
        // By name and not only in the parsed tree: the parser drops closing tags of elements around the answer
        preg_match_all('~</?([a-z][^\s/>]*)~i', $html, $tags);
        if (array_diff(array_map(strtolower(...), $tags[1]), self::ELEMENTS) !== []) {
            return false;
        }
        $document = new DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8"><html><body><div>' . $html . '</div></body></html>', \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);
        $body = $loaded ? $document->getElementsByTagName('body')->item(0) : null;
        // A closing tag too many would end the wrapper: then there is more than one element
        if ($document->getElementsByTagName('head')->length > 0 || $body === null || $body->childNodes->length !== 1 || $body->firstChild === null) {
            return false;
        }

        return self::childrenAllowed($body->firstChild);
    }

    /**
     * Null for an answer without any text, e.g. the empty paragraph of an editor.
     */
    public static function normalize(string $html): ?string
    {
        $text = html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return trim(str_replace("\u{A0}", ' ', $text)) === '' ? null : trim($html);
    }

    private static function childrenAllowed(DOMNode $parent): bool
    {
        foreach ($parent->childNodes as $node) {
            if ($node->nodeType === \XML_TEXT_NODE) {
                continue;
            }
            if (!$node instanceof DOMElement || !\in_array($node->nodeName, self::ELEMENTS, true) || !self::attributesAllowed($node) || !self::childrenAllowed($node)) {
                return false;
            }
        }

        return true;
    }

    private static function attributesAllowed(DOMElement $element): bool
    {
        foreach ($element->attributes ?? [] as $attribute) {
            $name = $attribute->nodeName;
            $value = trim((string) $attribute->nodeValue);
            if ($element->nodeName === 'a' && \in_array($name, self::LINK_ATTRIBUTES, true)) {
                if ($name === 'href' && !self::isAddress($value)) {
                    return false;
                }
                continue;
            }
            if ($name !== 'style' || preg_match('/^text-align:\s*(?:left|center|right|justify);?$/i', $value) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Web page, mail address, phone number or a path of the shop.
     */
    private static function isAddress(string $value): bool
    {
        return preg_match('/[\x00-\x20]/', $value) !== 1
            && (preg_match('~^(?:https?://|mailto:|tel:|/|#|\?)~i', $value) === 1 || preg_match('~^[^:]*$~', $value) === 1);
    }
}
