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

use Nuevo5\AdminApi\Order\OrderBatchItem;
use Nuevo5\AdminApi\Order\OrderBatchOperations;
use Nuevo5\AdminApi\Order\OrderBatchProcessor;
use Nuevo5\AdminApi\Security\AdminApiContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware_Components_Acl;

/**
 * One order of a run in the background: results, and that an interruption at any point never sends a mail, takes a
 * document number or creates a document twice.
 */
class OrderBatchProcessorTest extends TestCase
{
    private const INVOICE = ['id' => 1, 'key' => 'invoice', 'name' => 'Rechnung'];

    private const DELIVERY_NOTE = ['id' => 2, 'key' => 'delivery_note', 'name' => 'Lieferschein'];

    public function testStatusDocumentAndMail(): void
    {
        $world = new OrderBatchWorld();
        $item = $this->process($world, $this->everything());

        static::assertSame(OrderBatchItem::STATE_DONE, $item->state);
        static::assertSame([2, 12], $world->statuses);
        static::assertSame('20001', $item->documentNumber);
        static::assertSame(OrderBatchItem::MAIL_SENT, $item->mailState);
        static::assertSame(1, $world->mailsSent);
        static::assertSame(['sORDERSTATEMAIL2'], $world->drafted, 'template of the new order status');
        static::assertSame([100], $world->attached);
    }

    public function testInterruptionAtAnyPointRepeatsNothing(): void
    {
        $world = new OrderBatchWorld();
        $this->process($world, $this->everything());
        $points = $world->points;
        static::assertGreaterThan(20, $points);

        $states = [];
        for ($point = 1; $point <= $points; ++$point) {
            $world = new OrderBatchWorld();
            $world->crashAt = $point;
            $this->process($world, $this->everything());
            static::assertTrue($world->dead, 'point ' . $point);
            $world->restart();
            $item = $world->item();
            if ($item->state === OrderBatchItem::STATE_OPEN) {
                $item = $this->process($world, $this->everything());
            }

            $message = 'interrupted at point ' . $point;
            static::assertNotSame(OrderBatchItem::STATE_OPEN, $item->state, $message);
            static::assertLessThanOrEqual(1, $world->mailsSent, $message);
            static::assertLessThanOrEqual(1, $world->numbersTaken, $message);
            static::assertLessThanOrEqual(1, \count($world->documents), $message);
            static::assertSame(1, $world->statusChanges, $message);
            if ($item->state === OrderBatchItem::STATE_DONE) {
                static::assertSame(1, $world->mailsSent, $message);
                static::assertSame('20001', $world->documents[0]['number'], $message);
                static::assertSame(['sORDERSTATEMAIL2'], array_values(array_unique($world->drafted)), $message);
            } else {
                static::assertSame(OrderBatchItem::STATE_UNCLEAR, $item->state, $message);
                static::assertContains($item->error, ['document_unclear', 'mail_unclear'], $message);
            }
            $states[$item->state] = true;
        }
        static::assertCount(2, $states, 'both results occur');
    }

    public function testAnInvoiceWithAnotherCorrectionKeepsItsDocuments(): void
    {
        $cancellation = ['id' => 4, 'key' => 'cancellation', 'name' => 'Stornorechnung'];
        $world = new OrderBatchWorld();
        $world->failure = 'corrected';
        $item = $this->process($world, new OrderBatchOperations(type: $cancellation, overwrite: false, mail: false, attachDocument: false));
        static::assertSame([OrderBatchItem::STATE_DONE, 'accounting_document_exists', null], [$item->state, $item->documentSkipped, $item->documentId]);

        // Two cancellations over parts: nobody can say which one the mail should have
        $world = new OrderBatchWorld();
        $world->documents = [['id' => 7, 'number' => '5', 'hash' => 'a'], ['id' => 8, 'number' => '6', 'hash' => 'b']];
        $item = $this->process($world, new OrderBatchOperations(type: $cancellation, overwrite: false, mail: true, attachDocument: true));
        static::assertSame(['accounting_document_exists', []], [$item->documentSkipped, $item->attachments]);
        static::assertSame([OrderBatchItem::MAIL_NOTHING_CHANGED, []], [$item->mailState, $world->drafted], 'no mail about a document that is not attached');

        // The invoice was credited, so there is no cancellation: no mail about one, attached or not
        foreach ([true, false] as $attach) {
            $world = new OrderBatchWorld();
            $world->failure = 'corrected';
            $item = $this->process($world, new OrderBatchOperations(type: $cancellation, mail: true, attachDocument: $attach, sendMail: true));
            static::assertSame([OrderBatchItem::STATE_DONE, OrderBatchItem::MAIL_NOTHING_CHANGED, 0], [$item->state, $item->mailState, $world->mailsSent]);
        }

        // The mail of a new status is about the status
        $world = new OrderBatchWorld();
        $world->failure = 'corrected';
        $item = $this->process($world, new OrderBatchOperations(orderStatusId: 4, type: $cancellation, mail: true, attachDocument: true, sendMail: true));
        static::assertSame([OrderBatchItem::MAIL_SENT, ['sORDERSTATEMAIL4']], [$item->mailState, $world->drafted]);
    }

