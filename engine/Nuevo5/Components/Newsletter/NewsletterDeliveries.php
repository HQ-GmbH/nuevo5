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

namespace Nuevo5\Components\Newsletter;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Which address got which newsletter (table s_nuevo5_newsletter_deliveries, migration 3221). An address is claimed
 * before the mail is sent and never again: after an abort, with two senders at a time or with several newsletters in
 * turn nobody gets a newsletter twice. A claim without a result means that sending was interrupted at this address; it
 * is not repeated, as the mail may have been sent.
 *
 * Only a hash of the address is stored. NewsletterDeliveryRetention replaces the entries of a sent newsletter by their
 * sums (migration 3361); it can no longer be sent then, since nobody knows who has it. The last newsletter of the
 * addresses (s_campaigns_mailaddresses) would still tell it and is reset, too.
 */
class NewsletterDeliveries
{
    public const TABLE = 's_nuevo5_newsletter_deliveries';

    public const SUMS = 's_nuevo5_newsletter_delivery_sums';

    /**
     * SQL of the hash; %s is the expression of the address
     */
    public const HASH = 'UNHEX(SHA2(LOWER(%s), 256))';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /**
     * No valid address, or removed from the recipients in the meantime
     */
    public const SKIPPED = 'skipped';

    /**
     * Held while a batch is sent, by the cron address and by the background worker
     */
    public const LOCK = 'nuevo5_newsletter_send';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * True for the first caller only.
     */
    public function claim(int $newsletterId, string $email): bool
    {
        return (int) $this->connection->executeStatement(
            'INSERT IGNORE INTO ' . self::TABLE . ' (newsletter_id, email_hash, status, claimed_at) VALUES (?, ' . \sprintf(self::HASH, '?') . ', ?, ?)',
            [$newsletterId, $email, self::SENDING, (new DateTimeImmutable())->format('Y-m-d H:i:s')]
        ) === 1;
    }

    /**
     * Gives a claim back, only allowed if the mail was not handed over yet.
     */
    public function release(int $newsletterId, string $email): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE newsletter_id = ? AND email_hash = ' . \sprintf(self::HASH, '?') . ' AND status = ?',
            [$newsletterId, $email, self::SENDING]
        );
    }

    /**
     * @param self::SENT|self::FAILED|self::SKIPPED $status
     */
    public function finish(int $newsletterId, string $email, string $status): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET status = ? WHERE newsletter_id = ? AND email_hash = ' . \sprintf(self::HASH, '?'),
            [$status, $newsletterId, $email]
        );
    }

    /**
     * Numbers by result; "unclear": sending was interrupted at these addresses (or is going on at the moment).
     *
     * @return array{sent: int, failed: int, skipped: int, unclear: int}
     */
    public function counts(int $newsletterId): array
    {
        $rows = $this->connection->fetchAllKeyValue('SELECT status, COUNT(*) FROM ' . self::TABLE . ' WHERE newsletter_id = ? GROUP BY status', [$newsletterId]);
        $sums = $this->connection->fetchAssociative('SELECT sent, failed, skipped, unclear FROM ' . self::SUMS . ' WHERE newsletter_id = ?', [$newsletterId]) ?: [];

        return [
            'sent' => (int) ($rows[self::SENT] ?? 0) + (int) ($sums['sent'] ?? 0),
            'failed' => (int) ($rows[self::FAILED] ?? 0) + (int) ($sums['failed'] ?? 0),
            'skipped' => (int) ($rows[self::SKIPPED] ?? 0) + (int) ($sums['skipped'] ?? 0),
            'unclear' => (int) ($rows[self::SENDING] ?? 0) + (int) ($sums['unclear'] ?? 0),
        ];
    }

    /**
     * Time at which the entries were replaced by their sums, null as long as they exist.
     */
    public function summedAt(int $newsletterId): ?string
    {
        $time = $this->connection->fetchOne('SELECT created_at FROM ' . self::SUMS . ' WHERE newsletter_id = ?', [$newsletterId]);

        return \is_string($time) ? $time : null;
    }

    /**
     * Replaces the entries by their sums, in the transaction of the caller.
     */
    public function sumUp(int $newsletterId): void
    {
        $counts = $this->counts($newsletterId);
        $this->connection->delete(self::SUMS, ['newsletter_id' => $newsletterId]);
        $this->connection->insert(self::SUMS, ['newsletter_id' => $newsletterId, 'created_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s')] + $counts);
        $this->connection->delete(self::TABLE, ['newsletter_id' => $newsletterId]);
        foreach (['lastmailing', 'lastread'] as $column) {
            $this->connection->update('s_campaigns_mailaddresses', [$column => 0], [$column => $newsletterId]);
        }
    }

    /**
     * Addresses claimed in the last seconds, for all newsletters.
     */
    public function recent(int $seconds): int
    {
        $now = time();

        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE claimed_at > ? AND claimed_at <= ?',
            [date('Y-m-d H:i:s', $now - $seconds), date('Y-m-d H:i:s', $now)]
        );
    }

    public function forget(int $newsletterId): void
    {
        $this->connection->delete(self::TABLE, ['newsletter_id' => $newsletterId]);
        $this->connection->delete(self::SUMS, ['newsletter_id' => $newsletterId]);
    }
}
