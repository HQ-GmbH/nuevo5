<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-23; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\MultiEdit\Resource\Product;

use Doctrine\ORM\Query\Expr\Literal;
use Exception;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\Components\Dbal\Connection;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use RuntimeException;
use Shopware\Components\MultiEdit\Resource\Product;
use Shopware\Models\MultiEdit\Queue;
use Shopware_Components_Config;

/**
 * The batch process resource handles the batch processes for updating products
 */
class BatchProcess
{
    /**
     * Issue SW-23934
     *
     * Due to a problem in PHP (https://bugs.php.net/bug.php?id=70110) long values can lead to a problem parsing the DQL
     */
    public const MAX_VALUE_LENGTH = 2700;

    /**
     * Reference to an instance of the DqlHelper
     *
     * @var DqlHelper
     */
    protected $dqlHelper;

    /**
     * Reference to an instance of the filterResource
     *
     * @var Filter
     */
    protected $filterResource;

    /**
     * @var Product\Queue
     */
    protected $queueResource;

    /**
     * Reference to the config instance
     *
     * @var Shopware_Components_Config
     */
    protected $configResource;

    /**
     * @var ChangeReports|null
     */
    private $changes;

    public function __construct(DqlHelper $dqlHelper, Filter $filter, Product\Queue $queue, Shopware_Components_Config $config, ?ChangeReports $changes = null)
    {
        $this->changes = $changes;
        $this->dqlHelper = $dqlHelper;
        $this->filterResource = $filter;
        $this->queueResource = $queue;
        $this->configResource = $config;
    }

    /**
     * @return DqlHelper
     */
    public function getDqlHelper()
    {
        return $this->dqlHelper;
    }

    /**
     * @return Filter
     */
    public function getFilter()
    {
        return $this->filterResource;
    }

    /***
     * @return Queue
     */
    public function getQueue()
    {
        return $this->queueResource;
    }

    /**
     * @return Shopware_Components_Config
     */
    public function getConfig()
    {
        return $this->configResource;
    }

    /**
     * Generates a list of editable columns and the known operators
     *
     * @throws RuntimeException When the column was not defined
     *
     * @return array<string, array<string>>
     */
    public function getEditableColumns()
    {
        $columns = $this->getDqlHelper()->getColumnsForProductListing();

        foreach ($columns as $key => $config) {
            $attribute = $config['entity'] . '.' . $config['field'];

            if (!$config['editable']) {
                continue;
            }

            // Do not allow overriding
            if (!isset($columns[$attribute])) {
                $columns[$attribute] = $config;
            }
            unset($columns[$key]);
        }

        $attributes = [];
        foreach ($columns as $attribute => $config) {
            $type = $config['type'];

            // Disallow any ID field to be set.
            if (!$config['editable']) {
                continue;
            }

            switch ($type) {
                case 'integer':
                case 'bigint':
                case 'decimal':
                case 'float':
                    $attributes[$attribute] = ['set', 'add', 'subtract', 'divide', 'multiply'];
                    break;

                case 'text':
                case 'string':
                    $attributes[$attribute] = ['set', 'prepend', 'append', 'removeString'];
                    break;

                case 'boolean':
                    $attributes[$attribute] = ['set'];
                    break;

                case 'date':
                    $attributes[$attribute] = ['set'];
                    break;

                case 'datetime':
                    $attributes[$attribute] = ['set'];
                    break;

                default:
                    throw new RuntimeException(sprintf('Column with type %s was not configured, yet', $type));
            }
        }

        return $attributes;
    }

    /**
     * Will apply a operation list to a given $detailIds. As the operations are grouped by entity, we just need one
     * update query and are able to apply modifications within one query
     *
     * @param array $operations
     * @param int[] $detailIds
     */
    public function applyOperations($operations, $detailIds)
    {
        // Get prefix from first entry
        list($prefix, $column) = explode('.', $operations[0]['column']);

        $entity = $this->getDqlHelper()->getEntityForPrefix($prefix);

        $builder = $this->getDqlHelper()->getEntityManager()->createQueryBuilder()
            ->update($entity, $prefix);

        $columnInfo = $this->getDqlHelper()->getColumnsForProductListing();

        $ids = $this->getDqlHelper()->getIdForForeignEntity($prefix, $detailIds);
        $builder->where($builder->expr()->in($prefix . '.id', $ids));

        foreach ($operations as $operation) {
            list($prefix, $column) = explode('.', $operation['column']);

            $type = $columnInfo[ucfirst($prefix) . ucfirst($column)]['type'];
            if ($operation['value'] && \in_array($type, ['decimal', 'integer', 'float'], true)) {
                $operation['value'] = str_replace(',', '.', $operation['value']);
            }

            // In set mode: If column is nullable and value is "" - set it to null
            if ($operation['operator'] === 'set' && $columnInfo[ucfirst($prefix) . ucfirst($column)]['nullable'] && $operation['value'] == '') {
                $operationValue = 'NULL';
            } else {
                $operationValue = $builder->expr()->literal(
                    // Limiting the value length to prevent possible parsing errors
                    substr($operation['value'], 0, self::MAX_VALUE_LENGTH)
                );
            }

            switch (strtolower($operation['operator'])) {
                case 'removestring':
                    $builder->set("{$prefix}.$column", new Literal(["REPLACE({$prefix}.{$column}, $operationValue, '')"]));
                    break;

                case 'divide':
                case 'devide':
                    $builder->set("{$prefix}.$column", $builder->expr()->quot("{$prefix}.$column", $operationValue));
                    break;

                case 'multiply':
                    $builder->set("{$prefix}.$column", $builder->expr()->prod("{$prefix}.$column", $operationValue));
                    break;

                case 'add':
                    $builder->set("{$prefix}.$column", $builder->expr()->sum("{$prefix}.$column", $operationValue));
                    break;

                case 'subtract':
                    $builder->set("{$prefix}.$column", $builder->expr()->diff("{$prefix}.$column", $operationValue));
                    break;

                case 'append':
                    $builder->set("{$prefix}.$column", $builder->expr()->concat("{$prefix}.$column", $operationValue));
                    break;

                case 'prepend':
                    $builder->set("{$prefix}.$column", $builder->expr()->concat($operationValue, "{$prefix}.$column"));
                    break;

                case 'dql':
                    // This is quite limited, as many sql features are not supported. Also the update-statements
                    // are limited to the current entity, so you will not be able to set a product's name
                    // to its details number because the detail cannot be joined here.
                    if (preg_match('/\bselect\b/i', (string) preg_replace("/'(?:[^']|'')*'/", '', $operation['value'])) === 1) {
                        throw new RuntimeException('The expression must only use fields of the same entity');
                    }
                    $builder->set("{$prefix}.$column", new Literal($operation['value']));
                    break;

                case 'set':
                default:
                    $builder->set("{$prefix}.$column", $operationValue);
                    break;
            }
        }

        $builder->getQuery()->execute();
        $this->report($prefix, $operations, $detailIds);
    }

