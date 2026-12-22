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

/**
 * Descriptions of the forms of the core (CoreFormTexts) in the language of the user: German for "de_*", English for all
 * other languages.
 */
final class CoreFormExtension implements SettingsFormExtension
{
    /**
     * Keys of a field with a German and an English text
     */
    private const TEXT_KEYS = ['label', 'help', 'confirm'];

    public function describe(string $form, string $language): ?FormDescription
    {
        $texts = CoreFormTexts::forms()[$form] ?? null;
        if ($texts === null) {
            return null;
        }
        $index = str_starts_with($language, 'de') ? 0 : 1;

        $groups = [];
        foreach ($texts['groups'] ?? [] as $name => $group) {
            $groups[] = [
                'name' => (string) $name,
                'label' => (string) $group['label'][$index],
                'help' => isset($group['help']) ? (string) $group['help'][$index] : null,
                'collapsed' => ($group['collapsed'] ?? false) === true,
            ];
        }
        $fields = [];
        foreach ($texts['fields'] ?? [] as $name => $field) {
            foreach (self::TEXT_KEYS as $key) {
                if (\is_array($field[$key] ?? null)) {
                    $field[$key] = $field[$key][$index];
                }
            }
            if (\is_array($field['choices'] ?? null)) {
                $store = [];
                foreach ($field['choices'] as [$value, $label]) {
                    $store[] = [$value, \is_array($label) ? $label[$index] : $label];
                }
                $field['options'] = ['store' => $store, 'translateUsingSnippets' => false];
                unset($field['choices']);
            }
            $fields[(string) $name] = $field;
        }

        return new FormDescription(isset($texts['intro']) ? (string) $texts['intro'][$index] : null, $groups, $fields);
    }
}
