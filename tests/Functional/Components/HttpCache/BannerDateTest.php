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

namespace Shopware\Tests\Functional\Components\HttpCache;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Controller_Request_RequestTestCase;
use Nuevo5\Components\HttpCache\BannerDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Pages with banners expire in the HTTP cache when a banner of their category begins or ends.
 */
class BannerDateTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const NOW = '2026-06-15 12:00:00';
    private const MAIN_CATEGORY = 3;
    private const CATEGORY = 5;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM s_emarketing_banners');
    }

    /**
     * @param list<array{0: string|null, 1: string|null}> $banners
     */
    #[DataProvider('periods')]
    public function testNextBeginOrEnd(array $banners, ?string $expected): void
    {
        foreach ($banners as [$from, $to]) {
            $this->banner(self::CATEGORY, $from, $to);
        }
        $this->banner(self::MAIN_CATEGORY, '2026-06-15 12:00:05', null);

        static::assertSame($expected, $this->service()->nextChange(self::CATEGORY, new DateTimeImmutable(self::NOW))?->format('Y-m-d H:i:s'));
    }

    /**
     * @return iterable<string, array{0: list<array{0: string|null, 1: string|null}>, 1: string|null}>
     */
    public static function periods(): iterable
    {
        yield 'no banner' => [[], null];
        yield 'without a period' => [[[null, null]], null];
        yield 'over' => [[['2026-01-01 00:00:00', '2026-06-15 11:59:59']], null];
        yield 'begins' => [[['2026-06-16 08:00:00', '2026-06-20 08:00:00']], '2026-06-16 08:00:00'];
        yield 'ends, still shown in the last second' => [[['2026-06-01 00:00:00', '2026-06-15 18:00:00']], '2026-06-15 18:00:01'];
        yield 'last second' => [[[null, self::NOW]], '2026-06-15 12:00:01'];
        yield 'the first of several' => [[[null, '2026-06-18 00:00:00'], ['2026-06-17 00:00:00', null], ['2026-07-01 00:00:00', null]], '2026-06-17 00:00:00'];
    }

    public function testEveryPageWithBannersKnowsItsCategory(): void
    {
        $service = $this->service();
        foreach (['frontend/index/index', 'frontend/listing/index', 'frontend/blog/index'] as $route) {
            static::assertTrue($service->supportsRoute($route), $route);
        }
        static::assertFalse($service->supportsRoute('frontend/detail/index'));

        $this->banner(self::MAIN_CATEGORY, '2098-01-01 00:00:00', null);
        $this->banner(self::CATEGORY, '2097-01-01 00:00:00', null);
        static::assertSame('2098', $this->expires('index', null));
        static::assertSame('2098', $this->expires('index', self::CATEGORY), 'the home page always shows the main category');
        static::assertSame('2097', $this->expires('listing', self::CATEGORY));
        static::assertSame('2097', $this->expires('blog', self::CATEGORY));
        static::assertNull($this->expires('listing', null));
    }

    public function testCacheTimeEndsWithTheBanner(): void
    {
        $times = $this->getContainer()->get('shopware.http_cache.cache_time_service');
        $this->connection()->executeStatement('UPDATE s_emotion SET active = 0');
        $usual = $times->getCacheTime($this->request('listing', self::CATEGORY));
        static::assertGreaterThan(600, $usual);

        $this->banner(self::CATEGORY, null, (new DateTimeImmutable('+5 minutes'))->format('Y-m-d H:i:s'));
        $time = $times->getCacheTime($this->request('listing', self::CATEGORY));
        static::assertGreaterThan(240, $time);
        static::assertLessThanOrEqual(301, $time);
    }

    private function expires(string $controller, ?int $category): ?string
    {
        return $this->service()->getInvalidationDate($this->request($controller, $category))?->format('Y');
    }

    private function request(string $controller, ?int $category): Enlight_Controller_Request_RequestTestCase
    {
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setModuleName('frontend')->setControllerName($controller)->setActionName('index');
        if ($category !== null) {
            $request->setParam('sCategory', $category);
        }

        return $request;
    }

    private function banner(int $category, ?string $from, ?string $to): void
    {
        $this->connection()->insert('s_emarketing_banners', [
            'description' => 'n5', 'valid_from' => $from, 'valid_to' => $to, 'img' => '', 'link' => '', 'link_target' => '', 'categoryID' => $category, 'extension' => '',
        ]);
    }

    private function service(): BannerDate
    {
        return $this->getContainer()->get(BannerDate::class);
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
