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

namespace Nuevo5\AdminApi\Maintenance;

use Doctrine\DBAL\Connection;

/**
 * Kinds of pages a user wants to warm up as a rule. Same place as in the classic module (s_core_auth_config,
 * "httpCache"), so the choice is the same in both.
 */
class PageWarmUpSelection
{
    private const NAME = 'httpCache';

    /**
     * Kinds of the core. The form of the classic module fails with others, so kinds of plugins are not saved: they are
     * always part of the choice at first.
     */
    private const KINDS = ['category', 'emotion', 'blog', 'manufacturer', 'static', 'product', 'variantswitch', 'productwithnumber', 'productwithcategory', 'form'];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<string> $kinds all kinds there are
     *
     * @return list<string> all of them until the user has saved a choice
     */
    public function read(int $userId, array $kinds): array
    {
        $saved = $this->saved($userId);

        return $saved === null ? $kinds : array_values(array_filter(
            $kinds,
            static fn (string $kind): bool => !\in_array($kind, self::KINDS, true) || filter_var($saved[$kind] ?? false, \FILTER_VALIDATE_BOOL)
        ));
    }

    /**
     * @param list<string> $selected
     */
    public function save(int $userId, array $selected): void
    {
        $values = $this->saved($userId) ?? [];
        foreach (self::KINDS as $kind) {
            $values[$kind] = \in_array($kind, $selected, true);
        }
        $this->connection->executeStatement(
            'INSERT INTO s_core_auth_config (user_id, name, config) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE config = VALUES(config)',
            [$userId, self::NAME, json_encode($values, \JSON_THROW_ON_ERROR)]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function saved(int $userId): ?array
    {
        $json = $this->connection->fetchOne('SELECT config FROM s_core_auth_config WHERE user_id = ? AND name = ?', [$userId, self::NAME]);
        $values = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($values) && $values !== [] ? $values : null;
    }
}
