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

namespace Shopware\Recovery\Tests\Unit;

use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Install\Service\DatabaseService;
use Shopware\Recovery\Install\Service\ImportProgress;
use Shopware\Recovery\Install\Struct\DatabaseConnectionInformation;

/**
 * The installer in the browser only works with tables it has created itself.
 */
class ImportProgressTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $session = [];

    private bool $hasTables = false;

    public function testExistingShopIsRefusedByEveryStep(): void
    {
        $this->hasTables = true;
        $progress = new ImportProgress($this->session);
        $connection = $this->connection('shop');

        static::assertNull($progress->next($connection, $this->database()));
        foreach ([ImportProgress::DATABASE, ImportProgress::MIGRATIONS, ImportProgress::SNIPPETS] as $step) {
            static::assertFalse($progress->start($step, true, $connection, $this->database()), $step);
            static::assertFalse($progress->start($step, false, $connection, $this->database()), $step);
        }
        static::assertFalse($progress->isDone($connection, $this->database()));
        static::assertSame([], $this->session);
    }

    public function testStepsInTheirOrder(): void
    {
        $connection = $this->connection('shop');
        static::assertSame(ImportProgress::DATABASE, $this->progress()->next($connection, $this->database()));
        static::assertFalse($this->progress()->start(ImportProgress::MIGRATIONS, true, $connection, $this->database()), 'not yet');
        static::assertTrue($this->progress()->start(ImportProgress::DATABASE, true, $connection, $this->database()));
        $this->hasTables = true;
        static::assertTrue($this->progress()->start(ImportProgress::DATABASE, false, $connection, $this->database()));
        static::assertTrue($this->progress()->start(ImportProgress::DATABASE, true, $connection, $this->database()), 'again after an interruption');

        foreach ([ImportProgress::DATABASE, ImportProgress::MIGRATIONS, ImportProgress::SNIPPETS] as $step) {
            static::assertFalse($this->progress()->isDone($connection, $this->database()));
            static::assertSame($step, $this->progress()->next($connection, $this->database()));
            static::assertTrue($this->progress()->start($step, false, $connection, $this->database()));
            $this->progress()->finish($step);
        }
        static::assertTrue($this->progress()->isDone($connection, $this->database()));
        static::assertFalse($this->progress()->start(ImportProgress::DATABASE, true, $connection, $this->database()), 'the new shop is not replaced either');
        static::assertSame(ImportProgress::DONE, $this->progress()->next($connection, $this->database()));
    }

    public function testCountsForItsDatabaseOnly(): void
    {
        $this->progress()->start(ImportProgress::DATABASE, true, $this->connection('shop'), $this->database());
        foreach ([ImportProgress::DATABASE, ImportProgress::MIGRATIONS, ImportProgress::SNIPPETS] as $step) {
            $this->progress()->finish($step);
        }
        $this->hasTables = true;
        static::assertFalse($this->progress()->isDone($this->connection('other'), $this->database()));
        static::assertNull($this->progress()->next($this->connection('other'), $this->database()));
        static::assertTrue($this->progress()->isDone($this->connection('shop'), $this->database()));
    }

    public function testEmptiedDatabaseStartsAgain(): void
    {
        $connection = $this->connection('shop');
        $steps = [ImportProgress::DATABASE, ImportProgress::MIGRATIONS, ImportProgress::SNIPPETS];
        foreach ([...$steps, ImportProgress::DONE] as $reached) {
            $this->session = [];
            $this->hasTables = false;
            $this->progress()->start(ImportProgress::DATABASE, true, $connection, $this->database());
            $this->hasTables = true;
            foreach (\array_slice($steps, 0, (int) array_search($reached, ImportProgress::STEPS, true)) as $step) {
                $this->progress()->finish($step);
            }
            static::assertSame($reached, $this->progress()->next($connection, $this->database()));

            // A migration failed, the database was emptied for another attempt
            $this->hasTables = false;
            static::assertSame(ImportProgress::DATABASE, $this->progress()->next($connection, $this->database()), $reached);
            static::assertFalse($this->progress()->isDone($connection, $this->database()), $reached);
            foreach ($steps as $step) {
                static::assertFalse($this->progress()->start($step, false, $connection, $this->database()), $reached . ': ' . $step);
            }
            static::assertTrue($this->progress()->start(ImportProgress::DATABASE, true, $connection, $this->database()), $reached);
            $this->hasTables = true;
            static::assertSame(ImportProgress::DATABASE, $this->progress()->next($connection, $this->database()), $reached);
        }
    }

    /**
     * Every request has its own object.
     */
    private function progress(): ImportProgress
    {
        return new ImportProgress($this->session);
    }

    private function connection(string $name): DatabaseConnectionInformation
    {
        return new DatabaseConnectionInformation(['hostname' => 'localhost', 'port' => '3306', 'username' => 'user', 'databaseName' => $name]);
    }

    private function database(): DatabaseService
    {
        $statement = static::createStub(PDOStatement::class);
        $statement->method('fetchColumn')->willReturn($this->hasTables ? 's_articles' : false);
        $connection = static::createStub(PDO::class);
        $connection->method('query')->willReturn($statement);

        return new DatabaseService($connection);
    }
}
