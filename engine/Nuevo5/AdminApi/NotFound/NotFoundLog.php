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

namespace Nuevo5\AdminApi\NotFound;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Table s_nuevo5_not_found: one row per shop and address with the number of visits. Its limits keep programs that ask
 * for thousands of invented addresses from filling the database (docs/backend/not-found-pages.md).
 */
class NotFoundLog
{
    public const TABLE = 's_nuevo5_not_found';

    /**
     * No new addresses beyond, known ones are still counted
     */
    public const MAX_ENTRIES = 5000;

    /**
     * New addresses of all visitors together
     */
    public const MAX_NEW_PER_MINUTE = 30;

    /**
     * An address is counted once in so many seconds
     */
    public const PAUSE = 10;

    /**
     * The clean-up makes room again if there are more entries
     */
    private const KEPT_ENTRIES = 4000;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * At most one write per call.
     */
    public function add(int $shopId, NotFoundAddress $address, ?string $referer, DateTimeImmutable $now): void
    {
        $hash = $address->hash($shopId);
        $time = $now->format('Y-m-d H:i:s');
        $pause = $now->modify('-' . self::PAUSE . ' seconds')->format('Y-m-d H:i:s');
        $known = $this->connection->fetchAssociative('SELECT id, last_seen_at FROM ' . self::TABLE . ' WHERE shop_id = ? AND address_hash = ?', [$shopId, $hash]);
        if ($known !== false) {
            if ($known['last_seen_at'] <= $pause) {
                $this->connection->executeStatement(
                    'UPDATE ' . self::TABLE . ' SET hits = LEAST(hits + 1, 4000000000), last_seen_at = ?, referer = COALESCE(?, referer) WHERE id = ? AND last_seen_at <= ?',
                    [$time, $referer, $known['id'], $pause]
                );
            }

            return;
        }
        $minute = $now->modify('-1 minute')->format('Y-m-d H:i:s');
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE first_seen_at > ?', [$minute]) >= self::MAX_NEW_PER_MINUTE || $this->count() >= self::MAX_ENTRIES) {
            return;
        }
        // IGNORE: another request can have been faster
        $this->connection->executeStatement(
            'INSERT IGNORE INTO ' . self::TABLE . ' (shop_id, address_hash, path, parameters, referer, hits, first_seen_at, last_seen_at) VALUES (?, ?, ?, ?, ?, 1, ?, ?)',
            [$shopId, $hash, $address->path, $address->parameters, $referer, $time, $time]
        );
    }

    public function count(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE);
    }

    /**
     * Entries of long ago, and the least visited ones if there are too many. A redirect stays when its entry goes.
     *
     * @return int number of deleted entries
     */
    public function cleanUp(int $days, DateTimeImmutable $now): int
    {
        $deleted = (int) $this->connection->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE redirect_to IS NULL AND last_seen_at < ?',
            [$now->modify('-' . $days . ' days')->format('Y-m-d H:i:s')]
        );
        $surplus = $this->count() - self::KEPT_ENTRIES;
        if ($surplus > 0) {
            $deleted += (int) $this->connection->executeStatement(
                'DELETE FROM ' . self::TABLE . ' WHERE redirect_to IS NULL ORDER BY hits, last_seen_at LIMIT ' . $surplus
            );
        }

        return $deleted;
    }
}
