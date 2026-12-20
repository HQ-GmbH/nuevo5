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

namespace Nuevo5\Components\Configurator;

use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Shopware\Models\Article\Article as Product;
use Shopware\Models\Article\Configurator\Set;

/**
 * Removes the configurator set of a deleted article when it is not public and no other article uses it, together
 * with its group and option relations (the groups and options stay; they are shared by all articles).
 *
 * Works on the model level, so it covers every way of deleting an article through the models: the REST resource
 * (Admin API, REST API, ArticleList::deleteProductAction), the classic article module (Article::deleteAction) and
 * plugins. Shopware 5 left these sets behind, which blocked deleting their groups and options.
 */
class ConfiguratorSetSubscriber implements EventSubscriber
{
    public function getSubscribedEvents(): array
    {
        return [Events::onFlush];
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();

        $deletedArticles = [];
        $candidates = [];
        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            if (!$entity instanceof Product || (int) $entity->getId() <= 0) {
                continue;
            }
            $deletedArticles[] = (int) $entity->getId();
            $set = $entity->getConfiguratorSet();
            if ($set instanceof Set && (int) $set->getId() > 0 && !$set->getPublic() && !$unitOfWork->isScheduledForDelete($set)) {
                $candidates[(int) $set->getId()] = $set;
            }
        }
        if ($candidates === []) {
            return;
        }

        // An article saved in the same flush may just have been given the set.
        foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityUpdates()] as $entity) {
            $set = $entity instanceof Product ? $entity->getConfiguratorSet() : null;
            if ($set instanceof Set) {
                unset($candidates[(int) $set->getId()]);
            }
        }

        $used = ConfiguratorSetCleanup::usedSetIds($entityManager->getConnection(), array_keys($candidates), $deletedArticles);
        foreach ($candidates as $id => $set) {
            if (!isset($used[$id])) {
                // Deleted in this flush, after the article; cascades to dependencies and price surcharges.
                $entityManager->remove($set);
            }
        }
    }
}
