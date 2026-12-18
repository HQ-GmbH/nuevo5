<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle;

use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Shopware\Bundle\ESIndexingBundle\Struct\Backlog;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Model\ModelEntity;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Category\Category AS CategoryModel;
use Shopware\Models\Article\Supplier AS SupplierModel;
use Shopware\Models\Emotion\Emotion AS EmotionModel;
use Shopware\Models\Blog\Blog AS BlogModel;
use Shopware\Models\Site\Site AS SiteModel;

/**
 * Description of ORMBacklogSubscriber
 *
 * @author christopher
 */
class ORMBacklogSubscriber implements EventSubscriber {

    const EVENT_CATEGORY_DELETED = 'category_deleted';
    const EVENT_CATEGORY_INSERTED = 'category_inserted';
    const EVENT_CATEGORY_UPDATE = 'category_updated';
    const EVENT_SUPPLIER_DELETED = 'supplier_deleted';
    const EVENT_SUPPLIER_INSERTED = 'supplier_inserted';
    const EVENT_SUPPLIER_UPDATE = 'supplier_updated';
    const EVENT_EMOTION_DELETED = 'emotion_deleted';
    const EVENT_EMOTION_INSERTED = 'emotion_inserted';
    const EVENT_EMOTION_UPDATE = 'emotion_updated';
    const EVENT_BLOG_DELETED = 'blog_deleted';
    const EVENT_BLOG_INSERTED = 'blog_inserted';
    const EVENT_BLOG_UPDATE = 'blog_updated';
    const EVENT_SITE_DELETED = 'site_deleted';
    const EVENT_SITE_INSERTED = 'site_inserted';
    const EVENT_SITE_UPDATE = 'site_updated';

    /**
     * @var Backlog[]
     */
    private $queue = [];

    /**
     * @var array
     */
    private $inserts;

    /**
     * @var bool
     */
    private $eventRegistered = false;

    /**
     * @var Container
     */
    private $container;

    /**
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }

    public function getSubscribedEvents() {
        return [
            Events::onFlush,
            Events::postFlush
        ];
    }

    /**
     * @param OnFlushEventArgs $eventArgs
     */
    public function onFlush(OnFlushEventArgs $eventArgs) {
        /** @var $em ModelManager */
        $em = $eventArgs->getEntityManager();
        $uow = $em->getUnitOfWork();

        // Entity deletions
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $backlog = $this->getDeleteBacklog($entity);
            if (!$backlog) {
                continue;
            }
            $this->queue[] = $backlog;
        }

        // Entity Insertions
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $this->inserts[] = $entity;
        }

        // Entity updates
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $backlog = $this->getUpdateBacklog($entity);
            if (!$backlog) {
                continue;
            }
            $this->queue[] = $backlog;
        }
    }

    /**
     * @param PostFlushEventArgs $eventArgs
     */
    public function postFlush(PostFlushEventArgs $eventArgs) {
        if(is_array($this->inserts)){
            foreach ($this->inserts as $entity) {
                $backlog = $this->getInsertBacklog($entity);
                if (!$backlog) {
                    continue;
                }
                $this->queue[] = $backlog;
            }
        }
        
        $this->inserts = [];

        $this->registerShutdownListener();
    }

    private function registerShutdownListener() {
        if ($this->eventRegistered) {
            return;
        }

        $this->eventRegistered = true;
        $this->container->get('events')->addListener(
                'Enlight_Controller_Front_DispatchLoopShutdown', function () {
            $this->processQueue();
        }
        );
    }

    private function processQueue() {
        if (empty($this->queue)) {
            return;
        }
        $this->container->get('shopware_elastic_search.backlog_processor')->add($this->queue);
        $this->queue = [];
    }

    /**
     * @param ModelEntity $entity
     * @return Backlog
     */
    private function getDeleteBacklog($entity) {
        switch (true) {
            case ($entity instanceof CategoryModel):
                return new Backlog(self::EVENT_CATEGORY_DELETED, ['id' => $entity->getId()]);
            case ($entity instanceof SupplierModel):
                return new Backlog(self::EVENT_SUPPLIER_DELETED, ['id' => $entity->getId()]);
            case ($entity instanceof EmotionModel):
                return new Backlog(self::EVENT_EMOTION_DELETED, ['id' => $entity->getId()]);
            case ($entity instanceof BlogModel):
                return new Backlog(self::EVENT_BLOG_DELETED, ['id' => $entity->getId()]);
            case ($entity instanceof SiteModel):
                return new Backlog(self::EVENT_SITE_DELETED, ['id' => $entity->getId()]);
        }
    }

    /**
     * @param ModelEntity $entity
     * @return Backlog
     */
    private function getInsertBacklog($entity) {
        switch (true) {
            case ($entity instanceof CategoryModel):
                return new Backlog(self::EVENT_CATEGORY_INSERTED, ['id' => $entity->getId()]);
            case ($entity instanceof SupplierModel):
                return new Backlog(self::EVENT_SUPPLIER_INSERTED, ['id' => $entity->getId()]);
            case ($entity instanceof EmotionModel):
                return new Backlog(self::EVENT_EMOTION_INSERTED, ['id' => $entity->getId()]);
            case ($entity instanceof BlogModel):
                return new Backlog(self::EVENT_BLOG_INSERTED, ['id' => $entity->getId()]);
            case ($entity instanceof SiteModel):
                return new Backlog(self::EVENT_SITE_INSERTED, ['id' => $entity->getId()]);
        }
    }

    /**
     * @param ModelEntity $entity
     * @return Backlog
     */
    private function getUpdateBacklog($entity) {
        switch (true) {
            case ($entity instanceof CategoryModel):
                return new Backlog(self::EVENT_CATEGORY_UPDATE, ['id' => $entity->getId()]);
            case ($entity instanceof SupplierModel):
                return new Backlog(self::EVENT_SUPPLIER_UPDATE, ['id' => $entity->getId()]);
            case ($entity instanceof EmotionModel):
                return new Backlog(self::EVENT_EMOTION_UPDATE, ['id' => $entity->getId()]);
            case ($entity instanceof BlogModel):
                return new Backlog(self::EVENT_BLOG_UPDATE, ['id' => $entity->getId()]);
            case ($entity instanceof SiteModel):
                return new Backlog(self::EVENT_SITE_INSERTED, ['id' => $entity->getId()]);
        }
    }

}
