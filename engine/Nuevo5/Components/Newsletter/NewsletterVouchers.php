<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Nuevo5\Components\Newsletter;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;

/**
 * The voucher of a newsletter: whether it can be sent, and one code for each recipient.
 */
class NewsletterVouchers
{
    /**
     * Not valid on the day of sending, for another shop, without individual codes or deleted
     */
    public const INVALID = 'voucher_invalid';

    public const NO_CODES = 'voucher_codes';

    /**
     * For the log and the cron address
     */
    public const MESSAGES = [
        self::INVALID => 'The voucher of the newsletter is not valid today, belongs to another shop, has no individual codes or was deleted.',
        self::NO_CODES => 'The voucher of the newsletter has no free code left.',
    ];

    /**
     * SQL of the codes nobody has
     */
    private const FREE = "voucherID = ? AND userID IS NULL AND cashed = 0 AND code <> ''";

    private const ATTEMPTS = 5;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Day on which a newsletter with this term is sent, in the time of PHP as the term.
     */
    public static function day(?string $scheduledAt): string
    {
        return substr(max((string) $scheduledAt, date('Y-m-d H:i:s')), 0, 10);
    }

    public function isValid(int $voucherId, int $shopId, string $day): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM s_emarketing_vouchers WHERE id = ? AND modus = 1 AND COALESCE(subshopID, 0) IN (0, ?) AND (valid_from IS NULL OR valid_from <= ?) AND (valid_to IS NULL OR valid_to >= ?)',
            [$voucherId, $shopId, $day, $day]
        ) !== false;
    }

    /**
     * Why a newsletter with this voucher must not be released, null if everything is fine.
     *
     * @param int $recipients who do not have the newsletter yet
     *
     * @return self::INVALID|self::NO_CODES|null
     */
    public function problem(int $voucherId, int $shopId, ?string $scheduledAt, int $recipients): ?string
    {
        if (!$this->isValid($voucherId, $shopId, self::day($scheduledAt))) {
            return self::INVALID;
        }

        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emarketing_voucher_codes WHERE ' . self::FREE, [$voucherId]) < $recipients ? self::NO_CODES : null;
    }

    /**
     * Takes a free code, null if there is none. Somebody else may take the code found at the same moment (without a
     * transaction its lock ends at once): only who changes the row has it. The database may also refuse one of two
     * statements at the same moment, then it is tried again.
     */
    public function draw(int $voucherId): ?string
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                return $this->drawOnce($voucherId);
            } catch (RetryableException $exception) {
                // Inside a transaction the database has already undone what came before
                if ($attempt === self::ATTEMPTS || $this->connection->isTransactionActive()) {
                    throw $exception;
                }
                usleep(20000 * $attempt);
            }
        }
    }

    private function drawOnce(int $voucherId): ?string
    {
        $last = 0;
        while ($row = $this->connection->fetchAssociative('SELECT id, code FROM s_emarketing_voucher_codes WHERE ' . self::FREE . ' AND id > ? ORDER BY id LIMIT 1 FOR UPDATE', [$voucherId, $last])) {
            $last = (int) $row['id'];
            if ((int) $this->connection->executeStatement('UPDATE s_emarketing_voucher_codes SET cashed = 2 WHERE id = ? AND userID IS NULL AND cashed = 0', [$last]) === 1) {
                return (string) $row['code'];
            }
        }

        return null;
    }

    /**
     * Frees a drawn code whose mail was never made.
     */
    public function giveBack(int $voucherId, string $code): void
    {
        $this->connection->executeStatement('UPDATE s_emarketing_voucher_codes SET cashed = 0 WHERE voucherID = ? AND code = ? AND userID IS NULL AND cashed = 2', [$voucherId, $code]);
    }
}
