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

namespace Nuevo5\PluginMigration\Plugin;

use DOMDocument;
use DOMElement;
use Nuevo5\PluginMigration\Support\UmstiegsCheckLibrary;

/**
 * Finds the root directory of a plugin and reads its metadata. Only reads files; never includes plugin code.
 */
final class PluginInfoReader
{
    public const LICENSE_FILES = ['LICENSE', 'LICENSE.txt', 'LICENSE.md', 'LICENCE', 'LICENCE.txt', 'COPYING', 'COPYING.txt', 'license.txt'];

    /**
     * Every name a licence text usually has, also those the tool does not read, and the directory LICENSES.
     */
    private const LICENSE_FILE_PATTERN = '/^([\w.]+[_-])?(licen[cs]es?|copying|lizenz)([._-].*)?$(?<!\.php)/i';

    private const MAX_METADATA_BYTES = 1048576;

    /**
     * Returns the plugin root below a directory: the directory itself if it contains plugin.xml, plugin.json or
     * Bootstrap.php, otherwise the only subdirectory (e.g. the top folder of a ZIP file or "Frontend/<Name>/" of a
     * legacy plugin), up to four levels deep.
     */
    public static function findRoot(string $directory): string
    {
        $current = rtrim($directory, '/\\');
        for ($depth = 0; $depth < 4; ++$depth) {
            foreach (['plugin.xml', 'plugin.json', 'Bootstrap.php'] as $marker) {
                if (is_file($current . '/' . $marker) && !is_link($current . '/' . $marker)) {
                    return $current;
                }
            }
            $entries = array_values(array_filter(
                scandir($current) ?: [],
                static fn (string $entry): bool => $entry !== '.' && $entry !== '..' && $entry !== '__MACOSX' && !str_starts_with($entry, '.')
            ));
            if (\count($entries) !== 1 || !is_dir($current . '/' . $entries[0]) || is_link($current . '/' . $entries[0])) {
                return $current;
            }
            $current .= '/' . $entries[0];
        }

        return $current;
    }

    /**
     * Technical name of the plugin: the class of its main file "<Name>.php" (namespace <Name>, class <Name>), as the plugin
     * manager needs it as folder name; otherwise the name of the folder. ZIP files of a Git host often have a top folder
     * such as "<Name>-master".
     */
    public static function pluginName(string $root): string
    {
        $folder = basename($root);
        if (!is_file($root . '/plugin.xml') || is_file($root . '/' . $folder . '.php')) {
            return $folder;
        }
        $names = [];
        foreach (scandir($root) ?: [] as $file) {
            if (!preg_match('/^([A-Z][A-Za-z0-9_]*)\.php$/', $file, $match)) {
                continue;
            }
            $code = (string) self::readFile($root . '/' . $file);
            if (preg_match('/^\s*namespace\s+' . $match[1] . '\s*[;{]/m', $code) && preg_match('/^\s*(?:final\s+)?class\s+' . $match[1] . '\s+extends\s/m', $code)) {
                $names[] = $match[1];
            }
        }

        return \count($names) === 1 ? $names[0] : $folder;
    }

    public function read(string $root): PluginInfo
    {
        $name = self::pluginName($root);
        $format = PluginInfo::FORMAT_UNKNOWN;
        $meta = null;
        $licenses = [];

        $pluginXml = self::readFile($root . '/plugin.xml');
        $pluginJson = self::readFile($root . '/plugin.json');
        if ($pluginXml !== null) {
            $format = PluginInfo::FORMAT_PLUGIN_XML;
            $meta = UmstiegsCheckLibrary::parsePluginXml($pluginXml);
            $license = self::pluginXmlLicense($pluginXml);
            if ($license !== null) {
                $licenses['plugin.xml'] = $license;
            }
        } elseif ($pluginJson !== null || is_file($root . '/Bootstrap.php')) {
            $format = PluginInfo::FORMAT_LEGACY;
            if ($pluginJson !== null) {
                $meta = UmstiegsCheckLibrary::parsePluginJson($pluginJson);
                $data = json_decode($pluginJson, true);
                if (\is_array($data) && isset($data['license']) && \is_string($data['license']) && trim($data['license']) !== '') {
                    $licenses['plugin.json'] = trim($data['license']);
                }
            }
        }

        $composer = self::readFile($root . '/composer.json');
        if ($composer !== null) {
            $data = json_decode($composer, true);
            $license = \is_array($data) ? ($data['license'] ?? null) : null;
            if (\is_string($license) && trim($license) !== '') {
                $licenses['composer.json'] = trim($license);
            } elseif (\is_array($license) && $license !== []) {
                // An array in composer.json means "one of these licences" (disjunctive).
                $licenses['composer.json'] = implode(' OR ', array_map('strval', $license));
            }
        }

        foreach (self::LICENSE_FILES as $file) {
            $text = self::readFile($root . '/' . $file);
            if ($text === null) {
                continue;
            }
            $licenses[$file] = LicenseClassifier::fromLicenseText($text) ?? 'unbekannt';
            break;
        }

        $openSource = $licenses !== [];
        foreach ($licenses as $statement) {
            if (!LicenseClassifier::isOpenSource($statement)) {
                $openSource = false;
            }
        }

        return new PluginInfo(
            $name,
            $format,
            $meta['version'] ?? null,
            $meta['label'] ?? null,
            $meta['author'] ?? null,
            $licenses,
            $openSource,
            self::hasLicenseFile($root)
        );
    }

    private static function hasLicenseFile(string $root): bool
    {
        foreach (scandir($root) ?: [] as $entry) {
            if (preg_match(self::LICENSE_FILE_PATTERN, $entry) && !is_link($root . '/' . $entry) && (is_file($root . '/' . $entry) || strcasecmp($entry, 'LICENSES') === 0)) {
                return true;
            }
        }

        return false;
    }

    private static function readFile(string $path): ?string
    {
        if (!is_file($path) || is_link($path) || (int) filesize($path) > self::MAX_METADATA_BYTES) {
            return null;
        }
        $content = file_get_contents($path);

        return $content === false ? null : $content;
    }

    private static function pluginXmlLicense(string $xml): ?string
    {
        if ($xml === '' || preg_match('/<!DOCTYPE/i', $xml)) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->loadXML($xml, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || !$document->documentElement instanceof DOMElement) {
            return null;
        }
        foreach ($document->documentElement->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'license' && trim($child->textContent) !== '') {
                return trim($child->textContent);
            }
        }

        return null;
    }
}
