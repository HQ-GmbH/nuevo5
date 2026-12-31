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

use InvalidArgumentException;
use LogicException;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\Internal\SdkStatus;

/**
 * Resources/admin/extension.json of a plugin: SDK version, prefix, entry, styles and rights of its extension of the
 * backend. A mistake does not throw: {@see self::$problem} names it.
 *
 * The file is public (the web server delivers it), its format belongs to the plugin SDK (docs/admin-api/plugins.md).
 */
final class ExtensionManifest
{
    public const DIRECTORY = 'Resources/admin';
    public const FILE = 'extension.json';
    public const PREFIX = '/^[a-z][a-z0-9]*(-[a-z0-9]+)+$/D';
    public const MAX_PREFIX = 32;
    public const MAX_STYLES = 5;

    private const FIELDS = ['sdk', 'prefix', 'entry', 'styles', 'rights', 'encryptSettings', 'credentialRights', 'credentialSettings', 'storesSecrets', 'replacedSettings'];

    /**
     * Name of a page as in sdk.pages.add()
     */
    private const PAGE = '/^[a-z0-9-]+$/D';

    private const MAX_BYTES = 65536;

    /**
     * @param list<string>                           $sdk                versions of the SDK the plugin was made for, empty if not given correctly
     * @param list<string>                           $styles
     * @param list<array{0: string, 1: string}>|null $rights             one of them is enough, null: every signed-in user
     * @param list<string>                           $unknown            fields the SDK does not know
     * @param bool                                   $encryptSettings    the shop may encrypt the secret settings of the plugin in the database
     * @param list<array{0: string, 1: string}>|null $credentialRights   one of them is needed to change a secret setting; null: not stated, an empty list: the statement cannot be read, only roles with full access
     * @param list<string>                           $credentialSettings further settings that need the same right, e.g. a public key
     * @param bool                                   $storesSecrets      the plugin keeps encrypted values in tables of its own (Nuevo5\PluginSdk\Secret\SecretStore)
     * @param array<string, string>                  $replacedSettings   elements of config.xml the form of the new backend cannot show, e.g. buttons, and the page of the plugin that does the same
     */
    private function __construct(
        public readonly ?string $prefix,
        public readonly array $sdk,
        public readonly ?string $entry,
        public readonly array $styles,
        public readonly ?array $rights,
        public readonly array $unknown,
        public readonly ?ExtensionProblem $problem,
        public readonly bool $encryptSettings = false,
        public readonly ?array $credentialRights = null,
        public readonly array $credentialSettings = [],
        public readonly bool $storesSecrets = false,
        public readonly array $replacedSettings = [],
    ) {
    }

    /**
     * Null if the plugin has no manifest.
     */
    public static function read(string $pluginDirectory): ?self
    {
        $file = $pluginDirectory . '/' . self::DIRECTORY . '/' . self::FILE;
        if (!is_file($file)) {
            return null;
        }

        return self::parse((string) @file_get_contents($file, false, null, 0, self::MAX_BYTES));
    }

