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

/**
 * What is left of an invoice after its cancellations and credit notes.
 *
 * @phpstan-import-type Left from CorrectionCalculator
 */
final class InvoiceBalance
{
    /**
     * @param DocumentContent|null                                                $content     positions of the invoice, null if they are not known
     * @param array<int, Left>                                                    $left        what is left by number of the position, empty without $content
     * @param list<array{id: int, number: string, typeKey: string, date: string}> $corrections cancellations and credit notes of the invoice, oldest first
     * @param bool                                                                $covered     one of them counts for the whole invoice: it is from before the positions
     *                                                                                         were stored, or a plugin created it with other positions
     * @param key-of<CorrectionException::MESSAGES>|null                          $problem     reason of {@see CorrectionException} why parts are not possible
     * @param list<array{createdAt: string, quantities: array<int, int>}>         $returned    goods of each correction by number of the position, oldest first
     * @param DocumentParties|null                                                $parties     countries and VAT ID of the invoice, null if they are not known
     */
    public function __construct(
        public readonly int $invoiceId,
        public readonly string $invoiceNumber,
        public readonly string $invoiceDate,
        public readonly int $amountCents,
        public readonly ?DocumentContent $content,
        public readonly array $left,
        public readonly array $corrections,
        public readonly bool $covered,
        public readonly ?string $problem,
        public readonly array $returned = [],
        public readonly ?DocumentParties $parties = null,
    ) {
    }

    /**
     * @return array{net: int, gross: int}
     */
    public function leftSum(): array
    {
        return CorrectionCalculator::sum($this->left);
    }

    /**
     * Whether another cancellation or credit note is possible, be it only a full one.
     */
    public function isOpen(): bool
    {
        if ($this->covered) {
            return false;
        }
        if ($this->content === null) {
            return $this->corrections === [];
        }

        return $this->leftSum()[$this->content->totalKey()] > 0;
    }

    /**
     * Changes with every further document and if the order of an old invoice is changed. A request names the state its
     * amounts were shown for.
     */
    public function state(): string
    {
        return substr(hash('sha256', json_encode([
            $this->invoiceId,
            $this->content?->checksum($this->invoiceId),
            array_column($this->corrections, 'id'),
            $this->left,
            $this->covered,
        ], \JSON_THROW_ON_ERROR)), 0, 32);
    }
}
