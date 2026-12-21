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

use DateTimeImmutable;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Order\OrderBatchBackgroundRunHandler;
use Nuevo5\AdminApi\Order\OrderBatchInput;
use Nuevo5\AdminApi\Order\OrderBatchItem;
use Nuevo5\AdminApi\Order\OrderBatchRuns;
use Nuevo5\AdminApi\Order\OrderDocuments;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batch processing of orders as a run in the background: the same fields and results as POST /orders/batch
 * ({@see OrderBatchController}), but worked on by the background worker, so that it goes on after closing the browser.
 *
 * Privileges: "order" "update" for creating, pausing, continuing, cancelling and deleting, "read" for the results. The
 * privilege is checked again before each order ({@see \Nuevo5\AdminApi\Order\OrderBatchBackgroundRunHandler}).
 */
final class OrderBatchRunController
{
    /**
     * Orders per run.
     */
    public const MAX_ORDERS = 5000;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const ORDER = ['id' => '[1-9][0-9]{0,9}', 'orderId' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly OrderBatchRuns $runs,
        private readonly OrderBatchInput $input,
        private readonly OrderDocuments $documents,
        private readonly OrderLabels $labels,
        private readonly OrderBatchBackgroundRunHandler $worker,
    ) {
    }

    /**
     * Creates a run with the fields of POST /orders/batch (at most 5000 orders) and "sendMail": true sends the mails
     * from their templates, false (default) only notes that a mail is to be written. 409 with code "orders_in_run" if
     * an open run has one of the orders.
     */
    #[AdminRoute(path: '/orders/batch/runs', methods: ['POST'], name: 'orders.batch.runs.create', acl: 'order:update')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        ['orderIds' => $orderIds, 'operations' => $operations] = $this->input->parse(JsonBody::decode($request), self::MAX_ORDERS, true);
        $runId = $this->runs->create($orderIds, $operations, RunUsers::of($context));

