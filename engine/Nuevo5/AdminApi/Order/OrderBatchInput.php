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

namespace Nuevo5\AdminApi\Order;

use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Order\Status;

/**
 * Checks the fields of a batch (POST /orders/batch and POST /orders/batch/runs) and, before each step of a run in the
 * background, whether status and document type still exist.
 */
class OrderBatchInput
{
    public const FIELDS = ['orderIds', 'orderStatusId', 'paymentStatusId', 'document', 'mail', 'attachDocument'];

    public function __construct(
        private readonly ModelManager $models,
        private readonly OrderDocuments $documents,
    ) {
    }

    /**
     * @param array<string, mixed> $body
     * @param bool                 $run  a run in the background, which also takes "sendMail"
     *
     * @return array{orderIds: list<int>, operations: OrderBatchOperations}
     */
    public function parse(array $body, int $maxOrders, bool $run = false): array
    {
        $errors = [];
        $fields = $run ? [...self::FIELDS, 'sendMail'] : self::FIELDS;
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, $fields, true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $ids = $body['orderIds'] ?? null;
        $orderIds = [];
        if (!\is_array($ids) || !array_is_list($ids) || $ids === []) {
            $errors[] = ['field' => 'orderIds', 'code' => 'required'];
        } else {
            $orderIds = array_values(array_unique(array_filter($ids, static fn (mixed $id): bool => \is_int($id) && $id > 0)));
            if (\count($ids) > $maxOrders || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
                $errors[] = ['field' => 'orderIds', 'code' => 'type'];
            }
        }
        [$operations, $operationErrors] = $this->operations($body);
        $errors = array_merge($errors, $operationErrors);
        if ($errors === [] && !$operations->hasWork()) {
            throw ProblemException::badRequest('Nothing to do: send a status, a document or "mail": true.');
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['orderIds' => $orderIds, 'operations' => $operations];
    }

    /**
     * Operations of a run from its table; null if a status or the document type was deleted in the meantime.
     *
     * @param array<mixed> $stored
     */
    public function restore(array $stored): ?OrderBatchOperations
    {
        [$operations, $errors] = $this->operations($stored);

        return $errors === [] && $operations->hasWork() ? $operations : null;
    }

    /**
     * @param array<mixed> $body
     *
     * @return array{0: OrderBatchOperations, 1: list<array{field: string, code: string}>}
     */
    private function operations(array $body): array
    {
        $errors = [];
        $statuses = ['orderStatusId' => null, 'paymentStatusId' => null];
        foreach (['orderStatusId' => Status::GROUP_STATE, 'paymentStatusId' => Status::GROUP_PAYMENT] as $name => $group) {
            $value = $body[$name] ?? null;
            if ($value === null) {
                continue;
            }
            // -1 ("cancelled") belongs to the module for cancelled orders, as in PUT /orders/{id}/status
            $status = \is_int($value) && !($group === Status::GROUP_STATE && $value === -1) ? $this->models->find(Status::class, $value) : null;
            if (!$status instanceof Status || $status->getGroup() !== $group) {
                $errors[] = ['field' => $name, 'code' => 'option'];
                continue;
            }
            $statuses[$name] = $status->getId();
        }
        $type = null;
        $overwrite = false;
        $document = $body['document'] ?? null;
        if ($document !== null) {
            if (!\is_array($document) || array_is_list($document)) {
                $errors[] = ['field' => 'document', 'code' => 'type'];
            } else {
                foreach (array_keys($document) as $name) {
                    if (!\in_array($name, ['typeId', 'overwrite'], true)) {
                        $errors[] = ['field' => 'document.' . $name, 'code' => 'unknown'];
                    }
                }
                $typeId = $document['typeId'] ?? null;
                $type = \is_int($typeId) ? $this->documents->type($typeId) : null;
                if ($type === null) {
                    $errors[] = ['field' => 'document.typeId', 'code' => \array_key_exists('typeId', $document) ? 'option' : 'required'];
                }
                $overwrite = $document['overwrite'] ?? false;
                if (!\is_bool($overwrite)) {
                    $errors[] = ['field' => 'document.overwrite', 'code' => 'type'];
                    $overwrite = false;
                }
            }
        }
        $flags = [];
        foreach (['mail', 'attachDocument', 'sendMail'] as $name) {
            $value = $body[$name] ?? false;
            if (!\is_bool($value)) {
                $errors[] = ['field' => $name, 'code' => 'type'];
            }
            $flags[$name] = $value === true;
        }
        if ($flags['attachDocument'] && $type === null) {
            $errors[] = ['field' => 'attachDocument', 'code' => 'document'];
        }
        if ($flags['sendMail'] && !$flags['mail']) {
            $errors[] = ['field' => 'sendMail', 'code' => 'mail'];
        }

        return [new OrderBatchOperations($statuses['orderStatusId'], $statuses['paymentStatusId'], $type, $overwrite, $flags['mail'], $flags['attachDocument'], $flags['sendMail']), $errors];
    }
}
