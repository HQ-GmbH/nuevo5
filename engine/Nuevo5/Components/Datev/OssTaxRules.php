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

namespace Nuevo5\Components\Datev;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;
use Throwable;

/**
 * Suggested tax rules of the shop for the One-Stop-Shop (OSS), decision of 20.12.2026: one rule per EU country (except
 * the country of the seller), tax group of the standard rate of the seller and customer group, with the standard rate
 * of the country from {@see OssVatRates}. The rules are created inactive (migration 3192), so the tax calculation does
 * not change; the operator activates them with "OSS anwenden" when the threshold is reached or OSS is applied
 * voluntarily. For the reduced tax group there is no uniform rate (which goods are reduced differs per country): its
 * rates are only offered, the operator chooses one per country.
 *
 * Own rules of the operator are never changed: only rules this class or the migration created (table
 * s_nuevo5_datev_oss_rules) are updated or switched. Differences to the shipped rates are shown, the operator takes
 * them over per click.
 */
class OssTaxRules
{
    public const TABLE = 's_nuevo5_datev_oss_rules';

    public const KIND_STANDARD = 'standard';

    public const KIND_REDUCED = 'reduced';

    public const NAME_PREFIX = 'OSS-Vorbelegung ';

    /**
     * A tracked rule counts as suggestion only while country, tax group and customer group still match: a rule ID
     * of a deleted rule can be used again by an own rule of the operator (e.g. after deleting rules in the backend
     * or loading demo data), which must never be changed.
     */
    private const MATCH = 'o.rule_id = r.id AND o.country_id = r.countryID AND o.group_id = r.groupID AND o.customer_group_id = r.customer_groupID';

    public function __construct(private readonly Connection $connection, private readonly DatevSettingsStore $store)
    {
    }

    /**
     * Rules of the shop per EU country and tax group, compared with the shipped rates.
     *
     * @return array<string, mixed>
     */
    public function overview(string $sellerCountry): array
    {
        $seller = strtoupper($sellerCountry);
        $groups = $this->taxGroups($seller);
        $customerGroups = $this->customerGroups();
        $rules = $this->rules();
        $countries = [];
        $prefilled = 0;
        $prefilledActive = 0;
        foreach ($this->countries($seller) as $iso => $country) {
            $entries = [];
            foreach ($groups as $group) {
                $standard = $group['kind'] === self::KIND_STANDARD;
                $expected = $standard ? OssVatRates::standard($iso) : null;
                $list = [];
                foreach ($customerGroups as $customerGroup) {
                    $rule = $rules[$country['id']][$group['id']][$customerGroup['id']] ?? null;
                    if ($rule !== null && $rule['prefilled']) {
                        ++$prefilled;
                        $prefilledActive += $rule['active'] ? 1 : 0;
                    }
                    $list[] = ['customerGroup' => $customerGroup['key'], 'rule' => $rule];
                }
                $existing = array_values(array_filter(array_column($list, 'rule')));
                $missing = \count($existing) < \count($customerGroups);
                $different = $expected !== null && array_filter($existing, static fn (array $rule): bool => abs($rule['rate'] - $expected) >= 0.005) !== [];
                $entries[] = [
                    'taxGroupId' => $group['id'],
                    'taxGroupName' => $group['name'],
                    'taxGroupRate' => $group['rate'],
                    'kind' => $group['kind'],
                    'expected' => $expected,
                    'suggestions' => $standard ? [] : OssVatRates::lowerRates($iso),
                    'status' => $existing === [] ? 'missing' : ($different ? 'different' : ($missing ? 'incomplete' : 'ok')),
                    // Only rules created as suggestion can be taken over; own rules stay as they are
                    'canApply' => $standard && ($missing || array_filter($existing, static fn (array $rule): bool => $rule['prefilled'] && abs($rule['rate'] - (float) $expected) >= 0.005) !== []),
                    'rules' => $list,
                ];
            }
            $countries[] = ['country' => $iso, 'name' => $country['name'], 'standard' => OssVatRates::standard($iso), 'lowerRates' => OssVatRates::lowerRates($iso), 'groups' => $entries];
        }

        return [
            'source' => OssVatRates::SOURCE,
            'sourceDate' => OssVatRates::SOURCE_DATE,
            'sellerCountry' => $seller,
            'taxGroups' => array_values($groups),
            'customerGroups' => $customerGroups,
            'prefilled' => $prefilled,
            'prefilledActive' => $prefilledActive,
            'applied' => $prefilled > 0 && $prefilledActive === $prefilled,
            'countries' => $countries,
        ];
    }

