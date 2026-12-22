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

use Nuevo5\PluginMigration\Rule\Outcome;
use Nuevo5\PluginMigration\Rule\Rule;

/**
 * One place in a plugin that a rule reports.
 */
final class Finding
{
    /**
     * @param string      $file        path relative to the plugin root, with "/" as separator
     * @param int         $line        line number, 0 if the finding concerns the whole file
     * @param string|null $subject     detected name (method, class, constant, function …), if any
     * @param string      $code        the source line, trimmed and shortened
     * @param string|null $fixArgument value the fixer of the rule needs (e.g. the return type), several separated by line breaks; not part of the report
     */
    public function __construct(
        public readonly Rule $rule,
        public readonly string $file,
        public readonly int $line,
        public readonly ?string $subject = null,
        public readonly string $code = '',
        public readonly ?string $fixArgument = null,
    ) {
    }

    /**
     * Fixer arguments of several findings on one line, separated by line breaks.
     */
    public static function joinArguments(?string $first, ?string $second): ?string
    {
        if ($first === null || $second === null) {
            return $first ?? $second;
        }

        return implode("\n", array_unique(array_merge(explode("\n", $first), explode("\n", $second))));
    }

    /**
     * Outcome of the rule; the test suite of the plugin does not run in the shop, so findings there never block it.
     */
    public function outcome(): Outcome
    {
        return $this->isInTestSuite() ? Outcome::WORKS : $this->rule->outcome();
    }

    public function isInTestSuite(): bool
    {
        return preg_match('#^tests?/#i', $this->file) === 1;
    }

    /**
     * Short message: the title of the rule and, if known, the replacement for the detected name.
     */
    public function message(): string
    {
        $message = $this->rule->title;
        if ($this->subject !== null && $this->subject !== '') {
            $replacement = $this->rule->detail($this->subject);
            $message .= ': ' . $this->subject . ($replacement !== null ? ' → ' . $replacement : '');
        }
        if ($this->isInTestSuite() && $this->rule->outcome() !== Outcome::WORKS) {
            $message .= ' (nur Testsuite des Plugins, nicht im Shop)';
        }

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rule' => $this->rule->id,
            'title' => $this->rule->title,
            'step' => $this->rule->step->value,
            'severity' => $this->rule->severity->value,
            'outcome' => $this->outcome()->value,
            'file' => $this->file,
            'line' => $this->line,
            'subject' => $this->subject,
            'message' => $this->message(),
            'hint' => $this->rule->hint,
            'documentation' => $this->rule->documentation(),
            'fixable' => $this->rule->isFixable(),
            'code' => $this->code,
        ];
    }
}
