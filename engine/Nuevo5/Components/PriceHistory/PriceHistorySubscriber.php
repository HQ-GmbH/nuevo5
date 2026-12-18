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

namespace Nuevo5\Components\PriceHistory;

use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Shopware\Models\Article\Price;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Records every change of a price made through the models (backend, REST API, imports via models) in the price
 * history. Writes that bypass the models are caught by PriceHistorySynchronizer (cron job).
 */
class PriceHistorySubscriber implements EventSubscriber
{
    public function __construct(private readonly ContainerInterface $container)
    {
    }

    public function getSubscribedEvents(): array
    {
        return [Events::postPersist, Events::postUpdate, Events::postRemove];
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $this->handle($args->getObject(), false);
    }

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        $this->handle($args->getObject(), false);
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $this->handle($args->getObject(), true);
    }

    private function handle(object $entity, bool $removed): void
    {
        if (!$entity instanceof Price) {
            return;
        }

        try {
            $detail = $entity->getDetail();
            $group = $entity->getCustomerGroup();
            if ($detail === null || $group === null || $detail->getId() === null) {
                return;
            }

            $pseudo = $entity->getPseudoPrice();
            $this->container->get(PriceHistoryRecorder::class)->record(
                (int) $detail->getId(),
                (string) $group->getKey(),
                (int) $entity->getFrom(),
                $removed ? null : (float) $entity->getPrice(),
                $removed || $pseudo === null ? null : (float) $pseudo
            );
        } catch (Throwable) {
            // Saving a price must not fail because of the history. The cron job records the change afterwards.
        }
    }
}
