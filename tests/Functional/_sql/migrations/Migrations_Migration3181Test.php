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

namespace Shopware\Tests\Functional\_sql\migrations;

use Migrations_Migration3181;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3181Test extends TestCase
{
    use ContainerTrait;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3181-background-runs.php';
    }

    public function testRunsKnowTheBackgroundAndTheWorkerTableExists(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $columns = static fn (string $table): array => array_map('strval', $connection->fetchFirstColumn(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        ));

        static::assertSame([], array_values(array_diff(['background', 'background_error'], $columns('s_nuevo5_article_mass_edit_runs'))));
        static::assertSame([], array_values(array_diff(['name', 'started_at', 'finished_at', 'runs', 'rows'], $columns(BackgroundRuns::WORKER_TABLE))));
        $default = (string) $connection->fetchOne(
            "SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_article_mass_edit_runs' AND COLUMN_NAME = 'background'"
        );
        static::assertSame('0', trim($default, "'"), 'existing runs are not continued by themselves');
    }

    public function testCronJobEveryMinute(): void
    {
        $job = $this->getContainer()->get('dbal_connection')->fetchAssociative("SELECT `interval`, active FROM s_crontab WHERE action = 'Nuevo5BackgroundRuns'");

        static::assertIsArray($job);
        static::assertSame([60, 1], [(int) $job['interval'], (int) $job['active']]);
    }

    public function testSettingWithDefaultAndTranslation(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $value = $connection->fetchOne(
            "SELECT e.value FROM s_core_config_elements e INNER JOIN s_core_config_forms f ON f.id = e.form_id WHERE f.name = 'Nuevo5BackgroundRuns' AND e.name = ?",
            [BackgroundRuns::SETTING]
        );

        static::assertSame(serialize(BackgroundRuns::CRON_SECONDS[0]), $value);
        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM s_core_config_element_translations t
             INNER JOIN s_core_config_elements e ON e.id = t.element_id
             INNER JOIN s_core_locales l ON l.id = t.locale_id
             WHERE e.name = ? AND l.locale = 'en_GB'",
            [BackgroundRuns::SETTING]
        ));
    }

    public function testValuesOfTheMigrationAreThoseOfTheWorker(): void
    {
        // The migration keeps them as literals (the updater has no autoloader of the shop); read at runtime
        $values = (new ReflectionClassConstant(Migrations_Migration3181::class, 'SETTING_VALUES'))->getValue();
        $name = (new ReflectionClassConstant(Migrations_Migration3181::class, 'SETTING'))->getValue();
        static::assertIsArray($values);

        static::assertSame(BackgroundRuns::SETTING, $name);
        static::assertSame(BackgroundRuns::CRON_SECONDS, \array_slice($values, 0, 3));
    }
}
