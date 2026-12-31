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

use Generator;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pimple\Container as PimpleContainer;
use RuntimeException;
use Shopware\Components\Migrations\Manager;
use Shopware\Recovery\Common\DatabaseRequirement;
use Shopware\Recovery\Common\UnsupportedDatabaseVersionException;
use Shopware\Recovery\Update\Controller\BatchController;
use Shopware\Recovery\Update\DependencyInjection\Container;
use Shopware\Recovery\Update\DowngradeCheck;
use Slim\Environment;
use Slim\Http\Request;
use Slim\Http\Response;

/**
 * Minimum database version in installer and updater.
 */
class DatabaseRequirementTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    #[DataProvider('versions')]
    public function testCheck(string $raw, string $platform, string $version, bool $supported): void
    {
        static::assertSame([$platform, $version], DatabaseRequirement::parse($raw));

        $requirement = DatabaseRequirement::fromFile(self::ROOT . DatabaseRequirement::SYSTEM_XML);
        try {
            $requirement->checkConnection($this->connection($raw));
            static::assertTrue($supported, $raw . ' must be rejected');
        } catch (UnsupportedDatabaseVersionException $e) {
            static::assertFalse($supported, $raw . ' must be accepted');
            static::assertSame(
                \sprintf('Your database server (%s %s) is too old. nuevo5 requires at least MySQL 8.0 or MariaDB 10.6. Please update the database server or contact your hosting provider.', $platform, $version),
                $e->getMessage()
            );
        }
    }

    /**
     * @return Generator<string, array{string, string, string, bool}>
     */
    public static function versions(): Generator
    {
        // raw, platform, version, supported (MySQL from 8.0, MariaDB from 10.6)
        yield 'MySQL 5.7' => ['5.7.44-log', 'MySQL', '5.7.44', false];
        yield 'MySQL 8.0' => ['8.0.35-0ubuntu0.22.04.1', 'MySQL', '8.0.35', true];
        yield 'MySQL 8.0, first release' => ['8.0.11', 'MySQL', '8.0.11', true];
        yield 'MySQL 8.4' => ['8.4.3', 'MySQL', '8.4.3', true];
        yield 'Percona Server' => ['8.0.36-28', 'MySQL', '8.0.36', true];
        yield 'Amazon Aurora' => ['8.0.mysql_aurora.3.05.2', 'MySQL', '8.0', true];
        yield 'MariaDB 10.4' => ['10.4.34-MariaDB-1:10.4.34+maria~ubu2004', 'MariaDB', '10.4.34', false];
        yield 'MariaDB 10.5 with prefix' => ['5.5.5-10.5.29-MariaDB-log', 'MariaDB', '10.5.29', false];
        yield 'MariaDB 10.6' => ['10.6.0-MariaDB', 'MariaDB', '10.6.0', true];
        yield 'MariaDB 10.6 with prefix' => ['5.5.5-10.6.12-MariaDB-0ubuntu0.22.04.1', 'MariaDB', '10.6.12', true];
        yield 'MariaDB 10.11 with prefix, without suffix' => ['5.5.5-10.11.6-log', 'MariaDB', '10.11.6', true];
        yield 'MariaDB 11.4' => ['11.4.2-MariaDB-ubu2404', 'MariaDB', '11.4.2', true];
        yield 'MariaDB with name in front' => ['mariadb-10.6.5', 'MariaDB', '10.6.5', true];
        yield 'MariaDB without patch level' => ['5.5.5-10.6-MariaDB', 'MariaDB', '10.6', true];
        yield 'MariaDB 5.5.5 itself' => ['5.5.5-MariaDB', 'MariaDB', '5.5.5', false];
    }

    public function testUnreadableVersionIsRejected(): void
    {
        $this->expectException(UnsupportedDatabaseVersionException::class);
        (new DatabaseRequirement('8.0', '10.6'))->check('unknown');
    }

    public function testMissingRequirementsFile(): void
    {
        $this->expectException(RuntimeException::class);
        DatabaseRequirement::fromFile(__DIR__ . '/missing.xml');
    }

    public function testTranslationsNameServerAndMinimum(): void
    {
        $exception = new UnsupportedDatabaseVersionException('MariaDB 10.4.34', '8.0', '10.6');
        $files = [
            'database-configuration_version_error' => glob(self::ROOT . '/recovery/install/data/lang/*.php') ?: [],
            'step2_database_error' => glob(self::ROOT . '/recovery/update/data/lang/*.php') ?: [],
        ];
        static::assertCount(8, $files['database-configuration_version_error']);
        static::assertCount(3, $files['step2_database_error']);

        foreach ($files as $key => $languageFiles) {
            foreach ($languageFiles as $file) {
                $message = $exception->format((require $file)[$key]);
                foreach (['(MariaDB 10.4.34)', 'MySQL 8.0 ', 'MariaDB 10.6.'] as $part) {
                    static::assertStringContainsString($part, $message, $file);
                }
            }
        }
    }

    public function testUpdaterStopsAtTheFirstStep(): void
    {
        static::assertSame([false, ['valid' => false, 'errorMsg' => (new UnsupportedDatabaseVersionException('MySQL 5.7.44', '8.0', '10.6'))->getMessage()]], $this->runBatchCheck('5.7.44', '0'));
        static::assertSame([true, null], $this->runBatchCheck('8.0.35', '0'));
        // Later steps of a running update are not checked again
        static::assertSame([true, null], $this->runBatchCheck('5.7.44', '10'));
    }

    /**
     * @return array{0: bool, 1: mixed}
     */
    private function runBatchCheck(string $version, string $offset): array
    {
        $request = new Request(Environment::mock(['QUERY_STRING' => 'offset=' . $offset]));
        $response = new Response();
        $container = new class(new PimpleContainer(), []) extends Container {
            public function setup(PimpleContainer $container): void
            {
            }
        };
        $container->set('db', $this->connection($version));
        $container->set('database.requirement', new DatabaseRequirement('8.0', '10.6'));
        $container->set('downgrade.check', new DowngradeCheck(static::createStub(Manager::class), __DIR__));

        $result = (new BatchController($request, $response, $container))->checkDatabase();

        return [$result, json_decode($response->getBody(), true)];
    }

    private function connection(string $version): PDO
    {
        $statement = static::createStub(PDOStatement::class);
        $statement->method('fetchColumn')->willReturn($version);
        $connection = static::createStub(PDO::class);
        $connection->method('query')->willReturn($statement);

        return $connection;
    }
}
