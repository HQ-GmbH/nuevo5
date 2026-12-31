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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Enlight\Event\SubscriberInterface;
use Nuevo5\PluginSdk\Stock\BookingKeyConflictException;
use RuntimeException;

/**
 * Bookings of the stock with a key, so that {@see StockChanger} carries out each only once. Old entries are deleted after
 * the daily cron job "Nuevo5MassEditCleanup".
 */
final class StockBookings implements SubscriberInterface
{
    public const TABLE = 's_nuevo5_stock_booking';

    public const EVENT = 'Shopware_CronJob_Finished_Shopware_CronJob_Nuevo5MassEditCleanup';

    /**
     * Promised to plugins and external systems (docs/plugins/bestellung-bestand.md)
     */
    private const KEEP = '-90 days';

    private const FORMAT = 'Y-m-d H:i:s';

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'cleanUp'];
    }

    /**
     * Notes the booking in the transaction of the caller, who has locked the variant: a call with the same key at the same
     * time waits for the end of this transaction, and the key is free again if it is rolled back. Inserting first and
     * reading only afterwards avoids locks on gaps of the index, with which different keys would block each other.
     *
     * @param string $source plugin or caller of the Admin API the key belongs to
     *
     * @return int|null stock before the booking if it was carried out already, null if it is new
     */
    public function claim(string $source, string $key, int $variantId, int $quantity, int $stock): ?int
    {
        try {
            $this->connection->insert(self::TABLE, [
                'source' => $source,
                'booking_key' => $key,
                'variant_id' => $variantId,
                'quantity' => $quantity,
                'stock_before' => $stock,
                'booked_at' => (new DateTimeImmutable())->format(self::FORMAT),
            ]);

            return null;
        } catch (UniqueConstraintViolationException) {
        }
        // With a lock, a transaction that began earlier sees the entry too
        $row = $this->connection->fetchAssociative(
            'SELECT variant_id, quantity, stock_before FROM ' . self::TABLE . ' WHERE source = ? AND booking_key = ? FOR UPDATE',
            [$source, $key]
        );
        if ($row === false) {
            throw new RuntimeException(sprintf('The booking with the key "%s" was deleted meanwhile.', $key));
        }
        if ((int) $row['variant_id'] !== $variantId || (int) $row['quantity'] !== $quantity) {
            throw new BookingKeyConflictException($key, (int) $row['variant_id'], (int) $row['quantity']);
        }

        return (int) $row['stock_before'];
    }

    /**
     * @return int number of deleted entries
     */
    public function cleanUp(): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE booked_at < ?',
            [(new DateTimeImmutable(self::KEEP))->format(self::FORMAT)]
        );
    }
}
