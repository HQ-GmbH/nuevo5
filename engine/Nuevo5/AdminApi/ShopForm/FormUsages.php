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

namespace Nuevo5\AdminApi\ShopForm;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\LinkSearch;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * Shop pages, texts and settings that lead to a form: links with its id, and the setting for the inquiry form of the
 * product page and the cart.
 */
final class FormUsages implements UsageProvider
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordType(): string
    {
        return 'form';
    }

    public function usages(array $ids): array
    {
        $found = (new LinkSearch($this->connection, 'sFid', 'sViewport=forms&sFid=', 'form'))->find($ids);
        foreach ($this->inquiryForms() as [$element, $id]) {
            $found[$id]['setting'][$element] = true;
        }

        return LinkSearch::usages($ids, $found);
    }

    /**
     * Form of every shop for "Do you have any questions concerning this product?"; a shop without a value of its own uses
     * the preset.
     *
     * @return list<array{0: int, 1: int}> element of the setting and form
     */
    private function inquiryForms(): array
    {
        $forms = [];
        foreach ($this->connection->fetchAllAssociative(
            "SELECT e.id, COALESCE(v.value, m.value, d.value, e.value) AS value
             FROM s_core_config_elements e
             CROSS JOIN s_core_shops s
             LEFT JOIN s_core_config_values v ON v.element_id = e.id AND v.shop_id = s.id
             LEFT JOIN s_core_config_values m ON m.element_id = e.id AND m.shop_id = s.main_id
             LEFT JOIN s_core_config_values d ON d.element_id = e.id AND d.shop_id = 1
             WHERE e.name = 'inquiryid'"
        ) as $row) {
            $value = @unserialize((string) $row['value'], ['allowed_classes' => false]);
            if (is_numeric($value)) {
                $forms[] = [(int) $row['id'], (int) $value];
            }
        }

        return $forms;
    }
}
