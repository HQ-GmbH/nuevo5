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

use DateTimeImmutable;
use Nuevo5\AdminApi\Banner\BannerInput;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Partner\PartnerInput;
use Nuevo5\AdminApi\Report\DayRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Fields of banners and partners and the range of their reports.
 */
class BannerPartnerInputTest extends TestCase
{
    public function testAcceptsTheFields(): void
    {
        $banner = [
            'description' => 'Sale', 'image' => 'media/image/sale.jpg', 'link' => '/sale/?p=1', 'categoryId' => 3, 'linkTarget' => '_blank',
            'validFrom' => '2026-12-24 08:00:00', 'validTo' => null,
        ];
        $checked = BannerInput::check(['description' => ' Sale ', 'attributes' => ['attribute1' => 'x']] + $banner, true);
        static::assertSame(['values' => $banner, 'attributes' => ['attribute1' => 'x'], 'errors' => []], $checked);
        static::assertSame([], BannerInput::check([], false)['errors']);

        $partner = PartnerInput::check(['company' => 'Müller', 'trackingCode' => ' BLOG-1 ', 'email' => '', 'profile' => "a\nb", 'percent' => 7.126, 'cookieLifeTime' => 0, 'customerId' => null, 'active' => false], true);
        static::assertSame([], $partner['errors']);
        static::assertSame(
            ['company' => 'Müller', 'trackingCode' => 'BLOG-1', 'email' => null, 'profile' => "a\nb", 'active' => false, 'percent' => 7.13, 'cookieLifeTime' => 0, 'customerId' => null],
            $partner['values']
        );
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidBanners')]
    public function testRefusesInvalidBanners(array $body, bool $creating, array $errors): void
    {
        static::assertSame($errors, array_column(BannerInput::check($body, $creating)['errors'], 'code', 'field'));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: bool, 2: array<string, string>}>
     */
    public static function invalidBanners(): iterable
    {
        yield 'new without fields' => [[], true, ['description' => 'required', 'categoryId' => 'required', 'image' => 'required']];
        yield 'unknown' => [['extension' => 'x'], false, ['extension' => 'unknown']];
        yield 'empty' => [['description' => ' ', 'image' => null, 'categoryId' => null, 'linkTarget' => null], false, ['description' => 'required', 'image' => 'required', 'categoryId' => 'required', 'linkTarget' => 'required']];
        yield 'types' => [['description' => 1, 'categoryId' => '3', 'linkTarget' => '_top', 'validFrom' => '2026-12-24', 'validTo' => '2026-02-30 00:00:00'], false, [
            'description' => 'type', 'categoryId' => 'type', 'linkTarget' => 'option', 'validFrom' => 'type', 'validTo' => 'type',
        ]];
        yield 'length and characters' => [['description' => str_repeat('a', 61), 'link' => "/\u{1F600}"], false, ['description' => 'length', 'link' => 'characters']];
    }

    public function testLinks(): void
    {
        foreach (['https://example.com/a?b=c', 'HTTP://example.com', '/sale/', '/www.html', 'sale/shoes', 'shopware.php?sViewport=cat&sCategory=5', '#'] as $link) {
            static::assertTrue(BannerInput::isLink($link), $link);
        }
        foreach (['ftp://example.com', 'mailto:a@example.com', 'https:', '//example.com', 'www.example.com', 'WWW.example.com/sale', '/\\example.com', '/a b'] as $link) {
            static::assertFalse(BannerInput::isLink($link), $link);
        }
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidPartners')]
    public function testRefusesInvalidPartners(array $body, bool $creating, array $errors): void
    {
        static::assertSame($errors, array_column(PartnerInput::check($body, $creating)['errors'], 'code', 'field'));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: bool, 2: array<string, string>}>
     */
    public static function invalidPartners(): iterable
    {
        yield 'new without fields' => [[], true, ['company' => 'required', 'trackingCode' => 'required']];
        yield 'code of a newsletter' => [['trackingCode' => 'scampaign12'], false, ['trackingCode' => 'newsletter_prefix']];
        yield 'numbers' => [['percent' => 100.5, 'cookieLifeTime' => -1, 'customerId' => 0], false, ['percent' => 'max', 'cookieLifeTime' => 'min', 'customerId' => 'type']];
        yield 'types' => [['idCode' => 'x', 'active' => 1, 'percent' => '5', 'cookieLifeTime' => null, 'email' => 'x', 'trackingCode' => "a\tb", 'zipCode' => str_repeat('1', 16)], false, [
            'idCode' => 'unknown', 'trackingCode' => 'invalid', 'zipCode' => 'length', 'email' => 'invalid', 'active' => 'type', 'percent' => 'type', 'cookieLifeTime' => 'required',
        ]];
    }

    public function testDayRange(): void
    {
        $range = DayRange::fromRequest(new Request(['from' => '2024-12-29', 'to' => '2025-01-06']), '-1 day', 30);
        static::assertSame('2025-01-07', $range->until());
        static::assertCount(9, $range->steps('day'));
        // Sunday belongs to the week before, and the week of the new year begins in December
        static::assertSame(['2024-52', '2025-01', '2025-02'], array_map(static fn (DateTimeImmutable $start): string => $start->format('o-W'), $range->steps('week')));
        static::assertSame(['2024-12-01', '2025-01-01'], array_map(static fn (DateTimeImmutable $start): string => $start->format('Y-m-d'), $range->steps('month')));
        static::assertSame('2025-02-01', DayRange::fromRequest(new Request(['to' => '2026-01-31']), 'first day of -11 months', 400)->from->format('Y-m-d'));

        foreach ([['from' => '2025-01-02', 'to' => '2025-01-01'], ['from' => '2025-01-01', 'to' => '2025-01-31'], ['from' => 'x'], ['to' => ['2025-01-01']], ['to' => '2025-02-30']] as $query) {
            try {
                DayRange::fromRequest(new Request($query), '-1 day', 30);
                static::fail((string) json_encode($query));
            } catch (ProblemException $exception) {
                static::assertSame(400, $exception->toArray()['status']);
            }
        }
    }
}
