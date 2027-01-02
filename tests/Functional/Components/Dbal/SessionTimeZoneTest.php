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

namespace Shopware\Tests\Functional\Components\Dbal;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Nuevo5\AdminApi\Voucher\VoucherDetails;
use Nuevo5\Commands\BackgroundRunsWorkCommand;
use Nuevo5\Components\Datev\DatevRuns;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Dbal\SessionTimeZone;
use Nuevo5\Components\Document\DocumentLock;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Recovery\Update\Utils;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Document;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * NOW() and CURDATE() are the time and day of PHP, whatever time zone the database server has. The tests open a
 * connection as the shop does on a server in another time zone, where it is another day at any time of the run.
 */
class SessionTimeZoneTest extends ControllerTestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const ORDER_ID = 15;

    private const INVOICE = 1;

    private Connection $connection;

    private string $zone;

    private string $phpZone;

    private ?string $file = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->zone = (string) $this->connection->fetchOne('SELECT @@session.time_zone');
        $this->phpZone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        if ($this->file !== null) {
            $this->getContainer()->get('shopware.filesystem.private')->delete($this->file);
        }
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth(false);
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl(false);
        date_default_timezone_set($this->phpZone);
        $this->connection->executeStatement('SET timestamp = DEFAULT, time_zone = ?', [$this->zone]);
        parent::tearDown();
    }

    #[DataProvider('serverZones')]
    public function testTheDatabaseHasTheTimeOfPhp(string $server): void
    {
        $this->assertClockOfPhp($this->connect($server));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function serverZones(): iterable
    {
        yield 'universal time' => ['+00:00'];
        yield 'far behind' => ['-12:00'];
        yield 'far ahead' => ['+13:00'];
        yield 'zone of the server' => ['SYSTEM'];
    }

    public function testTheConfigurationComesFirst(): void
    {
        static::assertSame('-09:30', $this->zoneOf($this->connect('+00:00', ['timezone' => '-09:30'])));
        static::assertSame('SYSTEM', $this->zoneOf($this->connect('+00:00', ['timezone' => 'SYSTEM'])));
        static::assertSame('+03:00', $this->zoneOf($this->connect('+00:00', ['timezone' => '-09:30', 'session' => ['time_zone' => '+03:00']])));
        static::assertSame('+03:00', $this->zoneOf($this->connect('+00:00', ['session' => ['time_zone' => '+03:00']])));
    }

    #[DataProvider('choices')]
    public function testChoiceOfTheZone(string $server, string $php, string $now, string $withTables, string $withoutTables): void
    {
        $connection = $this->connect('+00:00', ['timezone' => $server]);
        $hasTables = $this->value($connection, "SELECT CONVERT_TZ('2026-01-01', '+00:00', 'Europe/Berlin') IS NOT NULL") === '1';
        $expression = SessionTimeZone::expression($connection, [], new DateTimeZone($php), new DateTimeImmutable($now));
        static::assertSame($hasTables ? $withTables : $withoutTables, $this->value($connection, 'SELECT ' . $expression));
        $connection->exec('SET @@session.time_zone = ' . $expression);
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function choices(): iterable
    {
        yield 'the database has the clock of PHP' => ['+00:00', 'UTC', '2026-01-15 12:00 UTC', '+00:00', '+00:00'];
        yield 'winter' => ['+00:00', 'Europe/Berlin', '2026-01-15 12:00 UTC', 'Europe/Berlin', '+01:00'];
        yield 'summer' => ['+00:00', 'Europe/Berlin', '2026-07-15 12:00 UTC', 'Europe/Berlin', '+02:00'];
        yield 'before the clocks go forward' => ['+00:00', 'Europe/Berlin', '2026-03-29 00:59:59 UTC', 'Europe/Berlin', '+01:00'];
        yield 'after the clocks went forward' => ['+00:00', 'Europe/Berlin', '2026-03-29 01:00 UTC', 'Europe/Berlin', '+02:00'];
        yield 'after the clocks went back' => ['+00:00', 'Europe/Berlin', '2026-10-25 01:00 UTC', 'Europe/Berlin', '+01:00'];
        yield 'fixed offset that is only right today' => ['+01:00', 'Europe/Berlin', '2026-01-15 12:00 UTC', 'Europe/Berlin', '+01:00'];
        yield 'equal in winter only' => ['+00:00', 'Europe/London', '2026-01-15 12:00 UTC', 'Europe/London', '+00:00'];
        yield 'offset not every database knows' => ['+00:00', 'Pacific/Kiritimati', '2026-01-15 12:00 UTC', 'Pacific/Kiritimati', '+00:00'];
    }

    public function testADocumentHasTheDayOfItsCreation(): void
    {
        $this->shopOnAnotherDay();
        $this->createInvoice();
        static::assertSame(date('Y-m-d'), $this->connection->fetchOne('SELECT date FROM s_order_documents WHERE orderID = ?', [self::ORDER_ID]));
    }

    public function testAnInvoiceOfTheFirstDayOfTheMonthIsExportedInThisMonth(): void
    {
        $this->shopOn('-12:00');
        // Documents of the demo data would disturb the counts
        $this->connection->executeStatement('DELETE FROM s_order_documents WHERE date <= ?', ['2020-03-31']);
        $this->connection->executeStatement('SET timestamp = ' . (new DateTimeImmutable('2020-02-01 00:30'))->getTimestamp());
        $this->createInvoice();
        $this->connection->executeStatement('SET timestamp = DEFAULT');

        (new DatevSettingsStore($this->connection))->save(
            (new DatevSettings(active: true, consultantNumber: '1234567', clientNumber: '10001', collectiveDebtor: '10000', includePdfs: false))->withChart('SKR03', true),
            'Test'
        );
        $runs = $this->getContainer()->get(DatevRuns::class);
        $documents = [];
        foreach (['2020-01-01' => '2020-01-31', '2020-02-01' => '2020-02-29'] as $from => $to) {
            $id = $runs->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable($from), new DateTimeImmutable($to), false, false, null, 'Test');
            $documents[] = $runs->present($runs->run($id))['total'];
        }
        static::assertSame([0, 1], $documents);
    }

    public function testTheWidgetsCountTheCurrentDay(): void
    {
        $this->shopOnAnotherDay();
        $this->connection->executeStatement('DELETE FROM s_statistics_visitors');
        $this->connection->executeStatement('DELETE FROM s_order');
        $this->connection->insert('s_statistics_visitors', ['shopID' => 1, 'datum' => date('Y-m-d'), 'pageimpressions' => 9, 'uniquevisits' => 7, 'deviceType' => 'desktop']);
        $this->connection->insert('s_order', ['ordernumber' => 'n5zone', 'userID' => 1, 'invoice_amount' => 77, 'currencyFactor' => 1, 'ordertime' => date('Y-m-d H:i:s'), 'status' => 0, 'cleared' => 17, 'paymentID' => 2]);

        $today = $this->callBackend('widgets/getTurnOverVisitors')['data'][0];
        static::assertEquals([77, 7, 1], [$today['turnover'], $today['visitors'], $today['orders']]);
    }

    public function testAVoucherIsValidOnItsLastDay(): void
    {
        $this->shopOnAnotherDay();
        foreach (['valid_from', 'valid_to'] as $field) {
            $this->connection->insert('s_emarketing_vouchers', [
                'description' => 'n5zone', 'vouchercode' => $field, 'ordercode' => 'n5zone', 'numberofunits' => 5, 'percental' => 0, 'numorder' => 1, 'restrictarticles' => '', 'strict' => 0, 'taxconfig' => 'default', $field => date('Y-m-d'),
            ]);
        }
        static::assertSame(
            ['valid_from' => 'active', 'valid_to' => 'active'],
            $this->connection->fetchAllKeyValue('SELECT v.vouchercode, ' . VoucherDetails::STATUS . " FROM s_emarketing_vouchers v WHERE v.ordercode = 'n5zone' ORDER BY v.vouchercode")
        );
    }

    /**
     * @param array<string, mixed> $db
     * @param array<string, mixed> $phpSettings
     */
    #[DataProvider('configurations')]
    public function testTheUpdaterGivesTheDatabaseTheZoneOfTheShop(array $db, array $phpSettings, string $expected): void
    {
        require_once __DIR__ . '/../../../../recovery/update/src/Utils.php';
        $configured = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($configured);
        $db = array_replace($configured, $db);
        $directory = sys_get_temp_dir() . '/nuevo5-zone-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/config.php', '<?php return ' . var_export(['db' => $db, 'phpsettings' => $phpSettings], true) . ';');
        $before = (string) \ini_get('date.timezone');
        try {
            ini_set('date.timezone', 'UTC');
            $updater = Utils::getConnection($directory);

            ini_set('date.timezone', 'UTC');
            @Shopware()->Container()->get('kernel')->setPhpSettings(array_replace_recursive(['date.timezone' => 'Europe/Berlin'], $phpSettings));
            date_default_timezone_set((string) \ini_get('date.timezone'));
            $shop = Db::createPDO($db);
        } finally {
            ini_set('date.timezone', $before);
            unlink($directory . '/config.php');
            rmdir($directory);
        }
        static::assertSame($this->zoneOf($shop), $this->zoneOf($updater));
        $time = new DateTimeImmutable($this->value($updater, 'SELECT NOW()'), new DateTimeZone($expected));
        static::assertEqualsWithDelta(time(), $time->getTimestamp(), 5);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, string}>
     */
    public static function configurations(): iterable
    {
        yield 'nothing' => [[], [], 'Europe/Berlin'];
        yield 'zone of PHP' => [[], ['date.timezone' => 'Pacific/Pago_Pago'], 'Pacific/Pago_Pago'];
        yield 'zone of PHP, nested' => [[], ['date' => ['timezone' => 'Asia/Tokyo']], 'Asia/Tokyo'];
        yield 'zone of PHP, both spellings' => [[], ['date' => ['timezone' => 'Asia/Tokyo'], 'date.timezone' => 'Pacific/Pago_Pago'], 'Asia/Tokyo'];
        yield 'empty zone' => [[], ['date.timezone' => null], 'UTC'];
        yield 'unknown zone' => [[], ['date.timezone' => 'Nowhere/City'], 'UTC'];
        yield 'zone of the database' => [['timezone' => '-09:30'], ['date.timezone' => 'Asia/Tokyo'], '-09:30'];
        yield 'session' => [['session' => ['time_zone' => '+03:00']], ['date.timezone' => 'Asia/Tokyo'], '+03:00'];
        yield 'session and zone of the database' => [['session' => ['time_zone' => '+03:00'], 'timezone' => '-09:30'], [], '+03:00'];
    }

    public function testTheWorkerEndsWhenTheClocksChange(): void
    {
        $output = new class(OutputInterface::VERBOSITY_VERBOSE) extends BufferedOutput {
            protected function doWrite(string $message, bool $newline): void
            {
                parent::doWrite($message, $newline);
                // The offset changes after the first pass
                date_default_timezone_set('Asia/Tokyo');
            }
        };
        $command = new BackgroundRunsWorkCommand();
        $command->setContainer($this->getContainer());
        static::assertSame(0, $command->run(new ArrayInput(['--time' => '1', '--max-runtime' => '20', '--sleep' => '1', '--memory-limit' => '65536']), $output));
        static::assertStringContainsString('End: daylight saving time', $output->fetch());
    }

    private function assertClockOfPhp(PDO $connection): void
    {
        static::assertEqualsWithDelta(time(), strtotime($this->value($connection, 'SELECT NOW()')), 5);
    }

    /**
     * Connection of the shop to a server with this time zone.
     *
     * @param array<string, mixed> $options
     */
    private function connect(string $server, array $options = []): PDO
    {
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $command = \PHP_VERSION_ID >= 80400 ? \Pdo\Mysql::ATTR_INIT_COMMAND : PDO::MYSQL_ATTR_INIT_COMMAND;

        return Db::createPDO(array_replace($config, ['pdoOptions' => [$command => "SET time_zone = '" . $server . "'"]], $options));
    }

    /**
     * The shared connection of the shop behaves as on a server with this time zone.
     */
    private function shopOn(string $server): void
    {
        $this->connection->executeStatement('SET time_zone = ?', [$this->zoneOf($this->connect($server))]);
    }

    private function shopOnAnotherDay(): void
    {
        $server = (int) date('G') < 13 ? '-12:00' : '+13:00';
        static::assertNotSame(date('Y-m-d'), (new DateTimeImmutable('now', new DateTimeZone($server)))->format('Y-m-d'));
        $this->shopOn($server);
    }

    private function zoneOf(PDO $connection): string
    {
        return $this->value($connection, 'SELECT @@session.time_zone');
    }

    private function value(PDO $connection, string $sql): string
    {
        $statement = $connection->query($sql);
        static::assertNotFalse($statement);

        return (string) $statement->fetchColumn();
    }

    private function createInvoice(): void
    {
        $this->connection->executeStatement('DELETE FROM s_order_documents WHERE orderID = ?', [self::ORDER_ID]);
        Shopware_Components_Document::initDocument(self::ORDER_ID, self::INVOICE, ['netto' => false, 'date' => '01.02.2020', '_renderer' => 'pdf', '_preview' => false])->render();
        $this->file = DocumentLock::pdf((string) $this->connection->fetchOne('SELECT hash FROM s_order_documents WHERE orderID = ?', [self::ORDER_ID]));
    }
}