    public function testExistingDocumentsAreKept(): void
    {
        $world = new OrderBatchWorld();
        $world->documents = [['id' => 7, 'number' => '5', 'hash' => 'a']];
        $item = $this->process($world, new OrderBatchOperations(type: self::INVOICE, overwrite: true, mail: true, attachDocument: true));
        static::assertSame('accounting_document_exists', $item->documentSkipped);
        static::assertSame(0, $world->numbersTaken);
        static::assertSame([7], $item->attachments);
        static::assertSame(OrderBatchItem::MAIL_DRAFT, $item->mailState);
        static::assertSame('document_invoice', $item->mailTemplate);
        static::assertSame(0, $world->mailsSent, 'without "sendMail" only a draft');

        $world = new OrderBatchWorld();
        $world->documents = [['id' => 7, 'number' => '5', 'hash' => 'a']];
        static::assertSame('document_exists', $this->process($world, new OrderBatchOperations(type: self::DELIVERY_NOTE))->documentSkipped);
        $world = new OrderBatchWorld();
        $world->documents = [['id' => 7, 'number' => '5', 'hash' => 'a']];
        $item = $this->process($world, new OrderBatchOperations(type: self::DELIVERY_NOTE, overwrite: true));
        static::assertNull($item->documentSkipped);
        static::assertSame('20001', $item->documentNumber);
        static::assertSame(OrderBatchItem::STATE_DONE, $item->state);
    }

    public function testNoMailIfNothingChanged(): void
    {
        $process = function (OrderBatchOperations $operations, bool $document): array {
            $world = new OrderBatchWorld();
            $world->statuses = [2, 17];
            $world->documents = $document ? [['id' => 7, 'number' => '5', 'hash' => 'a']] : [];
            $item = $this->process($world, $operations);
            static::assertSame(OrderBatchItem::STATE_DONE, $item->state);

            return [$item->mailState, $world->mailsSent, $world->drafted];
        };

        $nothing = [OrderBatchItem::MAIL_NOTHING_CHANGED, 0, []];
        static::assertSame($nothing, $process(new OrderBatchOperations(orderStatusId: 2, mail: true, sendMail: true), false));
        static::assertSame($nothing, $process(new OrderBatchOperations(orderStatusId: 2, type: self::INVOICE, mail: true, sendMail: true), true), 'the invoice existed');

        // A new document, a document to attach or the other status are worth a mail
        static::assertSame([OrderBatchItem::MAIL_SENT, 1, ['document_invoice']], $process(new OrderBatchOperations(orderStatusId: 2, type: self::INVOICE, mail: true, sendMail: true), false));
        static::assertSame([OrderBatchItem::MAIL_SENT, 1, ['document_invoice']], $process(new OrderBatchOperations(orderStatusId: 2, type: self::INVOICE, mail: true, attachDocument: true, sendMail: true), true));
        static::assertSame([OrderBatchItem::MAIL_SENT, 1, ['sORDERSTATEMAIL12']], $process(new OrderBatchOperations(orderStatusId: 2, paymentStatusId: 12, mail: true, sendMail: true), false));
        static::assertSame([OrderBatchItem::MAIL_SENT, 1, ['sORDERDOCUMENTS']], $process(new OrderBatchOperations(mail: true, sendMail: true), false), 'a batch that only sends mails');
    }

    public function testWithoutTemplateThereIsNoMail(): void
    {
        $world = new OrderBatchWorld();
        $world->hasDraft = false;
        $item = $this->process($world, $this->everything());
        static::assertSame(OrderBatchItem::STATE_DONE, $item->state);
        static::assertSame(OrderBatchItem::MAIL_NO_TEMPLATE, $item->mailState);
        static::assertSame(0, $world->mailsSent);
    }

    /**
     * @return iterable<string, array{string, int, string, string}>
     */
    public static function failures(): iterable
    {
        yield 'status' => ['status', OrderBatchItem::STATE_FAILED, 'failed', OrderBatchItem::MAIL_NONE];
        yield 'another request creates a document' => ['lock', OrderBatchItem::STATE_FAILED, 'order_busy', OrderBatchItem::MAIL_NONE];
        yield 'before the row of the document' => ['document', OrderBatchItem::STATE_FAILED, 'failed', OrderBatchItem::MAIL_NONE];
        yield 'after the number of the document' => ['file', OrderBatchItem::STATE_UNCLEAR, 'document_unclear', OrderBatchItem::MAIL_NONE];
        yield 'before sending the mail' => ['prepare', OrderBatchItem::STATE_WARNING, 'mail_failed', OrderBatchItem::MAIL_FAILED];
        yield 'while sending the mail' => ['send', OrderBatchItem::STATE_UNCLEAR, 'mail_error', OrderBatchItem::MAIL_UNCLEAR];
    }

