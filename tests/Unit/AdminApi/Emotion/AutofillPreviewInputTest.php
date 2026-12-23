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

use Nuevo5\AdminApi\Emotion\AutofillPreviewInput;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Emotion\AutofillConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks of the request for the preview of automatically filled areas (docs/admin-api/emotion-autofill.md).
 */
class AutofillPreviewInputTest extends TestCase
{
    private const AREA = ['startRow' => 1, 'startCol' => 1, 'endRow' => 2, 'endCol' => 4];

    public function testAreasPerView(): void
    {
        $other = ['startRow' => 3] + self::AREA;
        $input = AutofillPreviewInput::fromBody(['elements' => [
            ['position' => self::AREA, 'viewports' => ['xl' => ['visible' => true] + $other, 'm' => ['visible' => false]]],
            // A view that is not named is like the next narrower one, without one and without "position" it is free
            ['viewports' => ['m' => ['visible' => true] + self::AREA]],
            [],
        ], 'articleNumbers' => ['10', 'SW1', '10']] + self::body());

        static::assertEquals([['xl' => $other, 's' => self::AREA, 'xs' => self::AREA], ['xl' => self::AREA, 'l' => self::AREA, 'm' => self::AREA], []], $input->elements);
        static::assertSame(['10', 'SW1'], $input->articleNumbers);
        static::assertFalse($input->namesStream());
    }

    /**
     * @param array<string, mixed>                     $changes
     * @param list<array{field: string, code: string}> $expected
     */
    #[DataProvider('errors')]
    public function testErrors(array $changes, array $expected): void
    {
        try {
            AutofillPreviewInput::fromBody(array_filter($changes + self::body(), static fn (mixed $value): bool => $value !== null));
            static::fail('No error');
        } catch (ProblemException $problem) {
            static::assertSame($expected, $problem->toArray()['errors']);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<array{field: string, code: string}>}>
     */
    public static function errors(): iterable
    {
        yield 'grid' => [['cols' => 13, 'mode' => 'grid'], [['field' => 'cols', 'code' => 'max'], ['field' => 'mode', 'code' => 'option']]];
        yield 'missing' => [['devices' => null, 'categoryIds' => null, 'autofill' => null], [['field' => 'devices', 'code' => 'required'], ['field' => 'categoryIds', 'code' => 'required'], ['field' => 'autofill', 'code' => 'required']]];
        yield 'devices' => [['devices' => [0, 0, 5]], [['field' => 'devices.1', 'code' => 'duplicate'], ['field' => 'devices.2', 'code' => 'option']]];
        yield 'no device' => [['devices' => []], [['field' => 'devices', 'code' => 'required']]];
        yield 'too many elements' => [['elements' => array_fill(0, AutofillPreviewInput::MAX_ELEMENTS + 1, [])], [['field' => 'elements', 'code' => 'too_many']]];
        yield 'too many numbers' => [['articleNumbers' => array_fill(0, AutofillPreviewInput::MAX_NUMBERS + 1, 'x')], [['field' => 'articleNumbers', 'code' => 'too_many']]];
        yield 'row' => [['elements' => [['position' => ['endRow' => 1001] + self::AREA]]], [['field' => 'elements.0.position.endRow', 'code' => 'max']]];
        yield 'view' => [['elements' => [['viewports' => ['xxl' => [], 'xl' => self::AREA], 'id' => 1]]], [['field' => 'elements.0.id', 'code' => 'unknown'], ['field' => 'elements.0.viewports.xxl', 'code' => 'unknown'], ['field' => 'elements.0.viewports.xl.visible', 'code' => 'required']]];
        yield 'number' => [['articleNumbers' => [1]], [['field' => 'articleNumbers.0', 'code' => 'type']]];
        yield 'no category for the source' => [['categoryIds' => []], [['field' => 'autofill.sources.0.categoryId', 'code' => 'required']]];
        yield 'unknown field' => [['rows' => 3], [['field' => 'rows', 'code' => 'unknown']]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function body(): array
    {
        return [
            'cols' => 4, 'mode' => 'fluid', 'devices' => [0, 4], 'categoryIds' => [5], 'shopId' => 1,
            'autofill' => [
                'active' => true, 'rows' => 4, 'tiles' => array_fill_keys(AutofillConfig::VIEWS, ['cols' => 1, 'rows' => 1]),
                'sources' => [['type' => 'category', 'categoryId' => null, 'sortingId' => null]],
                'onlyAvailable' => false, 'imageOnly' => false, 'noBorder' => false, 'loadMore' => false,
            ],
        ];
    }
}
