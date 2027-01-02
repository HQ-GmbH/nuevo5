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

namespace Shopware\Tests\Functional\Recovery\Update;

use Nuevo5\Components\Dbal\SessionTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Kernel;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * The backend copies recovery/ of the package into the shop and starts the updater: everything else there is still of
 * the older version. Runs the updater in the console until it would start the new shop; no table is changed.
 */
class UpdateOfAnOlderShopTest extends TestCase
{
    use ContainerTrait;

    private const ROOT = __DIR__ . '/../../../..';
    private const ZONE = '/engine/Nuevo5/Components/Dbal/SessionTimeZone.php';
    private const MIGRATIONS = '/engine/Shopware/Components/Migrations/Manager.php';
    private const PACKAGE = '/files/update/files';
    private const OLDER = [
        self::ZONE => '<?php namespace Nuevo5\Components\Dbal; class SessionTimeZone {}',
        self::MIGRATIONS => '<?php namespace Shopware\Components\Migrations; class Manager {}',
    ];

    private Filesystem $filesystem;

    private string $shop;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/nuevo5-older-shop-' . bin2hex(random_bytes(6));
        foreach (['Backend', 'Core', 'Frontend'] as $plugins) {
            $this->filesystem->mkdir($directory . '/engine/Shopware/Plugins/Default/' . $plugins);
        }
        $this->shop = (string) realpath($directory);
        $this->configure([]);
        foreach (['/recovery/common/autoload.php', '/recovery/update/index.php'] as $file) {
            $this->filesystem->copy(self::ROOT . $file, $this->shop . $file);
        }
        $this->filesystem->symlink((string) realpath(self::ROOT . '/recovery/common/vendor'), $this->shop . '/recovery/common/vendor');
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->shop);
    }

    /**
     * @param array<string, string> $old    files of the shop
     * @param list<string>          $moved  new files that are in the shop already
     * @param string                $source directory from which the updater takes the class
     */
    #[DataProvider('shops')]
    public function testTheUpdaterUsesTheNewClasses(array $old, array $moved, string $source): void
    {
        foreach ($old as $file => $content) {
            $this->filesystem->dumpFile($this->shop . $file, $content);
        }
        $this->newFiles($this->shop . self::PACKAGE, $moved);
        $this->filesystem->dumpFile($this->shop . '/files/update/update-assets/version', '1.0.0');

        $this->runUpdater($source);
        static::assertFileDoesNotExist($this->shop . self::PACKAGE . self::ZONE);
        static::assertFileEquals(self::ROOT . self::ZONE, $this->shop . self::ZONE);
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>, string}>
     */
    public static function shops(): iterable
    {
        yield 'without the class' => [[self::MIGRATIONS => self::OLDER[self::MIGRATIONS]], [], self::PACKAGE];
        yield 'with an older class' => [self::OLDER, [], self::PACKAGE];
        yield 'interrupted after the class was replaced' => [[], [self::ZONE], ''];
        yield 'interrupted before the class was replaced' => [[], [self::MIGRATIONS], self::PACKAGE];
    }

    public function testAManualUpdateDoesNotUseWhatIsLeftOfAnotherOne(): void
    {
        $this->newFiles($this->shop, []);
        $this->filesystem->dumpFile($this->shop . '/update-assets/version', '1.0.0');
        foreach (self::OLDER as $file => $content) {
            $this->filesystem->dumpFile($this->shop . self::PACKAGE . $file, $content);
        }

        $this->runUpdater('');
    }

    /**
     * From its start until the shop starts, the updater has the time zone of the shop, as has its database connection.
     *
     * @param array<string, mixed> $db
     * @param array<string, mixed> $phpSettings
     */
    #[DataProvider('configurations')]
    public function testTheUpdaterHasTheTimeZoneOfTheShop(array $db, array $phpSettings, string $php, string $before = '', ?string $database = null): void
    {
        $this->newFiles($this->shop, []);
        $this->filesystem->dumpFile($this->shop . '/update-assets/version', '1.0.0');
        $this->configure(['db' => $db, 'phpsettings' => $phpSettings], $before);
        $this->filesystem->dumpFile($this->shop . '/autoload.php', '<?php
            $config = Shopware\Recovery\Update\Utils::getConfig(SW_PATH);
            $zones = static fn (PDO $connection): array => [
                date_default_timezone_get(),
                ...$connection->query("SELECT @@session.time_zone, ABS(TIMESTAMPDIFF(SECOND, NOW(), \'" . date("Y-m-d H:i:s") . "\')) < 5")->fetch(PDO::FETCH_NUM),
            ];
            $updater = $zones($me->get("db"));
            ini_set("date.timezone", "America/New_York");
            require ' . var_export(realpath(self::ROOT . '/autoload.php'), true) . ';
            $kernel = (new ReflectionClass(' . Kernel::class . '::class))->newInstanceWithoutConstructor();
            @$kernel->setPhpSettings(array_replace_recursive(["date.timezone" => "Europe/Berlin"], $config["phpsettings"]));
            exit("\nZones: " . json_encode([$updater, $zones(' . Db::class . '::createPDO($config["db"]))]) . "\n");');

        $output = $this->execute();
        static::assertSame(1, preg_match('/^Zones: (.+)$/m', $output, $match), $output);
        [$updater, $shop] = json_decode($match[1], true, 512, \JSON_THROW_ON_ERROR);
        static::assertEquals($shop, $updater);
        static::assertSame($php, $updater[0]);
        if ($database === null) {
            static::assertEquals(1, $updater[2], 'the database has the time of PHP');
        } else {
            static::assertSame($database, $updater[1]);
        }
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string, 3?: string, 4?: string}> sections "db" and "phpsettings", zone of PHP, code in config.php, zone of the database
     */
    public static function configurations(): iterable
    {
        yield 'nothing' => [[], [], 'Europe/Berlin'];
        yield 'zone of PHP' => [[], ['date.timezone' => 'Pacific/Pago_Pago'], 'Pacific/Pago_Pago'];
        yield 'zone of PHP, nested' => [[], ['date' => ['timezone' => 'Asia/Tokyo']], 'Asia/Tokyo'];
        yield 'zone of PHP, both spellings' => [[], ['date' => ['timezone' => 'Asia/Tokyo'], 'date.timezone' => 'Pacific/Pago_Pago'], 'Asia/Tokyo'];
        yield 'empty zone: php.ini' => [[], ['date.timezone' => null], 'America/New_York'];
        yield 'unknown zone: php.ini' => [[], ['date.timezone' => 'Nowhere/City'], 'America/New_York'];
        yield 'function in config.php' => [[], ['date.timezone' => 'Asia/Tokyo'], 'Pacific/Pago_Pago', "date_default_timezone_set('Pacific/Pago_Pago');"];
        yield 'zone of the database' => [['timezone' => '-09:30'], ['date.timezone' => 'Asia/Tokyo'], 'Asia/Tokyo', '', '-09:30'];
        yield 'session' => [['session' => ['time_zone' => '+03:00']], ['date.timezone' => 'Asia/Tokyo'], 'Asia/Tokyo', '', '+03:00'];
        yield 'session and zone of the database' => [['session' => ['time_zone' => '+03:00'], 'timezone' => '-09:30'], [], 'Europe/Berlin', '', '+03:00'];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function configure(array $config, string $before = ''): void
    {
        $config = array_replace_recursive(['db' => $this->getContainer()->getParameter('shopware.db')], $config);
        $this->filesystem->dumpFile($this->shop . '/config.php', '<?php ' . $before . ' return ' . var_export($config, true) . ';');
        $this->filesystem->chmod($this->shop . '/config.php', 0600);
    }

    /**
     * @param list<string> $moved
     */
    private function newFiles(string $directory, array $moved): void
    {
        foreach ([self::ZONE, self::MIGRATIONS, '/engine/Shopware/Components/Migrations/AbstractMigration.php', '/engine/Shopware/Components/Check/Data/System.xml'] as $file) {
            $this->filesystem->copy(self::ROOT . $file, (\in_array($file, $moved, true) ? $this->shop : $directory) . $file);
        }
        // Here the updater starts the new shop
        $this->filesystem->dumpFile($directory . '/autoload.php', '<?php echo "New shop, class from ", (new ReflectionClass(' . SessionTimeZone::class . '::class))->getFileName(), "\n"; exit(0);');
    }

    private function runUpdater(string $source): void
    {
        static::assertStringContainsString('New shop, class from ' . $this->shop . $source . self::ZONE . "\n", $this->execute());
    }

    private function execute(): string
    {
        $process = new Process([\PHP_BINARY, '-d', 'display_errors=1', '-d', 'date.timezone=America/New_York', $this->shop . '/recovery/update/index.php', '--no-interaction']);
        $process->run();
        $output = $process->getOutput() . $process->getErrorOutput();
        static::assertSame(0, $process->getExitCode(), $output);

        return $output;
    }
}
