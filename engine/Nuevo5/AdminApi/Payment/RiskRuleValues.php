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

/**
 * Values of risk rules: checks new ones and explains stored ones.
 */
class RiskRuleValues
{
    public const MAX_LENGTH = 255;

    /**
     * Value of ZIPCODE for an empty post code
     */
    public const EMPTY_ZIP = '-1';

    public function __construct(private readonly RiskRuleOptions $options)
    {
    }

    /**
     * Value to store, or the code of the error.
     *
     * @return array{value: string, error: string|null}
     */
    public function check(RiskRule $rule, string $value): array
    {
        $value = trim($value);
        if ($rule->kind === RiskRule::NONE) {
            // The Ext JS backend shows this rule with a value
            return ['value' => $rule->name === 'INKASSO' ? '1' : '', 'error' => $value === '' || $value === '1' ? null : 'format'];
        }
        if ($rule->kind === RiskRule::AMOUNT) {
            $value = str_replace(',', '.', $value);
        }
        $error = match (true) {
            // An empty pattern matches everything, an empty value nothing useful
            $value === '' => 'required',
            mb_strlen($value) > self::MAX_LENGTH => 'length',
            default => $this->error($rule->kind, $value),
        };

        return ['value' => $value, 'error' => $error];
    }

    /**
     * Text for the user, null if the value speaks for itself.
     */
    public function label(RiskRule $rule, string $value): ?string
    {
        switch ($rule->kind) {
            case RiskRule::CUSTOMER_GROUP:
            case RiskRule::ZONE:
            case RiskRule::SHOP:
                return $this->options->label($rule->kind, $value);
            case RiskRule::CURRENCY:
                // The shop compares in lower case
                return $this->options->label($rule->kind, strtoupper($value));
            case RiskRule::COUNTRY:
            case RiskRule::COUNTRIES:
                $labels = array_map(fn (string $code): ?string => $this->options->label(RiskRule::COUNTRY, $code), explode('|', $value));

                return \in_array(null, $labels, true) ? null : implode(', ', $labels);
            case RiskRule::CATEGORY:
                return $this->options->category($value);
            case RiskRule::ARTICLE_ATTRIBUTE:
            case RiskRule::CUSTOMER_ATTRIBUTE:
                return $this->options->label($rule->kind, self::column($rule->kind, explode('|', $value)[0]));
            default:
                return null;
        }
    }

    /**
     * What is wrong with a stored value in the shop: "matches_all" (blocks everybody), "invalid" (never matches or
     * stops the checkout), "missing" (the record is gone), "several_countries" (a rule with "is not" and several
     * countries always matches).
     */
    public function issue(RiskRule $rule, string $value): ?string
    {
        switch ($rule->kind) {
            case RiskRule::NONE:
                return null;
            case RiskRule::PATTERN:
                return $value === '' ? 'matches_all' : (self::isPattern(strtolower($value)) ? null : 'invalid');
            case RiskRule::COUNTRY:
            case RiskRule::COUNTRIES:
                if ($value === '') {
                    return 'matches_all';
                }
                if (!self::isPattern($value)) {
                    return 'invalid';
                }
                if ($rule->kind === RiskRule::COUNTRY && preg_match('/^[A-Z]{2}$/D', $value) !== 1) {
                    return 'several_countries';
                }

                // A pattern like "A." works, the backend just cannot name the countries
                return preg_match('/^[A-Z]{2}(\|[A-Z]{2})*$/D', $value) === 1 && $this->label($rule, $value) === null ? 'missing' : null;
            case RiskRule::CUSTOMER_GROUP:
            case RiskRule::ZONE:
            case RiskRule::SHOP:
            case RiskRule::CATEGORY:
            case RiskRule::CURRENCY:
                return $this->label($rule, $value) === null ? 'missing' : null;
            case RiskRule::ARTICLE_ATTRIBUTE:
                return !str_contains($value, '|') ? 'invalid' : ($this->label($rule, $value) === null ? 'missing' : null);
            case RiskRule::CUSTOMER_ATTRIBUTE:
                // The shop also accepts columns of the customer here
                return str_contains($value, '|') ? null : 'invalid';
            case RiskRule::AMOUNT:
            case RiskRule::INTEGER:
                return is_numeric($value) ? null : 'invalid';
            default:
                return $value === '' ? 'invalid' : null;
        }
    }

    private function error(string $kind, string $value): ?string
    {
        $known = match ($kind) {
            RiskRule::AMOUNT => preg_match('/^\d{1,9}(\.\d{1,2})?$/D', $value) === 1,
            RiskRule::INTEGER => preg_match('/^\d{1,9}$/D', $value) === 1,
            RiskRule::PATTERN => self::isPattern(strtolower($value)),
            RiskRule::COUNTRIES => $this->countriesExist(explode('|', $value)),
            RiskRule::COUNTRY, RiskRule::CUSTOMER_GROUP, RiskRule::ZONE, RiskRule::SHOP, RiskRule::CURRENCY => $this->options->label($kind, $value) !== null,
            RiskRule::CATEGORY => $this->options->category($value) !== null,
            RiskRule::ARTICLE_ATTRIBUTE, RiskRule::CUSTOMER_ATTRIBUTE => substr_count($value, '|') === 1 && $this->options->label($kind, explode('|', $value)[0]) !== null,
            default => true,
        };
        if ($known) {
            return null;
        }

        return match ($kind) {
            RiskRule::AMOUNT, RiskRule::INTEGER, RiskRule::ARTICLE_ATTRIBUTE, RiskRule::CUSTOMER_ATTRIBUTE => 'format',
            RiskRule::PATTERN => 'pattern',
            default => 'not_found',
        };
    }

    /**
     * @param list<string> $codes
     */
    private function countriesExist(array $codes): bool
    {
        return $codes === array_values(array_unique($codes)) && array_filter($codes, fn (string $code): bool => $this->options->label(RiskRule::COUNTRY, $code) === null) === [];
    }

    /**
     * As the shop uses it: "/<value>/", so a slash must be escaped.
     */
    private static function isPattern(string $value): bool
    {
        return @preg_match('/' . $value . '/', '') !== false;
    }

    /**
     * Old rules name the free text fields of articles by number: "5|2" is attr5.
     */
    private static function column(string $kind, string $name): string
    {
        return $kind === RiskRule::ARTICLE_ATTRIBUTE && is_numeric($name) ? 'attr' . $name : $name;
    }
}
