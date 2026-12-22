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

namespace Nuevo5\AdminApi\SystemCheck;

/**
 * Result of a check without the acknowledged findings: how serious, how many, and per kind of finding. It is stored,
 * so it holds neither names of records nor personal data.
 *
 * @phpstan-type Detail array{code: string, severity: string, count: int, params: array<string, int|string>}
 */
final class CheckResult
{
    /**
     * @param list<Detail> $details
     */
    private function __construct(
        public readonly Severity $status,
        public readonly int $count,
        public readonly array $details,
    ) {
    }

    /**
     * @param iterable<CheckFinding> $findings
     */
    public static function fromFindings(iterable $findings): self
    {
        $status = Severity::Ok;
        $count = 0;
        $details = [];
        foreach ($findings as $finding) {
            $status = $status->max($finding->severity);
            $count += $finding->count;
            $key = $finding->severity->value . ' ' . $finding->code;
            if (isset($details[$key])) {
                $details[$key]['count'] += $finding->count;
                if ($finding->record !== null || $finding->label !== null) {
                    // Values of one of several records would say nothing about the others
                    $details[$key]['params'] = [];
                }
                continue;
            }
            $details[$key] = [
                'code' => $finding->code,
                'severity' => $finding->severity->value,
                'count' => $finding->count,
                'params' => $finding->params,
            ];
        }
        usort($details, static fn (array $a, array $b): int => Severity::from($b['severity'])->rank() <=> Severity::from($a['severity'])->rank());

        return new self($status, $count, $details);
    }

    /**
     * The check itself did not work.
     */
    public static function failed(): self
    {
        return new self(Severity::Unknown, 0, [['code' => 'check_failed', 'severity' => Severity::Unknown->value, 'count' => 1, 'params' => []]]);
    }
}
