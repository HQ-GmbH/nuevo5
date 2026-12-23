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

namespace Nuevo5\Components\Update;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight\Event\SubscriberInterface;
use Nuevo5\Components\Dbal\ShopLock;

/**
 * Cron job "Nuevo5UpdateSearch": looks for an update once a day, only if the operator has switched on both the updates
 * from the backend and the daily search. It never installs anything.
 */
final class UpdateSearchCronSubscriber implements SubscriberInterface
{
    public const EVENT = 'Shopware_CronJob_Nuevo5UpdateSearch';

    public function __construct(
        private readonly Connection $connection,
        private readonly UpdateSettings $settings,
        private readonly SoftwareUpdates $updates,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'run'];
    }

    /**
     * @return array{result: string}
     */
    public function run(): array
    {
        $settings = $this->settings->read();
        if (!$settings['enabled'] || !$settings['dailySearch'] || $this->updates->blockers() !== []) {
            return ['result' => 'off'];
        }
        if (!ShopLock::acquire($this->connection, SoftwareUpdates::LOCK)) {
            return ['result' => 'busy'];
        }
        try {
            $now = new DateTimeImmutable();
            $this->updates->settle($now);

            return ['result' => $this->updates->search($now)];
        } finally {
            ShopLock::release($this->connection, SoftwareUpdates::LOCK);
        }
    }
}
