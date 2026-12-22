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

namespace Nuevo5\AdminApi\Settings;

use LogicException;
use Nuevo5\AdminApi\Security\RegisteredRights;

/**
 * Entry of the settings tree that a module or a plugin adds with a SettingsPageProvider.
 *
 * With the name of an existing form (s_core_config_forms.name, e.g. "Tax") it adds search words, a better description
 * and the rights to that entry; any other name adds an entry of its own. Which page of the new backend opens is
 * declared by the module in module.ts (settingsPages).
 *
 * @phpstan-import-type Rights from RegisteredRights
 */
final class SettingsPage
{
    private const NAME = '/^[A-Za-z][A-Za-z0-9_-]{0,99}$/D';

    /**
     * @param string                          $name        form name or own name, unique among all pages
     * @param array{de: string, en: string}   $label
     * @param array{de: string, en: string}   $description one sentence in plain language
     * @param string                          $group       name of the main form, e.g. "Base", "Core", "Product", "Frontend", "Other"
     * @param array{de?: string, en?: string} $keywords    more words the search finds
     * @param Rights|null                     $rights      any of these opens the page; null: everybody who may read the settings
     */
    public function __construct(
        public readonly string $name,
        public readonly array $label,
        public readonly array $description,
        public readonly string $group = 'Other',
        public readonly array $keywords = [],
        public readonly ?array $rights = null,
    ) {
        if (preg_match(self::NAME, $name) !== 1) {
            throw new LogicException(sprintf('The name "%s" of a settings page must be letters, digits, hyphens and underscores.', $name));
        }
        RegisteredRights::validate(sprintf('The settings page "%s"', $name), $rights, true);
    }
}
