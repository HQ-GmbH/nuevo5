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

/**
 * What the rule engine knows about a plugin from its metadata (plugin.xml, plugin.json, composer.json, licence file).
 */
final class PluginInfo
{
    public const FORMAT_PLUGIN_XML = 'plugin.xml';
    public const FORMAT_LEGACY = 'legacy';
    public const FORMAT_UNKNOWN = 'unknown';

    /**
     * @param array<string, string> $licenses       licence statements by source (plugin.xml, plugin.json, composer.json,
     *                                              licence file name)
     * @param bool                  $hasLicenseFile whether the plugin directory contains a licence text, recognised or not
     */
    public function __construct(
        public readonly string $name,
        public readonly string $format,
        public readonly ?string $version,
        public readonly ?string $label,
        public readonly ?string $author,
        public readonly array $licenses,
        public readonly bool $openSource,
        public readonly bool $hasLicenseFile,
    ) {
    }

    /**
     * True if the plugin has no open-source licence recognised by the tool. Then the operator must confirm that the
     * vendor or licensor agreed in writing to the adaptation (docs/handbuch/plugin-anpassen.md, section 2); an unknown
     * licence does not count as open source.
     */
    public function requiresConsent(): bool
    {
        return !$this->openSource;
    }

    /**
     * Hint for plugins without a licence text: many vendors keep it in their repository only.
     */
    public function licenseFileHint(): ?string
    {
        if ($this->hasLicenseFile) {
            return null;
        }

        return 'Im Plugin-Ordner liegt keine Lizenzdatei (LICENSE, COPYING). '
            . ($this->openSource
                ? 'Die Lizenz steht nur in den Metadaten; lege den Lizenztext des Herstellers bei, wenn du das Plugin weitergibst.'
                : 'Veröffentlicht der Hersteller diese Version in seinem Repository unter einer Open-Source-Lizenz, lege die Lizenzdatei von dort unverändert in den Plugin-Ordner und prüfe erneut.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'format' => $this->format,
            'version' => $this->version,
            'label' => $this->label,
            'author' => $this->author,
            'licenses' => $this->licenses,
            'openSource' => $this->openSource,
            'licenseFile' => $this->hasLicenseFile,
            'requiresConsent' => $this->requiresConsent(),
        ];
    }
}
