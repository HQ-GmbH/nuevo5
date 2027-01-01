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

use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Update\AccessCodeFile;
use Shopware\Recovery\Update\AccessGuard;
use Shopware\Recovery\Update\CleanupFilesFinder;
use Shopware\Recovery\Update\Utils;

class AccessGuardTest extends TestCase
{
    public function testOnlyACodeOpensTheUpdater(): void
    {
        $guard = new AccessGuard(['accessHash' => hash('sha256', 'code')], 'ABCD-EFGH-JKLM');
        static::assertTrue($guard->isAllowed('code'));
        static::assertTrue($guard->isAllowed('ABCD-EFGH-JKLM'));
        foreach (['', 'Code', null, ['code'], hash('sha256', 'code'), 'ABCD-EFGH-JKLX'] as $code) {
            static::assertFalse($guard->isAllowed($code));
        }
        foreach (['', 5, [], null] as $damaged) {
            static::assertFalse((new AccessGuard(['accessHash' => $damaged]))->isAllowed('code'));
        }
    }

    public function testWithoutACodeOnlyTheConsoleRemains(): void
    {
        $guard = new AccessGuard(['locale' => 'de_DE', 'version' => '1.2.0']);
        static::assertFalse($guard->isAllowed(null));
        static::assertFalse($guard->isAllowed(''));
        static::assertFalse((new AccessGuard([], ''))->isAllowed(''));
    }

    public function testCreatesTheCodeOnce(): void
    {
        $directory = sys_get_temp_dir() . '/nuevo5-access-' . bin2hex(random_bytes(6));
        $file = new AccessCodeFile($directory);
        static::assertNull($file->code(), 'no directory, no code');
        mkdir($directory);
        try {
            $code = $file->code();
            static::assertMatchesRegularExpression('/^[A-Z2-9]{4}(-[A-Z2-9]{4}){3}$/D', (string) $code);
            static::assertSame($code, (new AccessCodeFile($directory))->code());
            static::assertSame([AccessCodeFile::NAME], array_values(array_diff((array) scandir($directory), ['.', '..'])));
            // Opened in the browser, the file shows nothing
            static::assertStringStartsWith('<?php exit; ?>', (string) file_get_contents($file->path()));

            file_put_contents($file->path(), "<?php exit; ?>\r\ncode: my-own-code-1\r\n");
            static::assertSame('my-own-code-1', $file->code());
            $examples = array_map(
                static fn (string $language): string => AccessCodeFile::content((require __DIR__ . '/../../update/data/lang/' . $language . '.php')['access_example']),
                ['de', 'en', 'nl']
            );
            foreach (["<?php exit; ?>\nCode: short\n", "<?php exit; ?>\n", '', ...$examples] as $unusable) {
                file_put_contents($file->path(), $unusable);
                static::assertNull($file->code());
            }
            $file->delete();
            static::assertFileDoesNotExist($file->path());
            static::assertNotSame($code, $file->code());
        } finally {
            $file->delete();
            rmdir($directory);
        }
    }

    public function testLeadsBackToAPageOfTheShopOnly(): void
    {
        static::assertSame('admin/software-updates', AccessGuard::returnPath(['returnPath' => 'admin/software-updates']));
        foreach ([null, '', '/admin', '//example.org', 'https://example.org', '../x', "admin\n", 'admin?x=1'] as $path) {
            static::assertNull(AccessGuard::returnPath(['returnPath' => $path]));
        }
    }

    public function testTheListOfDeletedFilesNeverLeavesTheShop(): void
    {
        $root = sys_get_temp_dir() . '/nuevo5_cleanup_' . bin2hex(random_bytes(6));
        mkdir($root . '/shop/engine', 0777, true);
        file_put_contents($root . '/shop/engine/Old.php', '');
        file_put_contents($root . '/outside.php', '');
        file_put_contents($root . '/cleanup.txt', "engine/Old.php\n\n.\n..\n../outside.php\nengine/../../outside.php\n/engine\nengine/\nmissing.php\n");
        try {
            static::assertSame([$root . '/shop/engine/Old.php', $root . '/shop/engine/'], (new CleanupFilesFinder($root . '/shop', $root))->getCleanupFiles());
        } finally {
            foreach (['/shop/engine/Old.php', '/outside.php', '/cleanup.txt'] as $file) {
                unlink($root . $file);
            }
            rmdir($root . '/shop/engine');
            rmdir($root . '/shop');
            rmdir($root);
        }
    }

    public function testAFolderAndTheFilesInItCanBothBeOnTheListOfDeletedFiles(): void
    {
        $root = sys_get_temp_dir() . '/nuevo5_cleanup_' . bin2hex(random_bytes(6));
        mkdir($root . '/shop/engine/Old', 0777, true);
        file_put_contents($root . '/shop/engine/Old/File.php', '');
        file_put_contents($root . '/shop/engine/Kept.php', '');
        file_put_contents($root . '/cleanup.txt', "engine/Old\nengine/Old/File.php\n");
        try {
            $files = (new CleanupFilesFinder($root . '/shop', $root))->getCleanupFiles();
            static::assertCount(2, $files);
            foreach ($files as $file) {
                static::assertSame([], Utils::cleanPath($file));
            }
            static::assertDirectoryDoesNotExist($root . '/shop/engine/Old');
            static::assertFileExists($root . '/shop/engine/Kept.php');
        } finally {
            Utils::cleanPath($root);
        }
    }
}