    /**
     * Takes over a rate for a country and tax group: suggested rules are created for customer groups without a rule
     * and updated where they differ; own rules are left as they are. New rules are active only while OSS is applied.
     *
     * @return array{created: int, updated: int, own: int}
     */
    public function apply(string $sellerCountry, string $country, int $taxGroupId, float $rate, string $userName): array
    {
        $seller = strtoupper($sellerCountry);
        $country = strtoupper($country);
        $countries = $this->countries($seller);
        if (!isset($countries[$country])) {
            throw new DatevException('country', 'Kein EU-Land außer dem Land des Verkäufers.');
        }
        $group = $this->taxGroups($seller)[$taxGroupId] ?? null;
        if ($group === null) {
            throw new DatevException('tax_group', 'Die Steuergruppe entspricht weder dem Regelsatz noch einem ermäßigten Satz des Verkäuferlandes.');
        }
        $allowed = $group['kind'] === self::KIND_STANDARD ? [OssVatRates::standard($country)] : OssVatRates::lowerRates($country);
        if (array_filter($allowed, static fn (?float $value): bool => $value !== null && abs($value - $rate) < 0.005) === []) {
            throw new DatevException('rate', 'Der Satz gehört nicht zu den mitgelieferten Sätzen dieses Landes.');
        }

        $active = $this->applied();
        $rules = $this->rules();
        $result = ['created' => 0, 'updated' => 0, 'own' => 0];
        $countryId = $countries[$country]['id'];
        $this->connection->beginTransaction();
        try {
            foreach ($this->customerGroups() as $customerGroup) {
                $rule = $rules[$countryId][$taxGroupId][$customerGroup['id']] ?? null;
                if ($rule === null) {
                    $this->connection->insert('s_core_tax_rules', [
                        'areaID' => $countries[$country]['areaId'], 'countryID' => $countryId, 'stateID' => null, 'groupID' => $taxGroupId,
                        'customer_groupID' => $customerGroup['id'], 'tax' => number_format($rate, 2, '.', ''),
                        'name' => self::NAME_PREFIX . $country, 'active' => $active ? 1 : 0,
                    ]);
                    $this->track((int) $this->connection->lastInsertId(), $country, $countryId, $taxGroupId, $customerGroup['id'], $group['kind']);
                    ++$result['created'];
                } elseif (!$rule['prefilled']) {
                    ++$result['own'];
                } elseif (abs($rule['rate'] - $rate) >= 0.005) {
                    $this->connection->update('s_core_tax_rules', ['tax' => number_format($rate, 2, '.', '')], ['id' => $rule['id']]);
                    ++$result['updated'];
                }
            }
            $this->store->log('oss_rules', $userName, null, sprintf('%s, Steuergruppe %d: %s %% übernommen (%d neu, %d geändert, %d eigene unverändert)', $country, $taxGroupId, number_format($rate, 2, ',', ''), $result['created'], $result['updated'], $result['own']), LogMessage::OSS_RATE, ['country' => $country, 'taxGroup' => $taxGroupId, 'rate' => $rate] + $result);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return $result;
    }

    /**
     * Takes over the standard rate for all countries (standard tax group only).
     *
     * @return array{created: int, updated: int, own: int}
     */
    public function applyStandard(string $sellerCountry, string $userName): array
    {
        $total = ['created' => 0, 'updated' => 0, 'own' => 0];
        $seller = strtoupper($sellerCountry);
        foreach ($this->taxGroups($seller) as $group) {
            if ($group['kind'] !== self::KIND_STANDARD) {
                continue;
            }
            foreach (array_keys($this->countries($seller)) as $country) {
                $rate = OssVatRates::standard($country);
                if ($rate === null) {
                    continue;
                }
                foreach ($this->apply($seller, $country, $group['id'], $rate, $userName) as $key => $count) {
                    $total[$key] += $count;
                }
            }
        }

        return $total;
    }

    /**
     * "OSS anwenden": switches the suggested rules on or off (own rules stay as they are). Switching on first creates
     * the missing suggested rules of the standard tax group.
     *
     * @return int number of rules switched
     */
    public function setApplied(string $sellerCountry, bool $applied, string $userName): int
    {
        if ($applied) {
            $this->applyStandard($sellerCountry, $userName);
        }
        $count = (int) $this->connection->executeStatement(
            'UPDATE s_core_tax_rules r JOIN ' . self::TABLE . ' o ON ' . self::MATCH . ' SET r.active = ? WHERE r.active <> ?',
            [$applied ? 1 : 0, $applied ? 1 : 0]
        );
        $this->store->log('oss_rules', $userName, null, $applied ? sprintf('OSS anwenden: %d vorbelegte Steuerregeln eingeschaltet', $count) : sprintf('OSS nicht mehr anwenden: %d vorbelegte Steuerregeln ausgeschaltet', $count), $applied ? LogMessage::OSS_ON : LogMessage::OSS_OFF, ['count' => $count]);

        return $count;
    }

    /**
     * Suggested rules for a new customer group, as the other groups have them: without them, orders of the new group would
     * keep the domestic rates while OSS is applied. Creates none if there are no suggestions. To be called in the
     * transaction that creates the group.
     *
     * @return int number of rules created
     */
    public function addCustomerGroup(int $customerGroupId, string $userName): int
    {
        $active = $this->applied();
        $templates = $this->connection->fetchAllAssociative(
            'SELECT o.country, o.country_id, o.group_id, o.kind, r.areaID, r.tax, r.name FROM ' . self::TABLE . ' o JOIN s_core_tax_rules r ON ' . self::MATCH . '
             WHERE r.stateID IS NULL AND r.id = (
                 SELECT MIN(r2.id) FROM s_core_tax_rules r2 JOIN ' . self::TABLE . ' o2 ON o2.rule_id = r2.id AND o2.country_id = r2.countryID AND o2.group_id = r2.groupID AND o2.customer_group_id = r2.customer_groupID
                 WHERE r2.countryID = r.countryID AND r2.groupID = r.groupID AND r2.stateID IS NULL
             )
             AND NOT EXISTS (SELECT 1 FROM s_core_tax_rules own WHERE own.countryID = r.countryID AND own.groupID = r.groupID AND own.customer_groupID = ?)
             ORDER BY r.id',
            [$customerGroupId]
        );
        foreach ($templates as $template) {
            $this->connection->insert('s_core_tax_rules', [
                'areaID' => $template['areaID'] !== null ? (int) $template['areaID'] : null, 'countryID' => (int) $template['country_id'], 'stateID' => null, 'groupID' => (int) $template['group_id'],
                'customer_groupID' => $customerGroupId, 'tax' => $template['tax'], 'name' => $template['name'], 'active' => $active ? 1 : 0,
            ]);
            $this->track((int) $this->connection->lastInsertId(), (string) $template['country'], (int) $template['country_id'], (int) $template['group_id'], $customerGroupId, (string) $template['kind']);
        }
        if ($templates !== []) {
            $this->store->log('oss_rules', $userName, null, sprintf('Neue Kundengruppe %d: %d vorbelegte Steuerregeln angelegt', $customerGroupId, \count($templates)), LogMessage::OSS_CUSTOMER_GROUP, ['group' => $customerGroupId, 'count' => \count($templates)]);
        }

        return \count($templates);
    }

    /**
     * Whether OSS is applied: suggested rules exist and are all active.
     */
    public function applied(): bool
    {
        $row = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS total, COALESCE(SUM(r.active = 1), 0) AS active FROM ' . self::TABLE . ' o JOIN s_core_tax_rules r ON ' . self::MATCH
        );

        return \is_array($row) && (int) $row['total'] > 0 && (int) $row['total'] === (int) $row['active'];
    }

