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

namespace Nuevo5\PluginSdk\Internal;

use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Events;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\StatusChange;
use Psr\Log\LoggerInterface;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Detail;
use Shopware\Models\Article\Download;
use Shopware\Models\Article\Esd;
use Shopware\Models\Article\Image;
use Shopware\Models\Article\Image\Mapping;
use Shopware\Models\Article\Image\Rule;
use Shopware\Models\Article\Link;
use Shopware\Models\Article\Price;
use Shopware\Models\Article\SeoCategory;
use Shopware\Models\Article\Supplier;
use Shopware\Models\Config\Element;
use Shopware\Models\Config\Value;
use Shopware\Models\Customer\Address;
use Shopware\Models\Customer\Customer;
use Shopware\Models\Customer\PaymentData;
use Shopware\Models\Order\Billing;
use Shopware\Models\Order\Detail as OrderDetail;
use Shopware\Models\Order\Document\Document;
use Shopware\Models\Order\Esd as OrderEsd;
use Shopware\Models\Order\Order;
use Shopware\Models\Order\Shipping;
use Shopware\Models\Order\Status;
use Throwable;

/**
 * Reports what is saved through Doctrine.
 *
 * Doctrine dispatches onFlush before flush() begins its transaction. What is reported there would survive a rollback
 * of that transaction, therefore the changes are read once it has begun ({@see ChangeCollector::forNextLevel()}).
 * New records follow in postPersist, when their ids are known; that is within the transaction. Deleted ones are read
 * before the deletion, because Doctrine empties the id before postRemove. onFlush is needed in any case: changed
 * assignments (for example of categories) dispatch no event at the model.
 */
final class DoctrineChanges implements EventSubscriber
{
    private const RECORDS = [
        Order::class => ChangedEntity::Order,
        Customer::class => ChangedEntity::Customer,
        Article::class => ChangedEntity::Article,
        Detail::class => ChangedEntity::Variant,
        Supplier::class => ChangedEntity::Manufacturer,
    ];

    /**
     * Models that count as part of another record: associations to it (the first one that is set) and the name of the
     * field there. The part may again belong to a part.
     */
    private const PARTS = [
        Address::class => [['customer'], 'addresses'],
        PaymentData::class => [['customer'], 'paymentData'],
        'Shopware\Models\Attribute\Customer' => [['customer'], 'attribute'],
        'Shopware\Models\Attribute\CustomerAddress' => [['customerAddress'], 'attribute'],
        OrderDetail::class => [['order'], 'details'],
        Billing::class => [['order'], 'billing'],
        Shipping::class => [['order'], 'shipping'],
        Document::class => [['order'], 'documents'],
        OrderEsd::class => [['order'], 'esd'],
        'Shopware\Models\Attribute\Order' => [['order'], 'attribute'],
        'Shopware\Models\Attribute\OrderDetail' => [['orderDetail'], 'attribute'],
        'Shopware\Models\Attribute\OrderBilling' => [['orderBilling'], 'attribute'],
        'Shopware\Models\Attribute\OrderShipping' => [['orderShipping'], 'attribute'],
        'Shopware\Models\Attribute\Document' => [['document'], 'attribute'],
        Price::class => [['detail'], 'prices'],
        Esd::class => [['articleDetail'], 'esd'],
        'Shopware\Models\Attribute\ArticlePrice' => [['articlePrice'], 'attribute'],
        'Shopware\Models\Attribute\Article' => [['articleDetail'], 'attribute'],
        Image::class => [['article', 'articleDetail', 'parent'], 'images'],
        Mapping::class => [['image'], 'mappings'],
        Rule::class => [['mapping'], 'rules'],
        Link::class => [['article'], 'links'],
        Download::class => [['article'], 'downloads'],
        SeoCategory::class => [['article'], 'seoCategories'],
        'Shopware\Models\Attribute\ArticleImage' => [['articleImage'], 'attribute'],
        'Shopware\Models\Attribute\ArticleLink' => [['articleLink'], 'attribute'],
        'Shopware\Models\Attribute\ArticleDownload' => [['articleDownload'], 'attribute'],
        'Shopware\Models\Attribute\ArticleSupplier' => [['articleSupplier'], 'attribute'],
    ];

    /**
     * Fields that change without anybody changing the record: signing in, time of the last change, derived tables
     */
    private const IGNORED = [
        Order::class => ['changed'],
        Customer::class => ['changed', 'lastLogin', 'sessionId', 'failedLogins', 'lockedUntil', 'doubleOptinEmailSentDate'],
        Article::class => ['changed', 'allCategories'],
        Supplier::class => ['changed'],
    ];

    public function __construct(private readonly ChangeCollector $collector, private readonly LoggerInterface $logger)
    {
    }

    public function getSubscribedEvents(): array
    {
        return [Events::onFlush, Events::postPersist, Events::postFlush];
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        if ($this->collector->isActive()) {
            $models = $event->getObjectManager();
            $this->collector->forNextLevel(fn () => $this->guard(fn () => $this->scheduled($models)));
        }
    }

    /**
     * Without changes flush() ends without a transaction. The next one of somebody else must not take over records that
     * are marked for deletion by then, but not deleted yet.
     */
    public function postFlush(): void
    {
        $this->collector->noNextLevel();
    }

    public function postPersist(PostPersistEventArgs $event): void
    {
        if ($this->collector->isActive()) {
            $this->guard(fn () => $this->created($event->getObjectManager(), $event->getObject()));
        }
    }

