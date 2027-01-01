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

/**
 * What a batch does with each order, checked by {@see OrderBatchInput}: new status, a document of one type, a mail.
 */
final class OrderBatchOperations
{
    /**
     * @param array{id: int, key: string, name: string}|null $type     document type to create, null for no document
     * @param bool                                           $sendMail send the mail at once (only runs in the background); else it stays a draft
     */
    public function __construct(
        public readonly ?int $orderStatusId = null,
        public readonly ?int $paymentStatusId = null,
        public readonly ?array $type = null,
        public readonly bool $overwrite = false,
        public readonly bool $mail = false,
        public readonly bool $attachDocument = false,
        public readonly bool $sendMail = false,
    ) {
    }

    public function changesStatus(): bool
    {
        return $this->orderStatusId !== null || $this->paymentStatusId !== null;
    }

    public function hasWork(): bool
    {
        return $this->changesStatus() || $this->type !== null || $this->mail;
    }

    /**
     * Template of the status mail as PUT /orders/{id}/status chooses it: of the new order status if that changed,
     * else of the new payment status, null if nothing changed.
     *
     * @param array{0: int, 1: int} $before order status and payment status
     * @param array{0: int, 1: int} $after
     */
    public static function statusTemplate(array $before, array $after): ?string
    {
        if ($after[0] !== $before[0]) {
            return 'sORDERSTATEMAIL' . $after[0];
        }
        if ($after[1] !== $before[1]) {
            return 'sORDERSTATEMAIL' . $after[1];
        }

        return null;
    }

    /**
     * The status did not change and the order got no document: a mail would tell the customer about something that did not
     * happen, e.g. about a credit note that is not attached. A batch that only sends mails, or attaches a document the
     * order already has, is not affected.
     *
     * @param list<int> $attachments
     * @param bool      $documentExists the order has a document of the type, be it an older one
     */
    public function leavesNothingToTell(?string $statusTemplate, bool $documentCreated, array $attachments, bool $documentExists): bool
    {
        return $statusTemplate === null && !$documentCreated && $attachments === []
            && ($this->changesStatus() || $this->attachDocument || ($this->type !== null && !$documentExists));
    }

    /**
     * Fields of the request again, for the table of the runs; read back with {@see OrderBatchInput::restore()}.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'orderStatusId' => $this->orderStatusId,
            'paymentStatusId' => $this->paymentStatusId,
            'document' => $this->type === null ? null : ['typeId' => $this->type['id'], 'overwrite' => $this->overwrite],
            'mail' => $this->mail,
            'attachDocument' => $this->attachDocument,
            'sendMail' => $this->sendMail,
        ];
    }
}
