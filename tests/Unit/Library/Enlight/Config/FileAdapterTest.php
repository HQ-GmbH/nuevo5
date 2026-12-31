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

namespace Shopware\Tests\Unit\Library\Enlight\Config;

use Enlight_Config;
use Enlight_Config_Adapter_File;
use Enlight_Config_Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Files are only written below the config dir, with the rights the server gives them.
 */
class FileAdapterTest extends TestCase
{
    private string $root;

    private int $umask;

    protected function setUp(): void
    {
        $this->umask = umask(0022);
        $this->root = sys_get_temp_dir() . '/n5-config-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/target', 0755, true);
    }

    protected function tearDown(): void
    {
        umask($this->umask);
        (new Filesystem())->remove($this->root);
    }

    #[DataProvider('validNames')]
    public function testWritesBelowTheConfigDir(string $name): void
    {
        $this->write($name);

        static::assertFileExists($this->root . '/target/' . $name . '.ini');
        static::assertStringContainsString('marker', (string) file_get_contents($this->root . '/target/' . $name . '.ini'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validNames(): array
    {
        return [
            'simple' => ['marker'],
            'directories' => ['frontend/detail/index'],
            'dots in a name' => ['frontend/index..old/v1.2'],
        ];
    }

    #[DataProvider('invalidNames')]
    public function testRejectsOtherNames(string $name): void
    {
        try {
            $this->write($name);
            static::fail('The name is not allowed');
        } catch (Enlight_Config_Exception $exception) {
            static::assertStringContainsString('parent directory or control characters', $exception->getMessage());
        }

        static::assertSame(['.', '..', 'target'], scandir($this->root));
        static::assertSame(['.', '..'], scandir($this->root . '/target'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidNames(): array
    {
        return [
            'parent directory' => ['../marker'],
            'parent directory inside' => ['frontend/../../marker'],
            'backslashes' => ['frontend\\..\\marker'],
            'control character' => ["frontend/mar\nker"],
        ];
    }

    public function testDirectoriesFollowTheUmask(): void
    {
        chmod($this->root . '/target', 0750);
        $this->write('frontend/marker');

        static::assertSame(0755, fileperms($this->root . '/target/frontend') & 0777);
        static::assertSame(0750, fileperms($this->root . '/target') & 0777);
    }

    public function testReportsADirectoryThatIsNotWritableOnce(): void
    {
        mkdir($this->root . '/target/frontend', 0555);
        if (is_writable($this->root . '/target/frontend')) {
            static::markTestSkipped('This user may write everywhere.');
        }
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('error')
            ->with(static::stringContains('not writable'), ['directory' => $this->root . '/target/frontend']);
        $adapter = new Enlight_Config_Adapter_File([
            'configDir' => $this->root . '/target/',
            'logger' => static fn (): LoggerInterface => $logger,
        ]);

        foreach (['frontend/one', 'frontend/two', 'marker'] as $name) {
            $config = new Enlight_Config($name, ['allowModifications' => true]);
            $config->setData(['marker' => 'value']);
            $adapter->write($config, true);
        }

        static::assertSame(['.', '..'], scandir($this->root . '/target/frontend'));
        static::assertFileExists($this->root . '/target/marker.ini');
        static::assertSame(0555, fileperms($this->root . '/target/frontend') & 0777);
    }

    private function write(string $name): void
    {
        $config = new Enlight_Config($name, ['allowModifications' => true]);
        $config->setData(['marker' => 'value']);
        (new Enlight_Config_Adapter_File(['configDir' => $this->root . '/target/']))->write($config, true);
    }
}
