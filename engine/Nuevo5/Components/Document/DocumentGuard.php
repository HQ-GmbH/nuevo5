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

namespace Nuevo5\Components\Document;

use Closure;
use DateTimeInterface;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Events;
use Shopware\Models\Order\Document\Document;
use Shopware\Models\Order\Order;
use WeakMap;

/**
 * {@see DocumentLock} for everything that is saved through Doctrine, for example by plugins and the REST API: accounting
 * documents and orders that have one are not removed, and what makes up a document that has its number is not changed.
 * The free text fields of a document stay free.
 */
final class DocumentGuard implements EventSubscriber
{
    private const FIELDS = ['date', 'type', 'typeId', 'order', 'orderId', 'customerId', 'amount', 'documentId', 'hash'];

    /**
     * Delivery notes that the running flush deletes, with the function that records it
     *
     * @var WeakMap<Document, Closure(): void>
     */
    private WeakMap $deletions;

    /**
     * @param Closure(): DocumentLog $log the subscriber is created with the database connection and must not need it
     */
    public function __construct(private readonly Closure $log)
    {
        $this->deletions = new WeakMap();
    }

    public function getSubscribedEvents(): array
    {
        return [Events::onFlush, Events::postPersist, Events::postRemove];
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $manager = $args->getObjectManager();
        $unit = $manager->getUnitOfWork();
        $deletedOrders = [];
        $deletedDocuments = [];
        foreach ($unit->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof Order) {
                $deletedOrders[] = (int) $entity->getId();
            } elseif ($entity instanceof Document) {
                $deletedDocuments[] = $entity;
            }
        }
        $numbers = DocumentLock::numbersOf($manager->getConnection(), $deletedOrders);
        if ($numbers !== []) {
            throw new DocumentLockedException(DocumentLockedException::DELETE_ORDER, $numbers);
        }
        foreach ($deletedDocuments as $document) {
            [$key, $number] = self::stored($manager, (int) $document->getId());
            if ($number !== null && DocumentLock::isAccounting($key)) {
                throw new DocumentLockedException(DocumentLockedException::DELETE, [$number]);
            }
            $this->deletions[$document] = ($this->log)()->deletion((int) $document->getId());
        }
        foreach ($unit->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Document && $this->isChanged($unit->getEntityChangeSet($entity))) {
                [$key, $number] = self::stored($manager, (int) $entity->getId());
                if ($number !== null && !\in_array($number, ['', '0'], true) && DocumentLock::isAccounting($key)) {
                    throw new DocumentLockedException(DocumentLockedException::CHANGE, [$number]);
                }
            }
        }
    }

    /**
     * Documents that a plugin or the REST API creates without the document component.
     */
    public function postPersist(PostPersistEventArgs $args): void
    {
        $document = $args->getObject();
        if ($document instanceof Document) {
            ($this->log)()->record(DocumentLog::CREATED, [(int) $document->getId()]);
        }
    }

    /**
     * Only now is the row gone. The entry is part of the transaction of the flush: if a later step fails, neither the
     * document is deleted nor the log says so.
     */
    public function postRemove(PostRemoveEventArgs $args): void
    {
        $document = $args->getObject();
        if ($document instanceof Document && isset($this->deletions[$document])) {
            ($this->deletions[$document])();
            unset($this->deletions[$document]);
        }
    }

    /**
     * @param array<string, mixed> $changes field => old and new value
     */
    private function isChanged(array $changes): bool
    {
        foreach (self::FIELDS as $field) {
            if (!isset($changes[$field]) || !\is_array($changes[$field])) {
                continue;
            }
            [$old, $new] = $changes[$field];
            if ($field === 'hash' && (string) $old === '') {
                // The file is stored after the number by some plugins
                continue;
            }
            if ($old instanceof DateTimeInterface && $new instanceof DateTimeInterface) {
                $old = $old->format('Y-m-d');
                $new = $new->format('Y-m-d');
            }
            if (\is_scalar($old) && \is_scalar($new) ? (string) $old !== (string) $new : $old !== $new) {
                return true;
            }
        }

        return false;
    }

    /**
     * Key of the type and number as stored, whatever the model has now.
     *
     * @return array{string|null, string|null}
     */
    private static function stored(EntityManagerInterface $manager, int $documentId): array
    {
        $row = $manager->getConnection()->fetchAssociative(
            'SELECT t.`key`, doc.docID FROM s_order_documents doc LEFT JOIN s_core_documents t ON t.id = doc.type WHERE doc.id = ?',
            [$documentId]
        );

        return $row === false ? [null, null] : [$row['key'] === null ? null : (string) $row['key'], (string) $row['docID']];
    }
}
