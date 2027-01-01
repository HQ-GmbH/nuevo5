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

use RuntimeException;

/**
 * An invoice, a cancellation or a credit note, also over parts of an invoice, is not possible as asked for.
 */
final class CorrectionException extends RuntimeException
{
    /**
     * Cancellations and credit notes cover the whole invoice already
     */
    public const NOTHING_LEFT = 'nothing_left';

    /**
     * More than is left of a position, or of the invoice
     */
    public const EXCEEDS = 'exceeds';

    /**
     * Another document was created since the amounts were shown
     */
    public const CHANGED = 'changed';

    /**
     * An old invoice without stored positions, and its order does not have its amount any more
     */
    public const POSITIONS_UNKNOWN = 'positions_unknown';

    /**
     * The positions do not add up to exactly the amount of the invoice, e.g. because a plugin has changed it
     */
    public const WHOLE_ONLY = 'whole_only';

    /**
     * The stored positions of the invoice do not match their checksum
     */
    public const POSITIONS_CHANGED = 'positions_changed';

    /**
     * The stored positions of a cancellation or credit note of the invoice do not match their checksum
     */
    public const CORRECTIONS_CHANGED = 'corrections_changed';

    /**
     * Nothing chosen, or the discounts are as high as the goods
     */
    public const NOT_POSITIVE = 'not_positive';

    public const UNKNOWN_INVOICE = 'unknown_invoice';

    /**
     * A cancellation invoice for an order without an invoice
     */
    public const INVOICE_MISSING = 'invoice_missing';

    /**
     * An invoice, or a credit note without an invoice, whose amount is less than 0
     */
    public const NEGATIVE_AMOUNT = 'negative_amount';

    public const MESSAGES = [
        self::NOTHING_LEFT => 'Die Rechnung ist bereits vollständig storniert oder gutgeschrieben.',
        self::EXCEEDS => 'Es kann nicht mehr storniert oder gutgeschrieben werden, als von der Rechnung noch offen ist.',
        self::CHANGED => 'Zur Rechnung wurde inzwischen ein weiterer Beleg erstellt. Bitte prüfe die offenen Mengen und Beträge erneut.',
        self::POSITIONS_UNKNOWN => 'Die Rechnung hat keine gespeicherten Positionen, und die Bestellung hat nicht mehr ihren Betrag. Stelle die Positionen der Bestellung wieder so her, wie sie auf der Rechnung stehen, und versuche es noch einmal.',
        self::WHOLE_ONLY => 'Die Positionen ergeben nicht genau den Betrag der Rechnung. Möglich ist nur eine vollständige Stornorechnung oder Gutschrift.',
        self::POSITIONS_CHANGED => 'Die gespeicherten Positionen der Rechnung wurden verändert. Stelle sie aus einer Datensicherung wieder her.',
        self::CORRECTIONS_CHANGED => 'Die gespeicherten Positionen einer Stornorechnung oder Gutschrift zu dieser Rechnung wurden verändert. Was noch offen ist, lässt sich deshalb nicht bestimmen. Stelle sie aus einer Datensicherung wieder her.',
        self::NOT_POSITIVE => 'Der Betrag des Belegs muss größer als 0 sein.',
        self::UNKNOWN_INVOICE => 'Die Rechnung gibt es nicht.',
        self::INVOICE_MISSING => 'Die Bestellung hat keine Rechnung, die storniert werden kann. Erstelle zuerst die Rechnung.',
        self::NEGATIVE_AMOUNT => 'Der Beleg hätte einen Betrag unter 0. Erstelle ihn ohne die Option „netto“ oder prüfe die Gutscheine und Rabatte der Bestellung.',
    ];

    /**
     * @param key-of<self::MESSAGES> $reason
     * @param int|null               $position number of the position of the invoice the reason is about
     */
    public function __construct(
        public readonly string $reason,
        public readonly ?int $position = null,
    ) {
        parent::__construct(self::MESSAGES[$reason]);
    }
}
