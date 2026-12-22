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

namespace Shopware\Tests\Unit\Components\Newsletter;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Newsletter\NewsletterUnsubscribeLinks;
use Nuevo5\Components\Newsletter\OneClickUnsubscribe;
use Nuevo5\Components\Security\InstallationSecret;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Models\Shop\Shop;
use Symfony\Component\HttpFoundation\Request;

class NewsletterUnsubscribeLinksTest extends TestCase
{
    /**
     * @var array<string, string> address by table and id
     */
    private array $addresses = ['s_campaigns_mailaddresses 12' => 'Max@Example.org', 's_user 3' => 'max@example.org', 's_user 4' => 'other@example.org'];

    public function testReferenceLeadsToTheAddressAndDoesNotContainIt(): void
    {
        $links = $this->links();
        $reference = $links->reference(NewsletterUnsubscribeLinks::FORM, 'max@example.org', 12, 3);

        static::assertMatchesRegularExpression('/^12-3-[0-9a-f]{64}$/', $reference);
        static::assertSame('Max@Example.org', $links->resolve(NewsletterUnsubscribeLinks::FORM, $reference));

        // Unsubscribed and subscribed again: the entry is gone, the customer is still the same
        unset($this->addresses['s_campaigns_mailaddresses 12']);
        static::assertSame('max@example.org', $links->resolve(NewsletterUnsubscribeLinks::FORM, $reference));
        unset($this->addresses['s_user 3']);
        static::assertNull($links->resolve(NewsletterUnsubscribeLinks::FORM, $reference));
    }

    public function testReferenceIsBoundToPurposeRecipientAddressAndInstallation(): void
    {
        $links = $this->links();
        $reference = $links->reference(NewsletterUnsubscribeLinks::FORM, 'max@example.org', 12, 3);

        static::assertNull($links->resolve(NewsletterUnsubscribeLinks::ONE_CLICK, $reference));
        static::assertNull($links->resolve(NewsletterUnsubscribeLinks::FORM, $links->reference(NewsletterUnsubscribeLinks::ONE_CLICK, 'max@example.org', 12, 3)));
        static::assertNull($links->resolve(NewsletterUnsubscribeLinks::FORM, str_replace('12-3-', '12-4-', $reference)));
        static::assertNull($this->links('another secret')->resolve(NewsletterUnsubscribeLinks::FORM, $reference));

        // The number of the entry is used again for somebody else
        $this->addresses = ['s_campaigns_mailaddresses 12' => 'somebody@example.org'];
        static::assertNull($links->resolve(NewsletterUnsubscribeLinks::FORM, $reference));

        // Nobody at all, signed without an address
        static::assertNull($links->resolve(NewsletterUnsubscribeLinks::FORM, $links->reference(NewsletterUnsubscribeLinks::FORM, '', 99, 0)));
    }

    public function testOtherValuesAreNoReference(): void
    {
        $links = $this->links();
        $reference = $links->reference(NewsletterUnsubscribeLinks::FORM, 'max@example.org', 12, 3);
        foreach ([null, '', '1', 1, [$reference], $reference . "\n", $reference . '0', strtoupper($reference), 'x' . $reference, substr($reference, 0, -1), '12-3-' . str_repeat('0', 64)] as $value) {
            static::assertNull($links->resolve(NewsletterUnsubscribeLinks::FORM, $value));
        }
    }

    public function testAddressForOneClickNeedsHttps(): void
    {
        $links = $this->links();
        $shop = new Shop();
        $shop->setHost('shop.example.org');
        $shop->setBasePath('/base');
        $shop->setBaseUrl('/base/en');
        $shop->setSecure(false);
        static::assertNull($links->oneClickUrl($shop, '12-3-ab'));
        $shop->setSecure(true);
        static::assertSame('https://shop.example.org/base/en/newsletter/unsubscribe/sUnsubscribe/12-3-ab', $links->oneClickUrl($shop, '12-3-ab'));
        $shop->setBaseUrl(null);
        $shop->setBasePath(null);
        static::assertSame('https://shop.example.org/newsletter/unsubscribe/sUnsubscribe/12-3-ab', $links->oneClickUrl($shop, '12-3-ab'));
        foreach (['', 'shöp.example.org', "shop.example.org>\r\nBcc: x", str_repeat('a', 950)] as $host) {
            $shop->setHost($host);
            static::assertNull($links->oneClickUrl($shop, '12-3-ab'));
        }
    }

    #[DataProvider('calls')]
    public function testOnlyPostToTheAddressIsACall(string $method, string $path, bool $expected): void
    {
        static::assertSame($expected, OneClickUnsubscribe::isCall(Request::create('https://shop.example.org' . $path, $method)));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function calls(): array
    {
        return [
            'post' => ['POST', '/newsletter/unsubscribe/sUnsubscribe/12-3-ab', true],
            'language shop' => ['POST', '/en/newsletter/unsubscribe/sUnsubscribe/12-3-ab', true],
            'invalid reference' => ['POST', '/newsletter/unsubscribe/sUnsubscribe/x', true],
            'get' => ['GET', '/newsletter/unsubscribe/sUnsubscribe/12-3-ab', false],
            'head' => ['HEAD', '/newsletter/unsubscribe/sUnsubscribe/12-3-ab', false],
            'form' => ['POST', '/newsletter', false],
            'no reference' => ['POST', '/newsletter/unsubscribe/sUnsubscribe/', false],
            'further path' => ['POST', '/newsletter/unsubscribe/sUnsubscribe/12-3-ab/action/x', false],
        ];
    }

    private function links(string $secret = 'secret of the test'): NewsletterUnsubscribeLinks
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(function (string $sql, array $params) use ($secret): string|false {
            if (str_contains($sql, 's_nuevo5_secret')) {
                return $secret;
            }

            return $this->addresses[(str_contains($sql, 's_user') ? 's_user ' : 's_campaigns_mailaddresses ') . $params[0]] ?? false;
        });

        return new NewsletterUnsubscribeLinks($connection, new InstallationSecret($connection));
    }
}
