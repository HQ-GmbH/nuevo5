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

namespace Nuevo5\PluginMigration\Report;

use Nuevo5\PluginMigration\Plugin\PluginInfo;
use Nuevo5\PluginMigration\Rule\Outcome;

/**
 * Result of a scan: plugin metadata, findings and the files that were not analysed.
 */
final class ScanReport
{
    public const FORMAT_VERSION = 1;

    /**
     * @param list<Finding>         $findings sorted by file and line
     * @param array<string, string> $skipped  reason by relative path (symbolic link, too large, …)
     * @param bool                  $complete false if the scan stopped at the file limit
     * @param list<string>          $phpFiles PHP files of the plugin that were analysed (without bundled libraries)
     */
    public function __construct(
        public readonly PluginInfo $plugin,
        public readonly array $findings,
        public readonly int $filesScanned,
        public readonly array $skipped = [],
        public readonly bool $complete = true,
        public readonly array $phpFiles = [],
    ) {
    }

    /**
     * Overall result: the worst outcome of all findings. An incomplete scan (file limit reached) is "blocked": the
     * files that were not analysed may contain anything.
     */
    public function outcome(): Outcome
    {
        $outcome = Outcome::WORKS;
        foreach ($this->findings as $finding) {
            $outcome = $outcome->worst($finding->outcome());
        }
        if (!$this->complete) {
            return Outcome::BLOCKED;
        }

        return $outcome;
    }

    /**
     * @return array<string, int> number of findings by outcome value
     */
    public function countByOutcome(): array
    {
        $counts = [];
        foreach (Outcome::cases() as $case) {
            $counts[$case->value] = 0;
        }
        foreach ($this->findings as $finding) {
            ++$counts[$finding->outcome()->value];
        }

        return $counts;
    }

    /**
     * @return list<string> identifiers of the rules with findings
     */
    public function ruleIds(): array
    {
        $ids = [];
        foreach ($this->findings as $finding) {
            $ids[$finding->rule->id] = true;
        }

        return array_keys($ids);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'formatVersion' => self::FORMAT_VERSION,
            'plugin' => $this->plugin->toArray(),
            'outcome' => $this->outcome()->value,
            'outcomeLabel' => $this->outcome()->label(),
            'complete' => $this->complete,
            'filesScanned' => $this->filesScanned,
            'counts' => $this->countByOutcome(),
            'findings' => array_map(static fn (Finding $finding): array => $finding->toArray(), $this->findings),
            'skipped' => $this->skipped,
        ];
    }
}
