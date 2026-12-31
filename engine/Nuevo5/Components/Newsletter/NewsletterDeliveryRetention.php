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

use Doctrine\DBAL\Connection;
use Enlight\Event\SubscriberInterface;
use Nuevo5\AdminApi\Newsletter\NewsletterRuns;
use Nuevo5\Components\Dbal\ShopLock;
use Shopware\Components\ConfigWriter;

/**
 * Replaces the deliveries of sent newsletters by their sums some days after the end of the sending: from then on nobody
 * needs to know who got which newsletter. Runs after the daily cron job "Nuevo5MassEditCleanup".
 *
 * Only sent newsletters: one that is released, being sent, stopped or withdrawn still needs its deliveries, however old
 * they are.
 */
final class NewsletterDeliveryRetention implements SubscriberInterface
{
    public const SETTING = 'nuevo5NewsletterDeliveryDays';

    public const DEFAULT_DAYS = 90;

    public const EVENT = 'Shopware_CronJob_Finished_Shopware_CronJob_Nuevo5MassEditCleanup';

    /**
     * SQL of the newsletters "m" that are due; the parameter is the limit in the time of PHP, twice
     */
    private const DUE = 'FROM s_campaigns_mailings m WHERE m.status = 2
          AND EXISTS (SELECT 1 FROM ' . NewsletterDeliveries::TABLE . ' d WHERE d.newsletter_id = m.id)
          AND NOT EXISTS (SELECT 1 FROM ' . NewsletterDeliveries::TABLE . ' d WHERE d.newsletter_id = m.id AND d.claimed_at >= ?)
          AND NOT EXISTS (SELECT 1 FROM ' . NewsletterRuns::TABLE . " r WHERE r.newsletter_id = m.id
                          AND (r.status = '" . NewsletterRuns::SENDING . "' OR r.background = 1 OR r.finished_at IS NULL OR r.finished_at >= ?))";

    public function __construct(
        private readonly Connection $connection,
        private readonly NewsletterDeliveries $deliveries,
        private readonly ConfigWriter $config,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'cleanup'];
    }

    /**
     * 0: the deliveries are kept.
     */
    public function days(): int
    {
        return max(0, (int) $this->config->get(self::SETTING));
    }

    /**
     * @return int number of newsletters whose deliveries were replaced
     */
    public function cleanup(): int
    {
        $days = $this->days();
        // While a batch is sent, the next day is early enough
        if ($days === 0 || !ShopLock::acquire($this->connection, NewsletterDeliveries::LOCK)) {
            return 0;
        }
        try {
            $limit = date('Y-m-d H:i:s', time() - $days * 86400);
            $done = 0;
            foreach ($this->connection->fetchFirstColumn('SELECT m.id ' . self::DUE . ' ORDER BY m.id', [$limit, $limit]) as $id) {
                $done += $this->connection->transactional(function () use ($id, $limit): int {
                    // The classic module may have released it again in the meantime
                    if ($this->connection->fetchOne('SELECT m.id ' . self::DUE . ' AND m.id = ? FOR UPDATE', [$limit, $limit, (int) $id]) === false) {
                        return 0;
                    }
                    $this->deliveries->sumUp((int) $id);

                    return 1;
                });
            }

            return $done;
        } finally {
            ShopLock::release($this->connection, NewsletterDeliveries::LOCK);
        }
    }
}
