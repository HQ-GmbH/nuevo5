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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Number ranges and basic records of the classic settings follow the rules of the new backend.
 */
class ConfigRecordsTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testSavingTheDescriptionKeepsANumberTheShopHasGivenMeanwhile(): void
    {
        $range = $this->range('invoice');
        $this->connection->executeStatement("UPDATE s_order_number SET number = number + 3 WHERE name = 'invoice'");

        $result = $this->saveRange(['description' => 'Neu', 'number' => $range['number'], 'numberLoaded' => $range['number']] + $range);

        static::assertTrue($result['success']);
        static::assertSame([(int) $range['number'] + 3, 'Neu'], $this->stored('invoice'));
    }

    public function testChangedNumberIsRefusedIfTheShopHasGivenOneMeanwhile(): void
    {
        $range = $this->range('invoice');
        $this->connection->executeStatement("UPDATE s_order_number SET number = number + 3 WHERE name = 'invoice'");

        $result = $this->saveRange(['number' => $range['number'] + 100, 'numberLoaded' => $range['number']] + $range);

        static::assertFalse($result['success']);
        static::assertSame('number_changed', $result['code']);
        static::assertSame((int) $range['number'] + 3, $this->stored('invoice')[0]);
    }

    public function testNumberCanBeRaised(): void
    {
        $range = $this->range('invoice');

        static::assertTrue($this->saveRange(['number' => $range['number'] + 100, 'numberLoaded' => $range['number']] + $range)['success']);
        static::assertSame((int) $range['number'] + 100, $this->stored('invoice')[0]);
        // A caller from before without "numberLoaded"
        static::assertTrue($this->saveRange(['number' => $range['number'] + 200] + $range)['success']);
        static::assertSame((int) $range['number'] + 200, $this->stored('invoice')[0]);
        static::assertSame('number_changed', $this->saveRange(['number' => $range['number'] + 150] + $range)['code']);
    }

    public function testLoweringNeedsAConfirmation(): void
    {
        $this->connection->insert('s_order_number', ['name' => 'plugin_range', '`desc`' => 'Plugin', 'number' => 500]);
        $range = $this->range('plugin_range');
        $change = ['number' => 400, 'numberLoaded' => 500] + $range;

        static::assertSame('confirm_lower', $this->saveRange($change)['code']);
        static::assertSame(500, $this->stored('plugin_range')[0]);
        static::assertTrue($this->saveRange(['confirmed' => 'true'] + $change)['success']);
        static::assertSame(400, $this->stored('plugin_range')[0]);
        static::assertSame('number_invalid', $this->saveRange(['number' => '12a', 'numberLoaded' => 400] + $range)['code']);
    }

    public function testRangesOfTheShopKeepTheirNameAndStay(): void
    {
        $range = $this->range('invoice');

        static::assertSame('range_name', $this->saveRange(['name' => 'other', 'numberLoaded' => $range['number']] + $range)['code']);
        static::assertSame('range_in_use', $this->callBackend('config/deleteValues', ['_repositoryClass' => 'number', 'id' => $range['id']])['code']);
        static::assertSame((int) $range['number'], $this->stored('invoice')[0]);

        $this->connection->insert('s_order_number', ['name' => 'plugin_range', '`desc`' => 'Plugin', 'number' => 500]);
        static::assertTrue($this->callBackend('config/deleteValues', ['_repositoryClass' => 'number', 'id' => $this->connection->lastInsertId()])['success']);
        static::assertFalse($this->connection->fetchOne("SELECT 1 FROM s_order_number WHERE name = 'plugin_range'"));
    }

    public function testNewRange(): void
    {
        static::assertTrue($this->saveRange(['id' => 0, 'name' => 'plugin_range', 'description' => 'Plugin', 'number' => 5])['success']);
        static::assertSame([5, 'Plugin'], $this->stored('plugin_range'));
    }

    public function testNameOfARangeIsUnique(): void
    {
        foreach (['invoice', 'INVOICE', '', ' ', ['x']] as $name) {
            static::assertSame('range_name_invalid', $this->saveRange(['id' => 0, 'name' => $name, 'description' => 'Plugin', 'number' => 5])['code']);
        }
        static::assertSame('range_name_invalid', $this->saveRange(['id' => 0, 'number' => 5])['code']);
        static::assertSame('number_invalid', $this->saveRange(['id' => 0, 'name' => 'plugin_range'])['code']);
        static::assertSame('number_invalid', $this->saveRange(['id' => 0, 'name' => 'plugin_range', 'number' => ''])['code']);

        $this->connection->insert('s_order_number', ['name' => 'plugin_range', '`desc`' => 'Plugin', 'number' => 500]);
        $range = $this->range('plugin_range');
        $result = $this->saveRange(['name' => 'invoice', 'numberLoaded' => 500] + $range);
        static::assertSame('range_name_invalid', $result['code']);
        static::assertNotSame('', (string) $result['message']);
        static::assertTrue($this->saveRange(['name' => 'plugin_other', 'numberLoaded' => 500] + $range)['success']);
        static::assertSame(500, $this->stored('plugin_other')[0]);
    }

    public function testOnlyTheStoredNumberMayBeBelowZero(): void
    {
        $this->connection->insert('s_order_number', ['name' => 'plugin_range', '`desc`' => 'Plugin', 'number' => -1]);
        $range = $this->range('plugin_range');

        static::assertTrue($this->saveRange(['description' => 'Neu', 'numberLoaded' => -1] + $range)['success']);
        static::assertSame([-1, 'Neu'], $this->stored('plugin_range'));
        static::assertSame('number_invalid', $this->saveRange(['number' => -2, 'numberLoaded' => -1] + $range)['code']);
        $this->connection->update('s_order_number', ['number' => 0], ['name' => 'plugin_range']);
        static::assertSame('number_invalid', $this->saveRange(['number' => 'abc', 'numberLoaded' => 0] + $range)['code']);
    }

    #[DataProvider('usedRecords')]
    public function testUsedRecordsStay(string $name, string $table, string $where, string $code): void
    {
        $id = $this->connection->fetchOne(\sprintf('SELECT id FROM %s WHERE %s LIMIT 1', $table, $where));
        static::assertNotFalse($id);

        $result = $this->callBackend('config/deleteValues', ['_repositoryClass' => $name, 'id' => $id]);

        static::assertFalse($result['success']);
        static::assertSame($code, $result['code']);
        static::assertNotSame('', (string) $result['message']);
        static::assertNotFalse($this->connection->fetchOne(\sprintf('SELECT id FROM %s WHERE id = ?', $table), [$id]));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function usedRecords(): iterable
    {
        yield 'country' => ['country', 's_core_countries', "countryiso = 'DE'", 'in_use'];
        yield 'currency' => ['currency', 's_core_currencies', 'standard = 1', 'default_currency'];
        yield 'locale' => ['locale', 's_core_locales', "locale = 'de_DE'", 'base_locale'];
        yield 'unit' => ['unit', 's_core_units', 'id IN (SELECT unitID FROM s_articles_details)', 'in_use'];
        yield 'area' => ['countryArea', 's_core_countries_areas', "name = 'deutschland'", 'in_use'];
    }

    public function testUnusedRecordsAreDeleted(): void
    {
        $this->connection->insert('s_core_units', ['unit' => 'xx', 'description' => 'Test']);
        $unit = $this->connection->lastInsertId();

        static::assertTrue($this->callBackend('config/deleteValues', ['_repositoryClass' => 'unit', 'id' => $unit])['success']);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_core_units WHERE id = ?', [$unit]));
    }

    public function testRecordsThatAreGoneAreReported(): void
    {
        foreach (['tax', 'unit', 'number', 'shop'] as $name) {
            $this->assertGone($this->callBackend('config/saveValues', ['_repositoryClass' => $name, 'id' => 99999999, 'name' => 'n5']));
        }
        $this->assertGone($this->callBackend('config/saveTableValues', ['_repositoryClass' => 'cronJob', 'id' => 99999999, 'name' => 'n5']));

        // Nothing of the form is saved
        $element = $this->connection->fetchAssociative("SELECT id, value FROM s_core_config_elements WHERE name = 'shopName'");
        static::assertIsArray($element);
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_config_values');
        $this->assertGone($this->callBackend('config/saveForm', ['elements' => [
            ['id' => $element['id'], 'values' => [['shopId' => 1, 'value' => 'n5 gone']]],
            ['id' => 99999999, 'values' => []],
        ]]));
        static::assertSame($count, $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_config_values'));
        static::assertFalse($this->connection->fetchOne("SELECT 1 FROM s_core_config_values WHERE value LIKE '%n5 gone%'"));
    }

    /**
     * @param array<string, mixed> $result
     */
    private function assertGone(array $result): void
    {
        static::assertFalse($result['success']);
        static::assertSame('not_found', $result['code']);
        static::assertNotEmpty($result['message']);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function saveRange(array $data): array
    {
        return $this->callBackend('config/saveValues', ['_repositoryClass' => 'number'] + $data);
    }

    /**
     * @return array{id: string, name: string, description: string, number: int}
     */
    private function range(string $name): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, name, `desc` AS description, number FROM s_order_number WHERE name = ?', [$name]);
        static::assertIsArray($row);

        return ['id' => (string) $row['id'], 'name' => $name, 'description' => (string) $row['description'], 'number' => (int) $row['number']];
    }

    /**
     * @return array{int, string}
     */
    private function stored(string $name): array
    {
        $range = $this->range($name);

        return [$range['number'], $range['description']];
    }
}
