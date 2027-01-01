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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Order\OrderBatchActions;
use Nuevo5\AdminApi\Order\OrderBatchInput;
use Nuevo5\AdminApi\Order\OrderBatchItem;
use Nuevo5\AdminApi\Order\OrderBatchOperations;
use Nuevo5\AdminApi\Order\OrderDocuments;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Batch processing of orders (step C3b7, docs/BACKEND-ARCHITEKTUR.md), as the batch window of the order module of the
 * Ext JS backend (Shopware_Controllers_Backend_Order: batchProcess, mergeDocuments).
 *
 * The batch works on a few orders per request, so the client shows the progress and can stop between requests.
 * Each order is processed on its own: an error of one order does not stop the others. Mails are drafted here and
 * sent with POST /orders/{id}/mail, so the same checks and events apply as for a single order. Larger numbers of orders
 * run in the background instead ({@see OrderBatchRunController}).
 *
 * Unlike the Ext JS backend: accounting documents (everything but delivery notes) are never created again over an
 * existing one (GoBD, see OrderDocuments); a cancellation cancels the newest invoice of the order.
 *
 * Privileges: "order" "update" for the batch, "read" for the merged PDF.
 */
final class OrderBatchController
{
    /**
     * Orders per request; the client sends fewer to show the progress.
     */
    public const MAX_ORDERS = 50;

