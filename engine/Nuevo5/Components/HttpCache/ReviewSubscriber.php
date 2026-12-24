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

namespace Nuevo5\Components\HttpCache;

use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Nuevo5\Components\Dbal\Connection as ShopConnection;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Vote;
use Shopware\Models\Blog\Comment;
use Throwable;

/**
 * Renews the pages of a product or blog article when a review or comment on it appears, changes or disappears.
 *
 * Entries that wait for approval are not on any page, so submitting one does not renew anything.
 */
class ReviewSubscriber implements SubscriberInterface
{
    public function __construct(
        private readonly Enlight_Event_EventManager $events,
        private readonly LoggerInterface $logger
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        $events = [];
        foreach ([Vote::class, Comment::class] as $entity) {
            foreach (['postPersist', 'postUpdate', 'postRemove'] as $event) {
                $events[$entity . '::' . $event] = 'onChanged';
            }
        }

        return $events;
    }

    public function onChanged(Enlight_Event_EventArgs $args): void
    {
        $entity = $args->get('entity');
        $models = $args->get('entityManager');
        if (!$models instanceof ModelManager || !($entity instanceof Vote || $entity instanceof Comment)) {
            return;
        }

        $wasActive = $models->getUnitOfWork()->getEntityChangeSet($entity)['active'][0] ?? false;
        if (!$entity->getActive() && !$wasActive) {
            return;
        }

        if ($entity instanceof Vote) {
            $cacheId = 'a' . $entity->getArticle()->getId();
        } elseif ($entity->getBlog()?->getCategoryId()) {
            $cacheId = 'c' . $entity->getBlog()->getCategoryId();
        } else {
            return;
        }

        ShopConnection::runAfterCommit($models->getConnection(), function () use ($cacheId): void {
            // The entry is saved already, an unreachable cache must not make it look like a failure
            try {
                $this->events->notify('Shopware_Plugins_HttpCache_InvalidateCacheId', ['cacheId' => $cacheId]);
            } catch (Throwable $exception) {
                $this->logger->error('Renewing the pages after a change of a review failed.', ['cacheId' => $cacheId, 'exception' => $exception]);
            }
        });
    }
}
