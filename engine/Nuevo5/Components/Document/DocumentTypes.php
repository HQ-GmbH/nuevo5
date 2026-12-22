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

/**
 * Rules of the document types (s_core_documents) that apply in both backends: the elements a new type starts with, and
 * which types must stay.
 */
final class DocumentTypes
{
    /**
     * Elements of a page in the order in which the editors show them. The templates of the core expect all of them.
     */
    public const ELEMENTS = [
        'Body' => ['value' => '', 'style' => 'width:100%; font-family: Verdana, Arial, Helvetica, sans-serif; font-size:11px;'],
        // No logo from servers of others; the shop operator adds the own one
        'Logo' => ['value' => '', 'style' => 'height: 20mm; width: 90mm; margin-bottom:5mm;'],
        'Header_Recipient' => ['value' => '', 'style' => ''],
        'Header' => ['value' => '', 'style' => 'height: 60mm;'],
        'Header_Sender' => ['value' => '<p>Demo GmbH - Stra&szlig;e 3 - 00000 Musterstadt</p>', 'style' => ''],
        'Header_Box_Left' => ['value' => '', 'style' => 'width: 120mm; height:60mm; float:left;'],
        'Header_Box_Right' => ['value' => '<p><strong>Demo GmbH </strong><br /> Max Mustermann<br /> Stra&szlig;e 3<br /> 00000 Musterstadt<br /> Fon: 01234 / 56789<br /> Fax: 01234 / 56780<br />info@demo.de<br />www.demo.de</p>', 'style' => 'width: 45mm; height: 60mm; float:left; margin-top:-20px; margin-left:5px;'],
        'Header_Box_Bottom' => ['value' => '', 'style' => 'font-size:14px; height: 10mm;'],
        'Content' => ['value' => '', 'style' => 'height: 65mm; width: 170mm;'],
        'Td' => ['value' => '', 'style' => 'white-space:nowrap; padding: 5px 0;'],
        'Td_Name' => ['value' => '', 'style' => 'white-space:normal;'],
        'Td_Line' => ['value' => '', 'style' => 'border-bottom: 1px solid #999; height: 0px;'],
        'Td_Head' => ['value' => '', 'style' => 'border-bottom:1px solid #000;'],
        'Footer' => [
            'value' => '<table style="vertical-align: top;" width="100%" border="0">'
                . '<tbody>'
                . '<tr valign="top">'
                . '<td style="width: 25%;">'
                . '<p><span style="font-size: xx-small;">Demo GmbH</span></p>'
                . '<p><span style="font-size: xx-small;">Steuer-Nr <br />UST-ID: <br />Finanzamt </span><span style="font-size: xx-small;">Musterstadt</span></p>'
                . '</td>'
                . '<td style="width: 25%;">'
                . '<p><span style="font-size: xx-small;">Bankverbindung</span></p>'
                . '<p><span style="font-size: xx-small;">Sparkasse Musterstadt<br />BLZ: <br />Konto: </span></p>'
                . '</td>'
                . '<td style="width: 25%;">'
                . '<p><span style="font-size: xx-small;">AGB<br /></span></p>'
                . '<p><span style="font-size: xx-small;">Gerichtsstand ist Musterstadt<br />Erf&uuml;llungsort Musterstadt<br />Gelieferte Ware bleibt bis zur vollst&auml;ndigen Bezahlung unser Eigentum</span></p>'
                . '</td>'
                . '<td style="width: 25%;">'
                . '<p><span style="font-size: xx-small;">Gesch&auml;ftsf&uuml;hrer</span></p>'
                . '<p><span style="font-size: xx-small;">Max Mustermann</span></p>'
                . '</td>'
                . '</tr>'
                . '</tbody>'
                . '</table>',
            'style' => 'width: 170mm; position:fixed; bottom:-20mm; height: 15mm;',
        ],
        'Content_Amount' => ['value' => '', 'style' => 'margin-left:90mm;'],
        'Content_Info' => ['value' => '<p>Die Ware bleibt bis zur vollst&auml;ndigen Bezahlung unser Eigentum</p>', 'style' => ''],
    ];

    /**
     * Keys of the types the shop is delivered with. The core also refers to their ids, see {@see self::isDelivered()}.
     */
    public const DELIVERED_KEYS = ['invoice', 'delivery_note', 'credit', 'cancellation'];

    private const LAST_DELIVERED_ID = 4;

    /**
     * The shop finds these types by their id or key, so they can neither be deleted nor get another key.
     */
    public static function isDelivered(int $id, ?string $key): bool
    {
        return $id <= self::LAST_DELIVERED_ID || \in_array($key, self::DELIVERED_KEYS, true);
    }

    /**
     * Number of documents of orders that were created with the type.
     */
    public static function documentCount(Connection $connection, int $id): int
    {
        return (int) $connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE type = ?', [$id]);
    }
}
