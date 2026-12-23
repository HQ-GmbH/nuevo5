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
use Shopware\Recovery\Update\AccessGuard;
use Shopware\Recovery\Update\CleanupFilesFinder;

class AccessGuardTest extends TestCase
{
    public function testOnlyTheCodeOfTheBackendOpensTheUpdater(): void
    {
        $guard = new AccessGuard(['accessHash' => hash('sha256', 'code')]);
        static::assertTrue($guard->isActive());
        static::assertTrue($guard->isAllowed('code'));
        foreach (['', 'Code', null, ['code'], hash('sha256', 'code')] as $code) {
            static::assertFalse($guard->isAllowed($code));
        }
        foreach (['', 5, []] as $damaged) {
            static::assertTrue((new AccessGuard(['accessHash' => $damaged]))->isActive());
            static::assertFalse((new AccessGuard(['accessHash' => $damaged]))->isAllowed('code'));
        }
    }

    public function testUpdatesByHandNeedNoCode(): void
    {
        $guard = new AccessGuard(['locale' => 'de_DE', 'version' => '1.2.0']);
        static::assertFalse($guard->isActive());
        static::assertTrue($guard->isAllowed(null));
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
}
