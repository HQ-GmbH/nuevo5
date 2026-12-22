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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * "shopsalutations": stored without blanks, and every salutation gets its text module in the namespace
 * "frontend/salutation", as in the classic backend.
 */
final class SalutationHandler implements SettingsSaveHandler
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function supports(string $form, string $element): bool
    {
        return $element === 'shopsalutations';
    }

    public function prepare(string $element, mixed $value): mixed
    {
        return \is_string($value) ? implode(',', self::salutations($value)) : $value;
    }

    public function save(string $element, int $shopId, mixed $value): void
    {
        $shop = $this->connection->fetchAssociative('SELECT locale_id, COALESCE(main_id, id) AS shop_id FROM s_core_shops WHERE `default` = 1 LIMIT 1');
        if ($shop === false || !\is_string($value)) {
            return;
        }
        foreach (self::salutations($value) as $salutation) {
            $this->connection->executeStatement(
                'INSERT IGNORE INTO s_core_snippets (namespace, shopID, localeID, name, created) VALUES (:namespace, :shop, :locale, :name, :created)',
                [
                    'namespace' => 'frontend/salutation',
                    'shop' => (int) $shop['shop_id'],
                    'locale' => (int) $shop['locale_id'],
                    'name' => $salutation,
                    'created' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
                ]
            );
        }
    }

    /**
     * @return list<string>
     */
    private static function salutations(string $value): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), explode(',', $value)), static fn (string $item): bool => $item !== '')));
    }
}
