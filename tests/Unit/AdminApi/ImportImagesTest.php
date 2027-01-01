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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\ImportExport\ImageDownloader;
use Nuevo5\AdminApi\ImportExport\ImportImages;
use Nuevo5\Components\Http\PublicAddress;
use Nuevo5\Components\Http\PublicDownload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Images of the article import: entries of the cell and the protection of downloads (SSRF). No request leaves the
 * machine: every address below is refused before a connection is made.
 */
class ImportImagesTest extends TestCase
{
    public function testEntriesOfACell(): void
    {
        static::assertSame(['refs' => ['media/image/schuh.jpg', 'schuh-2.png', 'https://bilder.example/a.jpg']], ImportImages::parse(' media/image/schuh.jpg | schuh-2.png|https://bilder.example/a.jpg|schuh-2.png'));
        static::assertSame(['error' => 'images'], ImportImages::parse('a.jpg||b.jpg'));
        static::assertSame(['error' => 'images'], ImportImages::parse(implode('|', array_map(static fn (int $index): string => $index . '.jpg', range(1, ImportImages::MAX_IMAGES + 1)))));
        static::assertTrue(ImportImages::isUrl('HTTPS://bilder.example/a.jpg'));
        static::assertTrue(ImportImages::isUrl('ftp://bilder.example/a.jpg'), 'refused later as an address');
        static::assertFalse(ImportImages::isUrl('media/image/a.jpg'));
        static::assertSame([['mediaId' => 7, 'position' => 1, 'main' => 1], ['mediaId' => 3, 'position' => 2, 'main' => 2]], ImportImages::createParams([7, 3]));
    }

