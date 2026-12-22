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
use Nuevo5\Components\Datev\OssTaxRules;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Country\Area;
use Shopware\Models\Payment\Payment;
use Shopware\Models\Payment\RuleSet;
use Shopware\Models\Tax\Rule;

/**
 * Carries references along when the code of a country or currency or the name of a zone changes. Call it in the
 * transaction that changes the record; the caller has asked the user before ({@see ChangeConsequences}).
 *
 * @phpstan-import-type RuleRow from ReferenceReader
 */
final class ReferenceRenamer
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ReferenceReader $references,
    ) {
    }

    public function country(int $id, string $old, string $new): void
    {
        $this->rules($this->references->countryRules($old), static fn (string $value): string => CodeReference::replace($value, $old, $new));
        $this->surcharges($old, $new);
        $this->connection->executeStatement('UPDATE ' . OssTaxRules::TABLE . ' SET country = ? WHERE country_id = ?', [$new, $id]);
    }

    public function zone(string $old, string $new): void
    {
        $this->rules($this->references->zoneRules($old), static fn (): string => $new);
    }

    public function currency(string $old, string $new): void
    {
        $this->rules($this->references->currencyRules($old), static fn (): string => $new);
    }

    /**
     * Removes the surcharges of payment methods for a deleted country.
     */
    public function dropSurcharges(string $iso): void
    {
        $this->surcharges($iso, null);
    }

    /**
     * Tax rules for a country also hold its zone, and the shop compares both: with the old zone they never apply.
     */
    public function moveTaxRules(int $countryId, int $areaId): void
    {
        $rules = $this->models->getRepository(Rule::class)->findBy(['countryId' => $countryId]);
        foreach ($rules as $rule) {
            $this->models->refresh($rule);
            if ($rule->getAreaId() !== null) {
                // The column exists twice in the model; for writing, the association counts
                $rule->setArea($this->models->getReference(Area::class, $areaId));
            }
        }
        $this->models->flush();
    }

    /**
     * @param list<RuleRow>            $rules
     * @param callable(string): string $change
     */
    private function rules(array $rules, callable $change): void
    {
        foreach ($rules as $row) {
            $rule = $this->models->find(RuleSet::class, $row['id']);
            if ($rule === null) {
                continue;
            }
            $this->models->refresh($rule);
            foreach ($row['values'] as $part => $value) {
                if ($part === 1) {
                    $rule->setValue1($change($value));
                } else {
                    $rule->setValue2($change($value));
                }
            }
        }
        $this->models->flush();
    }

    private function surcharges(string $old, ?string $new): void
    {
        foreach ($this->references->surcharges($old) as $row) {
            $payment = $this->models->find(Payment::class, $row['id']);
            if ($payment !== null) {
                $this->models->refresh($payment);
                $payment->setSurchargeString(CodeReference::moveSurcharge((string) $payment->getSurchargeString(), $old, $new));
            }
        }
        $this->models->flush();
    }
}
