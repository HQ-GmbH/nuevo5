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

namespace Nuevo5\AdminApi\CustomerGroup;

use Doctrine\DBAL\Connection;

/**
 * Where the key of a customer group is stored instead of its ID. Changing the key would cut these connections (customers
 * without a group, articles without a price), so a key that is used cannot be changed.
 */
final class CustomerGroupKeyUsage
{
    /**
     * Key of the group every shop falls back to; names it in many places of the shop
     */
    public const DEFAULT_KEY = 'EK';

    private const SOURCES = [
        'customer' => 'SELECT COUNT(*) FROM s_user WHERE customergroup = :key OR validation = :key',
        'article' => 'SELECT COUNT(DISTINCT articleID) FROM s_articles_prices WHERE pricegroup = :key',
        'configuratorPrice' => 'SELECT COUNT(*) FROM s_article_configurator_template_prices WHERE customer_group_key = :key',
        'riskRule' => "SELECT COUNT(*) FROM s_core_rulesets WHERE (rule1 IN ('CUSTOMERGROUPIS', 'CUSTOMERGROUPISNOT') AND value1 = :key) OR (rule2 IN ('CUSTOMERGROUPIS', 'CUSTOMERGROUPISNOT') AND value2 = :key)",
        'newsletter' => "SELECT COUNT(*) FROM s_campaigns_mailings WHERE customergroup = :key OR `groups` LIKE CONCAT('%s:', LENGTH(:key), ':\"', :key, '\";a:%')",
        // Mails about the approval of customers of the group
        'mailTemplate' => "SELECT COUNT(*) FROM s_core_config_mails WHERE name IN (CONCAT('sCUSTOMERGROUP', :key, 'ACCEPTED'), CONCAT('sCUSTOMERGROUP', :key, 'REJECTED'))",
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function isDefault(int $id, string $key): bool
    {
        return $id === 1 || strtoupper($key) === self::DEFAULT_KEY;
    }

    /**
     * @return list<array{type: string, count: int}> only places that use the key
     */
    public function find(string $key): array
    {
        $usages = [];
        foreach (self::SOURCES as $type => $sql) {
            $count = (int) $this->connection->fetchOne($sql, ['key' => $key]);
            if ($count > 0) {
                $usages[] = ['type' => $type, 'count' => $count];
            }
        }

        return $usages;
    }
}
