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

namespace Nuevo5\AdminApi\Form;

use Doctrine\DBAL\Connection;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Price;

/**
 * Reading and removing the price rows of a variant (s_articles_prices), shared by the article page (main variant,
 * steps C3c2 and C3c3) and the variants (step C3c6), so that every variant uses the same price logic
 * ({@see ArticlePriceInput}).
 */
final class ArticlePriceRows
{
    /**
     * Price rows of a variant, net as stored.
     *
     * @return list<array{id: int, customerGroupKey: string, from: int, to: string, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>
     */
    public static function stored(Connection $connection, int $variantId): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'customerGroupKey' => (string) $row['pricegroup'],
            'from' => (int) $row['from'],
            'to' => (string) $row['to'],
            'price' => (float) $row['price'],
            'pseudoPrice' => $row['pseudoprice'] !== null ? (float) $row['pseudoprice'] : null,
            'percent' => $row['percent'] !== null ? (float) $row['percent'] : null,
            'regulationPrice' => $row['regulation_price'] !== null ? (float) $row['regulation_price'] : null,
        ], $connection->fetchAllAssociative(
            'SELECT id, pricegroup, `from`, `to`, price, pseudoprice, percent, regulation_price FROM s_articles_prices WHERE articledetailsID = ? ORDER BY pricegroup, `from`, id',
            [$variantId]
        ));
    }

    /**
     * Price rows of a variant as the forms show them: amounts as the customer group enters them (gross with tax
     * input), "to" null for "beliebig", empty optional amounts null.
     *
     * @return list<array{customerGroupKey: string, from: int, to: int|null, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>
     */
    public static function shown(Connection $connection, int $variantId, float $taxRate): array
    {
        $taxInputs = self::taxInputs($connection);
        $prices = [];
        foreach (self::stored($connection, $variantId) as $price) {
            $gross = $taxInputs[$price['customerGroupKey']] ?? false;
            $amount = static fn (?float $net): ?float => $net === null || $net <= 0 ? null : round(ArticlePriceInput::shown($net, $gross, $taxRate), 6);
            $prices[] = [
                'customerGroupKey' => $price['customerGroupKey'],
                'from' => $price['from'],
                'to' => ctype_digit($price['to']) ? (int) $price['to'] : null,
                'price' => round(ArticlePriceInput::shown($price['price'], $gross, $taxRate), 6),
                'pseudoPrice' => $amount($price['pseudoPrice']),
                'percent' => $price['percent'] !== null && $price['percent'] > 0 ? $price['percent'] : null,
                'regulationPrice' => $amount($price['regulationPrice']),
            ];
        }

        return $prices;
    }

    /**
     * Hints for steps that are not lower than the step before (decided 19.12.2026), for rows as {@see self::shown()}.
     *
     * @param list<array{customerGroupKey: string, from: int, to: int|null, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}> $prices
     *
     * @return list<array{customerGroupKey: string, from: int, previousFrom: int, code: string}>
     */
    public static function warnings(array $prices): array
    {
        return ArticlePriceInput::warnings(array_map(
            static fn (array $price): array => ['customerGroupKey' => $price['customerGroupKey'], 'from' => $price['from'], 'price' => $price['price']],
            $prices
        ));
    }

    /**
     * @return array<string, bool> customer group key => tax input (prices entered gross)
     */
    public static function taxInputs(Connection $connection): array
    {
        $inputs = [];
        foreach ($connection->fetchAllKeyValue('SELECT groupkey, taxinput FROM s_core_customergroups') as $key => $value) {
            $inputs[(string) $key] = (int) $value === 1;
        }

        return $inputs;
    }

    /**
     * Customer groups that must have prices: the customer groups of the shops. The shop shows customers of other
     * groups the prices of the shop's group when their own group has none (fallback customer group).
     *
     * @return list<string>
     */
    public static function requiredGroups(Connection $connection): array
    {
        $keys = array_map('strval', $connection->fetchFirstColumn(
            'SELECT DISTINCT cg.groupkey FROM s_core_shops s INNER JOIN s_core_customergroups cg ON cg.id = s.customer_group_id ORDER BY cg.groupkey'
        ));

        return $keys !== [] ? $keys : ['EK'];
    }

    /**
     * Removes price rows through the model, so that the price history (R7) records the end of their interval.
     *
     * @param list<int> $ids
     */
    public static function remove(ModelManager $manager, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        foreach ($ids as $priceId) {
            $price = $manager->find(Price::class, $priceId);
            if ($price instanceof Price) {
                $price->getDetail()->getPrices()->removeElement($price);
                $manager->remove($price);
            }
        }
        $manager->flush();
        $manager->clear();
    }
}
