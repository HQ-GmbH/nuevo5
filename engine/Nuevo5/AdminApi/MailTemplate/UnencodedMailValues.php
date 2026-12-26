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

namespace Nuevo5\AdminApi\MailTemplate;

use Doctrine\DBAL\Connection;

/**
 * Finds HTML parts of mail templates that show names, addresses or other values of customers without encoding them, so
 * that a character such as "<" is not shown as such. Nothing is run.
 */
final class UnencodedMailValues
{
    private const PERSON = '(?:company|department|salutation|title|firstname|lastname|firstName|lastName|street|streetnumber|additional_address_line[12]|additionalAddressLine[12]|zipcode|zipCode|city|phone|phoneNumber|ustid|vatId|vatid|email|mail)';

    /**
     * Variables of the shop with values that customers enter
     */
    private const VARIABLES = '/\{\$(
        (?:billingaddress|shippingaddress|user|paymentInstance|additional\.user)\.' . self::PERSON . '
        |sUser\.(?:billing_|shipping_)?' . self::PERSON . '
        |' . self::PERSON . '
        |sMAIL|sMail|sName|sComment|customer|user
        |sOrder\.(?:customercomment|comment)
        |sPaymentTable\.(?:account|bankcode|bankname|bankholder|iban|bic|account_holder|account_number|bank_name)
    )((?:\s*\|[^{}]*)?)\s*(?:nofilter\s*)?\}/x';

    /**
     * Modifiers after which a value is no markup any more
     */
    private const ENCODED = '/\|\s*(?:escape|htmlspecialchars|htmlentities|strip_tags|urlencode|rawurlencode|count|date_format|number_format|intval)\b/';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Variables that are shown without being encoded, each once.
     *
     * @return list<string>
     */
    public static function in(string $html): array
    {
        preg_match_all(self::VARIABLES, $html, $matches, \PREG_SET_ORDER);
        $found = [];
        foreach ($matches as $match) {
            if (preg_match(self::ENCODED, $match[2]) !== 1) {
                $found['$' . $match[1]] = true;
            }
        }

        return array_keys($found);
    }

    /**
     * Templates sent as HTML, and their translations.
     *
     * @return array<int, array{names: list<string>, isTranslation: bool}> by id of the template
     */
    public function templates(): array
    {
        $found = [];
        $templates = $this->connection->fetchAllKeyValue("SELECT id, contentHTML FROM s_core_config_mails WHERE ishtml = 1 AND contentHTML LIKE '%{%' ORDER BY id");
        foreach ($templates as $id => $html) {
            $names = self::in((string) $html);
            if ($names !== []) {
                $found[(int) $id] = ['names' => $names, 'isTranslation' => false];
            }
        }

        $translations = $this->connection->fetchAllNumeric(
            "SELECT t.objectkey, t.objectdata FROM s_core_translations t INNER JOIN s_core_config_mails m ON m.id = t.objectkey AND m.ishtml = 1
              WHERE t.objecttype = 'config_mails' ORDER BY t.objectkey, t.objectlanguage"
        );
        foreach ($translations as [$id, $text]) {
            $data = @unserialize((string) $text, ['allowed_classes' => false]);
            $html = \is_array($data) ? $data['contentHtml'] ?? null : null;
            $names = \is_string($html) ? self::in($html) : [];
            if ($names !== [] && !isset($found[(int) $id])) {
                $found[(int) $id] = ['names' => $names, 'isTranslation' => true];
            }
        }

        return $found;
    }
}
