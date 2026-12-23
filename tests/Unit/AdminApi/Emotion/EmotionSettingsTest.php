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

namespace Shopware\Tests\Unit\AdminApi\Emotion;

use Nuevo5\AdminApi\Emotion\EmotionFormat;
use Nuevo5\AdminApi\Emotion\EmotionSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Settings of a shopping world: what is equal is no change, everything else is checked.
 */
class EmotionSettingsTest extends TestCase
{
    public function testTheStoredSettingsAreNoChange(): void
    {
        $stored = self::stored(['cols' => 40, 'mode' => 'masonry', 'name' => '', 'templateId' => null, 'categoryIds' => [900], 'landingPage' => false, 'validFrom' => '2026-12-01T08:00:00+01:00']);
        static::assertSame(['values' => [], 'errors' => []], self::check($stored, $stored));
        static::assertSame(['values' => [], 'errors' => []], self::check(['validFrom' => '2026-12-01T07:00:00Z', 'devices' => array_reverse($stored['devices'])], $stored));
    }

    public function testTimes(): void
    {
        $stored = self::stored(['validFrom' => null, 'validTo' => null]);
        $values = self::check(['validFrom' => '2026-12-01', 'validTo' => '2026-12-24'], $stored)['values'];
        static::assertSame(['2026-12-01 00:00:00', '2026-12-24 23:59:59'], [date('Y-m-d H:i:s', (int) strtotime($values['validFrom'])), date('Y-m-d H:i:s', (int) strtotime($values['validTo']))]);
        static::assertSame([null], array_values(self::check(['validTo' => null], self::stored(['validTo' => '2026-12-01T08:00:00+01:00']))['values']));
    }

    public function testOnlyInTheListingShowsTheListing(): void
    {
        $stored = self::stored(['showListing' => false, 'listingVisibility' => 'only_start']);
        static::assertSame(['listingVisibility' => 'only_listing', 'showListing' => true], self::check(['listingVisibility' => 'only_listing'], $stored)['values']);
    }

    public function testNewShoppingWorlds(): void
    {
        static::assertSame([['field' => 'settings.name', 'code' => 'required'], ['field' => 'settings.categoryIds', 'code' => 'required']], self::check([], null)['errors']);
        static::assertSame([], self::check(['name' => 'A', 'categoryIds' => [1]], null)['errors']);
        static::assertSame([], self::check(['name' => 'A', 'landingPage' => true], null)['errors']);
        static::assertSame([['field' => 'settings.shopIds', 'code' => 'required']], self::check(['name' => 'A', 'landingPage' => true, 'active' => true], null)['errors']);
        static::assertSame([], self::check(['name' => 'A', 'landingPage' => true, 'active' => true, 'parentId' => 5], null)['errors']);
    }

    public function testListsWithoutIdsAreNull(): void
    {
        static::assertSame([null, '|3|1|'], [EmotionSettings::column([]), EmotionSettings::column([3, 1])]);
        // An empty text in the database is read as an empty list, only null replaces it
        $stored = self::stored(['customerStreamIds' => []]);
        static::assertSame([], self::check(['customerStreamIds' => []], $stored)['values']);
        static::assertSame(['customerStreamIds' => []], self::check(['customerStreamIds' => null], $stored)['values']);
        static::assertSame([['field' => 'settings.replacementIds', 'code' => 'type']], self::check(['replacementIds' => null], $stored)['errors']);
    }

    /**
     * @param array<string, mixed> $sent
     */
    #[DataProvider('invalid')]
    public function testInvalidSettings(array $sent, string $field, string $code): void
    {
        $stored = self::stored(['landingPage' => false, 'categoryIds' => [1, 900], 'validFrom' => '2026-12-01T08:00:00+01:00', 'validTo' => null]);
        static::assertSame([['field' => 'settings.' . $field, 'code' => $code]], self::check($sent, $stored)['errors']);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalid(): iterable
    {
        yield 'unknown setting' => [['autofill' => null], 'autofill', 'unknown'];
        yield 'empty name' => [['name' => ' '], 'name', 'required'];
        yield 'long name' => [['name' => str_repeat('ä', 256)], 'name', 'length'];
        yield 'name that cannot be stored' => [['name' => "a\u{1F600}"], 'name', 'characters'];
        yield 'long description' => [['seoDescription' => str_repeat('ä', 32768)], 'seoDescription', 'length'];
        yield 'flag as number' => [['active' => 1], 'active', 'type'];
        yield 'position' => [['position' => 0], 'position', 'min'];
        yield 'columns' => [['cols' => 13], 'cols', 'max'];
        yield 'old mode' => [['mode' => 'masonry'], 'mode', 'option'];
        yield 'no view' => [['devices' => []], 'devices', 'required'];
        yield 'unknown view' => [['devices' => [5]], 'devices', 'option'];
        yield 'view twice' => [['devices' => [1, 1]], 'devices', 'duplicate'];
        yield 'unknown category' => [['categoryIds' => [900, 901]], 'categoryIds', 'not_found'];
        yield 'no category' => [['categoryIds' => []], 'categoryIds', 'required'];
        yield 'no date' => [['validTo' => '2026-02-30'], 'validTo', 'type'];
        yield 'before the start' => [['validTo' => '2026-12-01T08:00:00+01:00'], 'validTo', 'min'];
        yield 'no template' => [['templateId' => null], 'templateId', 'required'];
        yield 'master' => [['parentId' => '3'], 'parentId', 'type'];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private static function stored(array $changes): array
    {
        return $changes + EmotionFormat::present(EmotionRows::raw())['settings'];
    }

    /**
     * Records up to number 899 exist.
     *
     * @param array<string, mixed>      $sent
     * @param array<string, mixed>|null $stored
     *
     * @return array{values: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    private static function check(array $sent, ?array $stored): array
    {
        return EmotionSettings::check($sent, $stored, static fn (string $name, array $ids): array => array_values(array_filter($ids, static fn (int $id): bool => $id < 900)));
    }
}
