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

namespace Nuevo5\PluginSdk\Internal;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Nuevo5\PluginSdk\Tags;

/**
 * Looks through the services.xml of a plugin and its imports, without running or loading any code.
 *
 * <prototype> and <instanceof> make Symfony load the classes while it reads the file. If such a class no longer fits the
 * SDK, every request of the shop ends with a fatal error, and {@see OutdatedPluginPass} comes too late. So services with a
 * tag of the SDK have to be registered one by one, with the tag at the service.
 */
final class ServiceFiles
{
    private const FILE = 'Resources/services.xml';

    /**
     * @param list<string> $tagged  classes of services with a tag of the SDK
     * @param list<string> $fatal   places that would stop the shop with an outdated plugin
     * @param list<string> $risky   prototypes that may load tagged classes as well
     * @param list<string> $untyped classes of usage providers whose tag does not name the type of record
     * @param bool         $stores  whether a service names encrypted values of the plugin
     */
    private function __construct(
        public readonly array $tagged,
        public readonly array $fatal,
        public readonly array $risky,
        public readonly array $untyped,
        public readonly bool $stores,
    ) {
    }

    public static function read(string $pluginDirectory): self
    {
        $tagged = $fatal = $prototypes = $untyped = [];
        $stores = false;
        $open = [$pluginDirectory . '/' . self::FILE];
        $seen = [];
        while ($open !== []) {
            $file = array_shift($open);
            $path = realpath($file);
            if ($path === false || isset($seen[$path]) || !is_file($path)) {
                continue;
            }
            $seen[$path] = true;
            $document = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $xml = (string) file_get_contents($path);
            $loaded = $xml !== '' && $document->loadXML($xml, \LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            if (!$loaded) {
                // The trial start names the mistake
                continue;
            }
            $name = self::relative($path, $pluginDirectory);
            foreach (self::elements($document, '//*[local-name()="import"]') as $import) {
                $resource = \dirname($path) . '/' . $import->getAttribute('resource');
                array_push($open, ...(strpbrk($resource, '*?{') !== false ? glob($resource, \GLOB_BRACE) ?: [] : [$resource]));
            }
            foreach (['defaults', 'instanceof', 'prototype', 'service'] as $kind) {
                foreach (self::elements($document, '//*[local-name()="' . $kind . '"]') as $element) {
                    $hasTag = self::hasTag($element);
                    if ($kind === 'service') {
                        $class = ltrim($element->getAttribute('class') ?: $element->getAttribute('id'), '\\');
                        if ($hasTag) {
                            $tagged[] = $class;
                        }
                        $stores = $stores || self::hasTag($element, [Tags::SECRET_STORE]);
                        if (self::hasTag($element, [Tags::USAGE_PROVIDER], true)) {
                            $untyped[] = $class;
                        }
                    } elseif ($kind === 'prototype' && !$hasTag) {
                        $prototypes[] = [$name, $element];
                    } elseif ($hasTag) {
                        $fatal[] = \sprintf('%s: <%s%s>', $name, $kind, match ($kind) {
                            'prototype' => ' namespace="' . $element->getAttribute('namespace') . '"',
                            'instanceof' => ' id="' . $element->getAttribute('id') . '"',
                            default => '',
                        });
                    }
                }
            }
        }

        $risky = [];
        foreach ($prototypes as [$name, $element]) {
            $namespace = ltrim($element->getAttribute('namespace'), '\\');
            if ($namespace !== '' && !self::excludes($element) && array_filter($tagged, static fn (string $class): bool => str_starts_with($class, $namespace)) !== []) {
                $risky[] = \sprintf('%s: <prototype namespace="%s">', $name, $namespace);
            }
        }

        return new self(array_values(array_unique($tagged)), $fatal, $risky, $untyped, $stores);
    }

    /**
     * @param list<string> $tags
     * @param bool         $untyped only tags without a type of record
     */
    private static function hasTag(DOMElement $element, array $tags = Tags::ALL, bool $untyped = false): bool
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'tag' && \in_array($child->getAttribute('name') ?: trim($child->textContent), $tags, true)
                && (!$untyped || ($child->getAttribute('record-type') === '' && $child->getAttribute('record_type') === ''))
            ) {
                return true;
            }
        }

        return false;
    }

    private static function excludes(DOMElement $prototype): bool
    {
        if ($prototype->getAttribute('exclude') !== '') {
            return true;
        }
        foreach ($prototype->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'exclude') {
                return true;
            }
        }

        return false;
    }

    private static function relative(string $path, string $pluginDirectory): string
    {
        $directory = realpath($pluginDirectory) . '/';

        return str_starts_with($path, $directory) ? substr($path, \strlen($directory)) : basename($path);
    }

    /**
     * @return iterable<DOMElement>
     */
    private static function elements(DOMDocument $document, string $query): iterable
    {
        foreach ((new DOMXPath($document))->query($query) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                yield $node;
            }
        }
    }
}
