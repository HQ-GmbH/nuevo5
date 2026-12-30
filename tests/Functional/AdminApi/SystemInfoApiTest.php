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

namespace Shopware\Tests\Functional\AdminApi;

use Nuevo5\AdminApi\SystemInfo\FileIntegrity;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * State of the server through the Admin API; the answers hold no environment variables and no paths of the server.
 */
class SystemInfoApiTest extends TestCase
{
    use AdminApiBehaviour;

    public function testRequirements(): void
    {
        $this->signIn();
        $answer = $this->requestJson(200, 'GET', '/v1/system/requirements');
        $checks = array_column($answer['checks'], null, 'name');
        static::assertSame('ok', $checks['php']['status']);
        static::assertSame('8.5', $checks['php']['maxVersion']);
        static::assertArrayNotHasKey('mod_rewrite', $checks);
        static::assertSame(\count($answer['checks']), array_sum($answer['summary']));
        static::assertSame(date_default_timezone_get(), $answer['time']['phpZone']);
    }

    public function testPathsVersionsAndOptimizers(): void
    {
        $this->signIn();
        $paths = array_column($this->requestJson(200, 'GET', '/v1/system/paths')['data'], null, 'name');
        static::assertSame([true, true], [$paths['var/log/']['exists'], $paths['var/log/']['writable']]);

        $versions = $this->requestJson(200, 'GET', '/v1/system/versions');
        static::assertSame(PHP_VERSION, $versions['php']);
        static::assertNull($versions['revision']);
        static::assertNull($versions['version']);
        static::assertContains('CronBirthday', array_column($versions['plugins'], 'name'));

        static::assertNotEmpty($this->requestJson(200, 'GET', '/v1/system/optimizers')['data']);
        static::assertIsBool($this->requestJson(200, 'GET', '/v1/system/integrity')['available']);
    }

    public function testPhpInformationIsAFixedSelection(): void
    {
        $this->signIn();
        putenv('N5_TEST_SECRET=n5geheim');
        try {
            $answer = $this->requestJson(200, 'GET', '/v1/system/php');
        } finally {
            putenv('N5_TEST_SECRET');
        }
        static::assertSame(PHP_VERSION, $answer['version']);
        static::assertContains('memory_limit', array_column($answer['settings'], 'name'));
        static::assertContains('json', array_column($answer['extensions'], 'name'));
        $text = (string) json_encode($answer, JSON_UNESCAPED_SLASHES);
        static::assertStringNotContainsString('n5geheim', $text);
        static::assertStringNotContainsString($this->getContainer()->getParameter('kernel.root_dir'), $text);
        static::assertStringNotContainsString('save_path', $text);
    }

    public function testFilesAreComparedWithTheCheckSums(): void
    {
        $root = sys_get_temp_dir() . '/n5-integrity-' . bin2hex(random_bytes(6));
        mkdir($root);
        file_put_contents($root . '/same.php', 'a');
        file_put_contents($root . '/changed.php', 'b');
        file_put_contents($root . '/sums', md5('a') . '  same.php' . "\n" . md5('a') . '  changed.php' . "\n" . md5('a') . "  missing.php\n" . md5('a') . "  ../outside.php\nbroken\n");
        try {
            $result = (new FileIntegrity($root, $root . '/sums'))->check();
            static::assertSame([true, 3, 1, 1], [$result['available'], $result['checked'], $result['changed'], $result['missing']]);
            static::assertSame([['name' => 'changed.php', 'problem' => 'changed'], ['name' => 'missing.php', 'problem' => 'missing']], $result['problems']);
            static::assertFalse((new FileIntegrity($root, $root . '/none'))->check()['available']);
        } finally {
            array_map(unlink(...), glob($root . '/*') ?: []);
            rmdir($root);
        }
    }
}
