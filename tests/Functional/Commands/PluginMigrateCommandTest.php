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

namespace Shopware\Tests\Functional\Commands;

use FilesystemIterator;
use Nuevo5\Commands\AbstractPluginMigrationCommand;
use Nuevo5\Commands\PluginMigrateApplyCommand;
use Nuevo5\Commands\PluginMigrateCheckCommand;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Unit\PluginMigration\FixturePlugin;
use SplFileInfo;
use Symfony\Component\Console\Tester\CommandTester;
use ZipArchive;

/**
 * Console commands nuevo5:plugin:migrate:check and nuevo5:plugin:migrate:apply.
 */
class PluginMigrateCommandTest extends TestCase
{
    use ContainerTrait;

    /**
     * @var list<string>
     */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            FixturePlugin::remove($directory);
        }
    }

    public function testCheckOfOpenSourcePlugin(): void
    {
        $tester = new CommandTester($this->getContainer()->get(PluginMigrateCheckCommand::class));

        $exitCode = $tester->execute(['source' => $this->materialize('N5FixtureClean') . '/N5FixtureClean']);

        static::assertSame(AbstractPluginMigrationCommand::EXIT_OK, $exitCode);
        static::assertStringContainsString('Plugin: N5FixtureClean', $tester->getDisplay());
        static::assertStringContainsString('Ergebnis: geht', $tester->getDisplay());
    }

    public function testCheckWithoutVendorConsentShowsRequestTemplate(): void
    {
        $tester = new CommandTester($this->getContainer()->get(PluginMigrateCheckCommand::class));
        $source = $this->materialize('N5FixtureLegacy');

        static::assertSame(AbstractPluginMigrationCommand::EXIT_NOT_POSSIBLE, $tester->execute(['source' => $source]));
        static::assertStringContainsString('keine erkannte Open-Source-Lizenz', $tester->getDisplay());
        static::assertStringContainsString('Zustimmung zur Anpassung des Plugins', $tester->getDisplay());
        static::assertStringNotContainsString('Zeile', $tester->getDisplay());

        static::assertSame(AbstractPluginMigrationCommand::EXIT_NOT_POSSIBLE, $tester->execute(['source' => $source, '--json' => true]));
        $json = json_decode($tester->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($json);
        static::assertTrue($json['consentRequired']);
    }

    public function testCheckOfZipFileWithConsentAsJson(): void
    {
        $tester = new CommandTester($this->getContainer()->get(PluginMigrateCheckCommand::class));
        $before = $this->workDirectoryEntries();

        $exitCode = $tester->execute(['source' => $this->zip('N5FixtureLegacy'), '--vendor-consent' => true, '--json' => true]);

        static::assertSame(AbstractPluginMigrationCommand::EXIT_BLOCKED, $exitCode);
        $json = json_decode($tester->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($json);
        static::assertSame('N5FixtureLegacy', $json['plugin']['name']);
        static::assertSame('blocked', $json['outcome']);
        static::assertSame($before, $this->workDirectoryEntries(), 'The work directory must be removed.');
    }

    public function testCheckRejectsUnsafeZipFile(): void
    {
        $directory = FixturePlugin::createTemporaryDirectory();
        $this->directories[] = $directory;
        $zip = new ZipArchive();
        $zip->open($directory . '/unsafe.zip', ZipArchive::CREATE);
        $zip->addFromString('../escaped.php', '<?php');
        $zip->close();
        $tester = new CommandTester($this->getContainer()->get(PluginMigrateCheckCommand::class));

        static::assertSame(AbstractPluginMigrationCommand::EXIT_NOT_POSSIBLE, $tester->execute(['source' => $directory . '/unsafe.zip']));
        static::assertStringContainsString('Unzulässiger Pfad', $tester->getDisplay());
    }

    public function testApplyPreviewAndOutput(): void
    {
        $source = $this->materialize('N5FixtureLegacy');
        $original = (string) file_get_contents($source . '/N5FixtureLegacy/Components/ZendUsage.php');
        $tester = new CommandTester($this->getContainer()->get(PluginMigrateApplyCommand::class));

        $tester->execute(['source' => $source, '--vendor-consent' => true]);
        static::assertStringContainsString('+++ b/Components/ZendUsage.php', $tester->getDisplay());
        static::assertStringContainsString("new \\Zend_Db_Expr('RAND()')", $tester->getDisplay());
        static::assertStringContainsString('Vorschau:', $tester->getDisplay());

        $output = FixturePlugin::createTemporaryDirectory();
        $this->directories[] = $output;
        $exitCode = $tester->execute(['source' => $source, '--vendor-consent' => true, '--output' => $output . '/adapted']);

        static::assertSame(AbstractPluginMigrationCommand::EXIT_BLOCKED, $exitCode);
        static::assertStringContainsString('angepasste Kopie', $tester->getDisplay());
        static::assertStringContainsString('Nicht automatisch angepasst:', $tester->getDisplay());
        static::assertSame($original, file_get_contents($source . '/N5FixtureLegacy/Components/ZendUsage.php'));
        static::assertStringContainsString("new \\Zend_Db_Expr('RAND()')", (string) file_get_contents($output . '/adapted/N5FixtureLegacy/Components/ZendUsage.php'));

        static::assertSame(AbstractPluginMigrationCommand::EXIT_NOT_POSSIBLE, $tester->execute(['source' => $source, '--vendor-consent' => true, '--output' => $output . '/adapted']));
    }

    private function materialize(string $name): string
    {
        $directory = FixturePlugin::materialize($name);
        $this->directories[] = $directory;

        return $directory;
    }

    private function zip(string $name): string
    {
        $directory = $this->materialize($name);
        $file = $directory . '/' . $name . '.zip';
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE);
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory . '/' . $name, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $path) {
            if ($path instanceof SplFileInfo && $path->isFile()) {
                $zip->addFile($path->getPathname(), substr($path->getPathname(), \strlen($directory) + 1));
            }
        }
        $zip->close();

        return $file;
    }

    /**
     * @return list<string>
     */
    private function workDirectoryEntries(): array
    {
        $directory = $this->getContainer()->getParameter('kernel.project_dir') . '/' . AbstractPluginMigrationCommand::WORK_DIRECTORY;

        return is_dir($directory) ? array_values(array_diff((array) scandir($directory), ['.', '..'])) : [];
    }
}
