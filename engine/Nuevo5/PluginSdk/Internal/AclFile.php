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
use InvalidArgumentException;
use Shopware\Components\Plugin\XmlReader\XmlReaderBase;

/**
 * Reads Resources/acl.xml of a plugin: its rights, their dependencies and their labels.
 *
 * @phpstan-type AclPrivilege array{labels: array<string, string>, requires: string|null}
 * @phpstan-type AclResource array{labels: array<string, string>, privileges: array<string, AclPrivilege>}
 * @phpstan-type AclResources array<string, AclResource>
 */
final class AclFile extends XmlReaderBase
{
    public const PATH = 'Resources/acl.xml';

    protected $xsdFile = __DIR__ . '/../../../Shopware/Components/Plugin/schema/acl.xsd';

    /**
     * Null if the plugin has no such file.
     *
     * @throws InvalidArgumentException if the file is not valid
     *
     * @return AclResources|null
     */
    public static function ofPlugin(string $pluginDirectory): ?array
    {
        $file = $pluginDirectory . '/' . self::PATH;
        if (!is_file($file)) {
            return null;
        }
        try {
            /** @var AclResources $resources */
            $resources = (new self())->read($file);
        } catch (InvalidArgumentException $exception) {
            // Without the paths on the server: libxml names the directory of the shop with every mistake
            $message = preg_replace('# \(in .*? - line (\d+), column \d+\)#', ' (line $1)', str_replace($file, self::PATH, $exception->getMessage()));
            throw new InvalidArgumentException((string) $message, 0, $exception);
        }

        return $resources;
    }

    /**
     * Text in the language of the user, otherwise the English one, otherwise the first.
     *
     * @param array<string, string> $labels   by language, e.g. "de" or "de_DE"
     * @param string                $language e.g. "de_DE"
     */
    public static function label(array $labels, string $language): ?string
    {
        foreach ([$language, substr($language, 0, 2)] as $wanted) {
            foreach ($labels as $key => $label) {
                if (($key === $wanted || substr($key, 0, 2) === $wanted) && $label !== '') {
                    return $label;
                }
            }
        }

        return $labels[self::DEFAULT_LANG] ?? (array_values(array_filter($labels, static fn (string $label): bool => $label !== ''))[0] ?? null);
    }

    /**
     * @return AclResources
     */
    protected function parseFile(DOMDocument $xml): array
    {
        $resources = [];
        foreach ($xml->documentElement !== null ? self::getChildren($xml->documentElement, 'resource') : [] as $element) {
            $name = $element->getAttribute('name');
            if (isset($resources[$name])) {
                throw new InvalidArgumentException(\sprintf('%s names the resource "%s" twice.', self::PATH, $name));
            }
            $resources[$name] = ['labels' => self::labels($element), 'privileges' => self::privileges($element, $name)];
        }

        return $resources;
    }

    /**
     * @return array<string, AclPrivilege>
     */
    private static function privileges(DOMElement $resource, string $name): array
    {
        $privileges = [];
        foreach (self::getChildren($resource, 'privilege') as $element) {
            $privilege = $element->getAttribute('name');
            if (isset($privileges[$privilege])) {
                throw new InvalidArgumentException(\sprintf('%s names the privilege "%s" of "%s" twice.', self::PATH, $privilege, $name));
            }
            $privileges[$privilege] = ['labels' => self::labels($element), 'requires' => $element->getAttribute('requires') ?: null];
        }
        foreach ($privileges as $privilege => ['requires' => $required]) {
            if ($required !== null && ($required === $privilege || !isset($privileges[$required]))) {
                throw new InvalidArgumentException(\sprintf('%s: the privilege "%s" of "%s" requires "%s", which is not another privilege of the same resource.', self::PATH, $privilege, $name, $required));
            }
        }

        return $privileges;
    }

    /**
     * @return array<string, string>
     */
    private static function labels(DOMElement $element): array
    {
        return self::parseTranslatableElement($element, 'label') ?? [];
    }
}
