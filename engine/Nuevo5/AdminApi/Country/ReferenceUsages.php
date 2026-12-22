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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use LogicException;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * Usages by code, name or in a setting, which no join finds: risk rules for a country, a zone or a currency, and the
 * languages of the backend.
 */
final class ReferenceUsages implements UsageProvider
{
    private const QUERIES = [
        'country' => 'SELECT id, countryiso AS name FROM s_core_countries WHERE id IN (?)',
        'country-area' => 'SELECT id, name FROM s_core_countries_areas WHERE id IN (?)',
        'currency' => 'SELECT id, currency AS name FROM s_core_currencies WHERE id IN (?)',
        'locale' => 'SELECT id, locale AS name FROM s_core_locales WHERE id IN (?)',
    ];

    public function __construct(private readonly Connection $connection, private readonly ReferenceReader $references, private readonly string $recordType)
    {
        if (!isset(self::QUERIES[$recordType])) {
            throw new LogicException(sprintf('No usages are defined for "%s".', $recordType));
        }
    }

    public function recordType(): string
    {
        return $this->recordType;
    }

    public function usages(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(self::QUERIES[$this->recordType], [$ids], [ArrayParameterType::INTEGER]);
        $backendLocales = $this->recordType === 'locale' ? $this->backendLocales() : [];
        $usages = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $name = (string) $row['name'];
            if ($this->recordType === 'locale') {
                if (\in_array($id, $backendLocales, true)) {
                    $usages[$id][] = new Usage('setting', 1, Usage::EFFECT_BLOCKS, [], null, Usage::SUGGEST_REASSIGN);
                }
                continue;
            }
            $rules = array_column(match ($this->recordType) {
                'country' => $this->references->countryRules($name),
                'currency' => $this->references->currencyRules($name),
                default => $this->references->zoneRules($name),
            }, 'id');
            if ($rules !== []) {
                $usages[$id][] = new Usage('risk-rule', \count($rules), Usage::EFFECT_BLOCKS, \array_slice($rules, 0, Usage::MAX_EXAMPLES), null, Usage::SUGGEST_REASSIGN);
            }
        }

        return $usages;
    }

    /**
     * IDs of the setting "Languages to choose from" of the backend.
     *
     * @return list<int>
     */
    private function backendLocales(): array
    {
        $values = $this->connection->fetchFirstColumn("SELECT v.value FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = 'backendLocales'")
            ?: $this->connection->fetchFirstColumn("SELECT value FROM s_core_config_elements WHERE name = 'backendLocales'");
        $ids = [];
        foreach ($values as $value) {
            $stored = @unserialize((string) $value, ['allowed_classes' => false]);
            foreach (\is_array($stored) ? $stored : [$stored] as $id) {
                if (is_numeric($id)) {
                    $ids[] = (int) $id;
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
