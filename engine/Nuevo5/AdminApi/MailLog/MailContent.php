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

namespace Nuevo5\AdminApi\MailLog;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Shows a stored mail without what could be misused (docs/backend/mail-log.md): no scripts, forms or frames, links are
 * text only, and secrets in addresses (reset a password, confirm a newsletter) are replaced by dots. Whoever may read
 * the log could otherwise take over accounts.
 *
 * @phpstan-type MailLink array{text: string, url: string, secret: bool}
 */
final class MailContent
{
    public const MASK = '•••';

    private const MAX_LINKS = 100;

    private const MAX_LINK_TEXT = 100;

    private const URL = '~(?:https?://|www\.)[^\s<>"\'()]+~i';

    /**
     * Names in front of a secret, in the query ("?hash=…") or in the path of the shop ("/hash/…").
     */
    private const SECRET_NAMES = 'hash|token|sConfirmation|sNotificationConfirmation|confirmation|key|secret|signature|sig|password|passwort|otp|session|sessionId|sCoreId';

    private const REMOVED_ELEMENTS = ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'base', 'link', 'noscript', 'template'];

    private const REMOVED_ATTRIBUTES = ['href', 'xlink:href', 'action', 'formaction', 'ping', 'srcdoc', 'data'];

    /**
     * Addresses of pictures and styles: changed ones would no longer be found.
     */
    private const KEPT_ATTRIBUTES = ['src', 'srcset', 'background', 'style', 'class', 'id'];

    /**
     * The mail for display.
     */
    public static function html(string $html): string
    {
        $document = self::document($html);
        if ($document === null) {
            return '';
        }
        $xpath = new DOMXPath($document);
        foreach (self::REMOVED_ELEMENTS as $name) {
            self::remove($document->getElementsByTagName($name));
        }
        // Forwarding and character sets: the text is UTF-8. Comments may hold the same links for other mail programs.
        self::remove($xpath->query('//meta[@http-equiv or @charset] | //comment()') ?: []);
        foreach ($xpath->query('//*') ?: [] as $element) {
            if ($element instanceof DOMElement) {
                self::cleanAttributes($element);
            }
        }
        foreach ($xpath->query('//text()[not(parent::style)]') ?: [] as $node) {
            $masked = self::text((string) $node->nodeValue);
            if ($masked !== $node->nodeValue) {
                $node->nodeValue = $masked;
            }
        }

        // As a node: the whole document would be written with an entity for every special character
        $document->encoding = 'UTF-8';
        $body = $document->documentElement !== null ? (string) $document->saveHTML($document->documentElement) : '';
        // Browsers lay out a mail without its doctype differently
        $doctype = preg_match('/^\s*(<!doctype\s[^<>]*>)/i', $html, $match) === 1 ? $match[1] . "\n" : '';

        return mb_scrub($doctype . $body, 'UTF-8');
    }

    /**
     * Text with masked secrets in its addresses.
     */
    public static function text(string $text): string
    {
        return (string) preg_replace_callback(self::URL, static fn (array $match): string => self::maskUrl($match[0]), $text);
    }

    /**
     * Where the links of the mail lead. The address is masked; "secret" marks links that work like a password.
     *
     * @return list<MailLink>
     */
    public static function links(?string $html, ?string $text): array
    {
        $links = [];
        $document = self::document((string) $html);
        if ($document !== null) {
            foreach ($document->getElementsByTagName('a') as $anchor) {
                $url = trim($anchor->getAttribute('href'));
                if (preg_match('~^(?:https?:)?//~i', $url) === 1) {
                    $links[$url] ??= trim((string) preg_replace('/\s+/u', ' ', $anchor->textContent));
                }
            }
        }
        if ($links === [] && preg_match_all(self::URL, (string) $text, $matches) > 0) {
            $links = array_fill_keys($matches[0], '');
        }
        $result = [];
        foreach (\array_slice($links, 0, self::MAX_LINKS, true) as $url => $label) {
            $url = (string) $url;
            $masked = self::maskUrl($url);
            $result[] = [
                'text' => mb_substr(mb_scrub(self::text($label), 'UTF-8'), 0, self::MAX_LINK_TEXT),
                'url' => mb_scrub($masked, 'UTF-8'),
                'secret' => $masked !== $url,
            ];
        }

        return $result;
    }

    /**
     * Whether the mail has a link that works like a password for its recipient, in either part.
     */
    public static function hasSecret(?string $html, ?string $text): bool
    {
        if (self::text((string) $text) !== (string) $text) {
            return true;
        }
        $document = self::document((string) $html);
        if ($document === null) {
            return false;
        }
        foreach ((new DOMXPath($document))->query('//text() | //comment() | //@href | //@action') ?: [] as $node) {
            $value = (string) $node->nodeValue;
            // Also without a host in front
            if (self::text($value) !== $value || ($node->nodeType === \XML_ATTRIBUTE_NODE && self::maskUrl($value) !== $value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Address with dots instead of secrets, e.g. "https://shop.example/account/resetPassword/hash/•••".
     */
    public static function maskUrl(string $url): string
    {
        $named = (string) preg_replace('~([/?&;](?:' . self::SECRET_NAMES . ')[/=])[^/?&#;\s]{6,}~i', '$1' . self::MASK, $url);
        // Also the parts of an address that is a parameter of another one
        $parts = preg_split('~([/?&=#;:]+|%2F|%3F|%26|%3D|%3A)~i', $named, -1, \PREG_SPLIT_DELIM_CAPTURE);

        return implode('', array_map(static fn (string $part): string => self::isSecret($part) ? self::MASK : $part, $parts ?: []));
    }

    /**
     * Random values: long, with letters and digits and without separators between words. Names of articles and files do
     * not look like this.
     */
    private static function isSecret(string $part): bool
    {
        $part = rtrim($part, '.,!');
        if (preg_match('/^\d+\.\d+\.\d+\.[\w-]{20,}$/', $part) === 1) {
            return true;
        }
        if (preg_match('/^[A-Za-z0-9]{20,}$/', $part) === 1) {
            return preg_match('/[A-Za-z]/', $part) === 1 && preg_match('/\d/', $part) === 1;
        }
        if (preg_match('/^[\w-]{32,}$/', $part) !== 1) {
            return false;
        }
        foreach (preg_split('/[_-]/', $part) ?: [] as $run) {
            if (\strlen($run) >= 8 && preg_match('/[a-z]/', $run) === 1 && preg_match('/[A-Z]/', $run) === 1 && preg_match('/\d/', $run) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function document(string $html): ?DOMDocument
    {
        if (trim($html) === '') {
            return null;
        }
        // The stored text is UTF-8, whatever character set the template names; the parser would believe the template
        $html = (string) preg_replace('/<meta\b[^>]*\bcharset\b[^>]*>/i', '', mb_scrub($html, 'UTF-8'));
        $document = new DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html, \LIBXML_NONET | \LIBXML_COMPACT | \LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);
        if (!$loaded) {
            return null;
        }
        self::remove((new DOMXPath($document))->query('/processing-instruction()') ?: []);

        return $document;
    }

    /**
     * @param iterable<mixed> $nodes
     */
    private static function remove(iterable $nodes): void
    {
        foreach (iterator_to_array($nodes, false) as $node) {
            if ($node instanceof DOMNode) {
                $node->parentNode?->removeChild($node);
            }
        }
    }

    private static function cleanAttributes(DOMElement $element): void
    {
        $names = [];
        foreach ($element->attributes ?? [] as $attribute) {
            $names[] = $attribute->nodeName;
        }
        foreach ($names as $name) {
            $lower = strtolower($name);
            if (str_starts_with($lower, 'on') || \in_array($lower, self::REMOVED_ATTRIBUTES, true)) {
                $element->removeAttribute($name);
            } elseif (!\in_array($lower, self::KEPT_ATTRIBUTES, true)) {
                $value = $element->getAttribute($name);
                $masked = self::text($value);
                if ($masked !== $value) {
                    $element->setAttribute($name, $masked);
                }
            }
        }
    }
}
