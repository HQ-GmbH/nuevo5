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

use Doctrine\DBAL\Connection;

/**
 * Names under which the configuration of the shop returns secret settings (SecretSetting): "name" and "form::name",
 * written as Shopware_Components_Config compares them.
 */
class SecretSettingNames
{
    /**
     * @var array<string, bool>|null
     */
    private ?array $names = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function contains(string $name): bool
    {
        return ($this->names ??= $this->read())[self::normalize($name)] ?? false;
    }

    /**
     * Same rule as Shopware_Components_Config::formatName()
     */
    public static function normalize(string $name): string
    {
        if (preg_match('/^s[A-Z]/', $name) === 1) {
            $name = substr($name, 1);
        }

        return str_replace('_', '', strtolower($name));
    }

    /**
     * @return array<string, bool>
     */
    private function read(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.name, e.type, e.options, f.name AS form, f.plugin_id
             FROM s_core_config_elements e
             LEFT JOIN s_core_config_forms f ON f.id = e.form_id
             ORDER BY f.plugin_id DESC'
        );
        $names = [];
        foreach ($rows as $row) {
            $options = \is_string($row['options']) && $row['options'] !== '' ? @unserialize($row['options'], ['allowed_classes' => false]) : [];
            $secret = SecretSetting::isSecret((string) $row['type'], \is_array($options) ? $options : []);
            $name = str_replace('_', '', strtolower((string) $row['name']));
            // Without the form, a setting of the shop comes before one of a plugin with the same name
            $names[$name] = $row['plugin_id'] === null ? $secret : ($names[$name] ?? false) || $secret;
            $names[str_replace('_', '', strtolower((string) $row['form'])) . '::' . $name] = $secret;
        }

        return $names;
    }
}
