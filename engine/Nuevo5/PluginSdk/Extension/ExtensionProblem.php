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

namespace Nuevo5\PluginSdk\Extension;

use Nuevo5\PluginSdk\Internal\SdkStatus;
use Nuevo5\PluginSdk\SdkVersion;

/**
 * Why the extension of a plugin is off. The texts never name a path on the server.
 */
final class ExtensionProblem
{
    public const INVALID_MANIFEST = 'invalid_manifest';
    public const PREFIX_TAKEN = 'prefix_taken';
    public const NOT_PUBLIC = 'not_public';
    public const INVALID_FILES = 'invalid_files';
    public const MISSING_RIGHTS = 'missing_rights';

    /**
     * Text by reason, German and English. %s is the detail.
     */
    private const REASONS = [
        'sdk_too_old' => ['Sie braucht die SDK-Version %s, dieser Shop hat ' . self::SDK . '. Aktualisiere nuevo5 oder frage den Hersteller.', 'It needs the SDK version %s, this shop has ' . self::SDK . '. Update nuevo5 or ask the vendor.'],
        'sdk_too_new' => ['Sie wurde für die SDK-Version %s gebaut, dieser Shop hat ' . self::SDK . '. Frage den Hersteller nach einer neuen Version.', 'It was made for the SDK version %s, this shop has ' . self::SDK . '. Ask the vendor for a new version.'],
        'not_json' => ['Die Datei „extension.json“ ist nicht lesbar.', 'The file "extension.json" cannot be read.'],
        'sdk' => ['In „extension.json“ fehlt die SDK-Version, oder sie ist falsch geschrieben (Feld „sdk“).', 'In "extension.json" the SDK version is missing or not written correctly (field "sdk").'],
        'prefix' => ['In „extension.json“ fehlt das Präfix, oder es ist unzulässig (Feld „prefix“).', 'In "extension.json" the prefix is missing or not allowed (field "prefix").'],
        'entry' => ['In „extension.json“ ist der Einstieg keine zulässige Angabe (Feld „entry“).', 'In "extension.json" the entry is not valid (field "entry").'],
        'styles' => ['In „extension.json“ sind die CSS-Dateien keine zulässige Angabe (Feld „styles“, höchstens ' . ExtensionManifest::MAX_STYLES . ').', 'In "extension.json" the CSS files are not valid (field "styles", at most ' . ExtensionManifest::MAX_STYLES . ').'],
        'rights' => ['In „extension.json“ sind die Rechte keine zulässige Angabe (Feld „rights“).', 'In "extension.json" the rights are not valid (field "rights").'],
        'encryptSettings' => ['In „extension.json“ muss das Feld „encryptSettings“ true oder false sein.', 'In "extension.json" the field "encryptSettings" has to be true or false.'],
        'credentialRights' => ['In „extension.json“ sind die Rechte für Zugangsdaten keine zulässige Angabe (Feld „credentialRights“). Bis dahin ändern nur Rollen mit vollem Zugriff die Zugangsdaten.', 'In "extension.json" the rights for credentials are not valid (field "credentialRights"). Until then only roles with full access can change the credentials.'],
        'credentialSettings' => ['In „extension.json“ sind die weiteren Zugangsdaten keine zulässige Angabe (Feld „credentialSettings“, nur zusammen mit „credentialRights“).', 'In "extension.json" the further credentials are not valid (field "credentialSettings", only together with "credentialRights").'],
        'storesSecrets' => ['In „extension.json“ muss das Feld „storesSecrets“ true oder false sein.', 'In "extension.json" the field "storesSecrets" has to be true or false.'],
        'replacedSettings' => ['In „extension.json“ sind die ersetzten Einstellungen keine zulässige Angabe (Feld „replacedSettings“, je Einstellung der Name einer Seite).', 'In "extension.json" the replaced settings are not valid (field "replacedSettings", for each setting the name of a page).'],
        'prefix_taken' => ['Ihr Präfix gehört schon dem Plugin „%s“.', 'Its prefix already belongs to the plugin "%s".'],
        'not_public' => ['Ihre Dateien liegen außerhalb des Shop-Ordners, der Browser kann sie nicht laden.', 'Its files are outside the directory of the shop, the browser cannot load them.'],
        'path' => ['Der Dateiname „%s“ aus „extension.json“ ist nicht zulässig.', 'The file name "%s" in "extension.json" is not allowed.'],
        'missing' => ['Die Datei „%s“ fehlt.', 'The file "%s" is missing.'],
        'link' => ['„%s“ ist eine Verknüpfung, erlaubt sind nur echte Dateien.', '"%s" is a link, only real files are allowed.'],
        'unreadable' => ['„%s“ ist nicht lesbar.', '"%s" cannot be read.'],
        'count' => ['Sie hat mehr als ' . ExtensionFiles::MAX_FILES . ' Dateien.', 'It has more than ' . ExtensionFiles::MAX_FILES . ' files.'],
        'size' => ['Ihre Dateien sind zusammen größer als 5 MB.', 'Its files are larger than 5 MB in total.'],
        'missing_rights' => ['Deine Rolle hat keines der Rechte, die sie braucht: %s.', 'Your role has none of the rights it needs: %s.'],
    ];

    private const SDK = SdkVersion::MAJOR . '.' . SdkVersion::MINOR;

    /**
     * @param SdkStatus::TOO_OLD|SdkStatus::TOO_NEW|self::INVALID_MANIFEST|self::PREFIX_TAKEN|self::NOT_PUBLIC|self::INVALID_FILES|self::MISSING_RIGHTS $status
     * @param key-of<self::REASONS>                                                                                                                     $reason
     */
    public function __construct(
        public readonly string $status,
        public readonly string $reason,
        public readonly string $detail = '',
    ) {
    }

    /**
     * Reason as one or two sentences.
     *
     * @param string $language "de" or "en"
     */
    public function reason(string $language): string
    {
        return \sprintf(self::REASONS[$this->reason][$language === 'de' ? 0 : 1], $this->detail);
    }

    /**
     * Whole sentence for the backend.
     *
     * @param string $language "de" or "en"
     */
    public function message(string $language): string
    {
        return ($language === 'de' ? 'Die Erweiterung ist aus: ' : 'The extension is off: ') . $this->reason($language);
    }
}
