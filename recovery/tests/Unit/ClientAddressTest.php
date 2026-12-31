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
use Shopware\Recovery\Update\Utils;

/**
 * Address of the visitor for the optional IP check of the updater
 */
class ClientAddressTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $server;

    private string $root;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->root = sys_get_temp_dir() . '/nuevo5-client-address-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        Utils::cleanPath($this->root);
    }

    public function testAddress(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
        $_SERVER['HTTP_CLIENT_IP'] = '198.51.100.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9, 203.0.113.5, 192.0.2.2';

        static::assertSame('192.0.2.1', Utils::getRealIpAddr());
        static::assertSame('192.0.2.1', Utils::getRealIpAddr(['192.0.2.99']));
        static::assertSame('192.0.2.2', Utils::getRealIpAddr(['192.0.2.1']));
        static::assertSame('203.0.113.5', Utils::getRealIpAddr(['192.0.2.0/24']));

        $_SERVER['HTTP_X_FORWARDED_FOR'] = 'unknown';
        static::assertSame('192.0.2.1', Utils::getRealIpAddr(['192.0.2.1']));
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
        static::assertSame('192.0.2.1', Utils::getRealIpAddr(['192.0.2.1']));
    }

    public function testSettingsOfTheShop(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
        static::assertSame([], Utils::getTrustedProxies($this->root));
        foreach ([
            '[]' => [],
            "['trustedproxies' => ['192.0.2.1', 'REMOTE_ADDR']]" => ['192.0.2.1', '192.0.2.1'],
            // As in the guide: the class of the shop is known here, too
            "['trustedproxies' => ['192.0.2.1'], 'trustedheaderset' => \Symfony\Component\HttpFoundation\Request::HEADER_FORWARDED]" => [],
        ] as $config => $expected) {
            $directory = $this->root . '/' . md5($config);
            mkdir($directory);
            file_put_contents($directory . '/config.php', '<?php return ' . $config . ';');
            static::assertSame($expected, Utils::getTrustedProxies($directory), $config);
        }
    }
}
