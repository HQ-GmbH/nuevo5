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

namespace Nuevo5\AdminApi\SystemCheck;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cronjob\CronjobTitles;

/**
 * Names of the records of findings, and the record whose page opens: a variant belongs to the page of its article.
 * Customers appear with their number only.
 */
class RecordLabels
{
    public const ARTICLE = 'article';
    public const VARIANT = 'variant';
    public const CATEGORY = 'category';
    public const PRODUCT_STREAM = 'product_stream';
    public const SHIPPING_METHOD = 'shipping_method';
    public const COUNTRY = 'country';
    public const PAYMENT_METHOD = 'payment_method';
    public const SHOP = 'shop';
    public const CURRENCY = 'currency';
    public const CUSTOMER = 'customer';
    public const ORDER = 'order';
    public const USER = 'user';
    public const TOKEN = 'integration_token';
    public const CRONJOB = 'cronjob';
    public const MAIL_TEMPLATE = 'mail_template';

    /**
     * record => [table, column with the name, column with the id of the page]
     */
    private const TABLES = [
        self::ARTICLE => ['s_articles', 'name', 'id'],
        self::VARIANT => ['s_articles_details', 'ordernumber', 'articleID'],
        self::CATEGORY => ['s_categories', 'description', 'id'],
        self::PRODUCT_STREAM => ['s_product_streams', 'name', 'id'],
        self::SHIPPING_METHOD => ['s_premium_dispatch', 'name', 'id'],
        self::COUNTRY => ['s_core_countries', 'countryname', 'id'],
        self::PAYMENT_METHOD => ['s_core_paymentmeans', 'description', 'id'],
        self::SHOP => ['s_core_shops', 'name', 'id'],
        self::CURRENCY => ['s_core_currencies', 'currency', 'id'],
        self::CUSTOMER => ['s_user', 'customernumber', 'id'],
        self::ORDER => ['s_order', 'ordernumber', 'id'],
        self::USER => ['s_core_auth', 'username', 'id'],
        self::TOKEN => ['s_nuevo5_admin_api_token', 'name', 'id'],
        self::CRONJOB => ['s_crontab', 'name', 'id'],
        self::MAIL_TEMPLATE => ['s_core_config_mails', 'name', 'id'],
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<int> $ids
     * @param string    $language "de" or "en"
     *
     * @return array<int, array{label: string, pageId: int}> without records that do not exist any more
     */
    public function find(string $record, array $ids, string $language): array
    {
        if ($ids === [] || !isset(self::TABLES[$record])) {
            return [];
        }
        [$table, $name, $page] = self::TABLES[$record];
        // The names in the database are a mix of languages, the list of the cron jobs has its own
        $label = $record === self::CRONJOB ? CronjobTitles::sql($this->connection, $language) : sprintf('c.`%s`', $name);
        $labels = [];
        foreach ($this->connection->fetchAllAssociative(
            sprintf('SELECT c.id, %s AS label, c.`%s` AS page_id FROM `%s` c WHERE c.id IN (?)', $label, $page, $table),
            [$ids],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $labels[(int) $row['id']] = ['label' => (string) $row['label'], 'pageId' => (int) $row['page_id']];
        }

        return $labels;
    }
}
