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
 * One order of a run in the background: its result and how far the work on it got (s_nuevo5_order_batch_items).
 */
final class OrderBatchItem
{
    public const STATE_OPEN = 0;
    public const STATE_DONE = 1;
    /**
     * Everything done, only the mail was not sent
     */
    public const STATE_WARNING = 2;
    public const STATE_FAILED = 3;
    /**
     * Interrupted at a point where it is not known what happened: a person has to look
     */
    public const STATE_UNCLEAR = 4;

    public const STATE_NAMES = [
        self::STATE_OPEN => 'open',
        self::STATE_DONE => 'done',
        self::STATE_WARNING => 'warning',
        self::STATE_FAILED => 'failed',
        self::STATE_UNCLEAR => 'unclear',
    ];

    /*
     * Steps in their order. "…_STARTED" is saved before the action, so that after a crash it is known that it may have
     * happened; "…_DONE" is saved after it.
     */
    public const STEP_NEW = 0;
    public const STEP_STATUS_STARTED = 1;
    public const STEP_STATUS_DONE = 2;
    public const STEP_DOCUMENT_STARTED = 3;
    public const STEP_DOCUMENT_DONE = 4;
    public const STEP_MAIL_STARTED = 5;

    public const MAIL_NONE = 'none';
    public const MAIL_NO_TEMPLATE = 'no_template';
    /**
     * See OrderBatchOperations::leavesNothingToTell()
     */
    public const MAIL_NOTHING_CHANGED = 'nothing_changed';
    public const MAIL_DRAFT = 'draft';
    public const MAIL_SENT = 'sent';
    public const MAIL_FAILED = 'failed';
    public const MAIL_UNCLEAR = 'unclear';

    public int $state = self::STATE_OPEN;

    public int $step = self::STEP_NEW;

    public int $attempts = 0;

    /**
     * Order status and payment status before the change.
     *
     * @var array{0: int, 1: int}|null
     */
    public ?array $statusBefore = null;

    /**
     * Highest id of the documents of the type before creating one, 0 without any.
     */
    public ?int $documentBefore = null;

    public ?int $documentId = null;

    public ?string $documentNumber = null;

    public ?string $documentSkipped = null;

    /**
     * Template of the mail; after the change of the status the one of the new status.
     */
    public ?string $mailTemplate = null;

    public string $mailState = self::MAIL_NONE;

    /**
     * @var list<int>
     */
    public array $attachments = [];

    public ?string $error = null;

    public ?string $errorDetail = null;

    public function __construct(
        public readonly int $runId,
        public readonly int $position,
        public readonly int $orderId,
        public ?string $orderNumber = null,
    ) {
    }

    public function finish(int $state, ?string $error = null, ?string $detail = null): void
    {
        $this->state = $state;
        $this->error = $error;
        $this->errorDetail = $detail;
    }
}
