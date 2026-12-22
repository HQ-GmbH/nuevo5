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

namespace Nuevo5\AdminApi\Payment;

use InvalidArgumentException;

/**
 * A condition of the risk management: "block the payment method if …". The shop runs it as sAdmin::sRisk<name>() or, for
 * rules of plugins, with the event Shopware_Modules_Admin_Execute_Risk_Rule_sRisk<name>.
 */
final class RiskRule
{
    // Kinds of values: how a value is entered and checked
    public const NONE = 'none';
    public const AMOUNT = 'amount';
    public const INTEGER = 'integer';
    public const TEXT = 'text';
    /**
     * Regular expression without delimiters
     */
    public const PATTERN = 'pattern';
    public const ZIP = 'zip';
    public const CUSTOMER_GROUP = 'customer_group';
    public const COUNTRY = 'country';
    public const COUNTRIES = 'countries';
    public const ZONE = 'zone';
    public const SHOP = 'shop';
    public const CURRENCY = 'currency';
    public const CATEGORY = 'category';
    public const ARTICLE_ATTRIBUTE = 'article_attribute';
    public const CUSTOMER_ATTRIBUTE = 'customer_attribute';

    public const KINDS = [
        self::NONE, self::AMOUNT, self::INTEGER, self::TEXT, self::PATTERN, self::ZIP, self::CUSTOMER_GROUP, self::COUNTRY, self::COUNTRIES,
        self::ZONE, self::SHOP, self::CURRENCY, self::CATEGORY, self::ARTICLE_ATTRIBUTE, self::CUSTOMER_ATTRIBUTE,
    ];

    public const GROUPS = ['order', 'customer', 'address', 'payment_history', 'shop', 'plugin'];

    /**
     * @param string                             $name     as stored, without "sRisk", e.g. "ORDERVALUEMORE"
     * @param string                             $group    one of GROUPS
     * @param string                             $kind     one of KINDS
     * @param array{de: string, en: string}|null $label    short text for the selection, only for rules of plugins; the
     *                                                     backend has the texts of its own rules
     * @param array{de: string, en: string}|null $sentence end of the sentence "Block the payment method if …", with
     *                                                     "{value}" for the value
     */
    public function __construct(
        public readonly string $name,
        public readonly string $group,
        public readonly string $kind,
        public readonly ?array $label = null,
        public readonly ?array $sentence = null,
    ) {
        if (preg_match('/^\w{1,200}$/D', $name) !== 1) {
            throw new InvalidArgumentException(\sprintf('The name "%s" of a risk rule may contain letters, digits and "_" only.', $name));
        }
        if (!\in_array($group, self::GROUPS, true) || !\in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException(\sprintf('Unknown group "%s" or kind "%s" of the risk rule "%s".', $group, $kind, $name));
        }
        if (($label === null) !== ($sentence === null)) {
            throw new InvalidArgumentException(\sprintf('The risk rule "%s" needs both label and sentence.', $name));
        }
    }
}
