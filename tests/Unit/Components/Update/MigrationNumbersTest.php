<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Unit\Components\Update;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Numbers of new migrations (.github/scripts/check-migrations.sh), in a repository of its own.
 */
class MigrationNumbersTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    private string $directory;

    private string $tagDate = '2027-01-01T12:00:00Z';

    private Filesystem $files;

    protected function setUp(): void
    {
        $this->files = new Filesystem();
        $this->directory = (string) realpath(sys_get_temp_dir()) . '/n5-migrations-' . bin2hex(random_bytes(6));
        $this->files->mkdir($this->directory);
        $this->git('init', '-q');
        $this->commit(['_sql/migrations/999-old.php' => 'old', '_sql/migrations/1000-old.php' => 'old']);
        $this->tag('v5.7.20');
        $this->commit(['engine/Nuevo5/Components/Update/Nuevo5Version.php' => '', '_sql/migrations/3000-new.php' => 'new', '_sql/migrations/common/Helper.php' => 'new']);
    }

    protected function tearDown(): void
    {
        $this->files->remove($this->directory);
    }

    public function testNothingIsReleased(): void
    {
        $this->tag('before-the-beta');
        $this->commit(['_sql/migrations/2999-low.php' => 'low', '_sql/migrations/1000-old.php' => null]);
        static::assertStringContainsString('no version tag of nuevo5 yet', $this->check(0));
    }

    public function testNewMigrationsNeedAHigherNumber(): void
    {
        $this->tag('v1.0.0-beta.1');
        static::assertStringContainsString('release v1.0.0-beta.1, highest number 3000', $this->check(0));

        $this->commit(['_sql/migrations/3001-next.php' => 'next', '_sql/migrations/common/Helper.php' => 'changed']);
        $this->check(0);

        $this->commit(['_sql/migrations/3000-same.php' => 'same', '_sql/migrations/998-low.php' => 'low']);
        $output = $this->check(1);
        static::assertStringContainsString('3000-same.php::Shops with v1.0.0-beta.1 would skip this migration', $output);
        static::assertStringContainsString('998-low.php::', $output);
        static::assertStringNotContainsString('3001-next.php', $output);
    }

    public function testNamesWithUmlauts(): void
    {
        $this->commit(['_sql/migrations/3002-größte.php' => 'released']);
        $this->tag('1.0.0');
        $this->commit(['_sql/migrations/3001-größe.php' => 'low', '_sql/migrations/3002-größte.php' => 'changed']);
        $output = $this->check(1);
        static::assertStringContainsString('3001-größe.php::Shops with 1.0.0 would skip this migration: it needs a number above 3002', $output);
        static::assertStringContainsString('3002-größte.php::Released with 1.0.0', $output);
    }

    public function testEveryNumberExistsOnce(): void
    {
        $this->commit(['_sql/migrations/3001-one.php' => 'one', '_sql/migrations/3001-two.php' => 'two']);
        static::assertStringContainsString('Several migrations have the number 3001', $this->check(1));

        $this->tag('1.0.0');
        $this->commit(['_sql/migrations/3001-two.php' => null, '_sql/migrations/3002-größe.php' => 'one', '_sql/migrations/3002-other.php' => 'two']);
        static::assertStringContainsString('Several migrations have the number 3002', $this->check(1));
    }

    public function testReleasedMigrationsStay(): void
    {
        $this->tag('nuevo5-1.0.0');
        $this->commit(['_sql/migrations/3000-new.php' => null, '_sql/migrations/3001-new.php' => 'new', '_sql/migrations/1000-old.php' => 'changed']);
        $output = $this->check(1);
        static::assertStringContainsString('3000-new.php::Released with nuevo5-1.0.0', $output);
        static::assertStringContainsString('1000-old.php::Released with nuevo5-1.0.0', $output);
        static::assertStringNotContainsString('3001-new.php', $output);
    }

    public function testTheLatestReleaseCounts(): void
    {
        $this->tag('1.0.0-beta.1');
        $this->commit(['_sql/migrations/3005-next.php' => 'next']);
        $this->tag('1.0.0-beta.2', '2027-01-20T12:00:00Z');
        $this->commit(['_sql/migrations/3004-late.php' => 'late']);
        static::assertStringContainsString('it needs a number above 3005', $this->check(1));
    }

    public function testReleasesOfOtherBranchesDoNotCount(): void
    {
        $this->git('checkout', '-q', '-b', 'other');
        $this->commit(['_sql/migrations/3009-other.php' => 'other']);
        $this->tag('1.0.0');
        $this->git('checkout', '-q', '-');
        static::assertStringContainsString('no version tag of nuevo5 yet', $this->check(0));
    }

    public function testAnIncompleteHistoryIsNoProof(): void
    {
        $this->git('clone', '-q', '--depth=1', 'file://' . $this->directory, $this->directory . '/shallow');
        static::assertStringContainsString('fetch-depth: 0', $this->check(1, '/shallow'));
    }

    /**
     * @param array<string, string|null> $files null deletes the file
     */
    private function commit(array $files): void
    {
        foreach ($files as $file => $content) {
            if ($content === null) {
                $this->files->remove($this->directory . '/' . $file);
            } else {
                $this->files->dumpFile($this->directory . '/' . $file, $content);
            }
        }
        $this->git('add', '-A');
        $this->git('commit', '-q', '-m', 'Test');
    }

    private function tag(string $name, string $date = '2027-01-10T12:00:00Z'): void
    {
        $this->tagDate = $date;
        $this->git('-c', 'tag.gpgsign=false', 'tag', '-a', '-m', 'Test', $name);
    }

    private function git(string ...$arguments): void
    {
        (new Process(['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false', ...array_values($arguments)], $this->directory, ['GIT_COMMITTER_DATE' => $this->tagDate]))->mustRun();
    }

    private function check(int $exitCode, string $directory = ''): string
    {
        $process = new Process(['bash', (string) realpath(self::ROOT . '/.github/scripts/check-migrations.sh')], $this->directory . $directory);
        $process->run();
        $output = $process->getOutput() . $process->getErrorOutput();
        static::assertSame($exitCode, $process->getExitCode(), $output);

        return $output;
    }
}
