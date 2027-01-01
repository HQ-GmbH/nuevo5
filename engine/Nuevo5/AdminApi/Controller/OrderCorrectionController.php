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
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Order\OrderCorrections;
use Nuevo5\AdminApi\Order\OrderDocuments;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cancellations and credit notes over parts of an invoice, as often as something is left of it, e.g. for returns that
 * arrive one after another. Stock, payment status and refund are not changed.
 *
 * Every request names the state ("state") of the invoice its amounts were shown for. If another document was created since,
 * the answer is 409 with the code "correction_changed"; so the same request sent twice creates one document.
 */
final class OrderCorrectionController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_POSITIONS = 10000;

    private const MAX_QUANTITY = 1000000000;

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderCorrections $corrections,
        private readonly OrderDocuments $documents,
        private readonly OrderLabels $labels,
    ) {
    }

    /**
     * Invoices of the order, newest first, with their positions, what is left of them, and their cancellations and credit
     * notes; the document types with their next number; the withdrawals that are not processed yet.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/{id}/corrections', methods: ['GET'], name: 'orders.corrections', acl: 'order:read', requirements: self::ID)]
    public function overview(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $result = $this->corrections->overview($id, $context);
        $labels = $this->labels->forUser($context);
        $numbers = array_column($this->documents->nextNumbers($id), 'nextNumber', 'id');
        $types = [];
        foreach ($this->connection->fetchAllAssociative("SELECT id, `key`, name FROM s_core_documents WHERE `key` IN ('cancellation', 'credit') ORDER BY `key`, id") as $row) {
            $types[] = [
                'id' => (int) $row['id'],
                'key' => (string) $row['key'],
                'name' => $labels->name('documents', (int) $row['id'], (string) $row['name']),
                'nextNumber' => $numbers[(int) $row['id']] ?? null,
            ];
        }

        return $result + ['types' => $types];
    }

    /**
     * Amounts for the chosen quantities. Discounts and surcharges without an amount get a share by the value of the goods,
     * shipping costs without an amount stay. Nothing is saved.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/{id}/corrections/proposal', methods: ['POST'], name: 'orders.corrections.proposal', acl: 'order:update', requirements: self::ID)]
    public function proposal(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        [$selection] = $this->input(JsonBody::decode($request), false);

        return $this->corrections->proposal($id, $selection, $context);
    }

    /**
     * PDF of the document without saving it or taking a number.
     */
    #[AdminRoute(path: '/orders/{id}/corrections/preview', methods: ['POST'], name: 'orders.corrections.preview', acl: 'order:update', requirements: self::ID)]
    public function preview(Request $request, AdminApiContext $context): Response
    {
        $id = $this->order($request);
        [$selection, $type, $options] = $this->input(JsonBody::decode($request), true);

        return OrderDocumentController::pdf($this->documents->preview($id, $type['id'], $options + ['selection' => $selection], $context), 'preview.pdf', false);
    }

    /**
     * Creates the cancellation or credit note. The answer has the new document and all documents of the order.
     */
    #[AdminRoute(path: '/orders/{id}/corrections', methods: ['POST'], name: 'orders.corrections.create', acl: 'order:update', requirements: self::ID)]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->order($request);
        [$selection, $type, $options] = $this->input(JsonBody::decode($request), true);
        $documentId = $this->documents->locked($id, function () use ($request, $id, $selection, $type, $options, $context): int {
            // It may have been deleted while this request was waiting
            $this->order($request);

            return $this->documents->create($id, $type['id'], $options + ['selection' => $selection], $context);
        });
        $items = $this->documents->list($id, $this->labels->forUser($context));
        $created = array_values(array_filter($items, static fn (array $item): bool => $item['id'] === $documentId));

        return ResponseFactory::json(['document' => $created[0] ?? null, 'items' => $items], Response::HTTP_CREATED);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{0: array{invoiceId: int, state: string, everything: bool, quantities: array<int, int>, amounts: array<int, int>}, 1: array{id: int, key: string, name: string}, 2: array{taxFree: bool, invoiceNumber: ?string, displayDate: ?string, deliveryDate: ?string, comment: ?string, voucherId: ?int, forceTaxCheck: bool}}
     */
    private function input(array $body, bool $document): array
    {
        $errors = [];
        $allowed = ['invoiceId', 'state', 'everything', 'positions', ...($document ? ['typeId', 'displayDate', 'comment'] : [])];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, $allowed, true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        foreach (['invoiceId' => \is_int(...), 'state' => \is_string(...)] as $name => $check) {
            if (!$check($body[$name] ?? null)) {
                $errors[] = ['field' => $name, 'code' => \array_key_exists($name, $body) ? 'type' : 'required'];
            }
        }
        $everything = $body['everything'] ?? false;
        if (!\is_bool($everything)) {
            $errors[] = ['field' => 'everything', 'code' => 'type'];
        }
        $quantities = [];
        $amounts = [];
        $positions = $body['positions'] ?? [];
        if (!\is_array($positions) || !array_is_list($positions) || \count($positions) > self::MAX_POSITIONS) {
            $errors[] = ['field' => 'positions', 'code' => 'type'];
            $positions = [];
        }
        foreach ($positions as $index => $position) {
            $number = \is_array($position) ? $position['position'] ?? null : null;
            $quantity = \is_array($position) ? $position['quantity'] ?? null : null;
            $amount = \is_array($position) ? $position['amount'] ?? null : null;
            $quantityValid = \is_int($quantity) && $quantity >= 0 && $quantity <= self::MAX_QUANTITY;
            $amountValid = (\is_int($amount) || \is_float($amount)) && abs($amount) <= self::MAX_QUANTITY && abs(round($amount * 100) - $amount * 100) < 0.0001;
            // Goods have a quantity, everything else an amount
            if (!\is_int($number) || isset($quantities[$number]) || isset($amounts[$number]) || $quantityValid === $amountValid || ($quantity !== null && $amount !== null)) {
                $errors[] = ['field' => 'positions.' . $index, 'code' => 'type'];
            } elseif ($quantityValid) {
                $quantities[$number] = $quantity;
            } else {
                $amounts[$number] = (int) round($amount * 100);
            }
        }
        $type = null;
        $date = $body['displayDate'] ?? null;
        $comment = $body['comment'] ?? null;
        if ($document) {
            $typeId = $body['typeId'] ?? null;
            $type = \is_int($typeId) ? $this->documents->type($typeId) : null;
            if ($type === null || !OrderDocuments::refersToInvoice($type['key'])) {
                $errors[] = ['field' => 'typeId', 'code' => \array_key_exists('typeId', $body) ? 'option' : 'required'];
            }
            $parsed = \is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
            if ($date !== null && ($parsed === false || $parsed->format('Y-m-d') !== $date)) {
                $errors[] = ['field' => 'displayDate', 'code' => 'date'];
            }
            if ($comment !== null && !\is_string($comment)) {
                $errors[] = ['field' => 'comment', 'code' => 'type'];
            } elseif (\is_string($comment) && mb_strlen($comment) > OrderDocuments::MAX_COMMENT) {
                $errors[] = ['field' => 'comment', 'code' => 'length'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return [
            ['invoiceId' => (int) $body['invoiceId'], 'state' => (string) $body['state'], 'everything' => $everything === true, 'quantities' => $quantities, 'amounts' => $amounts],
            $type ?? ['id' => 0, 'key' => '', 'name' => ''],
            [
                'taxFree' => false,
                'invoiceNumber' => null,
                'displayDate' => \is_string($date) ? $date : null,
                'deliveryDate' => null,
                'comment' => \is_string($comment) && trim($comment) !== '' ? $comment : null,
                'voucherId' => null,
                'forceTaxCheck' => false,
            ],
        ];
    }

    private function order(Request $request): int
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ? AND ordernumber IS NOT NULL AND status <> -1', [$id]) === false) {
            throw ProblemException::notFound('Unknown order.');
        }

        return $id;
    }
}
