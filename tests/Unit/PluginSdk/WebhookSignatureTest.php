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

namespace Shopware\Tests\Unit\PluginSdk;

use InvalidArgumentException;
use Nuevo5\PluginSdk\Internal\WebhookSignature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WebhookSignature as ReceiverSignature;

/**
 * The shop and the file for receivers (plugin-sdk/webhook) calculate the same.
 */
class WebhookSignatureTest extends TestCase
{
    private const SECRET = 'whsec_MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';

    private const BODY = '{"type":"webhook.test"}';

    private const SIGNATURE = 'v1,+S5oO3XCX2jlyhi85/HFNQydatM+v2rdO5hZe3Y+C1Y=';

    public static function setUpBeforeClass(): void
    {
        // Not part of release packages and without a namespace
        require_once __DIR__ . '/../../../plugin-sdk/webhook/WebhookSignature.php';
    }

    /**
     * Calculated outside of PHP: the first ones from the documentation of the open format, the last ones from
     * plugin-sdk/webhook/README.md.
     *
     * @return iterable<string, array{string, int, string, string, string}>
     */
    public static function vectors(): iterable
    {
        yield 'open format' => ['msg_p5jXN8AQM9LWM0D4loKWxJek', 1614265330, '{"test": 2432232314}', 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE='];
        yield 'README' => ['msg_1', 1800000000, self::BODY, self::SECRET, self::SIGNATURE];
    }

    #[DataProvider('vectors')]
    public function testFixedValues(string $id, int $time, string $body, string $secret, string $signature): void
    {
        static::assertSame($signature, WebhookSignature::sign($id, $time, $body, [$secret]));
        static::assertTrue(WebhookSignature::isValid($id, (string) $time, $body, $signature, $secret));
        static::assertTrue(ReceiverSignature::verify($body, $id, (string) $time, $signature, $secret, $time));
    }

    public function testGuideNamesTheSameValues(): void
    {
        $guide = (string) file_get_contents(__DIR__ . '/../../../plugin-sdk/webhook/README.md');
        static::assertStringContainsString('`' . self::SECRET . '`', $guide);
        static::assertStringContainsString('`' . self::SIGNATURE . '`', $guide);
    }

    public function testBothSecretsAreValidDuringTheChange(): void
    {
        $new = WebhookSignature::newSecret();
        $header = WebhookSignature::sign('msg_1', 1800000000, self::BODY, [$new, self::SECRET]);
        static::assertCount(2, explode(' ', $header));
        foreach ([$new, self::SECRET] as $secret) {
            static::assertTrue(WebhookSignature::isValid('msg_1', '1800000000', self::BODY, $header, $secret));
            static::assertTrue(ReceiverSignature::verify(self::BODY, 'msg_1', '1800000000', $header, $secret, 1800000000));
        }
        static::assertFalse(WebhookSignature::isValid('msg_1', '1800000000', self::BODY, $header, WebhookSignature::newSecret()));
    }

    public function testEveryPartIsSigned(): void
    {
        foreach ([
            ['msg_2', '1800000000', self::BODY, self::SIGNATURE],
            ['msg_1', '1800000001', self::BODY, self::SIGNATURE],
            ['msg_1', '1800000000', self::BODY . ' ', self::SIGNATURE],
            ['msg_1', '1800000000', self::BODY, substr(self::SIGNATURE, 3)],
            ['msg_1', '1800000000', self::BODY, str_replace('v1,', 'v2,', self::SIGNATURE)],
            ['msg_1', '1800000000', self::BODY, ''],
        ] as [$id, $time, $body, $header]) {
            static::assertFalse(WebhookSignature::isValid($id, $time, $body, $header, self::SECRET));
            static::assertFalse(ReceiverSignature::verify($body, $id, $time, $header, self::SECRET, 1800000000));
        }
        static::assertFalse(WebhookSignature::isValid('msg_1', '1800000000', self::BODY, str_repeat('v1,x ', 10) . self::SIGNATURE, self::SECRET), 'too many signatures');
        static::assertFalse(ReceiverSignature::verify(self::BODY, 'msg_1', '1800000000', self::SIGNATURE, self::SECRET, 1800000301), 'too old');
    }

    public function testNewSecretsAreRandomAndUsable(): void
    {
        $secret = WebhookSignature::newSecret();
        static::assertMatchesRegularExpression('#^whsec_[A-Za-z0-9+/]{43}=$#D', $secret);
        static::assertNotSame($secret, WebhookSignature::newSecret());
        $this->expectException(InvalidArgumentException::class);
        WebhookSignature::sign('msg_1', 1, '', ['whsec_']);
    }
}
