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

namespace Nuevo5\AdminApi\GlobalSearch;

use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Settings\SettingsForms;

/**
 * Areas of the settings, with the same search as their overview (GET /v1/settings/forms): an area is found by its name and
 * by its fields.
 */
final class SettingsSearch implements SearchProvider
{
    /**
     * Fields named with an area
     */
    private const MAX_FIELDS = 3;

    public function __construct(private readonly SettingsForms $forms)
    {
    }

    public function name(): string
    {
        return 'settings';
    }

    public function rights(): array
    {
        return [['config', 'read']];
    }

    /**
     * @return list<array{name: string, label: string, group: string, kind: string, plugin: string|null, fields: list<array{name: string, label: string}>}>
     */
    public function search(string $term, int $limit, AdminApiContext $context, string $language): array
    {
        $found = [];
        foreach ($this->forms->tree($language === 'de' ? 'de_DE' : 'en_GB', $context, $term) as $group) {
            foreach ($group['items'] as $item) {
                $found[] = [
                    'name' => $item['name'],
                    'label' => $item['label'],
                    'group' => $group['label'],
                    'kind' => $item['kind'],
                    'plugin' => $item['plugin'],
                    'fields' => \array_slice($item['matches'], 0, self::MAX_FIELDS),
                ];
            }
        }
        // Areas named like the search text first; usort() keeps the order of the others
        $named = static fn (array $hit): int => mb_stripos($hit['label'], $term) !== false ? 0 : 1;
        usort($found, static fn (array $a, array $b): int => $named($a) <=> $named($b));

        return \array_slice($found, 0, $limit);
    }
}
