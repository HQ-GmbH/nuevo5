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

namespace Nuevo5\Components\EInvoice;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Reads the e-invoice settings of the shop of an order, with the fallbacks of Shopware_Components_Config
 * (value of the shop, of its main shop, of shop 1, default value). The global config object is bound to the shop of
 * the current request, which in the backend is not the shop of the order.
 */
class EInvoiceSettingsReader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function forShop(int $shopId): EInvoiceSettings
    {
        $mainId = $this->connection->fetchOne('SELECT COALESCE(main_id, id) FROM s_core_shops WHERE id = ?', [$shopId]);
        $mainId = $mainId === false || $mainId === null ? 1 : (int) $mainId;

        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.name, COALESCE(shop_value.value, main_value.value, fallback_value.value, e.value) AS value
             FROM s_core_config_elements e
             LEFT JOIN s_core_config_values shop_value ON shop_value.element_id = e.id AND shop_value.shop_id = :shopId
             LEFT JOIN s_core_config_values main_value ON main_value.element_id = e.id AND main_value.shop_id = :mainId
             LEFT JOIN s_core_config_values fallback_value ON fallback_value.element_id = e.id AND fallback_value.shop_id = 1
             WHERE e.name IN (:names)',
            ['shopId' => $shopId, 'mainId' => $mainId, 'names' => [...array_values(EInvoiceSettings::ELEMENTS), EInvoiceSettings::SEPA_CREDITOR_ID_ELEMENT]],
            ['names' => ArrayParameterType::STRING]
        );

        $values = [];
        foreach ($rows as $row) {
            $values[(string) $row['name']] = \is_string($row['value']) && $row['value'] !== ''
                ? @unserialize($row['value'], ['allowed_classes' => false])
                : null;
        }

        return EInvoiceSettings::fromConfig($values);
    }
}
