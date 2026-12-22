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

namespace Shopware\Tests\Unit\Components\HttpCache;

use ArrayObject;
use DateTimeImmutable;
use Enlight_Controller_Request_Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\HttpCache\CacheRouteGenerationService;
use Shopware\Components\HttpCache\CacheTimeServiceInterface;
use Shopware\Components\HttpCache\DynamicCacheTimeService;
use Shopware\Components\HttpCache\InvalidationDate\InvalidationDateInterface;

/**
 * Several providers can limit the lifetime of the same page.
 */
class DynamicCacheTimeServiceTest extends TestCase
{
    /**
     * @param list<string|null> $dates
     */
    #[DataProvider('dates')]
    public function testTheEarliestDateCounts(int $expected, array $dates): void
    {
        $providers = array_map(static function (?string $date): InvalidationDateInterface {
            $provider = static::createStub(InvalidationDateInterface::class);
            $provider->method('supportsRoute')->willReturn(true);
            $provider->method('getInvalidationDate')->willReturn($date !== null ? new DateTimeImmutable($date) : null);

            return $provider;
        }, $dates);
        $other = static::createStub(InvalidationDateInterface::class);
        $other->method('supportsRoute')->willReturn(false);
        $other->method('getInvalidationDate')->willReturn(new DateTimeImmutable('+10 seconds'));
        $default = static::createStub(CacheTimeServiceInterface::class);
        $default->method('getCacheTime')->willReturn(3600);

        $request = static::createStub(Enlight_Controller_Request_Request::class);
        $request->method('getModuleName')->willReturn('frontend');
        $request->method('getControllerName')->willReturn('detail');
        $request->method('getActionName')->willReturn('index');

        $service = new DynamicCacheTimeService(new CacheRouteGenerationService(), $default, new ArrayObject([$other, ...$providers]));
        static::assertEqualsWithDelta($expected, $service->getCacheTime($request), 5);
    }

    /**
     * @return iterable<string, array{int, list<string|null>}>
     */
    public static function dates(): iterable
    {
        yield 'none' => [3600, [null]];
        yield 'second one' => [300, [null, '+300 seconds']];
        yield 'later one first' => [300, ['+900 seconds', '+300 seconds']];
        yield 'past and far future' => [300, ['-1 day', '+1 day', '+300 seconds']];
    }
}
