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
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Components\Migrations\Manager;
use Shopware\Recovery\Common\DumpIterator;
use Shopware\Recovery\Install\Service\DatabaseMigrations;

/**
 * A new shop gets the tables of the repository, not a dump that only some packages contain.
 */
class DatabaseMigrationsTest extends TestCase
{
    public function testRunsAllMigrationsOfANewShop(): void
    {
        $manager = $this->createMock(Manager::class);
        $manager->method('getMigrationsForVersion')->willReturn($this->migrations());
        $manager->expects(static::exactly(3))->method('apply')->with(static::anything(), AbstractMigration::MODUS_INSTALL);

        $steps = 0;
        $migrations = new DatabaseMigrations(static::createStub(PDO::class), $manager);
        static::assertSame(3, $migrations->count());
        static::assertSame(3, $migrations->run(null, static function () use (&$steps): void {
            ++$steps;
        }));
        static::assertSame(3, $steps);
    }

    public function testInTheBrowserARequestEndsWhenItsTimeIsOver(): void
    {
        $manager = $this->createMock(Manager::class);
        $manager->method('getMigrationsForVersion')->willReturn($this->migrations());
        $manager->expects(static::once())->method('apply');

        static::assertSame(1, (new DatabaseMigrations(static::createStub(PDO::class), $manager))->run(0.0));
    }

    /**
     * The installer reads the file statement by statement; its last part is not run.
     */
    public function testTheInstallerCanReadTheTables(): void
    {
        $dump = new DumpIterator(__DIR__ . '/../../../_sql/install/latest.sql');
        $statements = 0;
        foreach ($dump as $sql) {
            static::assertMatchesRegularExpression('/^(?:SET|DROP|CREATE|INSERT)\s/', $sql);
            ++$statements;
        }
        static::assertSame($dump->count() - 1, $statements);
        static::assertSame('', $dump->current());
    }

    /**
     * @return array<int, AbstractMigration>
     */
    private function migrations(): array
    {
        return [1 => static::createStub(AbstractMigration::class), 2 => static::createStub(AbstractMigration::class), 3 => static::createStub(AbstractMigration::class)];
    }
}
