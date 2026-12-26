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

namespace Nuevo5\AdminApi\Migration;

use Doctrine\DBAL\Connection;

/**
 * Report after the change from Shopware 5: what is the same, what was switched off and what is still to do. Works without
 * the migration assistant as well, then without the numbers of the old shop.
 *
 * @phpstan-import-type Figure from KeyFigures
 *
 * @phpstan-type Finding array{code: string, severity: 'problem'|'hint', names: list<string>}
 * @phpstan-type PluginRow array{name: string, label: string, version: string, outcome: string|null, license: string|null, reasons: list<string>, active: bool, installed: bool}
 */
class MigrationReport
{
    private const MAX_FILES = 200;

    public function __construct(
        private readonly Connection $connection,
        private readonly MigrationState $state,
        private readonly KeyFigures $figures,
    ) {
    }

    /**
     * @return array{migration: array{version: string|null, startedAt: string}|null, findings: list<Finding>, orders: int, figures: list<Figure>, plugins: list<PluginRow>, coreFiles: list<string>, notes: list<string>}
     */
    public function read(): array
    {
        $data = $this->state->read() ?? [];
        $started = $data !== [] ? strtotime((string) $data['started']) : false;
        $orders = $started !== false ? (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_order WHERE status <> -1 AND ordertime >= ? AND ordernumber <> '0'", [date('Y-m-d H:i:s', $started)]) : 0;
        $before = \is_array($data['figures']['before'] ?? null) ? $data['figures']['before'] : [];
        $core = \is_array($data['core'] ?? null) ? $data['core'] : [];

        return [
            'migration' => $started !== false ? ['version' => MigrationState::text($data['package']['version'] ?? null), 'startedAt' => date(\DATE_ATOM, $started)] : null,
            'findings' => [...$this->orderFindings(), ...$this->activePlugins(), ...$this->leftovers()],
            'orders' => $orders,
            'figures' => $before !== [] ? $this->figures->compare($before) : [],
            'plugins' => $data !== [] ? $this->switchedOff(MigrationState::disabledPlugins($data)) : $this->inactive(),
            'coreFiles' => \array_slice([...MigrationState::texts($core['changed'] ?? null), ...MigrationState::texts($core['added'] ?? null)], 0, self::MAX_FILES),
            'notes' => MigrationState::texts($data['notes'] ?? null),
        ];
    }

    /**
     * Without these nobody can order. Whether prices, taxes and countries are right is for the system check and a test
     * order.
     *
     * @return list<Finding>
     */
    private function orderFindings(): array
    {
        $findings = [];
        foreach ([
            'no_article' => 'SELECT 1 FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.active = 1 AND d.active = 1 LIMIT 1',
            'no_shipping' => 'SELECT 1 FROM s_premium_dispatch WHERE active = 1 LIMIT 1',
            'no_payment' => 'SELECT 1 FROM s_core_paymentmeans WHERE active = 1 LIMIT 1',
        ] as $code => $sql) {
            if ($this->connection->fetchOne($sql) === false) {
                $findings[] = ['code' => $code, 'severity' => 'problem', 'names' => []];
            }
        }
        $lost = array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT m.description FROM s_core_paymentmeans m LEFT JOIN s_core_plugins p ON p.id = m.pluginID
              WHERE m.active = 1 AND COALESCE(m.pluginID, 0) <> 0 AND COALESCE(p.active, 0) = 0
              ORDER BY m.position, m.id'
        ));
        if ($lost !== []) {
            $findings[] = ['code' => 'payment_without_plugin', 'severity' => 'problem', 'names' => $lost];
        }
        // Some payment plugins do not link their payment methods, so only the operator can tell whether they still work
        $unclear = array_map('strval', $this->connection->fetchFirstColumn(
            "SELECT description FROM s_core_paymentmeans
              WHERE active = 1 AND COALESCE(pluginID, 0) = 0 AND name NOT IN ('debit', 'cash', 'invoice', 'prepayment', 'sepa')
                AND EXISTS (SELECT 1 FROM s_core_plugins WHERE active = 0 AND installation_date IS NOT NULL
                    AND (namespace IN ('ShopwarePlugins', 'ProjectPlugins') OR source IN ('Community', 'Local')))
              ORDER BY position, id"
        ));
        if ($unclear !== []) {
            $findings[] = ['code' => 'payment_unclear', 'severity' => 'hint', 'names' => $unclear];
        }

        return $findings;
    }

    /**
     * Plugins of the old shop that are still active: the first suspects if a shop shows errors.
     *
     * @return list<Finding>
     */
    private function activePlugins(): array
    {
        $names = array_map('strval', $this->connection->fetchFirstColumn(
            "SELECT label FROM s_core_plugins WHERE active = 1 AND installation_date IS NOT NULL
                AND (namespace IN ('ShopwarePlugins', 'ProjectPlugins') OR source IN ('Community', 'Local')) ORDER BY label"
        ));

        return $names !== [] ? [['code' => 'active_plugins', 'severity' => 'hint', 'names' => $names]] : [];
    }

    /**
     * @return list<Finding>
     */
    private function leftovers(): array
    {
        $findings = [];
        foreach ($this->state->leftovers() as $code => $paths) {
            $findings[] = ['code' => 'leftover_' . $code, 'severity' => 'hint', 'names' => $paths];
        }

        return $findings;
    }

    /**
     * @param list<array{name: string, label: string, version: string, outcome: string, license: string, reasons: list<string>}> $plugins
     *
     * @return list<PluginRow>
     */
    private function switchedOff(array $plugins): array
    {
        $now = $this->connection->fetchAllAssociativeIndexed('SELECT name, active, installation_date FROM s_core_plugins');

        return array_map(static fn (array $plugin): array => $plugin + [
            'active' => (int) ($now[$plugin['name']]['active'] ?? 0) === 1,
            'installed' => isset($now[$plugin['name']]['installation_date']),
        ], $plugins);
    }

    /**
     * @return list<PluginRow>
     */
    private function inactive(): array
    {
        return array_map(static fn (array $plugin): array => [
            'name' => (string) $plugin['name'],
            'label' => (string) $plugin['label'],
            'version' => (string) $plugin['version'],
            'outcome' => null,
            'license' => null,
            'reasons' => [],
            'active' => false,
            'installed' => true,
        ], $this->connection->fetchAllAssociative("SELECT name, label, version FROM s_core_plugins WHERE installation_date IS NOT NULL AND active = 0 AND source <> 'Default' ORDER BY label"));
    }
}
