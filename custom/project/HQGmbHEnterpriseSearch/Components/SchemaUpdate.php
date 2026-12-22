<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\Components;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Doctrine\ORM\Tools\SchemaTool;
use HQGmbHEnterpriseSearch\Models;
use RuntimeException;
use Shopware\Components\Model\ModelManager;

/**
 * Creates the tables of the plugin and brings those of older versions up to date, without losing data. Can be repeated,
 * also after an interruption: MySQL and MariaDB end a transaction with every change of a table.
 */
final class SchemaUpdate
{
    /**
     * Exists only while the numbers of the shops are being separated
     */
    private const SEPARATION_INDEX = 'search_term_separation';

    private const ATTEMPTS = 5;

    /**
     * Columns that older versions created with sign
     */
    private const UNSIGNED = [
        's_plugin_hq_enterprise_search_statistics' => ['shopId'],
        's_plugin_hq_enterprise_search_synonym_groups' => ['shopId', 'normalSearchProductStreamId'],
    ];

    public function __construct(
        private readonly ModelManager $modelManager,
        private readonly Connection $connection,
    ) {
    }

    public function run(): void
    {
        $existing = array_values(array_filter(
            array_map(static fn (ClassMetadata $class): string => $class->getTableName(), $this->classes()),
            fn (string $table): bool => $this->connection->fetchOne('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) !== false
        ));
        $this->assertIdsFit($existing);
        if (\in_array(StatisticsImport::TABLE, $existing, true)) {
            $this->separateShops();
        }

        // Only touches the tables of these classes (Nuevo5\Components\Dbal\SchemaToolTableFilter)
        foreach ((new SchemaTool($this->modelManager))->getUpdateSchemaSql($this->classes()) as $sql) {
            if (!self::addsForeignKey($sql, $existing)) {
                $this->connection->executeStatement($sql);
            }
        }
    }

    public function drop(): void
    {
        (new SchemaTool($this->modelManager))->dropSchema($this->classes());
    }

    /**
     * Older versions had one row per search term for all shops, or, without any unique index, one row per search.
     */
    private function separateShops(): void
    {
        $statistics = new StatisticsImport($this->connection);
        for ($attempt = 1; !isset($this->indexes()[Models\Statistics::UNIQUE_INDEX]); ++$attempt) {
            $statistics->joinRows();
            $changes = [];
            foreach ($this->indexes() as $name => $index) {
                if ($index['unique'] && $index['columns'] === 'searchTerm') {
                    $changes[] = 'DROP INDEX ' . $this->connection->quoteIdentifier($name);
                }
            }
            $changes[] = 'ADD UNIQUE INDEX ' . Models\Statistics::UNIQUE_INDEX . ' (shopId, searchTerm)';
            $changes[] = 'ADD INDEX ' . self::SEPARATION_INDEX . ' (searchTerm)';
            try {
                $this->connection->executeStatement('ALTER TABLE ' . StatisticsImport::TABLE . ' ' . implode(', ', $changes));
            } catch (UniqueConstraintViolationException $exception) {
                // Visitors go on searching: a row may have been added since the rows were joined
                if ($attempt === self::ATTEMPTS) {
                    throw $exception;
                }
            }
        }
        if (isset($this->indexes()[self::SEPARATION_INDEX])) {
            $statistics->separateShops();
            $this->connection->executeStatement('ALTER TABLE ' . StatisticsImport::TABLE . ' DROP INDEX ' . self::SEPARATION_INDEX);
        }
    }

    /**
     * @return array<string, array{unique: bool, columns: string}>
     */
    private function indexes(): array
    {
        $indexes = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT INDEX_NAME AS indexName, NON_UNIQUE AS repeatable, COLUMN_NAME AS columnName FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [StatisticsImport::TABLE]
        );
        foreach ($rows as $row) {
            $name = (string) $row['indexName'];
            $columns = isset($indexes[$name]) ? $indexes[$name]['columns'] . ',' : '';
            $indexes[$name] = ['unique' => (int) $row['repeatable'] === 0, 'columns' => $columns . $row['columnName']];
        }

        return $indexes;
    }

    /**
     * Without strict mode the database would turn negative numbers into 0 when the sign of the column is dropped.
     *
     * @param list<string> $existing
     */
    private function assertIdsFit(array $existing): void
    {
        foreach (self::UNSIGNED as $table => $columns) {
            foreach (\in_array($table, $existing, true) ? $columns : [] as $column) {
                if ($this->connection->fetchOne(\sprintf('SELECT 1 FROM %s WHERE %s < 0 LIMIT 1', $table, $column)) !== false) {
                    throw new RuntimeException(\sprintf('Die Tabelle %s enthält negative Werte in der Spalte %s. Bitte zuerst berichtigen; es wurde nichts geändert.', $table, $column));
                }
            }
        }
    }

    /**
     * Tables of older versions stay without foreign keys: rows of deleted shops or product streams would prevent them,
     * and shops could suddenly no longer be deleted.
     *
     * @param list<string> $existing
     */
    private static function addsForeignKey(string $sql, array $existing): bool
    {
        return preg_match('/^ALTER TABLE `?(\w+)`? ADD (?:CONSTRAINT \S+ )?FOREIGN KEY /i', $sql, $match) === 1 && \in_array($match[1], $existing, true);
    }

    /**
     * Read from the classes, not from the metadata cache (APCu, Redis): it does not notice new models of a plugin, and the
     * SchemaTool would remove an index the models of the version before did not have.
     *
     * @return list<ClassMetadata<object>>
     */
    private function classes(): array
    {
        $factory = new ClassMetadataFactory();
        $factory->setEntityManager($this->modelManager);

        return [
            $factory->getMetadataFor(Models\Settings::class),
            $factory->getMetadataFor(Models\Relevance::class),
            $factory->getMetadataFor(Models\Statistics::class),
            $factory->getMetadataFor(Models\SynonymGroups::class),
            $factory->getMetadataFor(Models\Synonyms::class),
        ];
    }
}