    /**
     * Orders of one merged PDF.
     */
    public const MAX_MERGE = 200;

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderDocuments $documents,
        private readonly OrderLabels $labels,
        private readonly OrderBatchInput $input,
        private readonly OrderBatchActions $actions,
    ) {
    }

    /**
     * Processes orders: order and/or payment status, a document of one type and the draft of a mail, in this order
     * per order. "document": {"typeId": int, "overwrite": bool}; an existing document of the type is kept and named
     * in "documentSkipped" (accounting documents always, delivery notes unless "overwrite"). "mail": draft of the
     * status mail if a status changed, else of the template of the document type, else of the default template;
     * "attachDocument": the newest document of the type as attachment of the draft. Without template for the new
     * status there is no draft, as for a single order.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/orders/batch', methods: ['POST'], name: 'orders.batch', acl: 'order:update')]
    public function batch(Request $request, AdminApiContext $context): array
    {
        ['orderIds' => $orderIds, 'operations' => $operations] = $this->input->parse(JsonBody::decode($request), self::MAX_ORDERS);
        $items = [];
        foreach ($orderIds as $orderId) {
            $items[] = $this->process($orderId, $operations, $context);
        }

        return ['items' => $items];
    }

    /**
     * One PDF of the documents of one type of the given orders ("orderIds": comma-separated, at most 200;
     * "typeId"), in the order of the ids, as the merged document of the batch window of the Ext JS backend. 404 if
     * none of the orders has such a document.
     */
    #[AdminRoute(path: '/orders/documents/merged', methods: ['GET'], name: 'orders.documents.merged', acl: 'order:read', query: ['download', 'orderIds', 'typeId'])]
    public function merged(Request $request, AdminApiContext $context): Response
    {
        $ids = $request->query->get('orderIds');
        $typeId = $request->query->get('typeId');
        $errors = [];
        $orderIds = [];
        if (!\is_string($ids) || preg_match('/^[1-9][0-9]{0,9}(,[1-9][0-9]{0,9})*$/', $ids) !== 1) {
            $errors[] = ['field' => 'orderIds', 'code' => 'required'];
        } else {
            $orderIds = array_values(array_unique(array_map('intval', explode(',', $ids))));
            if (\count($orderIds) > self::MAX_MERGE) {
                $errors[] = ['field' => 'orderIds', 'code' => 'length'];
            }
        }
        $type = \is_string($typeId) && ctype_digit($typeId) ? $this->documents->type((int) $typeId) : null;
        if ($type === null) {
            $errors[] = ['field' => 'typeId', 'code' => $typeId === null ? 'required' : 'option'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        \assert($type !== null);

        // only orders of the list, in the order of the request
        $known = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM s_order WHERE id IN (?) AND ordernumber IS NOT NULL AND status <> -1',
            [$orderIds],
            [ArrayParameterType::INTEGER]
        ));
        $orderIds = array_values(array_filter($orderIds, static fn (int $id): bool => \in_array($id, $known, true)));
        $pdf = $orderIds === [] ? null : $this->documents->merge($orderIds, $type['id']);
        if ($pdf === null) {
            throw ProblemException::notFound('None of the orders has a document of this type.');
        }

        return OrderDocumentController::pdf($pdf, $type['key'] . '.pdf', $request->query->getBoolean('download'));
    }

    /**
     * One order of the immediate batch. The runs in the background work with the same actions but remember every step
     * ({@see \Nuevo5\AdminApi\Order\OrderBatchProcessor}).
     *
     * @return array<string, mixed>
     */
    private function process(int $orderId, OrderBatchOperations $operations, AdminApiContext $context): array
    {
        $item = [
            'id' => $orderId,
            'number' => null,
            'ok' => false,
            'orderStatus' => null,
            'paymentStatus' => null,
            'document' => null,
            'documentSkipped' => null,
            'mail' => null,
            'mailSkipped' => null,
            'mailError' => false,
            'attachments' => [],
            'error' => null,
        ];
        $number = $this->actions->orderNumber($orderId);
        if ($number === null) {
            $item['error'] = ['status' => 404, 'code' => 'not_found', 'detail' => 'Unknown order.'];

            return $item;
        }
        $item['number'] = $number;

        try {
            $statusTemplate = null;
            if ($operations->changesStatus()) {
                $before = $this->actions->statuses($orderId);
                $this->actions->changeStatus($orderId, $operations->orderStatusId, $operations->paymentStatusId);
                $statusTemplate = OrderBatchOperations::statusTemplate($before, [$operations->orderStatusId ?? $before[0], $operations->paymentStatusId ?? $before[1]]);
            }
            $template = $statusTemplate;
            $type = $operations->type;
            if ($type !== null) {
                $result = $this->actions->locked($orderId, function () use ($orderId, $type, $operations, $context): array {
                    $existing = $this->actions->documents($orderId, $type['id']);
                    if ($existing !== [] && OrderDocuments::isAccounting($type['key'])) {
                        return ['documentSkipped' => 'accounting_document_exists'];
                    }
                    if ($existing !== [] && !$operations->overwrite) {
                        return ['documentSkipped' => 'document_exists'];
                    }

                    try {
                        return ['document' => $this->actions->createDocument($orderId, $type, $context)];
                    } catch (ProblemException $exception) {
                        // The invoice has a credit note or cancellation of the other type: it keeps its documents
                        if (($exception->toArray()['code'] ?? null) !== 'accounting_document_exists') {
                            throw $exception;
                        }

                        return ['documentSkipped' => 'accounting_document_exists'];
                    }
                });
                $item = array_merge($item, $result);
                if ($template === null && $this->actions->hasTemplate('document_' . $type['key'])) {
                    $template = 'document_' . $type['key'];
                }
                if ($operations->attachDocument) {
                    $newest = OrderDocuments::attachment($this->actions->documents($orderId, $type['id']), $type['key'], $item['document']['id'] ?? null);
                    $item['attachments'] = $newest === null ? [] : [$newest['id']];
                }
            }
            $exists = $type !== null && $this->actions->documents($orderId, $type['id']) !== [];
            if ($operations->mail && $operations->leavesNothingToTell($statusTemplate, $item['document'] !== null, $item['attachments'], $exists)) {
                $item['mailSkipped'] = OrderBatchItem::MAIL_NOTHING_CHANGED;
            } elseif ($operations->mail) {
                // null without template for the new status, as PUT /orders/{id}/status
                try {
                    $item['mail'] = $this->actions->draft($orderId, $template ?? OrderStatusController::DEFAULT_TEMPLATE);
                } catch (Throwable) {
                    // as for a single order: the rest is saved, only the mail could not be prepared
                    $item['mailError'] = true;
                }
            }
            $item['ok'] = true;
        } catch (ProblemException $exception) {
            $problem = $exception->toArray();
            $item['error'] = ['status' => $exception->getStatus(), 'code' => \is_string($problem['code'] ?? null) ? $problem['code'] : null, 'detail' => \is_string($problem['detail'] ?? null) ? $problem['detail'] : null];
        } catch (Throwable) {
            $item['error'] = ['status' => 500, 'code' => 'failed', 'detail' => 'The order could not be processed.'];
        }

        [$orderStatusId, $paymentStatusId] = $this->actions->statuses($orderId);
        $states = $this->labels->forUser($context)->states();
        $item['orderStatus'] = OrderLabels::state($states['state'], $orderStatusId);
        $item['paymentStatus'] = OrderLabels::state($states['payment'], $paymentStatusId);

        return $item;
    }
}
