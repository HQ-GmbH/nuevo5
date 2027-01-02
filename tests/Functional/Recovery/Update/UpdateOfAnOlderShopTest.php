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
        $this->filesystem->dumpFile($this->shop . '/config.php', '<?php return ' . var_export(['db' => $this->getContainer()->getParameter('shopware.db')], true) . ';');
        $this->filesystem->chmod($this->shop . '/config.php', 0600);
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
        $process = new Process([\PHP_BINARY, '-d', 'display_errors=1', $this->shop . '/recovery/update/index.php', '--no-interaction']);
        $process->run();
        static::assertStringContainsString('New shop, class from ' . $this->shop . $source . self::ZONE . "\n", $process->getOutput() . $process->getErrorOutput());
        static::assertSame(0, $process->getExitCode());
    }
}
