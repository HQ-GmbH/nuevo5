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

namespace Nuevo5\PluginMigration\Rule;

/**
 * One rule of the shared rule engine: what is detected, how serious it is and where it is documented.
 *
 * Rules are data (Resources/rules.php). A rule only reports; a rule with a fix (rewrite) can additionally be applied
 * by a tool, which turns the outcome "blocked" into "adaptable".
 */
final class Rule
{
    public const DOCUMENTATION = 'docs/handbuch/STICHPUNKTE.md';

    /**
     * @param list<array<string, mixed>> $matchers how the rule is detected, see RuleSet for the matcher types
     * @param array<string, string>      $details  replacement hint per detected name (method, class, function …)
     * @param array<string, mixed>|null  $fix      automatic rewrite, null if the rule only reports
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly Step $step,
        public readonly Severity $severity,
        public readonly Outcome $baseOutcome,
        public readonly string $anchor,
        public readonly string $hint,
        public readonly array $matchers,
        public readonly array $details = [],
        public readonly ?array $fix = null,
    ) {
    }

    /**
     * Outcome of a finding of this rule: code that only runs with a bridge stays "works"; code that breaks is
     * "adaptable" if the rule has a fix, otherwise "blocked".
     */
    public function outcome(): Outcome
    {
        if ($this->baseOutcome === Outcome::BLOCKED && $this->fix !== null) {
            return Outcome::ADAPTABLE;
        }

        return $this->baseOutcome;
    }

    public function isFixable(): bool
    {
        return $this->fix !== null;
    }

    /**
     * Link target of the documentation, relative to the repository root.
     */
    public function documentation(): string
    {
        return self::DOCUMENTATION . '#' . $this->anchor;
    }

    public function detail(string $name): ?string
    {
        return $this->details[$name] ?? $this->details[strtolower($name)] ?? null;
    }
}
