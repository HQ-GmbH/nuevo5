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

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Commands\SnippetsFindMissingCommand;
use Shopware\Commands\SnippetsToIniCommand;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Snippet\DatabaseHandler;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A namespace that cannot be a file does not stop the others, and the umask decides about the rights of the directories.
 */
class SnippetsExportCommandsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    /**
     * Below the directory of the shop
     */
    private string $target;

    private string $directory;

    private int $umask;

    protected function setUp(): void
    {
        $this->umask = umask(0022);
        $this->target = 'var/cache/n5-snippets-' . bin2hex(random_bytes(8));
        $this->directory = Shopware()->DocPath() . $this->target;
        $connection = $this->getContainer()->get(Connection::class);
        foreach (['../n5marker', 'n5marker/inside'] as $namespace) {
            $connection->insert('s_core_snippets', ['namespace' => $namespace, 'name' => 'n5marker', 'shopID' => 1, 'localeID' => 1, 'value' => 'marker', 'dirty' => 0, 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        }
    }

    protected function tearDown(): void
    {
        umask($this->umask);
        (new Filesystem())->remove($this->directory);
    }

    public function testExport(): void
    {
        $tester = new CommandTester($this->getContainer()->get(SnippetsToIniCommand::class));

        static::assertSame(0, $tester->execute(['locale' => 'de_DE', '--target' => $this->target]));
        $this->assertExported($tester->getDisplay());
        static::assertSame(0755, fileperms($this->directory) & 0777);
    }

    public function testExportKeepsTheRightsOfTheDirectory(): void
    {
        mkdir($this->directory, 0555);
        if (is_writable($this->directory)) {
            static::markTestSkipped('This user may write everywhere.');
        }
        $tester = new CommandTester($this->getContainer()->get(SnippetsToIniCommand::class));

        static::assertSame(1, $tester->execute(['locale' => 'de_DE', '--target' => $this->target]));
        static::assertStringContainsString('is not writable', $tester->getDisplay());
        static::assertSame(0555, fileperms($this->directory) & 0777);
        static::assertSame(['.', '..'], scandir($this->directory));
    }

    public function testMissingSnippets(): void
    {
        $tester = new CommandTester($this->getContainer()->get(SnippetsFindMissingCommand::class));

        static::assertSame(0, $tester->execute(['locale' => 'en_GB', '--target' => $this->directory, '--fallback' => 'de_DE']));
        $this->assertExported($tester->getDisplay());
        static::assertSame(1, preg_match('/(\d+) namespaces written/', $tester->getDisplay(), $match));
        static::assertGreaterThanOrEqual(1, (int) $match[1]);
    }

    public function testDirectoriesWithoutTheRightToWriteAreNamed(): void
    {
        mkdir($this->directory . '/n5marker', 0755, true);
        chmod($this->directory . '/n5marker', 0555);
        if (is_writable($this->directory . '/n5marker')) {
            static::markTestSkipped('This user may write everywhere.');
        }
        $toIni = new CommandTester($this->getContainer()->get(SnippetsToIniCommand::class));
        $missing = new CommandTester($this->getContainer()->get(SnippetsFindMissingCommand::class));

        static::assertSame(1, $toIni->execute(['locale' => 'de_DE', '--target' => $this->target]));
        static::assertSame(1, $missing->execute(['locale' => 'en_GB', '--target' => $this->directory, '--fallback' => 'de_DE']));

        foreach ([$toIni, $missing] as $tester) {
            static::assertMatchesRegularExpression('~The directory \S+/n5marker is not writable~', $tester->getDisplay());
        }
        static::assertSame(['.', '..'], scandir($this->directory . '/n5marker'));
    }

    public function testOnlyWrittenNamespacesAreCounted(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        foreach (['', 'n5marker/'] as $namespace) {
            $connection->insert('s_core_snippets', ['namespace' => $namespace, 'name' => 'n5marker', 'shopID' => 1, 'localeID' => 1, 'value' => 'marker', 'dirty' => 0, 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        }
        mkdir($this->directory, 0555);
        if (is_writable($this->directory)) {
            static::markTestSkipped('This user may write everywhere.');
        }
        $tester = new CommandTester($this->getContainer()->get(SnippetsFindMissingCommand::class));

        static::assertSame(1, $tester->execute(['locale' => 'en_GB', '--target' => $this->directory, '--fallback' => 'de_DE']));
        static::assertMatchesRegularExpression('/^0 namespaces written/m', $tester->getDisplay());
        static::assertSame(['.', '..'], scandir($this->directory));
    }

    public function testExportNamesAMissingDirectory(): void
    {
        $output = new BufferedOutput();
        $handler = new DatabaseHandler($this->getContainer()->get(ModelManager::class), $this->getContainer()->get('db'), rtrim(Shopware()->DocPath(), '/'));
        $handler->setOutput($output);

        static::assertFalse($handler->dumpFromDatabase($this->target, 'de_DE'));
        static::assertStringContainsString('does not exist, nothing was written', $output->fetch());
    }

    private function assertExported(string $display): void
    {
        static::assertStringContainsString('Skipped the namespace "../n5marker"', $display);
        static::assertStringContainsString('marker', (string) file_get_contents($this->directory . '/n5marker/inside.ini'));
        static::assertFileDoesNotExist(\dirname($this->directory) . '/n5marker.ini');
    }
}
