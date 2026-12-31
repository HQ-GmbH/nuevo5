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

namespace Nuevo5\Components\Search;

use Closure;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Shopware\Models\Category\Category;

/**
 * Notes saved categories for the search, whose index contains their names and keywords.
 */
final class CategorySubscriber implements EventSubscriber
{
    private const NOT_INDEXED = ['active', 'changed', 'parent', 'parentId', 'path', 'position'];

    /**
     * @param Closure(): SearchIndexChanges $changes created with the entity manager, which it must not need itself
     */
    public function __construct(private readonly Closure $changes)
    {
    }

    public function getSubscribedEvents(): array
    {
        return [Events::postPersist, Events::postUpdate];
    }

    public function postPersist(PostPersistEventArgs $event): void
    {
        $category = $event->getObject();
        if ($category instanceof Category) {
            ($this->changes)()->categories([(int) $category->getId()]);
        }
    }

    public function postUpdate(PostUpdateEventArgs $event): void
    {
        $category = $event->getObject();
        if ($category instanceof Category
            && array_diff(array_keys($event->getObjectManager()->getUnitOfWork()->getEntityChangeSet($category)), self::NOT_INDEXED) !== []
        ) {
            ($this->changes)()->categories([(int) $category->getId()]);
        }
    }
}
