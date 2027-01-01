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
 * Splits an invoice into cancellations and credit notes: how much of each position is left, and the amounts of a part of
 * it. Works in cents and always with what is left, so rounding differences go into the last part and all parts together
 * are the invoice, to the cent, for each position and therefore for each tax rate.
 *
 * @phpstan-type Left array{quantity: int, net: int, gross: int}
 */
final class CorrectionCalculator
{
    /**
     * What is left of each position of the invoice, by its number. Never less than nothing.
     *
     * @param list<DocumentContent> $corrections
     *
     * @return array<int, Left>
     */
    public static function left(DocumentContent $invoice, array $corrections): array
    {
        $left = [];
        foreach ($invoice->positions as $position) {
            $left[$position->position] = ['quantity' => $position->quantity, 'net' => $position->netCents, 'gross' => $position->grossCents];
        }
        foreach ($corrections as $correction) {
            foreach ($correction->positions as $part) {
                $position = $part->invoicePosition === null ? null : $invoice->position($part->invoicePosition);
                if ($position === null) {
                    continue;
                }
                $rest = &$left[$position->position];
                $rest = [
                    'quantity' => max(0, $rest['quantity'] - ($position->isProduct() ? $part->quantity : 0)),
                    'net' => self::remaining($position->netCents, $rest['net'] - $part->netCents),
                    'gross' => self::remaining($position->grossCents, $rest['gross'] - $part->grossCents),
                ];
                unset($rest);
            }
        }

        return $left;
    }

    /**
     * @param array<int, Left> $left
     *
     * @return array{net: int, gross: int}
     */
    public static function sum(array $left): array
    {
        return ['net' => array_sum(array_column($left, 'net')), 'gross' => array_sum(array_column($left, 'gross'))];
    }

    /**
     * Everything that is left.
     *
     * @param array<int, Left> $left
     *
     * @throws CorrectionException
     */
    public static function everything(DocumentContent $invoice, array $left): DocumentContent
    {
        if (self::sum($left)[$invoice->totalKey()] <= 0) {
            throw new CorrectionException(CorrectionException::NOTHING_LEFT);
        }

        return self::parts($invoice, $left);
    }

    /**
     * The whole invoice, also one without an amount to pay.
     */
    public static function whole(DocumentContent $invoice): DocumentContent
    {
        return self::parts($invoice, self::left($invoice, []));
    }

    /**
     * The chosen quantities and amounts. Discounts and surcharges without an amount get their share by the value of the
     * goods, shipping costs without an amount stay.
     *
     * @param array<int, Left> $left
     * @param array<int, int>  $quantities goods: number of the position => quantity
     * @param array<int, int>  $amounts    other positions: number of the position => amount in cents as the invoice shows
     *                                     it ({@see DocumentContent::countsNet()}), discounts negative
     *
     * @throws CorrectionException
     */
    public static function part(DocumentContent $invoice, array $left, array $quantities, array $amounts): DocumentContent
    {
        $net = $invoice->countsNet();
        $key = $net ? 'net' : 'gross';
        if (self::sum($left)[$invoice->totalKey()] <= 0) {
            throw new CorrectionException(CorrectionException::NOTHING_LEFT);
        }
        foreach ([...array_keys($quantities), ...array_keys($amounts)] as $number) {
            $position = $invoice->position($number);
            if ($position === null || $position->isProduct() !== isset($quantities[$number])) {
                throw new CorrectionException(CorrectionException::EXCEEDS, $number);
            }
        }

        $chosen = [];
        foreach ($invoice->positions as $position) {
            $number = $position->position;
            $rest = $left[$number];
            if ($position->isProduct()) {
                $quantity = $quantities[$number] ?? 0;
                if ($quantity < 0 || $quantity > $rest['quantity']) {
                    throw new CorrectionException(CorrectionException::EXCEEDS, $number);
                }
                $chosen[$number] = [
                    'quantity' => $quantity,
                    'net' => self::share($rest['net'], $quantity, $rest['quantity']),
                    'gross' => self::share($rest['gross'], $quantity, $rest['quantity']),
                ];
            }
        }
        foreach ($invoice->positions as $position) {
            $number = $position->position;
            if ($position->isProduct()) {
                continue;
            }
            $rest = $left[$number][$key];
            $amount = $amounts[$number] ?? ($position->kind === DocumentPosition::SHIPPING ? 0 : self::proposal($invoice, $position, $left, $chosen));
            if (($amount <=> 0) * ($rest <=> 0) < 0 || abs($amount) > abs($rest)) {
                throw new CorrectionException(CorrectionException::EXCEEDS, $number);
            }
            $chosen[$number] = [
                'quantity' => 1,
                'net' => $net ? $amount : self::share($left[$number]['net'], $amount, $rest),
                'gross' => $net ? self::share($left[$number]['gross'], $amount, $rest) : $amount,
            ];
        }

        $correction = self::parts($invoice, $chosen);
        self::assertWithin($invoice, $left, $correction);

        return $correction;
    }

