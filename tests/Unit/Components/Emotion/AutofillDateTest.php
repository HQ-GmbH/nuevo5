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

namespace Shopware\Tests\Unit\Components\Emotion;

use ArrayIterator;
use DateTimeImmutable;
use Enlight_Controller_Request_RequestTestCase;
use IteratorAggregate;
use Nuevo5\Components\Emotion\AutofillDate;
use PHPUnit\Framework\TestCase;
use Shopware\Components\HttpCache\CacheRouteGenerationService;
use Shopware\Components\HttpCache\CacheTimeServiceInterface;
use Shopware\Components\HttpCache\DynamicCacheTimeService;
use Traversable;

class AutofillDateTest extends TestCase
{
    public function testShortensAndNeverExtends(): void
    {
        $date = new AutofillDate();
        $date->register(1, null);
        $date->register(2, new DateTimeImmutable('+10 minutes'));
        $date->register(3, new DateTimeImmutable('+2 days'));
        $date->register(4, new DateTimeImmutable('-1 day'));

        static::assertEqualsWithDelta(3600, $this->getCacheTime($date, 1, 14400), 2);
        static::assertEqualsWithDelta(600, $this->getCacheTime($date, 2, 14400), 2);
        static::assertEqualsWithDelta(3600, $this->getCacheTime($date, 3, 14400), 2);
        static::assertEqualsWithDelta(3600, $this->getCacheTime($date, 4, 14400), 2);
        static::assertEqualsWithDelta(3600, $this->getCacheTime($date, 1, 14400, 'autofill'), 2);
        static::assertSame(300, $this->getCacheTime($date, 1, 300));
        static::assertNull($this->getCacheTime($date, 1, null));
    }

    public function testOtherWorldsAndRoutesKeepTheirTime(): void
    {
        $date = new AutofillDate();
        $date->register(1, null);

        static::assertSame(14400, $this->getCacheTime($date, 9, 14400));
        static::assertSame(14400, $this->getCacheTime($date, 1, 14400, 'emotionArticleSlider'));
    }

    private function getCacheTime(AutofillDate $date, int $emotionId, ?int $configured, string $action = 'index'): ?int
    {
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setModuleName('widgets')->setControllerName('emotion')->setActionName($action)->setParams(['emotionId' => (string) $emotionId]);
        $cacheTime = static::createStub(CacheTimeServiceInterface::class);
        $cacheTime->method('getCacheTime')->willReturn($configured);
        $providers = new class($date) implements IteratorAggregate {
            public function __construct(private readonly AutofillDate $date)
            {
            }

            public function getIterator(): Traversable
            {
                return new ArrayIterator([$this->date]);
            }
        };

        return (new DynamicCacheTimeService(new CacheRouteGenerationService(), $cacheTime, $providers))->getCacheTime($request);
    }
}
