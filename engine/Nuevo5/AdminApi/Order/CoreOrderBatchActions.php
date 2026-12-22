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

use Doctrine\DBAL\Connection;
use Enlight_Components_Mail;
use Nuevo5\AdminApi\Controller\OrderStatusController;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Order\Order;
use Shopware\Models\Order\Status;

/**
 * Actions of the batch through the core: status through Doctrine, documents through the document component
 * ({@see OrderDocuments}), mails through sOrder ({@see OrderStatusController}).
 */
final class CoreOrderBatchActions implements OrderBatchActions
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly OrderDocuments $documents,
        private readonly OrderStatusController $mails,
    ) {
    }

    public function orderNumber(int $orderId): ?string
    {
        $number = $this->connection->fetchOne('SELECT ordernumber FROM s_order WHERE id = ? AND ordernumber IS NOT NULL AND status <> -1', [$orderId]);

        return $number === false ? null : (string) $number;
    }

    public function statuses(int $orderId): array
    {
        $row = $this->connection->fetchAssociative('SELECT status, cleared FROM s_order WHERE id = ?', [$orderId]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown order.');
        }

        return [(int) $row['status'], (int) $row['cleared']];
    }

    public function changeStatus(int $orderId, ?int $orderStatusId, ?int $paymentStatusId): void
    {
        $order = $this->models->find(Order::class, $orderId);
        if (!$order instanceof Order) {
            throw ProblemException::notFound('Unknown order.');
        }
        $status = $orderStatusId !== null ? $this->models->find(Status::class, $orderStatusId) : null;
        if ($status instanceof Status) {
            $order->setOrderStatus($status);
        }
        $status = $paymentStatusId !== null ? $this->models->find(Status::class, $paymentStatusId) : null;
        if ($status instanceof Status) {
            $order->setPaymentStatus($status);
        }
        $this->models->flush();
        $this->models->clear();
    }

    public function documents(int $orderId, int $typeId): array
    {
        return $this->documents->existing($orderId, $typeId);
    }

    public function createDocument(int $orderId, array $type, AdminApiContext $context): array
    {
        $invoiceNumber = null;
        if ($type['key'] === OrderDocuments::CANCELLATION) {
            $invoiceNumber = $this->documents->invoiceNumber($orderId);
            if ($invoiceNumber === null) {
                throw new ProblemException(422, 'Unprocessable Content', 'The order has no invoice to cancel.', extensions: ['code' => 'invoice_missing']);
            }
        }
        $documentId = $this->documents->create($orderId, $type['id'], [
            'taxFree' => false,
            'invoiceNumber' => $invoiceNumber,
            'displayDate' => null,
            'deliveryDate' => null,
            'comment' => null,
            'voucherId' => null,
            'forceTaxCheck' => false,
        ], $context);
        $number = $this->connection->fetchOne('SELECT docID FROM s_order_documents WHERE id = ?', [$documentId]);

        return ['id' => $documentId, 'number' => \is_scalar($number) ? (string) $number : ''];
    }

    public function locked(int $orderId, callable $work): mixed
    {
        return $this->documents->locked($orderId, $work);
    }

    public function hasTemplate(string $name): bool
    {
        return $this->connection->fetchOne('SELECT id FROM s_core_config_mails WHERE name = ?', [$name]) !== false;
    }

    public function draft(int $orderId, string $template): ?array
    {
        return $this->mails->draft($orderId, $template);
    }

    public function prepareMail(int $orderId, array $draft, array $attachments): Enlight_Components_Mail
    {
        // The same message the browser sends for an unchanged draft (admin-app: mailBody)
        $body = [
            'template' => $draft['template'] ?? null,
            'subject' => $draft['subject'] ?? null,
            'isHtml' => $draft['isHtml'] ?? false,
            'bodyText' => $draft['bodyText'] ?? '',
            'attachments' => $attachments,
        ];
        if ($body['isHtml'] === true) {
            $body['bodyHtml'] = $draft['bodyHtml'] ?? '';
        }

        return $this->mails->prepareMail($orderId, $body);
    }

    public function sendMail(Enlight_Components_Mail $mail): void
    {
        $this->mails->dispatch($mail);
    }
}
