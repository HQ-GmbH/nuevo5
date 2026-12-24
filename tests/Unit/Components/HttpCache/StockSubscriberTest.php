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

use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Nuevo5\Components\HttpCache\StockSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware_Components_Config;

class StockSubscriberTest extends TestCase
{
    /**
     * @return array<string, array{array<string, int|null>, array<string, int>, list<string>}>
     */
    public static function provideChanges(): array
    {
        return [
            'order without visible change' => [['instock' => 9], ['quantity' => 1], []],
            'sold out' => [['instock' => 0], ['quantity' => 1], ['a5']],
            'below the minimum purchase' => [['instock' => 2, 'minpurchase' => 3], ['quantity' => 1], ['a5']],
            'was sold out before' => [['instock' => -2], ['quantity' => 1], []],
            'two orders at the same time' => [['instock' => -1], ['quantity' => 1, 'previousStock' => 1], ['a5']],
            'available again' => [['instock' => 3], ['quantity' => -3], ['a5']],
            'closeout with a shorter selection' => [['instock' => 9, 'laststock' => 1], ['quantity' => 1], ['a5']],
            'closeout with more stock than the selection' => [['instock' => 500, 'laststock' => 1], ['quantity' => 1], []],
            'closeout with an own maximum' => [['instock' => 9, 'laststock' => 1, 'maxpurchase' => 5], ['quantity' => 1], []],
            'closeout available again' => [['instock' => 2, 'laststock' => 1], ['quantity' => -2], ['a5', 'c3', 'c4', 'e2', 'e6', 'a8']],
            'amount unknown' => [['instock' => 9], [], ['a5']],
        ];
    }

    /**
     * @param array<string, int|null> $variant
     * @param array<string, int>      $change
     * @param list<string>            $expected
     */
    #[DataProvider('provideChanges')]
    public function testRenewsOnlyVisibleChanges(array $variant, array $change, array $expected): void
    {
        static::assertSame($expected, $this->change($variant, $change));
    }

    public function testThemeShowsTheStockItself(): void
    {
        static::assertSame(['a5'], $this->change(['instock' => 9], ['quantity' => 1], true));
    }

    /**
     * @param array<string, int|null> $variant
     * @param array<string, int>      $change
     *
     * @return list<string>
     */
    private function change(array $variant, array $change, bool $visible = false): array
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn($variant + ['id' => 7, 'articleID' => 5, 'laststock' => 0, 'minpurchase' => 1, 'maxpurchase' => null, 'purchasesteps' => null]);
        // The query only finds closeout products
        $connection->method('fetchOne')->willReturn(($variant['laststock'] ?? 0) ? '5' : false);
        $connection->method('fetchFirstColumn')->willReturnCallback(static fn (string $sql): array => match (true) {
            str_contains($sql, 's_articles_categories_ro') => ['3', '4'],
            str_contains($sql, 's_articles_similar') => ['8'],
            default => ['SW1', 'SW1.2'],
        });
        $connection->method('fetchAllAssociative')->willReturn([
            ['emotionID' => '2', 'value' => 'SW1.2'],
            ['emotionID' => '6', 'value' => '|SW3|SW1|'],
            ['emotionID' => '7', 'value' => '|SW10|SW1.20|'],
        ]);

        $cacheIds = [];
        $events = static::createStub(Enlight_Event_EventManager::class);
        $events->method('filter')->willReturnCallback(static fn (string $name, bool $value): bool => $value || $visible);
        $events->method('notify')->willReturnCallback(static function (string $name, array $arguments) use (&$cacheIds): void {
            static::assertSame('Shopware_Plugins_HttpCache_InvalidateCacheId', $name);
            $cacheIds[] = $arguments['cacheId'];
        });

        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturnMap([['hideNoInStock', null, true], ['maxPurchase', null, 100]]);

        (new StockSubscriber($connection, $events, $config, new NullLogger()))->onStockChanged(new Enlight_Event_EventArgs(['number' => 'SW1'] + $change));

        return $cacheIds;
    }
}
