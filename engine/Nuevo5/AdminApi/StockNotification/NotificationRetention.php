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

namespace Nuevo5\AdminApi\StockNotification;

use Doctrine\DBAL\Connection;
use Enlight\Event\SubscriberInterface;
use Shopware\Components\ConfigWriter;

/**
 * Deletes registrations some days after their mail was sent: the reason to store the address ends with the mail. Runs
 * after the cron job that sends the mails.
 */
final class NotificationRetention implements SubscriberInterface
{
    public const SETTING = 'nuevo5NotificationRetentionDays';

    public const MAX_DAYS = 3650;

    public const EVENT = 'Shopware_CronJob_Finished_Shopware_CronJob_Notification';

    public function __construct(private readonly Connection $connection, private readonly ConfigWriter $config)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'cleanup'];
    }

    /**
     * 0: registrations are kept.
     */
    public function days(): int
    {
        return max(0, (int) $this->config->get(self::SETTING));
    }

    public function save(int $days): void
    {
        $this->config->save(self::SETTING, $days);
    }

    /**
     * @return int number of deleted registrations
     */
    public function cleanup(): int
    {
        $days = $this->days();
        if ($days === 0) {
            return 0;
        }

        // A plugin that sends the mails itself may not know the column sent_at
        return (int) $this->connection->executeStatement(
            'DELETE FROM s_articles_notification WHERE send = 1 AND COALESCE(sent_at, date) < ?',
            [date('Y-m-d H:i:s', time() - $days * 86400)]
        );
    }
}
