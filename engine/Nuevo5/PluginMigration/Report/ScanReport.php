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
use Nuevo5\PluginMigration\Rule\RuleSet;

/**
 * Result of a scan: plugin metadata, findings and the files that were not analysed.
 */
final class ScanReport
{
    public const FORMAT_VERSION = 1;

    /**
     * @param list<Finding>         $findings        sorted by file and line
     * @param array<string, string> $skipped         reason by relative path (symbolic link, too large, …)
     * @param bool                  $complete        false if the scan stopped at the file limit
     * @param array<string, true>   $declaredMethods lower-case names of the methods the plugin declares, for the fixers
     */
    public function __construct(
        public readonly PluginInfo $plugin,
        public readonly array $findings,
        public readonly int $filesScanned,
        public readonly array $skipped = [],
        public readonly bool $complete = true,
        public readonly array $declaredMethods = [],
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
     * Everything the fixers need, to go on in another request without a second scan; the metadata of the plugin is read
     * again.
     *
     * @return array<string, mixed>
     */
    public function toState(): array
    {
        return [
            'findings' => array_map(static fn (Finding $finding): array => [$finding->rule->id, $finding->file, $finding->line, $finding->subject, $finding->code, $finding->fixArgument], $this->findings),
            'filesScanned' => $this->filesScanned,
            'skipped' => $this->skipped,
            'complete' => $this->complete,
            'declaredMethods' => array_map(strval(...), array_keys($this->declaredMethods)),
        ];
    }

    /**
     * @param array<string, mixed> $state of toState()
     *
     * @return self|null null if the rules are others by now, e.g. after an update of the shop
     */
    public static function fromState(array $state, PluginInfo $plugin, RuleSet $rules): ?self
    {
        $findings = [];
        foreach ($state['findings'] ?? [null] as $finding) {
            if (!\is_array($finding) || \count($finding) !== 6 || !$rules->has((string) $finding[0])) {
                return null;
            }
            $findings[] = new Finding($rules->get((string) $finding[0]), (string) $finding[1], (int) $finding[2], $finding[3], (string) $finding[4], $finding[5]);
        }

        return new self(
            $plugin,
            $findings,
            (int) ($state['filesScanned'] ?? 0),
            $state['skipped'] ?? [],
            ($state['complete'] ?? false) === true,
            array_fill_keys($state['declaredMethods'] ?? [], true)
        );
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
