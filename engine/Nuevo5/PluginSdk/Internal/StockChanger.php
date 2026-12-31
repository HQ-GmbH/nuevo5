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

namespace Nuevo5\PluginSdk\Internal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Enlight_Event_EventManager;
use InvalidArgumentException;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Stock\StockChange;
use Nuevo5\PluginSdk\Stock\StockLimitException;
use Nuevo5\PluginSdk\Stock\StockResult;
use Nuevo5\PluginSdk\Stock\StockWriter;
use Nuevo5\PluginSdk\Stock\UnknownVariantException;
use Shopware\Bundle\EsBackendBundle\BacklogServiceInterface;
use Shopware\Bundle\EsBackendBundle\Struct\Backlog;
use Shopware\Models\Article\Article;

/**
 * Changes the stock with one statement, as orders do (sOrder::refreshOrderedVariant()), for plugins and for the Admin
 * API. The event "product_stock_was_changed" renews the pages in the HTTP cache and the search index of the shop.
 */
final class StockChanger implements StockWriter
{
    /**
     * Range of the column, which MySQL would silently keep to without strict mode
     */
    private const LOWEST = -2147483648;
    private const HIGHEST = 2147483647;

    /**
     * @param bool $writeBacklog shopware.es.backend.write_backlog
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Enlight_Event_EventManager $events,
        private readonly ChangeReports $changes,
        private readonly OriginStack $origins,
        private readonly StockBookings $bookings,
        private readonly BacklogServiceInterface $backlog,
        private readonly bool $writeBacklog,
    ) {
    }

    public function changeById(string $plugin, int $variantId, StockChange $change): StockResult
    {
        return $this->origins->during(OriginStack::plugin($plugin), fn (): StockResult => $this->apply($variantId, $change, $plugin));
    }

    public function changeByNumber(string $plugin, string $number, StockChange $change): StockResult
    {
        return $this->origins->during(OriginStack::plugin($plugin), fn (): StockResult => $this->apply($number, $change, $plugin));
    }

    /**
     * With the current origin, for the core.
     *
     * @param int|string $variant id or order number
     * @param string     $source  whom the booking key belongs to; needed with a key
     */
    public function apply(int|string $variant, StockChange $change, string $source = ''): StockResult
    {
        if ($change->bookingKey !== null && $source === '') {
            throw new InvalidArgumentException('A booking key needs the name of whom it belongs to.');
        }
        $id = \is_int($variant) ? $variant : (int) $this->connection->fetchOne('SELECT id FROM s_articles_details WHERE ordernumber = ?', [$variant]);
        $result = $this->connection->transactional(fn (): ?StockResult => $this->save($id, $change, $source));

        return $result ?? throw new UnknownVariantException($variant);
    }

    private function save(int $id, StockChange $change, string $source): ?StockResult
    {
        if ($change->bookingKey !== null && $change->quantity !== 0) {
            // Locked before the key is noted: the same booking at the same time waits here
            $row = $this->connection->fetchAssociative('SELECT ordernumber, instock FROM s_articles_details WHERE id = ? FOR UPDATE', [$id]);
            if ($row === false) {
                return null;
            }
            $before = $this->bookings->claim($source, $change->bookingKey, $id, $change->quantity, (int) $row['instock']);
            if ($before !== null) {
                return new StockResult($id, (string) $row['ordernumber'], $before, $before + $change->quantity, true);
            }
        }
        $minimum = $change->quantity < 0 ? max(self::LOWEST, $change->minimum ?? self::LOWEST) : self::LOWEST;
        // More than the range of the column never fits; the database could not calculate with it
        $quantity = max(self::LOWEST - self::HIGHEST - 1, min(self::HIGHEST - self::LOWEST + 1, $change->quantity));
        // Condition and change in one statement: it always works with the current stock and keeps the row locked
        $changed = $change->quantity === 0 ? 0 : (int) $this->connection->executeStatement(
            'UPDATE s_articles_details SET instock = instock + :quantity WHERE id = :id AND instock + :quantity BETWEEN :minimum AND :maximum',
            ['quantity' => $quantity, 'id' => $id, 'minimum' => $minimum, 'maximum' => self::HIGHEST],
            ['quantity' => ParameterType::INTEGER, 'id' => ParameterType::INTEGER, 'minimum' => ParameterType::INTEGER, 'maximum' => ParameterType::INTEGER]
        );
        // The lock makes a transaction that began earlier see the current stock too
        $row = $this->connection->fetchAssociative('SELECT articleID, ordernumber, instock FROM s_articles_details WHERE id = ? FOR UPDATE', [$id]);
        if ($row === false) {
            return null;
        }
        $number = (string) $row['ordernumber'];
        $stock = (int) $row['instock'];
        if ($change->quantity === 0) {
            return new StockResult($id, $number, $stock, $stock);
        }
        if ($changed === 0) {
            throw new StockLimitException($id, $number, $stock, $change);
        }

        $before = $stock - $change->quantity;
        $this->changes->updated(ChangedEntity::Variant, [$id], 'inStock');
        if ($this->writeBacklog) {
            $this->backlog->write([new Backlog(Article::class, (int) $row['articleID'])]);
        }
        // "quantity" is what the stock was reduced by
        $this->events->notify('product_stock_was_changed', ['number' => $number, 'quantity' => -$change->quantity, 'previousStock' => $before]);

        return new StockResult($id, $number, $before, $stock);
    }
}
