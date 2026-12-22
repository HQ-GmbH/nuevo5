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

use Enlight_Components_Mail;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * The single actions of a batch on one order; the immediate batch and the runs in the background use the same ones, so
 * that events, number ranges, e-invoice and mail texts are the same ({@see CoreOrderBatchActions}).
 */
interface OrderBatchActions
{
    /**
     * Number of an order of the list, null if it does not exist, has no number or is cancelled.
     */
    public function orderNumber(int $orderId): ?string;

    /**
     * Order status and payment status.
     *
     * @return array{0: int, 1: int}
     */
    public function statuses(int $orderId): array;

    /**
     * Sets the statuses through Doctrine (status history with the backend user); null leaves one as it is.
     */
    public function changeStatus(int $orderId, ?int $orderStatusId, ?int $paymentStatusId): void;

    /**
     * Documents of an order of one type, newest first.
     *
     * @return list<array{id: int, number: string, hash: string}>
     */
    public function documents(int $orderId, int $typeId): array;

    /**
     * Creates a document with the default options of the batch window: date of today, no comment, no voucher. A
     * cancellation takes the number of the newest invoice of the order (422 "invoice_missing" without one).
     *
     * @param array{id: int, key: string, name: string} $type
     *
     * @return array{id: int, number: string}
     */
    public function createDocument(int $orderId, array $type, AdminApiContext $context): array;

    /**
     * Runs $work while no other request and no run creates a document for the order.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @throws ProblemException 409 "order_busy" if another one takes too long
     *
     * @return T
     */
    public function locked(int $orderId, callable $work): mixed;

    /**
     * Whether the shop has a mail template with this name.
     */
    public function hasTemplate(string $name): bool;

    /**
     * Draft of a mail from a template, null if there is none for the order.
     *
     * @return array<string, mixed>|null
     */
    public function draft(int $orderId, string $template): ?array;

    /**
     * Builds the mail of an unchanged draft with all checks and events of sending, without sending it.
     *
     * @param array<string, mixed> $draft
     * @param list<int>            $attachments ids of documents of the order
     */
    public function prepareMail(int $orderId, array $draft, array $attachments): Enlight_Components_Mail;

    /**
     * Hands the mail to the mail server. After an exception it is not known whether the mail server took it.
     */
    public function sendMail(Enlight_Components_Mail $mail): void;
}
