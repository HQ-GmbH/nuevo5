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

namespace Shopware\Tests\Unit\Components\Model;

use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Components\Model\Generator;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Requests that start at the same time after the cache was cleared take the model of the customer groups as the sign that
 * all models are there.
 */
class AttributeModelFilesTest extends TestCase
{
    private const TABLES = ['s_core_customergroups_attributes', 's_core_shops_attributes', 's_user', 's_user_attributes'];

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-attribute-models-' . bin2hex(random_bytes(6)) . '/';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testCustomerGroupIsTheLastModel(): void
    {
        $before = [];
        $result = $this->generator(function (string $table) use (&$before): void {
            $before[$table] = $this->files();
        })->generateAttributeModels();

        static::assertSame(['success' => true, 'errors' => []], $result);
        static::assertSame(['Customer.php', 'Shop.php'], $before['s_core_customergroups_attributes']);
        static::assertSame(['Customer.php', 'CustomerGroup.php', 'Shop.php'], $this->files());
        foreach ($this->files() as $file) {
            static::assertStringEndsWith('}', (string) file_get_contents($this->directory . $file));
        }
    }

    public function testCacheIsClearedAgainMeanwhile(): void
    {
        $cleared = false;
        $this->generator(function (string $table) use (&$cleared): void {
            if ($table === 's_user_attributes' && !$cleared) {
                $cleared = true;
                unlink($this->directory . 'Shop.php');
            }
        })->generateAttributeModels();

        static::assertTrue($cleared);
        static::assertSame(['Customer.php', 'CustomerGroup.php', 'Shop.php'], $this->files());
    }

    public function testUnchangedFilesAreNotWrittenAgain(): void
    {
        $generator = $this->generator();
        $generator->generateAttributeModels();
        touch($this->directory . 'Customer.php', 1000000000);
        file_put_contents($this->directory . 'Shop.php', '<?php // old');

        $generator->generateAttributeModels();
        clearstatcache();

        static::assertSame(1000000000, filemtime($this->directory . 'Customer.php'));
        static::assertStringContainsString('class Shop extends ModelEntity', (string) file_get_contents($this->directory . 'Shop.php'));
    }

    public function testOneBrokenTableDoesNotStopEveryRequest(): void
    {
        $generator = $this->generator(static function (string $table): void {
            if ($table === 's_user_attributes') {
                throw new RuntimeException('broken');
            }
        });

        try {
            $generator->generateAttributeModels();
            static::fail('The error must be reported.');
        } catch (RuntimeException $exception) {
            static::assertSame('broken', $exception->getMessage());
        }
        static::assertContains('CustomerGroup.php', $this->files());
    }

    public function testOnlyTheGivenTables(): void
    {
        $this->generator()->generateAttributeModels(['s_user_attributes']);

        static::assertSame(['Customer.php'], $this->files());
    }

    /**
     * @param (callable(string): void)|null $onTable called before the model of a table is generated
     */
    private function generator(?callable $onTable = null): Generator
    {
        $schemaManager = static::createStub(AbstractSchemaManager::class);
        $schemaManager->method('listTableNames')->willReturn(self::TABLES);
        $schemaManager->method('introspectTable')->willReturnCallback(static function (string $name) use ($onTable): Table {
            if ($onTable !== null) {
                $onTable($name);
            }

            \assert($name !== '');

            return Table::editor()
                ->setUnquotedName($name)
                ->addColumn(Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->create())
                ->addColumn(Column::editor()->setUnquotedName('attr1')->setTypeName(Types::STRING)->setNotNull(false)->create())
                ->create();
        });

        return new Generator($schemaManager, $this->directory, __DIR__ . '/../../../../engine/Shopware/Models');
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return array_map(basename(...), glob($this->directory . '*') ?: []);
    }
}