    #[DataProvider('failures')]
    public function testFailures(string $failure, int $state, string $error, string $mail): void
    {
        $world = new OrderBatchWorld();
        $world->failure = $failure;
        $item = $this->process($world, $this->everything());
        static::assertSame([$state, $error, $mail], [$item->state, $item->error, $item->mailState]);
        static::assertEquals($item, $world->item(), 'the result is saved');
    }

    public function testUnknownOrderAndChangedStatus(): void
    {
        $world = new OrderBatchWorld();
        $world->exists = false;
        static::assertSame('not_found', $this->process($world, $this->everything())->error);

        // Interrupted after noting the status; somebody else set a third one meanwhile
        $world = new OrderBatchWorld();
        $item = $world->item();
        $item->step = OrderBatchItem::STEP_STATUS_STARTED;
        $item->statusBefore = [0, 17];
        $world->save($item);
        $world->statuses = [5, 17];
        $item = $this->process($world, new OrderBatchOperations(orderStatusId: 2, mail: true, sendMail: true));
        static::assertSame([OrderBatchItem::STATE_UNCLEAR, 'status_changed'], [$item->state, $item->error]);
        static::assertSame([5, 17], $world->statuses);
        static::assertSame(0, $world->mailsSent);
    }

    public function testAnOrderThatInterruptsAgainAndAgainIsGivenUp(): void
    {
        $world = new OrderBatchWorld();
        for ($attempt = 1; $attempt <= OrderBatchProcessor::MAX_ATTEMPTS; ++$attempt) {
            $world->crashAt = 4;
            $this->process($world, $this->everything());
            static::assertTrue($world->dead);
            $world->restart();
            static::assertSame(OrderBatchItem::STATE_OPEN, $world->item()->state);
        }
        $item = $this->process($world, $this->everything());
        static::assertSame([OrderBatchItem::STATE_FAILED, 'interrupted'], [$item->state, $item->error]);
        static::assertSame(0, $world->mailsSent);
    }

    public function testAbandoningAnInterruptedOrderDoesNothingButReports(): void
    {
        $points = new OrderBatchWorld();
        $this->process($points, $this->everything());
        $errors = [];
        for ($point = 1; $point <= $points->points; ++$point) {
            $world = new OrderBatchWorld();
            $world->crashAt = $point;
            $this->process($world, $this->everything());
            $world->restart();
            $item = $world->item();
            if ($item->state !== OrderBatchItem::STATE_OPEN || $item->step === OrderBatchItem::STEP_NEW) {
                continue;
            }
            $before = [$world->statusChanges, $world->numbersTaken, \count($world->documents), $world->mailsSent];
            (new OrderBatchProcessor($world, $world, new NullLogger()))->abandon($item, self::INVOICE['id']);

            $message = 'interrupted at point ' . $point;
            static::assertSame($before, [$world->statusChanges, $world->numbersTaken, \count($world->documents), $world->mailsSent], $message);
            static::assertEquals($item, $world->item(), $message);
            $expected = match (true) {
                $item->step === OrderBatchItem::STEP_MAIL_STARTED => [OrderBatchItem::STATE_UNCLEAR, 'mail_unclear'],
                $item->step === OrderBatchItem::STEP_DOCUMENT_STARTED && $world->documents !== [] => [OrderBatchItem::STATE_UNCLEAR, 'document_unclear'],
                default => [OrderBatchItem::STATE_FAILED, 'interrupted'],
            };
            static::assertSame($expected, [$item->state, $item->error], $message);
            $errors[(string) $item->error] = true;
        }
        static::assertCount(3, $errors, 'all results occur');
    }

    public function testTemplateOfTheStatus(): void
    {
        static::assertSame('sORDERSTATEMAIL2', OrderBatchOperations::statusTemplate([0, 17], [2, 12]));
        static::assertSame('sORDERSTATEMAIL12', OrderBatchOperations::statusTemplate([0, 17], [0, 12]));
        static::assertNull(OrderBatchOperations::statusTemplate([0, 17], [0, 17]));
    }

    private function everything(): OrderBatchOperations
    {
        return new OrderBatchOperations(2, 12, self::INVOICE, false, true, true, true);
    }

    private function process(OrderBatchWorld $world, OrderBatchOperations $operations): OrderBatchItem
    {
        $item = $world->item();
        try {
            (new OrderBatchProcessor($world, $world, new NullLogger()))->process($item, $operations, new AdminApiContext(null, null, static::createStub(Shopware_Components_Acl::class)));
        } catch (RuntimeException $exception) {
            static::assertTrue($world->dead, $exception->getMessage());
        }

        return $item;
    }
}
