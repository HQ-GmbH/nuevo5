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

/**
 * Plain-text report for the console and for log files (German, like the operator documentation).
 */
final class TextRenderer
{
    public function render(ScanReport $report): string
    {
        $plugin = $report->plugin;
        $lines = [];
        $lines[] = 'Plugin: ' . $plugin->name . ($plugin->version !== null ? ' ' . $plugin->version : '');
        if ($plugin->label !== null && $plugin->label !== $plugin->name) {
            $lines[] = 'Bezeichnung: ' . $plugin->label;
        }
        if ($plugin->author !== null) {
            $lines[] = 'Hersteller: ' . $plugin->author;
        }
        $lines[] = 'Lizenz: ' . ($plugin->licenses === [] ? 'keine Angabe' : implode(', ', array_map(
            static fn (string $source, string $license): string => $license . ' (' . $source . ')',
            array_keys($plugin->licenses),
            $plugin->licenses
        )));
        if ($plugin->requiresConsent()) {
            $lines[] = 'Keine erkannte Open-Source-Lizenz: Anpassen nur mit schriftlicher Zustimmung des Herstellers.';
        }
        if ($plugin->licenseFileHint() !== null) {
            $lines[] = 'Hinweis: ' . $plugin->licenseFileHint();
        }
        $lines[] = 'Geprüfte Dateien: ' . $report->filesScanned;
        $lines[] = 'Ergebnis: ' . $report->outcome()->label();
        $counts = $report->countByOutcome();
        $lines[] = sprintf(
            'Funde: %d (geht: %d, geht nach Anpassung: %d, blockiert: %d)',
            \count($report->findings),
            $counts['works'],
            $counts['adaptable'],
            $counts['blocked']
        );
        if (!$report->complete) {
            $lines[] = 'Achtung: Dateigrenze erreicht, nicht alle Dateien geprüft.';
        }

        $file = null;
        foreach ($report->findings as $finding) {
            if ($finding->file !== $file) {
                $file = $finding->file;
                $lines[] = '';
                $lines[] = $file;
            }
            $lines[] = sprintf(
                '  %s [%s] %s %s: %s',
                $finding->line > 0 ? 'Zeile ' . $finding->line : 'Datei',
                $finding->outcome()->label(),
                $finding->rule->step->value,
                $finding->rule->id,
                $finding->message()
            );
            if ($finding->code !== '') {
                $lines[] = '      ' . $finding->code;
            }
            $lines[] = '      ' . $finding->rule->hint;
            $lines[] = '      Mehr: ' . $finding->rule->documentation();
        }

        if ($report->skipped !== []) {
            $lines[] = '';
            $lines[] = 'Nicht geprüft:';
            foreach ($report->skipped as $path => $reason) {
                $lines[] = '  ' . $path . ': ' . $reason;
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
