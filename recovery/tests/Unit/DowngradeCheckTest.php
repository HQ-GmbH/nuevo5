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
use Shopware\Components\Migrations\Manager;
use Shopware\Recovery\Update\DowngradeCheck;

class DowngradeCheckTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-downgrade-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    /**
     * @param list<string> $files
     */
    #[DataProvider('versions')]
    public function testOnlyAnOlderPackageIsRefused(int $database, array $files, bool $isRefused): void
    {
        foreach ($files as $file) {
            touch($this->directory . '/' . $file);
        }
        $manager = static::createStub(Manager::class);
        $manager->method('getCurrentVersion')->willReturn($database);

        $error = (new DowngradeCheck($manager, $this->directory))->getError('%1$s > %2$s');

        static::assertSame($isRefused ? $database . ' > 3100' : null, $error);
    }

    /**
     * @return iterable<string, array{int, list<string>, bool}>
     */
    public static function versions(): iterable
    {
        $files = ['999-first.php', '3100-last.php', 'readme.php'];
        yield 'update' => [1729, $files, false];
        yield 'same version, after an abort' => [3100, $files, false];
        yield 'older package' => [3101, $files, true];
        yield 'package without migrations' => [3101, [], false];
    }
}
