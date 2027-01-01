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

namespace Shopware\Tests\Unit\AdminApi;

use Enlight_Components_Mail;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Order\OrderBatchActions;
use Nuevo5\AdminApi\Order\OrderBatchItem;
use Nuevo5\AdminApi\Order\OrderBatchJournal;
use Nuevo5\AdminApi\Security\AdminApiContext;
use RuntimeException;

/**
 * One order, the number range, the mail server and the table of the run in memory. {@see self::$crashAt} kills the
 * "process" at any point: from then on nothing has an effect any more until {@see self::restart()}.
 */
final class OrderBatchWorld implements OrderBatchActions, OrderBatchJournal
{
    public int $crashAt = 0;

    public int $points = 0;

    public bool $dead = false;

    /**
     * @var array{0: int, 1: int}
     */
    public array $statuses = [0, 17];

    public int $statusChanges = 0;

    /**
     * @var list<array{id: int, number: string, hash: string}>
     */
    public array $documents = [];

    public int $numbersTaken = 0;

    public int $mailsSent = 0;

    public bool $exists = true;

    public bool $hasDraft = true;

    public ?string $failure = null;

    /**
     * @var list<string>
     */
    public array $drafted = [];

    /**
     * @var list<int>
     */
    public array $attached = [];

    private OrderBatchItem $saved;

    public function __construct()
    {
        $this->saved = new OrderBatchItem(1, 1, 5, '20001');
    }

    public function restart(): void
    {
        $this->dead = false;
        $this->crashAt = 0;
        $this->points = 0;
    }

    /**
     * The item as the table has it.
     */
    public function item(): OrderBatchItem
    {
        return clone $this->saved;
    }

    public function save(OrderBatchItem $item): void
    {
        $this->point();
        $this->saved = clone $item;
        $this->point();
    }

    public function orderNumber(int $orderId): ?string
    {
        $this->point();

        return $this->exists ? '20001' : null;
    }

    public function statuses(int $orderId): array
    {
        $this->point();

        return $this->statuses;
    }

    public function changeStatus(int $orderId, ?int $orderStatusId, ?int $paymentStatusId): void
    {
        $this->point();
        $this->fail('status');
        $this->statuses = [$orderStatusId ?? $this->statuses[0], $paymentStatusId ?? $this->statuses[1]];
        ++$this->statusChanges;
        $this->point();
    }

    public function documents(int $orderId, int $typeId): array
    {
        $this->point();

        return array_reverse($this->documents);
    }

    /**
     * In the order of the core: row without number, number range, number of the row, file.
     */
    public function createDocument(int $orderId, array $type, AdminApiContext $context): array
    {
        $this->point();
        $this->fail('document');
        if ($this->failure === 'corrected') {
            throw new ProblemException(409, 'Conflict', 'The invoice has a credit note.', extensions: ['code' => 'accounting_document_exists']);
        }
        $id = \count($this->documents) + 100;
        $this->documents[] = ['id' => $id, 'number' => '0', 'hash' => 'h' . $id];
        $this->point();
        $number = (string) (20000 + ++$this->numbersTaken);
        $this->point();
        $this->documents[\count($this->documents) - 1]['number'] = $number;
        $this->point();
        $this->fail('file');

        return ['id' => $id, 'number' => $number];
    }

    public function locked(int $orderId, callable $work): mixed
    {
        $this->point();
        if ($this->failure === 'lock') {
            throw new ProblemException(409, 'Conflict', 'Busy.', extensions: ['code' => 'order_busy']);
        }

        return $work();
    }

    public function hasTemplate(string $name): bool
    {
        return $name === 'document_invoice';
    }

    public function draft(int $orderId, string $template): ?array
    {
        $this->point();
        $this->drafted[] = $template;

        return $this->hasDraft ? ['template' => $template] : null;
    }

    public function prepareMail(int $orderId, array $draft, array $attachments): Enlight_Components_Mail
    {
        $this->point();
        $this->fail('prepare');
        $this->attached = $attachments;

        return new Enlight_Components_Mail();
    }

    public function sendMail(Enlight_Components_Mail $mail): void
    {
        $this->point();
        ++$this->mailsSent;
        $this->fail('send');
        $this->point();
    }

    private function fail(string $where): void
    {
        if ($this->failure === $where) {
            throw new RuntimeException($where);
        }
    }

    private function point(): void
    {
        ++$this->points;
        if ($this->points === $this->crashAt) {
            $this->dead = true;
        }
        if ($this->dead) {
            throw new RuntimeException('killed');
        }
    }
}
