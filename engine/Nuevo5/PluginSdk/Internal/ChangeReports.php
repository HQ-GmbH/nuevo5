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

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Search\SearchIndexChanges;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeType;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reports for places of the core that save with SQL and first have to find out which records that concerns. Does
 * nothing, and runs no query, if nobody listens. An error is logged and never prevents saving.
 */
final class ChangeReports
{
    /**
     * Records behind the tables of free text fields: table => list of entity and query for its id
     */
    private const ATTRIBUTE_TABLES = [
        's_user_attributes' => [[ChangedEntity::Customer, null, 'attribute']],
        's_user_addresses_attributes' => [[ChangedEntity::Customer, 'SELECT user_id FROM s_user_addresses WHERE id = ?', 'addresses']],
        's_order_attributes' => [[ChangedEntity::Order, null, 'attribute']],
        's_order_details_attributes' => [[ChangedEntity::Order, 'SELECT orderID FROM s_order_details WHERE id = ?', 'details']],
        's_order_billingaddress_attributes' => [[ChangedEntity::Order, 'SELECT orderID FROM s_order_billingaddress WHERE id = ?', 'billing']],
        's_order_shippingaddress_attributes' => [[ChangedEntity::Order, 'SELECT orderID FROM s_order_shippingaddress WHERE id = ?', 'shipping']],
        's_order_documents_attributes' => [[ChangedEntity::Order, 'SELECT orderID FROM s_order_documents WHERE id = ?', 'documents']],
        's_articles_attributes' => [
            [ChangedEntity::Variant, null, 'attribute'],
            [ChangedEntity::Article, 'SELECT articleID FROM s_articles_details WHERE id = ? AND kind = 1', 'attribute'],
        ],
        's_articles_prices_attributes' => [[ChangedEntity::Variant, 'SELECT articledetailsID FROM s_articles_prices WHERE id = ?', 'prices']],
        's_articles_img_attributes' => [[ChangedEntity::Article, 'SELECT articleID FROM s_articles_img WHERE id = ?', 'images']],
        's_articles_information_attributes' => [[ChangedEntity::Article, 'SELECT articleID FROM s_articles_information WHERE id = ?', 'links']],
        's_articles_downloads_attributes' => [[ChangedEntity::Article, 'SELECT articleID FROM s_articles_downloads WHERE id = ?', 'downloads']],
        's_articles_supplier_attributes' => [[ChangedEntity::Manufacturer, null, 'attribute']],
    ];

    private const TRANSLATIONS = [
        'article' => ChangedEntity::Article,
        'variant' => ChangedEntity::Variant,
        's_articles_attributes' => ChangedEntity::Variant,
        'supplier' => ChangedEntity::Manufacturer,
        's_articles_supplier_attributes' => ChangedEntity::Manufacturer,
    ];

    /**
     * @param (Closure(): SearchIndexChanges)|null $search
     */
    public function __construct(
        private readonly ChangeCollector $collector,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly ?Closure $search = null,
    ) {
    }

    /**
     * False if nobody wants to hear of changes; {@see self::ids()} runs no query then.
     */
    public function isActive(): bool
    {
        return $this->collector->isActive();
    }

    /**
     * Ids for {@see self::updated()} or {@see self::deleted()}, read before the statement that changes them; empty if
     * nobody listens.
     *
     * @param list<mixed> $parameters
     *
     * @return list<int>
     */
    public function ids(string $sql, array $parameters = []): array
    {
        if (!$this->collector->isActive()) {
            return [];
        }
        try {
            return array_map(intval(...), $this->connection->fetchFirstColumn($sql, $parameters));
        } catch (Throwable $exception) {
            $this->logger->error('Plugin SDK: the changed records could not be read.', ['exception' => $exception]);

            return [];
        }
    }

    /**
     * @param array<int|string> $ids
     */
    public function updated(ChangedEntity $entity, array $ids, string ...$fields): void
    {
        $this->collector->record($entity, ChangeType::Updated, $ids, array_values($fields));
    }

    /**
     * @param array<int|string> $ids
     */
    public function deleted(ChangedEntity $entity, array $ids): void
    {
        $this->collector->record($entity, ChangeType::Deleted, $ids);
    }

    /**
     * Free text fields saved past the models.
     */
    public function attributes(string $table, int|string $foreignKey): void
    {
        foreach (self::ATTRIBUTE_TABLES[$table] ?? [] as [$entity, $sql, $field]) {
            $this->updated($entity, $sql === null ? [$foreignKey] : $this->ids($sql, [$foreignKey]), $field);
        }
    }

    /**
     * Translations are always saved past the models.
     */
    public function translation(string $type, int|string $key): void
    {
        if (isset(self::TRANSLATIONS[$type])) {
            $this->updated(self::TRANSLATIONS[$type], [$key], 'translations');
        } elseif ($type === 'category') {
            $this->category((int) $key);
        }
    }

    /**
     * Name or keywords of a category saved past the models. Only the search hears of it, plugins and webhooks do not.
     */
    public function category(int $id): void
    {
        if ($this->search !== null && $id > 0) {
            ($this->search)()->categories([$id]);
        }
    }
}
