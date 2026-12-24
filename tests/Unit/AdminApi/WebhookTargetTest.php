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

use Nuevo5\AdminApi\Webhook\WebhookSchedule;
use Nuevo5\AdminApi\Webhook\WebhookTarget;
use Nuevo5\Components\Http\PublicAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Where webhooks may send to, and when they try again.
 */
class WebhookTargetTest extends TestCase
{
    private const HOSTS = [
        'erp.example' => ['93.184.216.34'],
        'intern.example' => ['10.0.0.5'],
        'gemischt.example' => ['93.184.216.34', '127.0.0.1'],
        '2130706433' => ['127.0.0.1'],
        'erp.local' => ['192.168.1.10'],
    ];

    /**
     * @return iterable<array{string, string|array{ip: string, port: int}}>
     */
    public static function addresses(): iterable
    {
        $public = ['ip' => '93.184.216.34', 'port' => 443];
        yield ['https://erp.example/hooks/shop?key=a%20b', $public];
        yield ['HTTPS://ERP.example', $public];
        yield ['https://erp.example?x=1', $public];
        yield ['https://erp.example:8443/', ['ip' => '93.184.216.34', 'port' => 8443]];
        yield ['https://93.184.216.34/', $public];
        yield ['https://[2a00:1450:4001:82a::200e]/', ['ip' => '2a00:1450:4001:82a::200e', 'port' => 443]];

        yield ['http://erp.example/', 'https'];
        yield ['https://erp.example:25/', 'port'];
        yield ['https://erp.example:80/', 'port'];

        foreach (['intern.example', 'gemischt.example', 'unbekannt.example', 'localhost', 'x.localhost', '127.0.0.1', '10.1.2.3', '169.254.169.254', '[::1]', '[::ffff:127.0.0.1]', '[fd00::1]', '2130706433', '0.0.0.0'] as $host) {
            yield ['https://' . $host . '/', 'host'];
        }

        foreach ([
            '', 'erp.example', '//erp.example/', 'ftp://erp.example/', 'file:///etc/passwd', 'gopher://erp.example/', 'https://',
            'https://user@erp.example/', 'https://user:secret@erp.example/', 'https://erp.example@127.0.0.1/', 'https://erp.example#@127.0.0.1/',
            'https://erp.example\\@127.0.0.1/', 'https://erp.example/a b', "https://erp.example/\r\nX: y", "https://erp.example/\n", 'https://erp.example/#x',
            'https://erp.example./', 'https://erp%2eexample/', 'https://127.0.0.1%23.example/', 'https://bücher.example/', 'https://erp.example:0/', 'https://erp.example:99999/',
            'https://erp.example/' . str_repeat('a', 500),
        ] as $url) {
            yield [$url, 'invalid'];
        }
    }

    /**
     * @param string|array{ip: string, port: int} $expected
     */
    #[DataProvider('addresses')]
    public function testOnlyTargetsOnTheInternet(string $url, string|array $expected): void
    {
        static::assertSame($expected, $this->target()->check($url));
    }

    public function testOperatorAllowsInternalTargets(): void
    {
        $target = $this->target(['ERP.local:8080', '127.0.0.1:9000', 17, ['x']]);
        static::assertSame(['ip' => '192.168.1.10', 'port' => 8080], $target->check('http://erp.local:8080/hook'));
        static::assertSame(['ip' => '192.168.1.10', 'port' => 8080], $target->check('https://erp.local:8080/hook'));
        static::assertSame(['ip' => '127.0.0.1', 'port' => 9000], $target->check('http://127.0.0.1:9000/'));
        static::assertSame('https', $target->check('http://erp.local/hook'), 'another port');
        static::assertSame('host', $target->check('https://erp.local:8081/hook'));
        static::assertSame('host', $target->check('https://127.0.0.1:9001/'));
    }

    public function testListsShowOnlyTheHost(): void
    {
        static::assertSame('erp.example', WebhookTarget::label('https://erp.example/hooks/secret-part'));
        static::assertSame('erp.example:8443', WebhookTarget::label('https://erp.example:8443/hooks/secret-part'));
    }

    public function testScheduleOfRepetitions(): void
    {
        foreach ([60, 300, 1800, 7200, 21600, 43200, 86400] as $index => $seconds) {
            $wait = WebhookSchedule::retryAfter($index + 1);
            static::assertGreaterThanOrEqual($seconds, $wait);
            static::assertLessThanOrEqual($seconds * 1.1, $wait);
        }
        static::assertNull(WebhookSchedule::retryAfter(WebhookSchedule::MAX_ATTEMPTS));
        static::assertSame([60, 300, 1800, 3600, 3600, 3600], array_map(WebhookSchedule::pause(...), [1, 2, 3, 4, 8, 100]));
    }

    /**
     * @param array<mixed> $allowed
     */
    private function target(array $allowed = []): WebhookTarget
    {
        return new WebhookTarget(new PublicAddress(static fn (string $host): array => self::HOSTS[$host] ?? []), $allowed);
    }
}
