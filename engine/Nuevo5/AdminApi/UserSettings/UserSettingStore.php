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

use Doctrine\DBAL\Connection;

/**
 * Settings of the backend users in s_core_auth_config. The Ext JS backend writes to the same table without any check
 * (Shopware_Controllers_Backend_UserConfig), so a stored value counts only if it matches the schema.
 */
class UserSettingStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null null: nothing stored, or nothing valid
     */
    public function read(int $userId, UserSetting $setting): ?array
    {
        $json = $this->connection->fetchOne('SELECT config FROM s_core_auth_config WHERE user_id = ? AND `name` = ?', [$userId, $setting->name]);

        return \is_string($json) ? self::decode($json, $setting) : null;
    }

    /**
     * @param array<string, mixed> $value checked with {@see SettingSchema::check()}
     */
    public function write(int $userId, UserSetting $setting, array $value): void
    {
        $this->connection->executeStatement(
            'INSERT INTO s_core_auth_config (user_id, `name`, config) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE config = VALUES(config)',
            [$userId, $setting->name, self::encode($value, $setting)]
        );
    }

    /**
     * Only ASCII: the table is "utf8" with three bytes per character.
     *
     * @param array<string, mixed> $value
     */
    public static function encode(array $value, UserSetting $setting): string
    {
        return json_encode(SettingSchema::encodable($value, $setting->schema), JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function decode(string $json, UserSetting $setting): ?array
    {
        if (\strlen($json) > $setting->maxBytes) {
            return null;
        }
        $value = json_decode($json, true, 32);

        return \is_array($value) && SettingSchema::check($value, $setting->schema) === [] ? $value : null;
    }
}