    /**
     * A change that cannot be reported must not prevent saving.
     *
     * @param callable(): void $work
     */
    private function guard(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $exception) {
            $this->logger->error('Plugin SDK: a saved change could not be reported.', ['exception' => $exception]);
        }
    }

    private function scheduled(EntityManagerInterface $models): void
    {
        $unit = $models->getUnitOfWork();
        foreach ($unit->getScheduledEntityUpdates() as $entity) {
            $this->updated($models, $entity, $unit->getEntityChangeSet($entity));
        }
        foreach ([$unit->getScheduledCollectionUpdates(), $unit->getScheduledCollectionDeletions()] as $collections) {
            foreach ($collections as $collection) {
                $owner = $collection->getOwner();
                if ($owner !== null && $collection->getMapping()->isManyToManyOwningSide() && !$unit->isScheduledForInsert($owner)) {
                    $this->updated($models, $owner, [$collection->getMapping()->fieldName => []]);
                }
            }
        }
        foreach ($unit->getScheduledEntityDeletions() as $entity) {
            $class = $models->getClassMetadata($entity::class)->getName();
            $record = self::RECORDS[$class] ?? null;
            if ($record === null) {
                $this->part($models, $entity);
            } elseif (!$entity instanceof Order || self::id($models, $entity->getOrderStatus()) !== CancelledOrders::STATUS) {
                $this->collector->record($record, ChangeType::Deleted, [self::id($models, $entity)]);
            }
        }
    }

    private function created(EntityManagerInterface $models, object $entity): void
    {
        $record = self::RECORDS[$models->getClassMetadata($entity::class)->getName()] ?? null;
        if ($record === null) {
            $this->part($models, $entity);
        } elseif (!$entity instanceof Order || self::id($models, $entity->getOrderStatus()) !== CancelledOrders::STATUS) {
            $this->collector->record($record, ChangeType::Created, [self::id($models, $entity)]);
        }
    }

    /**
     * @param array<string, mixed> $changes old and new value by field
     */
    private function updated(EntityManagerInterface $models, object $entity, array $changes): void
    {
        $class = $models->getClassMetadata($entity::class)->getName();
        $record = self::RECORDS[$class] ?? null;
        $fields = array_values(array_diff(array_keys($changes), self::IGNORED[$class] ?? []));
        if ($fields === []) {
            return;
        }
        if ($record === null) {
            $this->part($models, $entity);

            return;
        }
        $status = null;
        if ($entity instanceof Order) {
            $order = self::change($models, $changes['orderStatus'] ?? null);
            $payment = self::change($models, $changes['paymentStatus'] ?? null);
            if ($order !== null && $order[0] === CancelledOrders::STATUS) {
                // A cancelled order becomes a real one
                $this->collector->record($record, ChangeType::Created, [self::id($models, $entity)]);

                return;
            }
            if ($order !== null || $payment !== null) {
                $status = new StatusChange($order[0] ?? null, $order[1] ?? null, $payment[0] ?? null, $payment[1] ?? null);
            }
        }
        $this->collector->record($record, ChangeType::Updated, [self::id($models, $entity)], $fields, $status);
    }

    /**
     * Reports the record a model belongs to.
     */
    private function part(EntityManagerInterface $models, object $entity): void
    {
        $field = null;
        $isAttribute = false;
        while (true) {
            $metadata = $models->getClassMetadata($entity::class);
            $class = $metadata->getName();
            if (isset(self::RECORDS[$class])) {
                break;
            }
            if ($entity instanceof Value) {
                $element = $entity->getElement();
                if ($element instanceof Element) {
                    $this->collector->record(ChangedEntity::Setting, ChangeType::Updated, [self::id($models, $element)], [$element->getName()]);
                }

                return;
            }
            if (!isset(self::PARTS[$class])) {
                return;
            }
            [$associations, $field] = self::PARTS[$class];
            $isAttribute = $class === 'Shopware\Models\Attribute\Article';
            $parent = null;
            foreach ($associations as $association) {
                $parent ??= $metadata->hasAssociation($association) ? $metadata->getFieldValue($entity, $association) : null;
            }
            if (!\is_object($parent)) {
                return;
            }
            $entity = $parent;
        }
        if ($field === null) {
            return;
        }
        $this->collector->record(self::RECORDS[$class], ChangeType::Updated, [self::id($models, $entity)], [$field]);
        // The free text fields of an article are those of its main variant
        if ($isAttribute && $entity instanceof Detail && $entity->getKind() === 1) {
            $article = $metadata->getFieldValue($entity, 'article');
            if (\is_object($article)) {
                $this->collector->record(ChangedEntity::Article, ChangeType::Updated, [self::id($models, $article)], [$field]);
            }
        }
    }

    /**
     * @return array{0: ?int, 1: ?int}|null ids of the old and the new status, null if it did not change
     */
    private static function change(EntityManagerInterface $models, mixed $change): ?array
    {
        if (!\is_array($change)) {
            return null;
        }
        [$old, $new] = $change;

        return [
            $old instanceof Status ? self::id($models, $old) : null,
            $new instanceof Status ? self::id($models, $new) : null,
        ];
    }

    /**
     * Without loading a model that is only referred to. 0 if it is not saved yet.
     */
    private static function id(EntityManagerInterface $models, ?object $entity): int
    {
        if ($entity === null) {
            return 0;
        }
        $unit = $models->getUnitOfWork();
        $id = $unit->isInIdentityMap($entity)
            ? $unit->getEntityIdentifier($entity)
            : $models->getClassMetadata($entity::class)->getIdentifierValues($entity);

        return (int) reset($id);
    }
}