    /**
     * Tax groups of the shop with the standard rate of the seller country ("standard") or one of its lower rates
     * ("reduced"), by ID.
     *
     * @return array<int, array{id: int, name: string, rate: float, kind: string}>
     */
    private function taxGroups(string $seller): array
    {
        $standard = OssVatRates::standard($seller);
        $lower = OssVatRates::lowerRates($seller);
        $groups = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, tax, description FROM s_core_tax ORDER BY tax DESC, id') as $row) {
            $rate = (float) $row['tax'];
            $kind = $standard !== null && abs($rate - $standard) < 0.005 ? self::KIND_STANDARD
                : (array_filter($lower, static fn (float $value): bool => $value > 0 && abs($value - $rate) < 0.005) !== [] ? self::KIND_REDUCED : null);
            if ($kind !== null) {
                $groups[(int) $row['id']] = ['id' => (int) $row['id'], 'name' => (string) $row['description'], 'rate' => $rate, 'kind' => $kind];
            }
        }

        return $groups;
    }

    /**
     * @return list<array{id: int, key: string, name: string}>
     */
    private function customerGroups(): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'key' => (string) $row['groupkey'], 'name' => (string) $row['description']],
            $this->connection->fetchAllAssociative('SELECT id, groupkey, description FROM s_core_customergroups ORDER BY id')
        );
    }

    /**
     * EU countries of the shop except the seller country, by ISO code.
     *
     * @return array<string, array{id: int, areaId: int|null, name: string}>
     */
    private function countries(string $seller): array
    {
        $countries = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, areaID, countryiso, countryname FROM s_core_countries ORDER BY countryiso') as $row) {
            $iso = strtoupper((string) $row['countryiso']);
            if ($iso !== $seller && \in_array($iso, OrderInvoiceMapper::EU_COUNTRIES, true) && OssVatRates::standard($iso) !== null && !isset($countries[$iso])) {
                $countries[$iso] = ['id' => (int) $row['id'], 'areaId' => $row['areaID'] !== null ? (int) $row['areaID'] : null, 'name' => (string) $row['countryname']];
            }
        }

        return $countries;
    }

    /**
     * Rules for a whole country (without state), by country, tax group and customer group.
     *
     * @return array<int, array<int, array<int, array{id: int, rate: float, active: bool, prefilled: bool, name: string}>>>
     */
    private function rules(): array
    {
        $rules = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.id, r.countryID, r.groupID, r.customer_groupID, r.tax, r.active, r.name, o.rule_id IS NOT NULL AS prefilled
             FROM s_core_tax_rules r LEFT JOIN ' . self::TABLE . ' o ON ' . self::MATCH . '
             WHERE r.countryID IS NOT NULL AND r.stateID IS NULL ORDER BY r.id'
        );
        foreach ($rows as $row) {
            $rules[(int) $row['countryID']][(int) $row['groupID']][(int) $row['customer_groupID']] ??= [
                'id' => (int) $row['id'], 'rate' => (float) $row['tax'], 'active' => (bool) $row['active'],
                'prefilled' => (bool) $row['prefilled'], 'name' => (string) $row['name'],
            ];
        }

        return $rules;
    }

    /**
     * Marks a rule as suggestion. A stale entry with the same rule ID (deleted rule) is replaced.
     */
    private function track(int $ruleId, string $country, int $countryId, int $taxGroupId, int $customerGroupId, string $kind): void
    {
        $this->connection->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (rule_id, country, country_id, group_id, customer_group_id, kind, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE country = VALUES(country), country_id = VALUES(country_id), group_id = VALUES(group_id),
               customer_group_id = VALUES(customer_group_id), kind = VALUES(kind), created_at = VALUES(created_at)',
            [$ruleId, $country, $countryId, $taxGroupId, $customerGroupId, $kind, self::now()]
        );
    }

    private static function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