        return ResponseFactory::json($this->one($runId, $context), Response::HTTP_CREATED);
    }

    /**
     * The latest runs, newest first.
     *
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/orders/batch/runs', methods: ['GET'], name: 'orders.batch.runs', acl: 'order:read', query: ['limit'])]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->present($this->runs->latest(self::number($request, 'limit', 20, 100)), $context)];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/batch/runs/{id}', methods: ['GET'], name: 'orders.batch.runs.detail', acl: 'order:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->one(self::id($request), $context);
    }

    /**
     * Results per order: ?state=failed,unclear&page=1&limit=50.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int}}
     */
    #[AdminRoute(path: '/orders/batch/runs/{id}/items', methods: ['GET'], name: 'orders.batch.runs.items', acl: 'order:read', requirements: self::ID, query: ['limit', 'page', 'state'])]
    public function items(Request $request, AdminApiContext $context): array
    {
        $run = $this->run(self::id($request));
        $states = [];
        foreach (array_filter(explode(',', (string) $request->query->get('state', ''))) as $name) {
            $state = array_search($name, OrderBatchItem::STATE_NAMES, true);
            if ($state === false) {
                throw ProblemException::invalidFields([['field' => 'state', 'code' => 'option']]);
            }
            $states[] = $state;
        }
        $page = self::number($request, 'page', 1, 100000);
        $limit = self::number($request, 'limit', 50, 200);
        $result = $this->runs->items((int) $run['id'], $states, $page, $limit);

        return [
            'data' => array_map(self::presentItem(...), $result['items']),
            'meta' => ['total' => $result['total'], 'page' => $page, 'limit' => $limit],
        ];
    }

    /**
     * Stops the run after the order being worked on; {@see self::resume()} goes on.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/batch/runs/{id}/pause', methods: ['POST'], name: 'orders.batch.runs.pause', acl: 'order:update', requirements: self::ID)]
    public function pause(Request $request, AdminApiContext $context): array
    {
        $this->runs->pause(self::id($request));

        return $this->one(self::id($request), $context);
    }

    /**
     * Goes on with a paused or stopped run, from now on with the privileges of the calling user.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/batch/runs/{id}/resume', methods: ['POST'], name: 'orders.batch.runs.resume', acl: 'order:update', requirements: self::ID)]
    public function resume(Request $request, AdminApiContext $context): array
    {
        $this->runs->resume(self::id($request), RunUsers::of($context));

        return $this->one(self::id($request), $context);
    }

    /**
     * Ends the run after the order being worked on; the orders not worked on yet stay unchanged. An order at which the
     * worker was interrupted before gets its result.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/batch/runs/{id}/cancel', methods: ['POST'], name: 'orders.batch.runs.cancel', acl: 'order:update', requirements: self::ID)]
    public function cancel(Request $request, AdminApiContext $context): array
    {
        $this->runs->cancel(self::id($request));
        try {
            $this->worker->settle(self::id($request));
        } catch (ProblemException $exception) {
            if (($exception->toArray()['code'] ?? null) !== 'busy') {
                throw $exception;
            }
            // The worker completes its order and then ends the run itself
        }

        return $this->one(self::id($request), $context);
    }

    /**
     * Notes that the mail of an order was sent: {"mailState": "sent"}, after sending it by hand (POST
     * /orders/{id}/mail) or after finding out that an unclear mail had arrived. Sends nothing.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/batch/runs/{id}/orders/{orderId}/mail-state', methods: ['PUT'], name: 'orders.batch.runs.mail_state', acl: 'order:update', requirements: self::ORDER)]
    public function mailState(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if ($name !== 'mailState') {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        if (($body['mailState'] ?? null) !== OrderBatchItem::MAIL_SENT) {
            $errors[] = ['field' => 'mailState', 'code' => \array_key_exists('mailState', $body) ? 'option' : 'required'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return self::presentItem($this->runs->confirmMail(self::id($request), (int) $request->attributes->get('orderId')));
    }

    /**
     * One PDF of the documents of the run, as GET /orders/documents/merged. Large runs have several parts of 200
     * orders each ("mergeParts" of the run): ?part=2.
     */
    #[AdminRoute(path: '/orders/batch/runs/{id}/merged', methods: ['GET'], name: 'orders.batch.runs.merged', acl: 'order:read', requirements: self::ID, query: ['download', 'part'])]
    public function merged(Request $request, AdminApiContext $context): Response
    {
        $run = $this->run(self::id($request));
        $part = self::number($request, 'part', 1, self::MAX_ORDERS);
        $type = $this->documentType($run);
        $orderIds = $type === null ? [] : $this->runs->mergePart((int) $run['id'], $part, OrderBatchController::MAX_MERGE);
        $pdf = $type === null || $orderIds === [] ? null : $this->documents->merge($orderIds, $type['id']);
        if ($type === null || $pdf === null) {
            throw ProblemException::notFound('The run has no documents.');
        }

        return OrderDocumentController::pdf($pdf, sprintf('%s-%d-%d.pdf', $type['key'], (int) $run['id'], $part), $request->query->getBoolean('download'));
    }

    /**
     * Deletes the results of a finished or cancelled run; orders, documents and mails stay.
     */
    #[AdminRoute(path: '/orders/batch/runs/{id}', methods: ['DELETE'], name: 'orders.batch.runs.delete', acl: 'order:update', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->runs->delete(self::id($request));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function run(int $runId): array
    {
        return $this->runs->find($runId) ?? throw ProblemException::notFound('Unknown run.');
    }

    /**
     * @return array<string, mixed>
     */
    private function one(int $runId, AdminApiContext $context): array
    {
        return $this->present([$this->run($runId)], $context)[0];
    }

    /**
     * @param list<array<string, mixed>> $runs
     *
     * @return list<array<string, mixed>>
     */
    private function present(array $runs, AdminApiContext $context): array
    {
        $labels = $this->labels->forUser($context);
        $names = $labels->states();
        $counts = $this->runs->counts(array_map(static fn (array $run): int => (int) $run['id'], $runs));
        $data = [];
        foreach ($runs as $run) {
            $id = (int) $run['id'];
            $operations = OrderBatchRuns::decode($run['operations']);
            $type = $this->documentType($run);
            $states = $counts[$id]['states'];
            $data[] = [
                'id' => $id,
                'status' => (string) $run['status'],
                'userName' => (string) $run['user_name'],
                'createdAt' => self::date($run['created_at']),
                'finishedAt' => self::date($run['finished_at']),
                'total' => (int) $run['total'],
                'processed' => array_sum($states) - $states['open'],
                'states' => $states,
                'mails' => $counts[$id]['mails'],
                'operations' => [
                    'orderStatus' => isset($operations['orderStatusId']) ? OrderLabels::state($names['state'], (int) $operations['orderStatusId']) : null,
                    'paymentStatus' => isset($operations['paymentStatusId']) ? OrderLabels::state($names['payment'], (int) $operations['paymentStatusId']) : null,
                    'document' => $type === null ? null : ['id' => $type['id'], 'name' => $labels->name('documents', $type['id'], $type['name'])],
                    'overwrite' => ($operations['document']['overwrite'] ?? false) === true,
                    'mail' => ($operations['mail'] ?? false) === true,
                    'attachDocument' => ($operations['attachDocument'] ?? false) === true,
                    'sendMail' => ($operations['sendMail'] ?? false) === true,
                ],
                'mergeParts' => $type === null ? 0 : (int) ceil($counts[$id]['documents'] / OrderBatchController::MAX_MERGE),
            ] + BackgroundRuns::present($run);
        }

        return $data;
    }

    /**
     * Document type of a run, null without documents or if the type was deleted.
     *
     * @param array<string, mixed> $run
     *
     * @return array{id: int, key: string, name: string}|null
     */
    private function documentType(array $run): ?array
    {
        $typeId = OrderBatchRuns::decode($run['operations'])['document']['typeId'] ?? null;

        return \is_int($typeId) ? $this->documents->type($typeId) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function presentItem(OrderBatchItem $item): array
    {
        return [
            'orderId' => $item->orderId,
            'number' => $item->orderNumber,
            'state' => OrderBatchItem::STATE_NAMES[$item->state] ?? 'open',
            'document' => $item->documentId === null ? null : ['id' => $item->documentId, 'number' => (string) $item->documentNumber],
            'documentSkipped' => $item->documentSkipped,
            'mailState' => $item->mailState,
            'mailTemplate' => $item->mailTemplate,
            'attachments' => $item->attachments,
            'error' => $item->error,
            'errorDetail' => $item->errorDetail === '' ? null : $item->errorDetail,
        ];
    }

    private static function date(mixed $value): ?string
    {
        return \is_string($value) ? (new DateTimeImmutable($value))->format(DATE_ATOM) : null;
    }

    private static function number(Request $request, string $name, int $default, int $max): int
    {
        $value = $request->query->get($name);
        if ($value === null) {
            return $default;
        }
        if (!\is_string($value) || !ctype_digit($value) || (int) $value < 1 || (int) $value > $max) {
            throw ProblemException::invalidFields([['field' => $name, 'code' => 'range']]);
        }

        return (int) $value;
    }
}
