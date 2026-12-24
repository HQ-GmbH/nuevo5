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

namespace Nuevo5\Components\HttpCache;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Nuevo5\Components\Dbal\Connection as ShopConnection;
use Psr\Log\LoggerInterface;
use Shopware_Components_Config;
use Throwable;

/**
 * Renews the pages of a product in the HTTP cache when an order or a plugin changes the stock without the models.
 *
 * Not with every order: only if the pages look different afterwards. That is the case when the product is sold out or
 * available again (delivery time, buy button, closeout) or when the quantity selection of a closeout product changes.
 * A theme or plugin that shows the stock itself sets the return value of the filter event EVENT_VISIBLE to true.
 *
 * Arguments of the event "product_stock_was_changed": "number"; "previousStock", the stock before the change, or
 * "quantity", by which the stock was reduced. Without both the pages are always renewed.
 */
class StockSubscriber implements SubscriberInterface
{
    /**
     * Filter event, value: bool; arguments: number, articleId, previousStock, stock
     */
    public const EVENT_VISIBLE = 'Nuevo5_HttpCache_Stock_Change_Is_Visible';

    public function __construct(
        private readonly Connection $connection,
        private readonly Enlight_Event_EventManager $events,
        private readonly Shopware_Components_Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['product_stock_was_changed' => 'onStockChanged'];
    }

    public function onStockChanged(Enlight_Event_EventArgs $args): void
    {
        $number = $args->get('number');
        $previous = $args->get('previousStock');
        $quantity = $args->get('quantity');
        if (!\is_string($number) || $number === '') {
            return;
        }

        ShopConnection::runAfterCommit($this->connection, function () use ($number, $previous, $quantity): void {
            // The order is saved already, an error must not reach the customer
            try {
                $this->renew($number, is_numeric($previous) ? (int) $previous : null, is_numeric($quantity) ? (int) $quantity : null);
            } catch (Throwable $exception) {
                $this->logger->error('Renewing the pages after a change of the stock failed.', ['number' => $number, 'exception' => $exception]);
            }
        });
    }

    /**
     * Cache ids of the pages that have to show a product again: with "hideNoInStock" they do not contain closeout
     * products without stock, so they do not carry the id of the product. These are its categories, the shopping worlds
     * and the pages of other products that name it.
     *
     * @return list<string>
     */
    public function pageIdsOfReturningProduct(int $variantId, int $previousStock, int $stock): array
    {
        if ($stock <= $previousStock || !$this->config->get('hideNoInStock')) {
            return [];
        }

        $productId = (int) $this->connection->fetchOne(
            'SELECT articleID FROM s_articles_details
             WHERE id = :id AND laststock = 1 AND GREATEST(minpurchase, 1) > :previous AND GREATEST(minpurchase, 1) <= :stock',
            ['id' => $variantId, 'previous' => $previousStock, 'stock' => $stock]
        );
        if ($productId === 0) {
            return [];
        }

        $categoryIds = $this->connection->fetchFirstColumn('SELECT DISTINCT categoryID FROM s_articles_categories_ro WHERE articleID = ?', [$productId]);
        $otherProductIds = $this->connection->fetchFirstColumn(
            'SELECT articleID FROM s_articles_relationships WHERE relatedarticle = :id
             UNION SELECT articleID FROM s_articles_similar WHERE relatedarticle = :id',
            ['id' => (string) $productId]
        );

        return [
            ...array_map(static fn ($id): string => 'c' . (int) $id, $categoryIds),
            ...array_map(static fn (int $id): string => 'e' . $id, $this->getEmotionIds($productId)),
            ...array_map(static fn ($id): string => 'a' . (int) $id, $otherProductIds),
        ];
    }

    /**
     * Shopping worlds with an element that names a variant of the product: a single number or a list "|number|number|"
     *
     * @return list<int>
     */
    private function getEmotionIds(int $productId): array
    {
        $numbers = array_map(strval(...), $this->connection->fetchFirstColumn('SELECT ordernumber FROM s_articles_details WHERE articleID = ?', [$productId]));
        $elements = $this->connection->fetchAllAssociative(
            "SELECT e.emotionID, v.value FROM s_emotion_element_value v
             INNER JOIN s_emotion_element e ON e.id = v.elementID
             WHERE v.value IN (:numbers) OR v.value LIKE '|%|'",
            ['numbers' => $numbers],
            ['numbers' => ArrayParameterType::STRING]
        );

        $emotionIds = [];
        foreach ($elements as $element) {
            if (array_intersect(explode('|', trim((string) $element['value'], '|')), $numbers) !== []) {
                $emotionIds[(int) $element['emotionID']] = true;
            }
        }

        return array_keys($emotionIds);
    }

    private function renew(string $number, ?int $previousStock, ?int $quantity): void
    {
        $variant = $this->connection->fetchAssociative(
            'SELECT id, articleID, instock, laststock, minpurchase, maxpurchase, purchasesteps FROM s_articles_details WHERE ordernumber = ?',
            [$number]
        );
        if ($variant === false) {
            return;
        }

        $stock = (int) $variant['instock'];
        $previousStock ??= $quantity !== null ? $stock + $quantity : null;
        $visible = $previousStock === null || $this->appearance($variant, $previousStock) !== $this->appearance($variant, $stock);
        $visible = $this->events->filter(self::EVENT_VISIBLE, $visible, [
            'number' => $number,
            'articleId' => (int) $variant['articleID'],
            'previousStock' => $previousStock,
            'stock' => $stock,
        ]);
        if (!$visible) {
            return;
        }

        $cacheIds = ['a' . (int) $variant['articleID'], ...$this->pageIdsOfReturningProduct((int) $variant['id'], $previousStock ?? 0, $stock)];
        foreach ($cacheIds as $cacheId) {
            $this->events->notify('Shopware_Plugins_HttpCache_InvalidateCacheId', ['cacheId' => $cacheId]);
        }
    }

    /**
     * What the pages show of the stock: whether the product can be delivered and, for closeout products, the highest
     * quantity of the selection.
     *
     * @param array<string, mixed> $variant
     *
     * @return array{bool, int|null}
     */
    private function appearance(array $variant, int $stock): array
    {
        $minimum = max(1, (int) $variant['minpurchase']);
        $available = $stock >= $minimum;
        if (!$available || !$variant['laststock']) {
            return [$available, null];
        }

        $limit = min($stock, (int) $variant['maxpurchase'] ?: (int) $this->config->get('maxPurchase'));
        $steps = max(1, (int) $variant['purchasesteps']);

        return [true, intdiv(max(0, $limit - $minimum), $steps)];
    }
}
