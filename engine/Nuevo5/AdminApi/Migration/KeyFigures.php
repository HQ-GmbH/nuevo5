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

namespace Nuevo5\AdminApi\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

/**
 * What must be the same before and after the change from Shopware 5. The migration assistant has counted the same in the
 * old shop (Figures in tools/umstieg/nuevo5-umstieg.php; a unit test compares both lists).
 *
 * @phpstan-type Figure array{key: string, before: string|null, after: string|null, result: 'same'|'more'|'different'|'unknown'}
 */
class KeyFigures
{
    public const QUERIES = [
        'articles' => 'SELECT COUNT(*) FROM s_articles',
        'variants' => 'SELECT COUNT(*) FROM s_articles_details',
        'stock' => 'SELECT SUM(instock) FROM s_articles_details',
        'prices' => 'SELECT ROUND(SUM(price), 2) FROM s_articles_prices',
        'categories' => 'SELECT COUNT(*) FROM s_categories',
        'manufacturers' => 'SELECT COUNT(*) FROM s_articles_supplier',
        'customers' => 'SELECT COUNT(*) FROM s_user',
        'addresses' => 'SELECT COUNT(*) FROM s_user_addresses',
        'orders' => 'SELECT COUNT(*) FROM s_order',
        'order_total' => 'SELECT ROUND(SUM(invoice_amount), 2) FROM s_order',
        'order_items' => 'SELECT COUNT(*) FROM s_order_details',
        'documents' => 'SELECT COUNT(*) FROM s_order_documents',
        'media' => 'SELECT COUNT(*) FROM s_media',
        'pages' => 'SELECT COUNT(*) FROM s_cms_static',
        'shops' => 'SELECT COUNT(*) FROM s_core_shops',
        'settings' => 'SELECT COUNT(*) FROM s_core_config_values',
        'seo_urls' => 'SELECT COUNT(*) FROM s_core_rewrite_urls WHERE main = 1',
        'newsletter' => 'SELECT COUNT(*) FROM s_campaigns_mailaddresses',
        'vouchers' => 'SELECT COUNT(*) FROM s_emarketing_vouchers',
    ];

    /**
     * nuevo5 adds entries of its own: more than before is right, less is not.
     */
    public const GROWING = ['pages', 'settings', 'seo_urls'];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array<array-key, mixed> $before counted by the assistant
     *
     * @return list<Figure>
     */
    public function compare(array $before): array
    {
        $figures = [];
        foreach (self::QUERIES as $key => $sql) {
            try {
                $after = (string) ($this->connection->fetchOne($sql) ?? 0);
            } catch (Exception) {
                $after = null;
            }
            $old = \is_scalar($before[$key] ?? null) ? (string) $before[$key] : null;
            $figures[] = ['key' => $key, 'before' => $old, 'after' => $after, 'result' => self::judge($key, $old, $after)];
        }

        return $figures;
    }

    /**
     * @return 'same'|'more'|'different'|'unknown'
     */
    public static function judge(string $key, ?string $before, ?string $after): string
    {
        return match (true) {
            $before === null, $after === null => 'unknown',
            $before === $after => 'same',
            \in_array($key, self::GROWING, true) && (int) $after > (int) $before => 'more',
            default => 'different',
        };
    }
}