    public function testFileNameOfADownload(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'img');
        // 1×1 PNG
        file_put_contents($file, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', true));
        try {
            static::assertSame('Rotes-Kleid.jpg', ImportImages::fileName('/bilder/Rotes%20Kleid.JPG', $file), 'the extension of the address, checked later against the content');
            static::assertSame('bild.png', ImportImages::fileName('/bild', $file), 'the extension of the content');
            static::assertSame('produkt.png', ImportImages::fileName('/produkt.php', $file), 'no extension of an image: that of the content');
            file_put_contents($file, '<?php echo 1;');
            static::assertNull(ImportImages::fileName('/x', $file));
        } finally {
            unlink($file);
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function addresses(): iterable
    {
        yield 'public IPv4' => ['93.184.216.34', true];
        yield 'public IPv6 after the protocols' => ['2001:200::1', true];
        yield 'public IPv4-mapped' => ['::ffff:93.184.216.34', true];
        yield 'public IPv6' => ['2a00:1450:4001:82a::200e', true];
        foreach ([
            'loopback' => '127.0.0.1', 'loopback 2' => '127.1.2.3', 'this network' => '0.0.0.0', 'private 10' => '10.1.2.3',
            'private 172' => '172.16.5.4', 'private 192' => '192.168.1.1', 'link-local / cloud metadata' => '169.254.169.254',
            'carrier-grade NAT' => '100.64.0.1', 'documentation' => '192.0.2.10', 'benchmark' => '198.18.0.1', 'multicast' => '224.0.0.1',
            'reserved' => '240.0.0.1', 'broadcast' => '255.255.255.255', 'IPv6 loopback' => '::1', 'IPv6 unspecified' => '::',
            'IPv4-mapped loopback' => '::ffff:127.0.0.1', 'IPv4-mapped private' => '::ffff:10.0.0.1', 'unique local' => 'fd00::1',
            'link-local IPv6' => 'fe80::1', 'site-local' => 'fec0::1', 'IPv6 multicast' => 'ff02::1', 'NAT64' => '64:ff9b::7f00:1',
            '6to4' => '2002:7f00:1::1', 'Teredo' => '2001:0:4136:e378::1', 'IPv6 documentation' => '2001:db8::1', 'no address' => 'bilder.example',
            '6to4 relay' => '192.88.99.1', 'IPv6 documentation 2' => '3fff::1', 'IPv6 not assigned' => '4000::1', 'IPv6 segment routing' => '5f00::1',
            'NAT64 of the own network' => '64:ff9b:1::a00:1', 'IPv6 benchmark' => '2001:2::1', 'IPv6 protocols' => '2001:1ff::1', 'IPv6 discard' => '100::1',
            'IPv4-compatible' => '::7f00:1', 'IPv4-translated' => '::ffff:0:7f00:1', 'IPv6 zone' => 'fe80::1%eth0', 'IPv4 as number' => '2130706433', 'IPv4 octal' => '0177.0.0.1',
        ] as $name => $ip) {
            yield $name => [$ip, false];
        }
    }

    #[DataProvider('addresses')]
    public function testOnlyPublicAddresses(string $ip, bool $public): void
    {
        static::assertSame($public, PublicAddress::isPublic($ip), $ip);
    }

    public function testPorts(): void
    {
        foreach ([443 => true, 1024 => true, 8443 => true, 65535 => true, 80 => false, 25 => false, 22 => false, 1023 => false, 0 => false, 65536 => false] as $port => $allowed) {
            static::assertSame($allowed, PublicAddress::isPort($port), (string) $port);
        }
        static::assertTrue(PublicAddress::isPort(80, true));
        static::assertFalse(PublicAddress::isPort(21, true));
    }

    public function testAddressesOfAHostAllMustBePublic(): void
    {
        $addresses = new PublicAddress(static fn (string $host): array => match ($host) {
            'bilder.example' => ['93.184.216.34'],
            'gemischt.example' => ['93.184.216.34', '10.0.0.5'],
            '2130706433' => ['127.0.0.1'],
            default => [],
        });

        static::assertSame(['93.184.216.34'], $addresses->addresses('bilder.example'));
        static::assertSame([], $addresses->addresses('gemischt.example'), 'one internal address is enough to refuse');
        static::assertSame([], $addresses->addresses('2130706433'), 'numeric forms are checked after resolving');
        static::assertSame([], $addresses->addresses('unbekannt.example'));
        static::assertSame([], $addresses->addresses('localhost'));
        static::assertSame([], $addresses->addresses('[::1]'));
        static::assertSame(['2a00:1450:4001:82a::200e'], $addresses->addresses('[2a00:1450:4001:82a::200e]'));
    }

    public function testDownloadsFromOtherPortsAreRefusedWithoutARequest(): void
    {
        $target = (string) tempnam(sys_get_temp_dir(), 'img');
        $downloader = new ImageDownloader(static fn (string $host): array => static::fail('resolved ' . $host));
        try {
            foreach (['http://bilder.example:25/a.jpg', 'https://bilder.example:22/a.jpg', 'http://bilder.example:0/a.jpg'] as $url) {
                static::assertSame(['error' => 'image_host'], $downloader->download($url, $target, 1000), $url);
            }
        } finally {
            unlink($target);
        }
    }

    public function testDownloadsOfInternalAddressesAreRefusedWithoutARequest(): void
    {
        $resolved = [];
        $downloader = new ImageDownloader(static function (string $host) use (&$resolved): array {
            $resolved[] = $host;

            return ['192.168.0.10'];
        });
        $target = (string) tempnam(sys_get_temp_dir(), 'img');
        try {
            foreach (['http://127.0.0.1/a.jpg', 'http://[::1]/a.jpg', 'http://169.254.169.254/latest/meta-data/', 'https://intern.example/a.jpg', 'http://localhost:8080/a.jpg'] as $url) {
                static::assertSame(['error' => 'image_host'], $downloader->download($url, $target, 1000), $url);
            }
            foreach (['ftp://bilder.example/a.jpg', 'file:///etc/passwd', 'gopher://bilder.example/', 'http://user:pass@bilder.example/a.jpg', 'http:///a.jpg', 'http://bilder.example/a b.jpg'] as $url) {
                static::assertSame(['error' => 'image_url'], $downloader->download($url, $target, 1000), $url);
            }
            static::assertSame(['intern.example'], $resolved);
        } finally {
            unlink($target);
        }
    }

    public function testRedirectTargets(): void
    {
        static::assertSame('https://cdn.example/b.jpg', PublicDownload::absolute('https://cdn.example/b.jpg', 'http://bilder.example/x/a.jpg'));
        static::assertSame('http://cdn.example/b.jpg', PublicDownload::absolute('//cdn.example/b.jpg', 'http://bilder.example/x/a.jpg'));
        static::assertSame('http://bilder.example:8080/b.jpg', PublicDownload::absolute('/b.jpg', 'http://bilder.example:8080/x/a.jpg'));
        static::assertSame('http://bilder.example/x/b.jpg', PublicDownload::absolute('b.jpg', 'http://bilder.example/x/a.jpg'));
        static::assertSame('file:///etc/passwd', PublicDownload::absolute('file:///etc/passwd', 'http://bilder.example/'), 'refused by the check of the next request');
        static::assertSame('image_url', ImageDownloader::urlError('file:///etc/passwd'));
        static::assertNull(ImageDownloader::urlError('https://bilder.example/a.jpg?groesse=1'));
    }
}
