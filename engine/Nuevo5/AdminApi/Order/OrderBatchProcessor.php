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

use Nuevo5\AdminApi\Controller\OrderStatusController;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Works on one order of a run in the background: status, document and mail in this order, as POST /orders/batch. Every
 * action can be interrupted (process killed, server restarted) and the order is then worked on again; nothing may
 * happen twice:
 *
 * - Status: the values before the change are saved first. When continuing, the order has either the old values (change
 *   it), the new ones (done, only the template of the mail is chosen again) or others (somebody changed it meanwhile:
 *   left alone and reported).
 * - Document: the highest document id of the order is saved first. The core inserts the row of the document before it
 *   takes a number, so without a newer row no number was taken and creating is safe. With a newer row the document may
 *   lack its number or its file: it is never created again but reported as "unclear".
 * - Mail: "being sent" is saved before the mail goes to the mail server, not after. Mail servers do not recognise a
 *   repeated mail, so one of two errors has to be accepted: a mail sent twice (saving afterwards) or a mail that may be
 *   missing but is reported as "unclear" (saving before). The second one is visible and can be put right by hand.
 *
 * An order that interrupts the worker again and again is given up after {@see self::MAX_ATTEMPTS} attempts, so that it
 * does not block the rest.
 */
final class OrderBatchProcessor
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly OrderBatchActions $actions,
        private readonly OrderBatchJournal $journal,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function process(OrderBatchItem $item, OrderBatchOperations $operations, AdminApiContext $context): void
    {
        if ($item->step === OrderBatchItem::STEP_MAIL_STARTED || $item->attempts >= self::MAX_ATTEMPTS) {
            $this->abandon($item, $operations->type['id'] ?? null);

            return;
        }
        ++$item->attempts;
        $this->journal->save($item);

        try {
            $number = $this->actions->orderNumber($item->orderId);
            if ($number === null) {
                $this->finish($item, OrderBatchItem::STATE_FAILED, 'not_found');

                return;
            }
            $item->orderNumber = $number;
            $this->status($item, $operations);
            if ($item->state === OrderBatchItem::STATE_OPEN) {
                $this->document($item, $operations, $context);
            }
        } catch (ProblemException $exception) {
            $code = $exception->toArray()['code'] ?? null;
            $this->finish($item, OrderBatchItem::STATE_FAILED, \is_string($code) ? $code : 'failed', (string) ($exception->toArray()['detail'] ?? ''));
        } catch (Throwable $exception) {
            $this->log('an order could not be processed', $item, $exception);
            $this->finish($item, OrderBatchItem::STATE_FAILED, 'failed');
        }
        if ($item->state === OrderBatchItem::STATE_OPEN) {
            $this->mail($item, $operations);
        }
    }

    /**
     * Ends the work on an interrupted order without doing anything more: notes what may have happened, so that a person
     * can look. Also for the order at which a run was interrupted before it was cancelled.
     *
     * @param int|null $typeId document type of the run
     */
    public function abandon(OrderBatchItem $item, ?int $typeId): void
    {
        if ($item->step === OrderBatchItem::STEP_MAIL_STARTED) {
            $item->mailState = OrderBatchItem::MAIL_UNCLEAR;
            $this->finish($item, OrderBatchItem::STATE_UNCLEAR, 'mail_unclear');

            return;
        }
        // A document may exist although the order is given up: "unclear" says more than "failed"
        if ($item->step === OrderBatchItem::STEP_DOCUMENT_STARTED && $typeId !== null && $this->foundNewDocument($item, $typeId)) {
            return;
        }
        $this->finish($item, OrderBatchItem::STATE_FAILED, 'interrupted');
    }

    private function status(OrderBatchItem $item, OrderBatchOperations $operations): void
    {
        if (!$operations->changesStatus() || $item->step >= OrderBatchItem::STEP_STATUS_DONE) {
            return;
        }
        $current = $this->actions->statuses($item->orderId);
        $resumed = $item->step === OrderBatchItem::STEP_STATUS_STARTED && $item->statusBefore !== null;
        $before = $resumed ? $item->statusBefore : $current;
        $after = [$operations->orderStatusId ?? $before[0], $operations->paymentStatusId ?? $before[1]];
        // Only the chosen statuses count: the other one may have been changed meanwhile
        $chosen = static fn (array $values): array => [$operations->orderStatusId !== null ? $values[0] : null, $operations->paymentStatusId !== null ? $values[1] : null];
        if ($resumed && $chosen($current) !== $chosen($before) && $chosen($current) !== $chosen($after)) {
            $this->finish($item, OrderBatchItem::STATE_UNCLEAR, 'status_changed');

            return;
        }
        if (!$resumed) {
            $item->statusBefore = $before;
            $item->step = OrderBatchItem::STEP_STATUS_STARTED;
            $this->journal->save($item);
        }
        if ($chosen($current) !== $chosen($after)) {
            $this->actions->changeStatus($item->orderId, $operations->orderStatusId, $operations->paymentStatusId);
        }
        $item->mailTemplate = OrderBatchOperations::statusTemplate($before, $after);
        $item->step = OrderBatchItem::STEP_STATUS_DONE;
        $this->journal->save($item);
    }

    private function document(OrderBatchItem $item, OrderBatchOperations $operations, AdminApiContext $context): void
    {
        $type = $operations->type;
        if ($type === null || $item->step >= OrderBatchItem::STEP_DOCUMENT_DONE) {
            return;
        }
        $this->actions->locked($item->orderId, function () use ($item, $operations, $type, $context): void {
            if ($item->step === OrderBatchItem::STEP_DOCUMENT_STARTED && $this->foundNewDocument($item, $type['id'])) {
                return;
            }
            $existing = $this->actions->documents($item->orderId, $type['id']);
            if ($existing !== [] && OrderDocuments::isAccounting($type['key'])) {
                $item->documentSkipped = 'accounting_document_exists';
            } elseif ($existing !== [] && !$operations->overwrite) {
                $item->documentSkipped = 'document_exists';
            } else {
                $item->documentBefore = self::newest($existing);
                $item->step = OrderBatchItem::STEP_DOCUMENT_STARTED;
                $this->journal->save($item);
                try {
                    $document = $this->actions->createDocument($item->orderId, $type, $context);
                } catch (Throwable $exception) {
                    // e.g. the PDF could not be written: the document has its row and maybe its number already
                    if ($this->foundNewDocument($item, $type['id'])) {
                        $this->log('a document was not completed', $item, $exception);

                        return;
                    }
                    // The invoice has a credit note or cancellation of the other type: it keeps its documents
                    if (!$exception instanceof ProblemException || ($exception->toArray()['code'] ?? null) !== 'accounting_document_exists') {
                        throw $exception;
                    }
                    $item->documentSkipped = 'accounting_document_exists';
                    $document = null;
                }
                $item->documentId = $document['id'] ?? null;
                $item->documentNumber = $document['number'] ?? null;
            }
            if ($operations->attachDocument) {
                $newest = OrderDocuments::attachment($this->actions->documents($item->orderId, $type['id']), $type['key'], $item->documentId);
                $item->attachments = $newest === null ? [] : [$newest['id']];
            }
            $item->step = OrderBatchItem::STEP_DOCUMENT_DONE;
            $this->journal->save($item);
        });
    }

    private function mail(OrderBatchItem $item, OrderBatchOperations $operations): void
    {
        if (!$operations->mail) {
            $this->finish($item, OrderBatchItem::STATE_DONE);

            return;
        }
        $exists = $operations->type !== null && $this->actions->documents($item->orderId, $operations->type['id']) !== [];
        if ($operations->leavesNothingToTell($item->mailTemplate, $item->documentId !== null, $item->attachments, $exists)) {
            $item->mailState = OrderBatchItem::MAIL_NOTHING_CHANGED;
            $this->finish($item, OrderBatchItem::STATE_DONE);

            return;
        }
        try {
            $template = $item->mailTemplate;
            if ($template === null && $operations->type !== null && $this->actions->hasTemplate('document_' . $operations->type['key'])) {
                $template = 'document_' . $operations->type['key'];
            }
            $item->mailTemplate = $template ?? OrderStatusController::DEFAULT_TEMPLATE;
            $draft = $this->actions->draft($item->orderId, $item->mailTemplate);
            $mail = $draft !== null && $operations->sendMail ? $this->actions->prepareMail($item->orderId, $draft, $item->attachments) : null;
        } catch (Throwable $exception) {
            // Nothing was sent yet; the rest of the order is done
            $this->log('a mail could not be prepared', $item, $exception);
            $item->mailState = OrderBatchItem::MAIL_FAILED;
            $this->finish($item, OrderBatchItem::STATE_WARNING, 'mail_failed');

            return;
        }
        if ($mail === null) {
            // Without template for the new status there is no mail, as for a single order
            $item->mailState = $draft === null ? OrderBatchItem::MAIL_NO_TEMPLATE : OrderBatchItem::MAIL_DRAFT;
            $this->finish($item, OrderBatchItem::STATE_DONE);

            return;
        }

        $item->step = OrderBatchItem::STEP_MAIL_STARTED;
        $this->journal->save($item);
        try {
            $this->actions->sendMail($mail);
        } catch (Throwable $exception) {
            // The mail server may have taken the mail before the error, e.g. a timeout while waiting for its answer
            $this->log('sending a mail ended with an error', $item, $exception);
            $item->mailState = OrderBatchItem::MAIL_UNCLEAR;
            $this->finish($item, OrderBatchItem::STATE_UNCLEAR, 'mail_error');

            return;
        }
        $item->mailState = OrderBatchItem::MAIL_SENT;
        $this->finish($item, OrderBatchItem::STATE_DONE);
    }

    /**
     * Whether the order has a document of the type that was not there before creating it; then the item is finished as
     * "unclear" with this document.
     */
    private function foundNewDocument(OrderBatchItem $item, int $typeId): bool
    {
        foreach ($this->actions->documents($item->orderId, $typeId) as $document) {
            if ($document['id'] > (int) $item->documentBefore) {
                $item->documentId = $document['id'];
                $item->documentNumber = $document['number'];
                $this->finish($item, OrderBatchItem::STATE_UNCLEAR, 'document_unclear');

                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{id: int, number: string, hash: string}> $documents
     */
    private static function newest(array $documents): int
    {
        return $documents === [] ? 0 : max(array_column($documents, 'id'));
    }

    private function finish(OrderBatchItem $item, int $state, ?string $error = null, ?string $detail = null): void
    {
        $item->finish($state, $error, $detail);
        $this->journal->save($item);
    }

    private function log(string $message, OrderBatchItem $item, Throwable $exception): void
    {
        $this->logger->error('Batch processing of orders: ' . $message . '.', ['run' => $item->runId, 'order' => $item->orderId, 'exception' => $exception]);
    }
}
