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

use Closure;
use Nuevo5\Components\Emotion\AutofillConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AutofillConfigTest extends TestCase
{
    private const DEVICES = [0, 1, 2, 3, 4];

    public function testStoredFormAndBack(): void
    {
        $input = self::values();
        $config = AutofillConfig::fromArray($input);
        $json = $config->toJson();

        static::assertSame($input, $config->toArray());
        static::assertSame($input, AutofillConfig::fromJson($json)?->toArray());
        // Usage checks search the column for this form
        static::assertStringContainsString('{"version":1,', $json);
        static::assertStringContainsString('"streamId":12}', $json);
        static::assertStringContainsString('"categoryId":null,"sortingId":3}', $json);
    }

    #[DataProvider('unreadable')]
    public function testUnreadableTextCountsAsOff(?string $json): void
    {
        static::assertNull(AutofillConfig::fromJson($json));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function unreadable(): iterable
    {
        yield 'nothing' => [null];
        yield 'empty' => [''];
        yield 'broken' => ['{"version":1,'];
        yield 'text' => ['"a"'];
        yield 'number' => ['1'];
        yield 'no version' => ['{"active":true}'];
        yield 'other version' => ['{"version":2,"active":true}'];
    }

    public function testReadingCorrectsValuesOutsideTheLimits(): void
    {
        $config = AutofillConfig::fromJson('{"version":1,"active":true,"rows":900,"tiles":{"xl":{"cols":0,"rows":99},"l":7},"sources":['
            . '{"type":"stream"},{"type":"other"},5,{"type":"stream","streamId":4},{"type":"category","categoryId":"x"},{"type":"category","sortingId":"x"}],"loadMore":1}');

        static::assertNotNull($config);
        static::assertSame(AutofillConfig::MAX_ROWS, $config->rows);
        static::assertSame(['cols' => 1, 'rows' => AutofillConfig::MAX_TILE_ROWS], $config->tiles['xl']);
        static::assertSame(['cols' => 1, 'rows' => 2], $config->tiles['l']);
        static::assertSame([['type' => 'stream', 'streamId' => 4], ['type' => 'category', 'categoryId' => null, 'sortingId' => null]], $config->sources);
        static::assertFalse($config->loadMore);
    }

    public function testActiveNeedsSwitchAndSource(): void
    {
        static::assertTrue(AutofillConfig::fromArray(self::values())->active());
        static::assertFalse(AutofillConfig::fromArray(['active' => false] + self::values())->active());
        static::assertFalse(AutofillConfig::fromArray(['sources' => []] + self::values())->active());
    }

    public function testDefaultsAreValidInput(): void
    {
        foreach ([[1, 'fluid'], [4, 'resize'], [6, 'rows'], [12, 'fluid']] as [$cols, $mode]) {
            $defaults = AutofillConfig::defaults($cols, $mode)->toArray();
            static::assertSame([], AutofillConfig::validate($defaults, $cols, $mode, self::DEVICES, true));
            static::assertSame($cols, $defaults['tiles']['xs']['cols']);
            static::assertFalse($defaults['active']);
        }
    }

    /**
     * @param Closure(array<string, mixed>): mixed     $change
     * @param list<array{field: string, code: string}> $errors
     */
    #[DataProvider('inputs')]
    public function testValidate(Closure $change, array $errors, string $mode = 'fluid', bool $hasCategories = true): void
    {
        static::assertSame($errors, AutofillConfig::validate($change(self::values()), 4, $mode, self::DEVICES, $hasCategories));
    }

    /**
     * @return iterable<string, array{0: Closure, 1: list<array{field: string, code: string}>, 2?: string, 3?: bool}>
     */
    public static function inputs(): iterable
    {
        yield 'valid' => [static fn (array $i): array => $i, []];
        yield 'text' => [static fn (array $i): string => 'x', [self::error('', 'type')]];
        yield 'list' => [static fn (array $i): array => [1], [self::error('', 'type')]];
        yield 'missing' => [static function (array $i): array {
            unset($i['active'], $i['loadMore']);

            return $i;
        }, [self::error('.active', 'required'), self::error('.loadMore', 'required')]];
        yield 'unknown' => [static fn (array $i): array => $i + ['version' => 1], [self::error('.version', 'unknown')]];
        yield 'flag' => [static fn (array $i): array => ['noBorder' => 1] + $i, [self::error('.noBorder', 'type')]];
        yield 'rows type' => [static fn (array $i): array => ['rows' => '8'] + $i, [self::error('.rows', 'type')]];
        yield 'rows min' => [static fn (array $i): array => ['rows' => 0] + $i, [self::error('.rows', 'min')]];
        yield 'rows max' => [static fn (array $i): array => ['rows' => 51] + $i, [self::error('.rows', 'max')]];
        yield 'too many tiles' => [static fn (array $i): array => ['rows' => 26] + self::tile($i, 'xl', ['cols' => 1, 'rows' => 1]), [self::error('.rows', 'max')]];
        yield 'tiles type' => [static fn (array $i): array => ['tiles' => 1] + $i, [self::error('.tiles', 'type')]];
        yield 'tile missing' => [static function (array $i): array {
            unset($i['tiles']['m']);

            return $i;
        }, [self::error('.tiles.m', 'required')]];
        yield 'tile cols max' => [static fn (array $i): array => self::tile($i, 's', ['cols' => 5, 'rows' => 1]), [self::error('.tiles.s.cols', 'max')]];
        yield 'tile cols min' => [static fn (array $i): array => self::tile($i, 's', ['cols' => 0, 'rows' => 1]), [self::error('.tiles.s.cols', 'min')]];
        yield 'tile rows max' => [static fn (array $i): array => self::tile($i, 's', ['cols' => 1, 'rows' => 13]), [self::error('.tiles.s.rows', 'max')]];
        yield 'mode rows' => [static fn (array $i): array => ['tiles' => array_fill_keys(AutofillConfig::VIEWS, ['cols' => 1, 'rows' => 1])] + self::tile($i, 'l', ['cols' => 1, 'rows' => 2]), [], 'rows'];
        yield 'mode rows with a higher tile' => [
            static fn (array $i): array => self::tile(['tiles' => array_fill_keys(AutofillConfig::VIEWS, ['cols' => 1, 'rows' => 1])] + $i, 'l', ['cols' => 1, 'rows' => 2]),
            [self::error('.tiles.l.rows', 'max')],
            'rows',
        ];
        yield 'masonry' => [static fn (array $i): array => $i, [self::error('.active', 'unsupported')], 'masonry'];
        yield 'masonry, off' => [static fn (array $i): array => ['active' => false] + $i, [], 'masonry'];
        yield 'no source' => [static fn (array $i): array => ['sources' => []] + $i, [self::error('.sources', 'required')]];
        yield 'no source, off' => [static fn (array $i): array => ['active' => false, 'sources' => []] + $i, []];
        yield 'too many sources' => [
            static fn (array $i): array => ['sources' => array_map(static fn (int $id): array => ['type' => 'stream', 'streamId' => $id], range(1, 6))] + $i,
            [self::error('.sources', 'too_many')],
        ];
        yield 'duplicate' => [
            static fn (array $i): array => ['sources' => [['type' => 'category', 'categoryId' => 5, 'sortingId' => 1], ['type' => 'category', 'categoryId' => 5, 'sortingId' => null]]] + $i,
            [self::error('.sources.1.categoryId', 'duplicate')],
        ];
        yield 'same number of stream and category' => [
            static fn (array $i): array => ['sources' => [['type' => 'category', 'categoryId' => 5, 'sortingId' => null], ['type' => 'stream', 'streamId' => 5]]] + $i,
            [],
        ];
        yield 'source type' => [static fn (array $i): array => ['sources' => [['type' => 'brand'], []]] + $i, [self::error('.sources.0.type', 'option'), self::error('.sources.1.type', 'required')]];
        yield 'stream without ID' => [static fn (array $i): array => ['sources' => [['type' => 'stream', 'streamId' => null]]] + $i, [self::error('.sources.0.streamId', 'type')]];
        yield 'foreign field' => [
            static fn (array $i): array => ['sources' => [['type' => 'stream', 'streamId' => 1, 'sortingId' => 1]]] + $i,
            [self::error('.sources.0.sortingId', 'unknown')],
        ];
        yield 'without categories' => [static fn (array $i): array => $i, [self::error('.sources.1.categoryId', 'required')], 'fluid', false];
    }

    /**
     * @return array{active: bool, rows: int, tiles: array<string, array{cols: int, rows: int}>, sources: list<array<string, int|string|null>>, onlyAvailable: bool, imageOnly: bool, noBorder: bool, loadMore: bool}
     */
    private static function values(): array
    {
        return [
            'active' => true,
            'rows' => 8,
            'tiles' => [
                'xl' => ['cols' => 1, 'rows' => 2],
                'l' => ['cols' => 1, 'rows' => 2],
                'm' => ['cols' => 2, 'rows' => 2],
                's' => ['cols' => 2, 'rows' => 2],
                'xs' => ['cols' => 4, 'rows' => 2],
            ],
            'sources' => [['type' => 'stream', 'streamId' => 12], ['type' => 'category', 'categoryId' => null, 'sortingId' => 3]],
            'onlyAvailable' => true,
            'imageOnly' => false,
            'noBorder' => false,
            'loadMore' => false,
        ];
    }

    /**
     * @param array<string, mixed>        $input
     * @param array{cols: int, rows: int} $tile
     *
     * @return array<string, mixed>
     */
    private static function tile(array $input, string $view, array $tile): array
    {
        $input['tiles'] = [$view => $tile] + (\is_array($input['tiles']) ? $input['tiles'] : []);

        return $input;
    }

    /**
     * @return array{field: string, code: string}
     */
    private static function error(string $field, string $code): array
    {
        return ['field' => 'autofill' . $field, 'code' => $code];
    }
}
