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

namespace Nuevo5\AdminApi\Shipping;

use Nuevo5\AdminApi\Sql\SqlTrial;

/**
 * Tries own SQL of a shipping method before it is saved, for both backends: what is new or gets into use. SQL that stays
 * as it is stored does not keep anybody from changing the other fields.
 *
 * @phpstan-import-type Problem from SqlTrial
 */
class OwnSql
{
    public function __construct(private readonly SqlProbe $probe)
    {
    }

    /**
     * @param int|null             $id     null for a new shipping method
     * @param array<string, mixed> $values all of bindSql, calculationSql, active, type and calculation as they will be saved
     * @param array<string, mixed> $stored the same fields until now, empty for a new shipping method
     *
     * @return array{bindSql?: Problem, calculationSql?: Problem}
     */
    public function problems(?int $id, array $values, array $stored): array
    {
        $changed = static fn (string $field): bool => self::text($values[$field] ?? null) !== self::text($stored[$field] ?? null);
        $number = static fn (array $fields, string $field): int => is_numeric($fields[$field] ?? null) ? (int) $fields[$field] : 0;
        $type = $number($values, 'type');
        $calculation = $number($values, 'calculation');
        $activated = !empty($values['active']) && (empty($stored['active']) || $type !== $number($stored, 'type'));
        $problems = [];

        $condition = self::text($values['bindSql'] ?? null);
        // The shop never runs the condition of the fallback method
        if ($condition !== '' && ($changed('bindSql') || ($activated && $type !== ShippingMethodInput::TYPE_FALLBACK))) {
            $problem = $this->probe->condition($condition, $id)['problem'];
            if ($problem !== null) {
                $problems['bindSql'] = $problem;
            }
        }
        $sql = self::text($values['calculationSql'] ?? null);
        if ($sql !== '' && ($changed('calculationSql') || ($calculation === CostScale::CUSTOM && ($activated || $calculation !== $number($stored, 'calculation'))))) {
            $problem = $this->probe->calculation($sql)['problem'];
            if ($problem !== null) {
                $problems['calculationSql'] = $problem;
            }
        }

        return $problems;
    }

    /**
     * Forms can send other line breaks than they were given.
     */
    private static function text(mixed $sql): string
    {
        return \is_scalar($sql) ? trim(str_replace(["\r\n", "\r"], "\n", (string) $sql)) : '';
    }
}
