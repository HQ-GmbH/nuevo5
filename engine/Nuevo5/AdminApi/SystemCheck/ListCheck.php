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

use Closure;

/**
 * Check in PHP that has few findings and returns them all.
 */
final class ListCheck extends SystemCheck
{
    /**
     * @param list<array{0: string, 1: string}>             $rights
     * @param Closure(CheckContext): iterable<CheckFinding> $find
     * @param bool|list<string>                             $acknowledgeable
     * @param int                                           $maxFindings     stops after so many open findings
     */
    public function __construct(
        string $key,
        string $group,
        array $rights,
        private readonly Acknowledgements $acknowledgements,
        private readonly Closure $find,
        bool $webOnly = false,
        bool $live = false,
        bool $onDemand = false,
        bool $listed = false,
        bool|array $acknowledgeable = true,
        private readonly int $maxFindings = \PHP_INT_MAX,
    ) {
        parent::__construct($key, $group, $rights, $webOnly, $live, $onDemand, $listed, $acknowledgeable);
    }

    public function run(CheckContext $context): CheckResult
    {
        return CheckResult::fromFindings($this->open($context));
    }

    public function findings(CheckContext $context, int $limit, ?array $entityIds = null): array
    {
        $findings = $this->open($context);
        if ($entityIds !== null) {
            $findings = array_filter($findings, static fn (CheckFinding $finding): bool => \in_array($finding->entityId, $entityIds, true));
        }
        usort($findings, static fn (CheckFinding $a, CheckFinding $b): int => [-$a->severity->rank(), $a->entityId] <=> [-$b->severity->rank(), $b->entityId]);

        return \array_slice($findings, 0, $limit);
    }

    /**
     * @return list<CheckFinding>
     */
    private function open(CheckContext $context): array
    {
        $findings = [];
        $acknowledged = null;
        foreach (($this->find)($context) as $finding) {
            if ($this->isAcknowledgeable($finding->code)) {
                $acknowledged ??= $this->acknowledgements->active($this->key, $context->now);
                if (isset($acknowledged[$finding->entityId][$finding->reason])) {
                    continue;
                }
            }
            $findings[] = $finding;
            // Counted without the acknowledged ones: those must not hide what is new
            if (\count($findings) >= $this->maxFindings) {
                break;
            }
        }

        return $findings;
    }
}
