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

use DOMDocument;
use DOMElement;

/**
 * Services that a plugin defines in its XML files (root element "container"), as far as other files depend on them.
 */
final class ServiceDefinitions
{
    /**
     * @param array<string, int> $private services that are not public: line by service ID
     * @param list<string>       $values  services that are no objects, e.g. the configuration of the plugin
     */
    private function __construct(public readonly array $private, public readonly array $values)
    {
    }

    public static function fromXml(string $content): self
    {
        if (!str_contains($content, '<container') || preg_match('/<!DOCTYPE/i', $content)) {
            return new self([], []);
        }
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->loadXML($content, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || $document->documentElement?->localName !== 'container') {
            return new self([], []);
        }

        $publicByDefault = false;
        $private = [];
        $values = [];
        foreach ($document->getElementsByTagNameNS('*', 'defaults') as $defaults) {
            $publicByDefault = $defaults->getAttribute('public') === 'true';
        }
        foreach ($document->getElementsByTagNameNS('*', 'service') as $service) {
            $id = $service->getAttribute('id');
            if ($id === '') {
                continue;
            }
            // The tag makes the controller service public
            $isController = false;
            foreach ($service->childNodes as $child) {
                if (!$child instanceof DOMElement) {
                    continue;
                }
                if ($child->localName === 'tag' && $child->getAttribute('name') === 'shopware.controller') {
                    $isController = true;
                }
                // The configuration of the plugin: <factory service="shopware.plugin.cached_config_reader" method="getByPluginName"/>
                if ($child->localName === 'factory' && $child->getAttribute('method') === 'getByPluginName') {
                    $values[] = $id;
                }
            }
            $public = $service->hasAttribute('public') ? $service->getAttribute('public') === 'true' : $publicByDefault;
            if (!$public && !$isController) {
                $private[$id] = max(1, $service->getLineNo());
            }
        }

        return new self($private, $values);
    }
}