    /**
     * @param array<int, Left> $left
     *
     * @throws CorrectionException if the correction has more than is left, or nothing
     */
    public static function assertWithin(DocumentContent $invoice, array $left, DocumentContent $correction): void
    {
        if ($correction->sum($invoice->amountIsNet) <= 0) {
            throw new CorrectionException(self::sum($left)[$invoice->totalKey()] <= 0 ? CorrectionException::NOTHING_LEFT : CorrectionException::NOT_POSITIVE);
        }
        $rest = self::left($invoice, []);
        foreach ($left as $number => $value) {
            $rest[$number] = $value;
        }
        foreach ($correction->positions as $part) {
            $number = $part->invoicePosition ?? 0;
            $position = $invoice->position($number);
            if ($position === null
                || ($position->isProduct() && $part->quantity > $rest[$number]['quantity'])
                || !self::fits($part->netCents, $rest[$number]['net'])
                || !self::fits($part->grossCents, $rest[$number]['gross'])
            ) {
                throw new CorrectionException(CorrectionException::EXCEEDS, $part->invoicePosition);
            }
            // The same position twice in one document counts twice
            $rest[$number] = [
                'quantity' => $rest[$number]['quantity'] - ($position->isProduct() ? $part->quantity : 0),
                'net' => $rest[$number]['net'] - $part->netCents,
                'gross' => $rest[$number]['gross'] - $part->grossCents,
            ];
        }
        // Without the discounts of the goods the sum could be more than the customer had to pay. Only the sum counts that
        // the amount of the invoice is: a large voucher without tax makes the net sum negative
        if (self::sum($rest)[$invoice->totalKey()] < 0) {
            throw new CorrectionException(CorrectionException::EXCEEDS);
        }
    }

    /**
     * Share of $value as $part is of $whole, rounded commercially; exactly $value for the whole.
     */
    public static function share(int $value, int $part, int $whole): int
    {
        if ($whole === 0 || $part === $whole) {
            return $part === $whole ? $value : 0;
        }
        $product = $value * $part;
        $sign = ($product <=> 0) * ($whole <=> 0);

        return $sign * intdiv(2 * abs($product) + abs($whole), 2 * abs($whole));
    }

    /**
     * @param array<int, Left> $amounts
     */
    private static function parts(DocumentContent $invoice, array $amounts): DocumentContent
    {
        $parts = [];
        foreach ($invoice->positions as $position) {
            $part = $amounts[$position->position];
            if (($position->isProduct() && $part['quantity'] > 0) || $part['net'] !== 0 || $part['gross'] !== 0) {
                $parts[] = $position->part(\count($parts) + 1, $part['quantity'], $part['net'], $part['gross']);
            }
        }

        return $invoice->withPositions($parts);
    }

    /**
     * Share of a discount or surcharge for the chosen goods, by their value. If discounts were split by tax rate, only
     * goods with the same rate count, unless they are worth less than the discounts: then the discounts reduce the other
     * goods as well, and all goods count. With the last goods comes everything that is left.
     *
     * @param array<int, Left> $left
     * @param array<int, Left> $chosen
     */
    private static function proposal(DocumentContent $invoice, DocumentPosition $position, array $left, array $chosen): int
    {
        $net = $invoice->countsNet();
        $key = $net ? 'net' : 'gross';
        $goods = array_filter($invoice->positions, static fn (DocumentPosition $other): bool => $other->isProduct());
        if ($invoice->proportionalTax) {
            $sameRate = array_filter($goods, static fn (DocumentPosition $other): bool => abs($other->taxRate - $position->taxRate) < 0.005);
            $discounts = array_filter($invoice->positions, static fn (DocumentPosition $other): bool => $other->kind === DocumentPosition::DISCOUNT && abs($other->taxRate - $position->taxRate) < 0.005);
            $cents = static fn (array $positions): int => array_sum(array_map(static fn (DocumentPosition $other): int => $other->cents($net), $positions));
            $covered = $position->kind !== DocumentPosition::DISCOUNT || $cents($sameRate) + $cents($discounts) >= 0;
            $goods = $sameRate !== [] && $covered ? $sameRate : $goods;
        }
        $open = 0;
        $now = 0;
        $last = $goods !== [];
        foreach ($goods as $other) {
            $open += $left[$other->position][$key];
            $now += $chosen[$other->position][$key];
            $last = $last && $chosen[$other->position]['quantity'] === $left[$other->position]['quantity'];
        }
        if ($last) {
            return $left[$position->position][$key];
        }

        return $open > 0 ? self::share($left[$position->position][$key], min($now, $open), $open) : 0;
    }

    private static function fits(int $part, int $rest): bool
    {
        return $part === 0 || (($part <=> 0) === ($rest <=> 0) && abs($part) <= abs($rest));
    }

    /**
     * Plugins may create more than one full correction; then nothing is left.
     */
    private static function remaining(int $invoiced, int $rest): int
    {
        return $invoiced >= 0 ? max(0, $rest) : min(0, $rest);
    }
}
