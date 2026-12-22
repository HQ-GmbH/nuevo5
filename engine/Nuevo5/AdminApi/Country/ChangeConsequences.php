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

namespace Nuevo5\AdminApi\Country;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Datev\DatevStatus;
use Nuevo5\Components\Datev\OssTaxRules;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;

/**
 * What a new code, a new zone or a new name changes elsewhere in the shop. The user sees it before saving: the endpoint
 * answers 409 (code "confirm_changes") until the body says "confirmed": true.
 *
 * Effects: "adjusted" is carried along ({@see ReferenceRenamer}), "check" needs a look of the user, "info" stays as it is.
 *
 * @phpstan-import-type RuleRow from ReferenceReader
 *
 * @phpstan-type Consequence array{type: string, effect: 'adjusted'|'check'|'info', count: int, examples: list<string>}
 */
final class ChangeConsequences
{
    public const CODE = 'confirm_changes';

    private const MAX_EXAMPLES = 5;

    public function __construct(
        private readonly Connection $connection,
        private readonly ReferenceReader $references,
        private readonly DatevStatus $datev,
    ) {
    }

    /**
     * @param list<Consequence> $consequences
     */
    public static function assertConfirmed(array $consequences, bool $confirmed): void
    {
        if ($consequences !== [] && !$confirmed) {
            throw new ProblemException(409, 'Conflict', 'The change affects other parts of the shop. Send "confirmed": true to save it.', extensions: ['code' => self::CODE, 'consequences' => $consequences]);
        }
    }

    /**
     * @return list<Consequence>
     */
    public function countryCode(int $id, string $old, string $new): array
    {
        if ($old === $new || $old === '') {
            return [];
        }
        $rules = $this->references->countryRules($old);
        $check = self::without([
            ...$this->references->countryPatterns($old),
            ...$this->references->countryPatterns($new),
            ...$this->references->countryRules($new),
        ], $rules);
        $wasEu = \in_array(strtoupper($old), OrderInvoiceMapper::EU_COUNTRIES, true);
        $isEu = \in_array(strtoupper($new), OrderInvoiceMapper::EU_COUNTRIES, true);

        return self::filled([
            self::rules('risk_rules', 'adjusted', $rules),
            self::rules('risk_rules_check', 'check', $check),
            self::entry('payment_surcharges', 'adjusted', array_column($this->references->surcharges($old), 'name')),
            self::entry('seller_country', 'check', $this->datev->sellerCountry() === strtoupper($old) ? [$old] : []),
            self::entry('leaves_eu', 'check', $wasEu && !$isEu ? [$old] : []),
            self::entry('joins_eu', 'check', !$wasEu && $isEu ? [$new] : []),
            self::entry('oss_rules', 'check', [], $this->count('SELECT COUNT(*) FROM ' . OssTaxRules::TABLE . ' WHERE country_id = ?', $id)),
            self::entry('product_exports', 'check', $this->references->productExports($old)),
            self::entry('orders', 'info', [], $this->count('SELECT COUNT(DISTINCT u.orderID) FROM (SELECT orderID, countryID FROM s_order_billingaddress UNION ALL SELECT orderID, countryID FROM s_order_shippingaddress) u WHERE u.countryID = ?', $id)),
        ]);
    }

    /**
     * A country moves to another zone.
     *
     * @return list<Consequence>
     */
    public function countryZone(int $id, ?int $oldAreaId, ?int $newAreaId): array
    {
        if ($oldAreaId === $newAreaId) {
            return [];
        }
        $riskRules = [];
        $taxRules = 0;
        foreach (array_filter([$oldAreaId, $newAreaId]) as $areaId) {
            $name = (string) $this->connection->fetchOne('SELECT name FROM s_core_countries_areas WHERE id = ?', [$areaId]);
            array_push($riskRules, ...$this->references->zoneRules($name));
            $taxRules += $this->count('SELECT COUNT(*) FROM s_core_tax_rules WHERE areaID = ? AND countryID IS NULL', $areaId);
        }

        return self::filled([
            self::entry('tax_rules', 'adjusted', [], $newAreaId === null ? 0 : (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_tax_rules WHERE countryID = ? AND areaID <> ?', [$id, $newAreaId])),
            self::entry('zone_tax_rules', 'check', [], $taxRules),
            self::rules('zone_risk_rules', 'check', self::without($riskRules, [])),
        ]);
    }

    /**
     * @return list<Consequence>
     */
    public function zone(string $old, string $new, bool $deactivated): array
    {
        $rules = $this->references->zoneRules($old);

        return self::filled([
            self::rules('risk_rules', 'adjusted', $old !== $new ? $rules : []),
            self::rules('risk_rules_check', 'check', $old !== $new ? $this->references->zoneRules($new) : []),
            // The shop reads the name of active zones only
            self::rules('zone_inactive', 'check', $deactivated ? $rules : []),
        ]);
    }

    /**
     * @return list<Consequence>
     */
    public function currency(string $old, string $new): array
    {
        if (strcasecmp($old, $new) === 0) {
            return [];
        }

        return self::filled([
            self::rules('risk_rules', 'adjusted', $this->references->currencyRules($old)),
            self::rules('risk_rules_check', 'check', $this->references->currencyRules($new)),
        ]);
    }

    /**
     * Adds up the consequences of several records.
     *
     * @param list<Consequence> $consequences
     *
     * @return list<Consequence>
     */
    public static function merge(array $consequences): array
    {
        $merged = [];
        foreach ($consequences as $entry) {
            $known = $merged[$entry['type']] ?? null;
            if ($known !== null) {
                // The same rules of a zone count once, the rules of each country on their own
                $entry['count'] = $entry['type'] === 'tax_rules' ? $known['count'] + $entry['count'] : max($known['count'], $entry['count']);
                $entry['examples'] = \array_slice(array_values(array_unique([...$known['examples'], ...$entry['examples']])), 0, self::MAX_EXAMPLES);
            }
            $merged[$entry['type']] = $entry;
        }

        return array_values($merged);
    }

    private function count(string $sql, int $id): int
    {
        return (int) $this->connection->fetchOne($sql, [$id]);
    }

    /**
     * @param list<RuleRow> $rules
     * @param list<RuleRow> $known
     *
     * @return list<RuleRow> each rule once, without the known ones
     */
    private static function without(array $rules, array $known): array
    {
        return array_values(array_diff_key(array_column($rules, null, 'id'), array_column($known, null, 'id')));
    }

    /**
     * @param 'adjusted'|'check'|'info' $effect
     * @param list<RuleRow>             $rules
     *
     * @return Consequence
     */
    private static function rules(string $type, string $effect, array $rules): array
    {
        return self::entry($type, $effect, array_values(array_unique(array_column($rules, 'payment'))), \count($rules));
    }

    /**
     * @param 'adjusted'|'check'|'info' $effect
     * @param list<string>              $examples
     *
     * @return Consequence
     */
    private static function entry(string $type, string $effect, array $examples, ?int $count = null): array
    {
        return ['type' => $type, 'effect' => $effect, 'count' => $count ?? \count($examples), 'examples' => \array_slice($examples, 0, self::MAX_EXAMPLES)];
    }

    /**
     * @param list<Consequence> $consequences
     *
     * @return list<Consequence>
     */
    private static function filled(array $consequences): array
    {
        return array_values(array_filter($consequences, static fn (array $entry): bool => $entry['count'] > 0));
    }
}
