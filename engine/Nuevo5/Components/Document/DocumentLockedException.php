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
 * An accounting document would have been changed or deleted, see {@see DocumentLock}. The message tells the user what to
 * do instead; {@see DocumentLockMessages} translates it for the classic backend.
 */
final class DocumentLockedException extends RuntimeException
{
    /**
     * The order has a document of the type already
     */
    public const EXISTS = 'exists';

    /**
     * As EXISTS, but the PDF file of the document is missing
     */
    public const FILE_MISSING = 'file_missing';

    /**
     * The document cannot be deleted
     */
    public const DELETE = 'delete';

    /**
     * The order cannot be deleted
     */
    public const DELETE_ORDER = 'delete_order';

    /**
     * Stored values of the document cannot be changed
     */
    public const CHANGE = 'change';

    /**
     * The invoice has a cancellation or credit note already, maybe over a part of it
     */
    public const CORRECTED = 'corrected';

    /**
     * German texts; %s are the numbers of the documents
     */
    public const MESSAGES = [
        self::EXISTS => 'Die Bestellung hat bereits diesen Beleg (Nr. %s). Rechnungen, Gutschriften, Stornorechnungen und andere Buchungsbelege bleiben, wie sie erstellt wurden, und werden nicht überschrieben. Erstelle für eine Korrektur eine Stornorechnung oder Gutschrift.',
        self::FILE_MISSING => 'Die PDF-Datei des Belegs Nr. %s fehlt. Sie wird nicht neu erstellt, weil der Inhalt vom ursprünglichen Beleg abweichen könnte. Stelle die Datei aus einer Datensicherung wieder her oder erstelle für eine Korrektur eine Stornorechnung oder Gutschrift.',
        self::DELETE => 'Der Beleg Nr. %s kann nicht gelöscht werden. Rechnungen, Gutschriften, Stornorechnungen und andere Buchungsbelege werden aufbewahrt. Erstelle für eine Korrektur eine Stornorechnung oder Gutschrift.',
        self::DELETE_ORDER => 'Die Bestellung hat Belege, die aufbewahrt werden (Nr. %s), und kann nicht gelöscht werden. Setze sie auf „Storniert“ und erstelle eine Stornorechnung oder Gutschrift.',
        self::CORRECTED => 'Zur Rechnung gibt es schon eine Stornorechnung oder Gutschrift (Nr. %s). Ist noch etwas offen, erstellst du weitere im neuen Backend an der Bestellung mit „Storno oder Gutschrift“.',
        self::CHANGE => 'Der Beleg Nr. %s kann nicht geändert werden. Rechnungen, Gutschriften, Stornorechnungen und andere Buchungsbelege bleiben, wie sie erstellt wurden. Erstelle für eine Korrektur eine Stornorechnung oder Gutschrift.',
    ];

    /**
     * @param key-of<self::MESSAGES> $reason
     * @param list<string>           $numbers numbers of the documents
     */
    public function __construct(
        public readonly string $reason,
        public readonly array $numbers,
    ) {
        parent::__construct(sprintf(self::MESSAGES[$reason], $this->numberList()));
    }

    public function numberList(): string
    {
        return implode(', ', $this->numbers);
    }
}
