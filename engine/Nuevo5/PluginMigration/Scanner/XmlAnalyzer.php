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

namespace Nuevo5\PluginMigration\Scanner;

use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Applies the XML matchers (root element and XPath) to XML files. Documents with a DOCTYPE are not loaded (no entity
 * expansion, no network access).
 */
final class XmlAnalyzer
{
    /**
     * @param list<array{rule: string, matcher: array<string, mixed>}> $matchers
     * @param (Closure(string): bool)|null                             $classExists null: "missingClass" matchers find nothing
     */
    public function __construct(private readonly array $matchers, private readonly ?Closure $classExists = null)
    {
    }

    /**
     * @return list<array{rule: string, line: int, subject: ?string}>
     */
    public function analyze(string $content): array
    {
        if ($this->matchers === [] || trim($content) === '' || preg_match('/<!DOCTYPE/i', $content)) {
            return [];
        }
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->loadXML($content, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || !$document->documentElement instanceof DOMElement) {
            return [];
        }
        $root = $document->documentElement->localName;
        $xpath = new DOMXPath($document);
        $hits = [];
        foreach ($this->matchers as $entry) {
            if (isset($entry['matcher']['root']) && $entry['matcher']['root'] !== $root) {
                continue;
            }
            $nodes = $xpath->query((string) $entry['matcher']['xpath']);
            if ($nodes === false) {
                continue;
            }
            foreach ($nodes as $node) {
                if (!$node instanceof DOMNode) {
                    continue;
                }
                $line = max(1, $node->getLineNo());
                $subject = $node instanceof DOMElement && $node->hasAttribute('id') ? $node->getAttribute('id') : null;
                if (isset($entry['matcher']['ids']) && !\in_array($subject, (array) $entry['matcher']['ids'], true)) {
                    continue;
                }
                if (isset($entry['matcher']['missingClass'])) {
                    $subject = $node instanceof DOMElement ? ltrim($node->getAttribute($entry['matcher']['missingClass']), '\\') : '';
                    if (!$this->isMissing($subject, (array) $entry['matcher']['prefixes'])) {
                        continue;
                    }
                }
                $hits[$entry['rule'] . ':' . $line] = ['rule' => $entry['rule'], 'line' => $line, 'subject' => $subject];
            }
        }

        return array_values($hits);
    }

    /**
     * @param array<mixed> $prefixes only classes of these libraries; a class of the plugin itself is not judged here
     */
    private function isMissing(string $class, array $prefixes): bool
    {
        if ($this->classExists === null || preg_match('/^[A-Za-z_][\\w\\\\]*$/', $class) !== 1) {
            return false;
        }
        foreach ($prefixes as $prefix) {
            if (str_starts_with($class, (string) $prefix)) {
                return !($this->classExists)($class);
            }
        }

        return false;
    }
}
