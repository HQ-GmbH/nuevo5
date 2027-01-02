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

namespace Nuevo5\Components\Voucher;

use Closure;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Shopware\Bundle\CartBundle\CartPositionsMode;
use Shopware\Models\Order\Detail;

/**
 * Gives new voucher positions their type that are saved through Doctrine instead of the checkout: both backends, the REST
 * API and plugins. Positions that exist already are never changed.
 */
final class OrderVoucherTypeSubscriber implements EventSubscriber
{
    /**
     * @param Closure(): OrderVoucherTypes $types the subscriber is created with the database connection and must not need it
     */
    public function __construct(private readonly Closure $types)
    {
    }

    public function getSubscribedEvents(): array
    {
        return [Events::onFlush];
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $manager = $args->getObjectManager();
        $unit = $manager->getUnitOfWork();
        foreach ($unit->getScheduledEntityInsertions() as $position) {
            if (!$position instanceof Detail || (int) $position->getMode() !== CartPositionsMode::VOUCHER || $position->getVoucherType() !== null) {
                continue;
            }
            $type = ($this->types)()->find((int) $position->getArticleId(), (string) $position->getArticleNumber());
            if ($type !== null) {
                $position->setVoucherType($type->value);
                $unit->recomputeSingleEntityChangeSet($manager->getClassMetadata(Detail::class), $position);
            }
        }
    }
}
