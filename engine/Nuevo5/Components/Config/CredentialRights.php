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

namespace Nuevo5\Components\Config;

use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\Components\Config\Secret\PluginManifests;

/**
 * Who may change the credentials of a plugin. The plugin states it in its extension.json ("credentialRights" and
 * "credentialSettings", docs/plugins/sicherheit.md), and the shop asks on every way a user can save settings, also
 * while the plugin is switched off. Without the statement, the right to change settings is enough.
 */
final class CredentialRights
{
    public function __construct(private readonly PluginManifests $manifests)
    {
    }

    /**
     * Roles with full access may always do it, also if the right does not exist (yet).
     *
     * @param string|null  $plugin  plugin the form belongs to
     * @param array<mixed> $options options of the element
     */
    public function mayChange(AdminApiContext $context, ?string $plugin, string $element, string $type, array $options): bool
    {
        $manifest = $plugin === null || $plugin === '' ? null : $this->manifests->of($plugin);
        if ($manifest === null || $manifest->credentialRights === null
            || (!SecretSetting::isSecret($type, $options) && !\in_array($element, $manifest->credentialSettings, true))
        ) {
            return true;
        }

        return (bool) $context->getRole()?->getAdmin() || RegisteredRights::isAllowed($context, $manifest->credentialRights);
    }

    /**
     * Settings of a form the user may not change.
     *
     * @param list<array{name: string, type: string, options: array<string, mixed>, ...}> $elements
     *
     * @return array<string, true> by name
     */
    public function denied(AdminApiContext $context, ?string $plugin, array $elements): array
    {
        $denied = [];
        foreach ($elements as $element) {
            if (!$this->mayChange($context, $plugin, $element['name'], $element['type'], $element['options'])) {
                $denied[$element['name']] = true;
            }
        }

        return $denied;
    }
}
