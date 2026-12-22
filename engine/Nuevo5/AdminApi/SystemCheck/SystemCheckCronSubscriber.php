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

namespace Nuevo5\AdminApi\SystemCheck;

use Enlight\Event\SubscriberInterface;

/**
 * Cron job "Nuevo5SystemChecks" (every night, migration 3210): all checks that do not depend on the web process.
 */
final class SystemCheckCronSubscriber implements SubscriberInterface
{
    public const EVENT = 'Shopware_CronJob_Nuevo5SystemChecks';

    public function __construct(
        private readonly SystemCheckRegistry $registry,
        private readonly SystemCheckRunner $runner,
        private readonly Acknowledgements $acknowledgements,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'run'];
    }

    /**
     * @return array{checked: int, busy: int}
     */
    public function run(): array
    {
        $context = new CheckContext();
        $this->acknowledgements->removeExpired($context->now);
        $checks = $this->registry->all();
        $this->runner->forgetOthers($checks);
        $checked = $busy = 0;
        foreach ($checks as $check) {
            if (!$check->isNightly()) {
                continue;
            }
            // The time of its own check, not of the first one
            $this->runner->run($check, new CheckContext()) ? ++$checked : ++$busy;
        }

        return ['checked' => $checked, 'busy' => $busy];
    }
}
