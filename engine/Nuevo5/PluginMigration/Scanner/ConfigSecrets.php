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
use DOMXPath;
use Nuevo5\Components\Config\SecretSetting;

/**
 * Settings in the config.xml of a plugin that look like access data: those that the backend shows in plain text, and
 * secret ones that the shop does not encrypt, because the extension.json does not ask for it ("encryptSettings").
 */
final class ConfigSecrets
{
    /**
     * Names of access data: apiKey, client_secret, accessToken, password, privateKey …
     */
    private const NAME = '/(?:pass(?:word|wort|phrase)|kennwort|(?:api|private|access|secret|signature|encryption|public|portal|license)[_-]?key|secret|(?:access|auth|bearer|refresh|api)[_-]?token)$/i';

    /**
     * Names that only look like it, e.g. a public key
     */
    private const NO_SECRET = '/public[_-]?key$/i';

    /**
     * @param string|null $manifest content of Resources/admin/extension.json
     *
     * @return array{plain: list<array{line: int, name: string}>, unencrypted: list<array{line: int, name: string}>}
     */
    public static function find(string $configXml, ?string $manifest): array
    {
        $found = ['plain' => [], 'unencrypted' => []];
        if (trim($configXml) === '' || preg_match('/<!DOCTYPE/i', $configXml) === 1) {
            return $found;
        }
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->loadXML($configXml, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return $found;
        }
        $data = $manifest === null ? null : json_decode($manifest, true);
        $isEncrypted = \is_array($data) && ($data['encryptSettings'] ?? false) === true;
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//elements/element') ?: [] as $element) {
            if (!$element instanceof DOMElement) {
                continue;
            }
            $name = trim((string) $xpath->evaluate('string(name)', $element));
            $type = $element->getAttribute('type');
            $options = ['secret' => trim((string) $xpath->evaluate('string(options/secret)', $element)), 'inputType' => trim((string) $xpath->evaluate('string(options/inputType)', $element))];
            if (SecretSetting::isSecret($type, $options)) {
                if (!$isEncrypted) {
                    $found['unencrypted'][] = ['line' => max(1, $element->getLineNo()), 'name' => $name];
                }
            } elseif (\in_array(strtolower($type), ['', 'text', 'textarea'], true) && preg_match(self::NAME, $name) === 1 && preg_match(self::NO_SECRET, $name) !== 1) {
                $found['plain'][] = ['line' => max(1, $element->getLineNo()), 'name' => $name];
            }
        }

        return $found;
    }
}
