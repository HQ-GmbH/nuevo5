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

namespace Nuevo5\Components\Plugin;

use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * Validates a plugin.xml document against plugin.xsd while still accepting unknown child elements of <plugin>.
 *
 * Shopware 5.7 allowed unknown elements with a trailing <xsd:any> in plugin.xsd. That content model is not
 * deterministic (Unique Particle Attribution); libxml2 2.15 refuses to load the schema, older versions (2.9)
 * accepted it. The schema now lists only the known elements, and this validator removes all other child
 * elements of <plugin> from a copy of the document before validating. The document passed in stays unchanged,
 * so the result is the same with every libxml2 version.
 *
 * Markup in <description> and <changes>, e.g. <br/>, was accepted by Shopware 5.7.20, too, if the element stood
 * out of order (then it fell under the <xsd:any>). The copy contains only the text of these elements; the readers use the text, too, so no markup of the file
 * reaches the output.
 *
 * Usable as callable for Symfony\Component\Config\Util\XmlUtils::loadFile(); libxml errors are collected by
 * the caller (XmlUtils enables internal errors before calling).
 */
class PluginXmlSchemaValidator
{
    /**
     * Child elements of <plugin> declared in plugin.xsd. Every other child element is ignored.
     */
    public const KNOWN_ELEMENTS = [
        'label',
        'version',
        'copyright',
        'license',
        'link',
        'author',
        'description',
        'changelog',
        'requiredPlugins',
        'compatibility',
    ];

    private string $xsdFile;

    public function __construct(?string $xsdFile = null)
    {
        $this->xsdFile = $xsdFile ?? __DIR__ . '/../../../Shopware/Components/Plugin/schema/plugin.xsd';
    }

    public function __invoke(DOMDocument $document): bool
    {
        return $this->validate($document);
    }

    public function validate(DOMDocument $document): bool
    {
        $schemaSource = @file_get_contents($this->xsdFile);
        if (!\is_string($schemaSource) || $schemaSource === '') {
            throw new RuntimeException(sprintf('Unable to read plugin schema "%s"', $this->xsdFile));
        }

        return @self::withoutUnknownElements($document)->schemaValidateSource($schemaSource);
    }

    /**
     * Returns a copy of the document without the unknown child elements of the root element <plugin>.
     * Only direct children are removed; the content of known elements is validated as declared. If the
     * root element is not <plugin> (without namespace), the copy is returned unchanged and the schema
     * reports the error.
     */
    public static function withoutUnknownElements(DOMDocument $document): DOMDocument
    {
        $copy = $document->cloneNode(true);
        if (!$copy instanceof DOMDocument) {
            throw new RuntimeException('Unable to copy the plugin.xml document');
        }

        $root = $copy->documentElement;
        if (!$root instanceof DOMElement || $root->localName !== 'plugin' || $root->namespaceURI !== null) {
            return $copy;
        }

        $unknown = [];
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement && !self::isKnownElement($child)) {
                $unknown[] = $child;
            }
        }

        foreach ($unknown as $child) {
            $root->removeChild($child);
        }
        self::markupToText($root);

        return $copy;
    }

    /**
     * Replaces the content of the elements with free text by their text, if they contain elements. The attributes stay
     * and are validated.
     */
    private static function markupToText(DOMElement $plugin): void
    {
        $texts = [];
        foreach ($plugin->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === 'description') {
                $texts[] = $child;
            }
            if ($child->localName === 'changelog') {
                foreach ($child->childNodes as $changes) {
                    if ($changes instanceof DOMElement && $changes->namespaceURI === null && $changes->localName === 'changes') {
                        $texts[] = $changes;
                    }
                }
            }
        }
        foreach ($texts as $element) {
            if ($element->getElementsByTagName('*')->length > 0) {
                $element->textContent = $element->textContent;
            }
        }
    }

    private static function isKnownElement(DOMElement $element): bool
    {
        return $element->namespaceURI === null && \in_array($element->localName, self::KNOWN_ELEMENTS, true);
    }
}
