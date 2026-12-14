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

namespace Shopware\Tests\Unit\Components\Filesystem\Adapter;

use League\Flysystem\Ftp\FtpAdapter;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Bundle\MediaBundle\Adapters\FtpAdapterFactory;

/**
 * Storage type "ftp" with Flysystem 3 (league/flysystem-ftp, needs the PHP extension "ftp"). The adapter connects
 * only on first use, so creating it needs no FTP server.
 */
class FtpFactoryTest extends TestCase
{
    public function testCreatesAdapterOfFlysystem3(): void
    {
        $factory = new FtpAdapterFactory();
        static::assertSame('ftp', $factory->getType());

        $config = ['host' => 'ftp.example.invalid', 'username' => 'user', 'password' => 'secret', 'root' => '/media', 'port' => 2121, 'passive' => true, 'ssl' => false, 'timeout' => 10];
        if (!\extension_loaded('ftp')) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('PHP extension "ftp"');
        }

        static::assertInstanceOf(FtpAdapter::class, $factory->create($config));
    }
}
