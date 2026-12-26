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

namespace Nuevo5\Components\Config\Secret;

use Closure;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Shopware\Models\Config\Value;

/**
 * Encrypts secret settings that are saved with the model Shopware\Models\Config\Value.
 */
final class SettingValueSubscriber implements EventSubscriber
{
    /**
     * @param Closure(): SettingSecrets $secrets needs the connection, which needs the subscribers
     */
    public function __construct(private readonly Closure $secrets)
    {
    }

    public function getSubscribedEvents(): array
    {
        return [Events::onFlush];
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $models = $event->getObjectManager();
        $unit = $models->getUnitOfWork();
        foreach ([$unit->getScheduledEntityInsertions(), $unit->getScheduledEntityUpdates()] as $entities) {
            foreach ($entities as $entity) {
                if ($entity instanceof Value && $entity->seal(($this->secrets)())) {
                    $unit->recomputeSingleEntityChangeSet($models->getClassMetadata(Value::class), $entity);
                }
            }
        }
    }
}