    /**
     * Updates product details within batch mode
     *
     * @param int[] $detailIds
     * @param array $nestedOperations
     *
     * @throws RuntimeException before any change if a value contains characters the columns cannot store, e.g. emojis
     */
    public function updateDetails($detailIds, $nestedOperations)
    {
        if (!TranslationStore::isStorable($nestedOperations)) {
            throw new RuntimeException('A value contains characters that cannot be stored, e.g. emojis. This step changed nothing.');
        }

        $entityManager = $this->getDqlHelper()->getEntityManager();

        $nestedOperations = $this->getDqlHelper()->groupOperations($nestedOperations);

        foreach ($nestedOperations as $prefix => $operations) {
            if (empty($prefix)) {
                continue;
            }

            $this->applyOperations($operations, $detailIds);
        }

        $entityManager->flush();

        // nuevo5: the form is called "MultiEdit"; with the former name the setting had no effect
        if (!$this->getConfig()->getByNamespace('MultiEdit', 'clearCache', false)) {
            return;
        }

        $productIds = array_unique($this->getDqlHelper()->getIdForForeignEntity('article', $detailIds));
        Connection::runAfterCommit($entityManager->getConnection(), function () use ($productIds): void {
            $events = $this->getDqlHelper()->getEventManager();
            // Many single pages take longer than all at once
            if (\count($productIds) > ContentRefresh::MAX_SINGLE) {
                $events->notify('Shopware_Plugins_HttpCache_ClearCache', ['subject' => $this]);

                return;
            }
            foreach ($productIds as $productId) {
                $events->notify('Shopware_Plugins_HttpCache_InvalidateCacheId', ['subject' => $this, 'cacheId' => 'a' . $productId]);
            }
        });
    }

    /**
     * Batch processes a given queue
     *
     * @param int $queueId
     *
     * @throws RuntimeException
     *
     * @return array{totalCount: int, remaining: int, done: bool, processed: int}
     */
    public function batchProcess($queueId)
    {
        $entityManager = $this->getDqlHelper()->getEntityManager();
        $connection = $entityManager->getConnection();

        /** @var Queue|null $queue */
        $queue = $entityManager->find(Queue::class, $queueId);

        if (!$queue) {
            throw new RuntimeException(sprintf('Queue with ID %s not found', $queueId));
        }

        $operations = json_decode($queue->getOperations(), true);

        // Wrap all this into a transaction in order to speed up the progress
        // and to be able to roll it back at some point
        $connection->beginTransaction();

        try {
            $details = $this->getQueue()->pop($queueId, $this->getConfig()->getByNamespace('MultiEdit', 'batchItemsPerRequest', 512));

            if (!empty($details)) {
                $this->updateDetails($details, $operations);
                $connection->commit();
            }
        } catch (Exception $e) {
            $connection->rollBack();
            throw new RuntimeException(sprintf('Error updating details: %s', $e->getMessage()), 0, $e);
        }
        $remaining = $queue->getArticleDetails()->count();

        if ($remaining === 0) {
            $entityManager->remove($queue);
            $entityManager->flush();
        }

        return [
            'totalCount' => $queue->getInitialSize(),
            'remaining' => $remaining,
            'done' => $remaining === 0,
            'processed' => $queue->getInitialSize() - $remaining,
        ];
    }

    /**
     * nuevo5: tells plugins about the change (plugin SDK).
     *
     * @param array<array<string, mixed>> $operations of one entity
     * @param int[]                       $detailIds
     */
    private function report(string $prefix, array $operations, array $detailIds): void
    {
        $fields = array_map(static fn (array $operation): string => explode('.', $operation['column'])[1], $operations);
        switch (strtolower($prefix)) {
            case 'article':
                $this->changes?->updated(ChangedEntity::Article, $this->getDqlHelper()->getIdForForeignEntity('article', $detailIds), ...$fields);
                break;
            case 'supplier':
                $this->changes?->updated(ChangedEntity::Manufacturer, $this->getDqlHelper()->getIdForForeignEntity('supplier', $detailIds), ...$fields);
                break;
            case 'detail':
                $this->changes?->updated(ChangedEntity::Variant, $detailIds, ...$fields);
                break;
            case 'price':
                $this->changes?->updated(ChangedEntity::Variant, $detailIds, 'prices');
                break;
            case 'attribute':
                foreach ($detailIds as $detailId) {
                    $this->changes?->attributes('s_articles_attributes', $detailId);
                }
                break;
        }
    }
}
