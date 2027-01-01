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

namespace Shopware\Tests\Functional\Nuevo5\DemoData;

use Doctrine\DBAL\Connection;
use Nuevo5\DemoData\DemoDataReferences;
use Nuevo5\DemoData\DemoDataRemoval;
use Nuevo5\DemoData\DemoDataSchema;
use Nuevo5\DemoData\DemoDataStructure;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * The lists of DemoDataReferences and DemoDataStructure against the database. If this test fails after a migration: add
 * the new column or table to the list it belongs to, otherwise removing the demo data could delete something in use.
 */
class DemoDataReferencesTest extends TestCase
{
    use ContainerTrait;

    /**
     * Names of columns that can hold the id of an article, category, ... : more than DemoDataReferences reads into a name
     */
    private const SOUNDS_LIKE_A_REFERENCE = '/(artic|artikel|product|detail|variant|categ|suppl|manufact|blog|emotion|media|image|filter|value|option|group|parent|_set|premium|element)/i';

    /**
     * @var array<string, array<string, array{type: string, default: string|null, automatic: bool}>>
     */
    private array $tables;

    protected function setUp(): void
    {
        // Only the tables of the shop, not those other tests create for plugins and content types
        $this->tables = array_filter(
            (new DemoDataSchema($this->getContainer()->get(Connection::class)))->tables(),
            static fn (string $table): bool => DemoDataReferences::isCore($table) && !DemoDataReferences::isLeftOut($table),
            \ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Otherwise the demo data would stay because of numbers in a table of the shop that mean something else.
     */
    public function testEveryTableOfTheShopIsInTheList(): void
    {
        $tables = array_keys((new DemoDataSchema($this->getContainer()->get(Connection::class)))->tables());
        $list = require __DIR__ . '/../../../../engine/Nuevo5/DemoData/core-tables.php';
        static::assertSame([], array_values(array_diff($list, $tables)));
        static::assertSame([], array_values(array_filter(
            array_diff($tables, $list),
            static fn (string $table): bool => str_starts_with($table, 's_') && !str_starts_with($table, 's_custom_') && !str_contains($table, 'test')
        )), 'Add these tables to engine/Nuevo5/DemoData/core-tables.php.');
    }

    public function testEveryColumnThatSoundsLikeAReferenceIsInAList(): void
    {
        $known = [...array_keys(DemoDataReferences::COLUMNS), ...array_merge(...array_values(DemoDataReferences::NO_REFERENCE)), ...DemoDataStructure::keys()];
        $unknown = [];
        foreach ($this->tables as $table => $columns) {
            foreach ($columns as $column => ['type' => $type]) {
                $isKey = preg_match('/(id|_id|parent|related|article|bindto)/i', $column) === 1;
                if ($column !== 'id' && str_contains($type, 'int') && $isKey && preg_match(self::SOUNDS_LIKE_A_REFERENCE, $column) === 1 && !\in_array($table . '.' . $column, $known, true)) {
                    $unknown[] = $table . '.' . $column;
                }
            }
        }
        static::assertSame([], $unknown, 'Add these columns to DemoDataReferences::COLUMNS or NO_REFERENCE.');
        $container = $this->getContainer();
        $references = (new ReflectionProperty(DemoDataRemoval::class, 'references'))->getValue($container->get(DemoDataRemoval::class));
        $shop = array_filter(array_keys($references->unknownColumns()), fn (int|string $name): bool => isset($this->tables[explode('.', (string) $name)[0]]));
        static::assertSame([], array_values($shop));
    }

    public function testTheListsNameOnlyWhatExists(): void
    {
        $missing = array_filter(
            [...array_keys(DemoDataReferences::COLUMNS), ...array_merge(...array_values(DemoDataReferences::NO_REFERENCE)), ...DemoDataStructure::keys()],
            function (string $name): bool {
                [$table, $column] = explode('.', $name, 2);

                return !DemoDataReferences::isLeftOut($table) && !isset($this->tables[$table][$column]);
            }
        );
        static::assertSame([], array_values($missing));
        $all = (new DemoDataSchema($this->getContainer()->get(Connection::class)))->tables();
        foreach (DemoDataReferences::LEFT_OUT as $patterns) {
            foreach ($patterns as $pattern) {
                $parts = explode('.', $pattern, 2);
                $table = $parts[0];
                $column = $parts[1] ?? null;
                static::assertNotSame([], array_filter(array_keys($all), static fn (string $name): bool => fnmatch($table, $name) && ($column === null || isset($all[$name][$column]))), $pattern);
            }
        }
    }

    /**
     * Rows of these tables are found by the record they belong to. Any other reference to a record of the demo data would
     * keep it, also if the row is one of its own.
     */
    public function testEveryForeignKeyIsInAList(): void
    {
        $known = [...array_keys(DemoDataReferences::COLUMNS), ...DemoDataStructure::keys()];
        $missing = [];
        foreach ($this->getContainer()->get(Connection::class)->fetchAllNumeric(
            'SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL'
        ) as [$table, $column, $target]) {
            if (isset(DemoDataStructure::TYPES[(string) $target], $this->tables[(string) $table]) && !\in_array($table . '.' . $column, $known, true)) {
                $missing[] = $table . '.' . $column;
            }
        }
        static::assertSame([], $missing);
    }

    public function testEveryTableOfFreeTextFieldsBelongsToItsRecord(): void
    {
        $known = array_map(static fn (string $key): string => explode('.', $key)[0], DemoDataStructure::keys());
        foreach (array_keys(DemoDataStructure::rowTypes()) as $table) {
            if (isset($this->tables[$table . '_attributes'])) {
                static::assertContains($table . '_attributes', $known);
            }
        }
    }
}
