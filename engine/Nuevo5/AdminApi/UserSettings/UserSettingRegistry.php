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

namespace Nuevo5\AdminApi\UserSettings;

use LogicException;

/**
 * The fixed list of settings a user can store.
 */
final class UserSettingRegistry
{
    /**
     * @var array<string, UserSetting>|null
     */
    private ?array $settings = null;

    /**
     * @param iterable<UserSettingProviderInterface> $providers
     */
    public function __construct(private readonly iterable $providers)
    {
    }

    public function get(string $name): ?UserSetting
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * @return array<string, UserSetting> by name
     */
    public function all(): array
    {
        if ($this->settings === null) {
            $settings = [];
            foreach ($this->providers as $provider) {
                foreach ($provider->getUserSettings() as $setting) {
                    if (isset($settings[$setting->name])) {
                        throw new LogicException(sprintf('User setting "%s" is declared twice.', $setting->name));
                    }
                    $settings[$setting->name] = $setting;
                }
            }
            $this->settings = $settings;
        }

        return $this->settings;
    }
}
