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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Install\Service\ConfigPermissions;
use Shopware\Recovery\Install\Service\ConfigWriter;
use Shopware\Recovery\Install\Struct\DatabaseConnectionInformation;
use Shopware\Recovery\Update\Utils;

/**
 * Rights of the config.php written by the installer
 */
class ConfigPermissionsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nuevo5-config-permissions-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/var/cache', 0755, true);
        chmod($this->root . '/var/cache', 0755);
        file_put_contents($this->root . '/shopware.php', '');
    }

    protected function tearDown(): void
    {
        Utils::cleanPath($this->root);
    }

    /**
     * @return iterable<string, array{bool, int, int, int}> console, rights of the cache directory, rights before and after
     */
    public static function cases(): iterable
    {
        yield 'browser' => [false, 0755, 0644, 0640];
        yield 'browser, stricter already' => [false, 0755, 0600, 0600];
        yield 'browser, group writes' => [false, 0755, 0666, 0640];
        yield 'console, one user: the owner may change later' => [true, 0755, 0644, 0644];
        yield 'console, everybody writes' => [true, 0777, 0644, 0644];
        yield 'console, stricter already' => [true, 0755, 0600, 0600];
    }

    #[DataProvider('cases')]
    public function testRights(bool $isConsole, int $directory, int $before, int $after): void
    {
        chmod($this->root . '/var/cache', $directory);
        $file = $this->root . '/config.php';
        file_put_contents($file, '<?php return [];');
        chmod($file, $before);

        (new ConfigPermissions($this->root, $isConsole))->restrict($file);

        clearstatcache();
        static::assertSame(decoct($after), decoct(fileperms($file) & 0777));
    }

    /**
     * User 0 is root, 1000 the user on the console, 33 the one of the web server. Its main group has the same number.
     *
     * @return iterable<string, array{bool, int, array{int, int}, int, list<array{int, int, int}>}> proven, user on the console, owner and group of config.php, owner of the shop, owner, group and rights of the directories
     */
    public static function owners(): iterable
    {
        yield 'root, files of root' => [false, 0, [0, 0], 0, [[0, 0, 0755]]];
        yield 'root, directories of the web server' => [false, 0, [0, 0], 0, [[33, 33, 0755]]];
        yield 'one user for all, or handed over later' => [false, 1000, [1000, 1000], 1000, [[1000, 1000, 0755], [1000, 1000, 0755]]];
        yield 'one user for all, own group writes' => [false, 1000, [1000, 1000], 1000, [[1000, 1000, 0775]]];
        yield 'only a part is handed over' => [false, 1000, [1000, 33], 1000, [[33, 33, 0755], [1000, 1000, 0755]]];
        yield 'handed over, config.php has another group' => [false, 1000, [1000, 1000], 1000, [[33, 33, 0755]]];
        yield 'handed over, config.php has the group' => [true, 1000, [1000, 33], 1000, [[33, 33, 0755], [33, 33, 0755]]];
        yield 'handed over to an unknown user' => [true, 1000, [1000, 1001], 1000, [[1001, 1001, 0755]]];
        yield 'all files of another unknown user' => [false, 1000, [1000, 1001], 1001, [[1001, 1001, 0755]]];
        yield 'group of the web server writes' => [true, 1000, [1000, 33], 1000, [[1000, 33, 02775], [1000, 33, 0770]]];
        yield 'group of the web server only reads' => [false, 1000, [1000, 33], 1000, [[1000, 33, 0750]]];
        yield 'group without the web server writes' => [false, 1000, [1000, 100], 1000, [[1000, 100, 0775]]];
        yield 'everybody writes' => [false, 1000, [1000, 33], 1000, [[33, 33, 0777]]];
        yield 'no directories' => [false, 1000, [1000, 33], 1000, []];
    }

    /**
     * @param array{int, int}            $file
     * @param list<array{int, int, int}> $directories
     */
    #[DataProvider('owners')]
    public function testWebServerMustBeKnown(bool $expected, int $user, array $file, int $shopOwner, array $directories): void
    {
        static::assertSame($expected, ConfigPermissions::isProven(
            $user,
            ['owner' => $file[0], 'group' => $file[1]],
            $shopOwner,
            array_map(static fn (array $directory): array => ['owner' => $directory[0], 'group' => $directory[1], 'mode' => $directory[2]], $directories),
            [33],
            static fn (int $member, int $group): bool => $member === $group
        ));
    }

    public function testHintNamesTheCommand(): void
    {
        $file = $this->root . '/config.php';
        file_put_contents($file, '<?php return [];');
        chmod($file, 0644);
        $hint = implode("\n", (new ConfigPermissions($this->root, true))->hint($file));
        static::assertMatchesRegularExpression('/^  chgrp \S+ ' . preg_quote(escapeshellarg($file), '/') . ' && chmod 640 /m', $hint);
        static::assertSame(posix_geteuid() !== 0, str_contains($hint, "\n  chmod 640 "));
        static::assertSame([], (new ConfigPermissions($this->root, false))->hint($file));

        chmod($file, 0640);
        static::assertSame([], (new ConfigPermissions($this->root, true))->hint($file));
    }

    public function testMissingFile(): void
    {
        (new ConfigPermissions($this->root))->restrict($this->root . '/config.php');

        static::assertFileDoesNotExist($this->root . '/config.php');
    }

    public function testWrittenConfiguration(): void
    {
        $info = new DatabaseConnectionInformation();
        $info->username = 'shop';
        $info->password = 'pass\'word';
        $info->databaseName = 'shop';
        $info->hostname = 'localhost';
        $file = $this->root . '/config.php';
        $umask = umask(0022);
        try {
            (new ConfigWriter($file))->writeConfig($info);
        } finally {
            umask($umask);
        }

        clearstatcache();
        static::assertSame('644', decoct(fileperms($file) & 0777), 'one user on the console');
        static::assertSame("pass'word", (require $file)['db']['password']);
    }
}