    public static function parse(string $json): self
    {
        $data = json_decode($json, true, 8);
        if (!\is_array($data) || ($data !== [] && array_is_list($data))) {
            // Whether the plugin protects its credentials is not known, so they are protected
            return new self(null, [], null, [], null, [], self::invalid('not_json'), credentialRights: []);
        }
        $problems = [];

        $sdk = $data['sdk'] ?? null;
        $sdk = \is_array($sdk) ? $sdk : [$sdk];
        if (!array_is_list($sdk) || array_filter($sdk, '\is_string') !== $sdk || !self::areVersions($sdk)) {
            $problems[] = 'sdk';
            $sdk = [];
        }
        $prefix = $data['prefix'] ?? null;
        if (!\is_string($prefix) || \strlen($prefix) > self::MAX_PREFIX || preg_match(self::PREFIX, $prefix) !== 1) {
            $problems[] = 'prefix';
            $prefix = null;
        }
        $entry = $data['entry'] ?? null;
        if ($entry !== null && (!\is_string($entry) || $entry === '')) {
            $problems[] = 'entry';
            $entry = null;
        }
        $styles = $data['styles'] ?? [];
        if (!\is_array($styles) || !array_is_list($styles) || \count($styles) > self::MAX_STYLES || array_filter($styles, '\is_string') !== $styles) {
            $problems[] = 'styles';
            $styles = [];
        }
        $rights = $data['rights'] ?? null;
        try {
            if ($rights !== null && (!\is_array($rights) || !array_is_list($rights))) {
                throw new LogicException('No list.');
            }
            RegisteredRights::validate(self::FILE, $rights, true);
        } catch (LogicException) {
            $problems[] = 'rights';
            $rights = null;
        }
        $encryptSettings = $data['encryptSettings'] ?? false;
        if (!\is_bool($encryptSettings)) {
            $problems[] = 'encryptSettings';
            $encryptSettings = false;
        }
        $credentialSettings = $data['credentialSettings'] ?? [];
        if (!\is_array($credentialSettings) || !array_is_list($credentialSettings) || array_filter($credentialSettings, '\is_string') !== $credentialSettings
            || ($credentialSettings !== [] && !isset($data['credentialRights']))
        ) {
            $problems[] = 'credentialSettings';
            $credentialSettings = [];
        }
        $credentialRights = null;
        if (\array_key_exists('credentialRights', $data) || \array_key_exists('credentialSettings', $data)) {
            $credentialRights = $data['credentialRights'] ?? null;
            try {
                if (!\is_array($credentialRights) || !array_is_list($credentialRights)) {
                    throw new LogicException('No list.');
                }
                RegisteredRights::validate(self::FILE, $credentialRights, false);
            } catch (LogicException) {
                $problems[] = 'credentialRights';
                $credentialRights = [];
            }
        }
        $storesSecrets = $data['storesSecrets'] ?? false;
        if (!\is_bool($storesSecrets)) {
            $problems[] = 'storesSecrets';
            // Rather ask once too often before old keys are removed
            $storesSecrets = true;
        }
        $replacedSettings = [];
        $pages = $data['replacedSettings'] ?? [];
        if (!\is_array($pages) || ($pages !== [] && array_is_list($pages))) {
            $problems[] = 'replacedSettings';
            $pages = [];
        }
        foreach ($pages as $setting => $page) {
            if (!\is_string($page) || preg_match(self::PAGE, $page) !== 1) {
                $problems[] = 'replacedSettings';
                break;
            }
            $replacedSettings[(string) $setting] = $page;
        }

        return new self(
            $prefix,
            $sdk,
            $entry,
            $styles,
            $rights,
            array_values(array_map('\strval', array_diff(array_keys($data), self::FIELDS))),
            $problems !== [] ? self::invalid($problems[0]) : self::version($sdk),
            $encryptSettings,
            $credentialRights,
            $credentialSettings,
            $storesSecrets,
            $replacedSettings
        );
    }

    /**
     * Start of the names of routes: the prefix with underscores.
     */
    public static function underscored(string $prefix): string
    {
        return str_replace('-', '_', $prefix);
    }

    /**
     * @param list<string> $versions
     */
    private static function areVersions(array $versions): bool
    {
        try {
            SdkStatus::of($versions);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * @param list<string> $versions
     */
    private static function version(array $versions): ?ExtensionProblem
    {
        $status = SdkStatus::of($versions);

        return $status === SdkStatus::OK ? null : new ExtensionProblem($status, $status, implode(', ', $versions));
    }

    /**
     * @param 'credentialRights'|'credentialSettings'|'encryptSettings'|'entry'|'not_json'|'prefix'|'replacedSettings'|'rights'|'sdk'|'storesSecrets'|'styles' $reason
     */
    private static function invalid(string $reason): ExtensionProblem
    {
        return new ExtensionProblem(ExtensionProblem::INVALID_MANIFEST, $reason);
    }
}
