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

namespace Nuevo5\Components\Document;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Cancellations and credit notes in the document component of the core (Shopware_Components_Document): which invoice they
 * correct, which positions they have and that they never have more than is left of the invoice.
 *
 * Without a choice the document has the whole invoice, as ever, and is refused if the invoice has another cancellation or
 * credit note. With the setting {@see self::SELECTION} of the document it has parts of it, as often as something is left.
 */
final class DocumentCorrections
{
    /**
     * Key in the configuration of Shopware_Components_Document::initDocument(): array{invoiceId: int, state: string,
     * everything: bool, quantities: array<int, int>, amounts: array<int, int>}, see {@see CorrectionCalculator::part()}.
     */
    public const SELECTION = 'nuevo5Correction';

    public const CANCELLATION = 'cancellation';

    public const TYPES = ['credit', self::CANCELLATION];

    public function __construct(
        private readonly Connection $connection,
        private readonly InvoiceBalances $balances,
        private readonly DocumentPositions $positions,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function isCorrection(?string $typeKey): bool
    {
        return \in_array($typeKey, self::TYPES, true);
    }

    /**
     * Called before the data of the order is read. Null for other documents and if the order has no invoice.
     *
     * @param array<string, mixed> $config
     *
     * @throws CorrectionException
     */
    public function prepare(int $orderId, int $typeId, array $config): ?PreparedCorrection
    {
        $key = $this->connection->fetchOne('SELECT `key` FROM s_core_documents WHERE id = ?', [$typeId]);
        if (!self::isCorrection(\is_string($key) ? $key : null)) {
            return null;
        }
        $selection = $config[self::SELECTION] ?? null;
        if (\is_array($selection)) {
            return $this->chosen($orderId, $selection);
        }
        $number = $config['bid'] ?? '';
        // Plugins that add documents choose the positions themselves, with the events of the document
        $unlimited = !empty($config['_allowMultipleDocuments']);
        $balance = $this->balances->invoice($orderId, \is_scalar($number) ? trim((string) $number) : '', !$unlimited);
        if ($balance === null) {
            return null;
        }
        $content = $unlimited ? null : $balance->content;

        return new PreparedCorrection(
            $balance,
            $content === null ? null : CorrectionCalculator::whole($content),
            false
        );
    }

    /**
     * Called when the document is saved, under the lock of the order: refuses it if more is corrected than is left, and
     * returns its positions with the invoice they belong to.
     *
     * @param string $typeKey         type of the document ({@see self::TYPES})
     * @param int    $amountCents     amount of the document, as on the invoice
     * @param bool   $unlimited       a plugin adds the document (_allowMultipleDocuments)
     * @param bool   $changedByPlugin a plugin has changed quantities or amounts
     *
     * @throws CorrectionException
     * @throws DocumentLockedException if a full correction was asked for and there is one already
     */
    public function check(int $orderId, string $typeKey, DocumentContent $content, ?PreparedCorrection $prepared, int $amountCents, bool $unlimited, bool $changedByPlugin): DocumentContent
    {
        $balance = $prepared === null ? $this->balances->invoice($orderId, '') : $this->balances->byId($orderId, $prepared->balance->invoiceId);
        if ($balance === null) {
            $others = $this->balances->corrections($orderId);
            if (!$unlimited && $others !== []) {
                throw new DocumentLockedException(DocumentLockedException::CORRECTED, $others);
            }
            if (!$unlimited && $typeKey === self::CANCELLATION) {
                // It would name no invoice, and the next invoice would count as cancelled
                throw new CorrectionException(CorrectionException::INVOICE_MISSING);
            }

            return $content;
        }
        $chosen = $prepared !== null && $prepared->chosen;
        if (!$unlimited && !$chosen && $balance->corrections !== []) {
            throw new DocumentLockedException(DocumentLockedException::CORRECTED, array_column($balance->corrections, 'number'));
        }
        if ($chosen && array_column($balance->corrections, 'id') !== array_column($prepared->balance->corrections, 'id')) {
            throw new CorrectionException(CorrectionException::CHANGED);
        }
        $invoice = $balance->content;
        $left = $balance->left;
        if ($prepared?->balance->content?->source === DocumentContent::DERIVED && $balance->problem === CorrectionException::POSITIONS_UNKNOWN && $balance->corrections === []) {
            // Derived when the correction was prepared; the amount was compared with the invoice
            $invoice = $prepared->balance->content;
            $left = $prepared->balance->left;
        }
        $content = $content->withInvoice($balance->invoiceId, $invoice === null ? $balance->parties : $invoice->parties);
        if ($invoice === null) {
            if ($chosen) {
                throw new CorrectionException($balance->covered ? CorrectionException::NOTHING_LEFT : ($balance->problem ?? CorrectionException::POSITIONS_UNKNOWN));
            }
            if (!$unlimited) {
                $this->assertWhole($orderId, $balance, $amountCents, $changedByPlugin);
            }

            return $content;
        }

        $content = self::assign($invoice, $content);
        try {
            CorrectionCalculator::assertWithin($invoice, $left, $content);
        } catch (CorrectionException $exception) {
            if ($chosen) {
                throw $exception;
            }
            // The positions are those of a plugin, otherwise they would be those of the invoice (maybe of 0.00)
            $exception->reason !== CorrectionException::EXCEEDS ?: $this->logger->warning(sprintf('A plugin creates a cancellation or credit note that does not match invoice %s: %s', $balance->invoiceNumber, $exception->getMessage()), ['order' => $orderId]);
        }
        if ($invoice->source === DocumentContent::DERIVED && $balance->content === null) {
            $this->positions->save($balance->invoiceId, $invoice);
        }

        return $content;
    }

    /**
     * Positions of a correction for a choice.
     *
     * @param array<mixed> $selection as {@see self::SELECTION}
     *
     * @throws CorrectionException
     */
    public static function select(InvoiceBalance $balance, array $selection): DocumentContent
    {
        if ($balance->content === null || $balance->covered) {
            throw new CorrectionException($balance->covered ? CorrectionException::NOTHING_LEFT : ($balance->problem ?? CorrectionException::POSITIONS_UNKNOWN));
        }

        return ($selection['everything'] ?? false) === true
            ? CorrectionCalculator::everything($balance->content, $balance->left)
            : CorrectionCalculator::part($balance->content, $balance->left, (array) ($selection['quantities'] ?? []), (array) ($selection['amounts'] ?? []));
    }

    /**
     * @param array<mixed> $selection
     */
    private function chosen(int $orderId, array $selection): PreparedCorrection
    {
        $balance = $this->balances->byId($orderId, (int) ($selection['invoiceId'] ?? 0), true)
            ?? throw new CorrectionException(CorrectionException::UNKNOWN_INVOICE);
        if (($selection['state'] ?? '') !== $balance->state()) {
            throw new CorrectionException(CorrectionException::CHANGED);
        }

        return new PreparedCorrection($balance, self::select($balance, $selection), true);
    }

    /**
     * A full correction of an invoice whose positions are not known has those of the order, which may have changed since:
     * it is only created with the amount of the invoice. A plugin that chooses the positions may also take less.
     *
     * @throws CorrectionException
     */
    private function assertWhole(int $orderId, InvoiceBalance $balance, int $amountCents, bool $changedByPlugin): void
    {
        if (\in_array($balance->problem, [CorrectionException::POSITIONS_CHANGED, CorrectionException::CORRECTIONS_CHANGED], true)) {
            throw new CorrectionException($balance->problem);
        }
        if ($amountCents === $balance->amountCents) {
            return;
        }
        if (!$changedByPlugin || $amountCents <= 0 || $amountCents > $balance->amountCents) {
            throw new CorrectionException(CorrectionException::POSITIONS_UNKNOWN);
        }
        $this->logger->warning(sprintf('A plugin creates a cancellation or credit note with a part of invoice %s. Its positions are not known, so nothing is left of the invoice.', $balance->invoiceNumber), ['order' => $orderId]);
    }

    /**
     * Positions that a plugin takes from the order belong to those of the invoice with the same order position.
     */
    private static function assign(DocumentContent $invoice, DocumentContent $content): DocumentContent
    {
        $taken = array_flip(array_filter(array_map(static fn (DocumentPosition $position): ?int => $position->invoicePosition, $content->positions), \is_int(...)));
        $positions = [];
        foreach ($content->positions as $position) {
            if ($position->invoicePosition === null) {
                foreach ($invoice->positions as $invoiced) {
                    if (!isset($taken[$invoiced->position]) && $invoiced->kind === $position->kind && $invoiced->orderDetailId === $position->orderDetailId
                        && ($position->orderDetailId !== null || abs($invoiced->taxRate - $position->taxRate) < 0.005)) {
                        $taken[$invoiced->position] = true;
                        $position = $position->withInvoicePosition($invoiced->position);
                        break;
                    }
                }
            }
            $positions[] = $position;
        }

        return $content->withPositions($positions, $content->source);
    }
}
