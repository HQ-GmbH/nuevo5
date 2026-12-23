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
use Nuevo5\AdminApi\Emotion\EmotionValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\OpenApi\OpenApiDescription;
use Shopware\Tests\Unit\AdminApi\AdminApiModules;

/**
 * Format of a whole shopping world (docs/admin-api/emotions.md) and its example fixtures/emotion.json, which the new
 * backend also uses as test data.
 */
class EmotionFormatTest extends TestCase
{
    private const EXAMPLE = __DIR__ . '/fixtures/emotion.json';

    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    public function testExampleIsTheFormatOfTheRows(): void
    {
        $example = json_decode((string) file_get_contents(self::EXAMPLE), true, 512, JSON_THROW_ON_ERROR);
        static::assertIsArray($example);
        $presented = json_decode((string) json_encode(EmotionFormat::present(EmotionRows::raw(), EmotionRows::translatedShops()), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        static::assertIsArray($presented);
        // Attributes, children, addresses and media come from other tables
        static::assertSame($presented, array_intersect_key($example, $presented));
        static::assertSame(['id', 'changed', 'modifiedAt', 'createdAt', 'settings', 'autofill', 'attributes', 'elements', 'children', 'addresses', 'media'], array_keys($example));
        static::assertSame(
            ['media/image/example-start.jpg', 'media/image/example-spring.jpg', 'media/image/example-summer.jpg'],
            EmotionFormat::mediaPaths(EmotionRows::raw(), ['mediaselectionfield'])
        );
    }

    public function testExampleIsAsDescribed(): void
    {
        $example = json_decode((string) file_get_contents(self::EXAMPLE), false, 512, JSON_THROW_ON_ERROR);
        static::assertSame([], OpenApiDescription::fromFile(AdminApiModules::GUIDE_DIR . '/openapi.yaml')->checkComponent('Emotion', $example));
    }

    public function testFingerprint(): void
    {
        $raw = EmotionRows::raw();
        $changed = EmotionFormat::fingerprint($raw);

        $same = $raw;
        // Not part of the shopping world
        $same['emotion'] = ['userID' => 7, 'modified' => '2026-12-23 08:00:00', 'preview_secret' => 'x'] + $same['emotion'];
        // Rows with an empty value, as a translation creates them
        $same['values'][] = ['id' => 900, 'emotionID' => 12, 'elementID' => 104, 'componentID' => 11, 'fieldID' => 38, 'value' => ''];
        $same['values'][] = ['id' => 901, 'emotionID' => 12, 'elementID' => 101, 'componentID' => 3, 'fieldID' => 7, 'value' => 'null'];
        // The driver may return numbers as text
        $same['elements'][0]['start_row'] = '1';
        static::assertSame($changed, EmotionFormat::fingerprint($same));

        foreach ([
            'setting' => static function (array &$other): void { $other['emotion']['cols'] = 3; },
            'column of a later version' => static function (array &$other): void { $other['emotion']['later'] = '{}'; },
            'position' => static function (array &$other): void { $other['elements'][1]['start_col'] = 2; },
            'view' => static function (array &$other): void { $other['viewports'][0]['visible'] = 0; },
            'value' => static function (array &$other): void { $other['values'][0]['value'] = 'media/image/other.jpg'; },
            'value of a field that does not exist' => static function (array &$other): void { $other['values'][19]['value'] = 'y'; },
            'category' => static function (array &$other): void { $other['categoryIds'][] = 5; },
            'shop' => static function (array &$other): void { $other['shopIds'][] = 1; },
            'free text field' => static function (array &$other): void { $other['attributes']['example_text'] = 'a'; },
        ] as $case => $change) {
            $other = $raw;
            $change($other);
            static::assertNotSame($changed, EmotionFormat::fingerprint($other), $case);
        }
    }

    public function testAutofill(): void
    {
        $raw = EmotionRows::raw();
        $raw['emotion']['autofill'] = '{"version":1,"active":true,"rows":3,"sources":[{"type":"stream","streamId":4},{"type":"other"}]}';
        $autofill = EmotionFormat::present($raw)['autofill'];
        static::assertIsArray($autofill);
        static::assertArrayNotHasKey('version', $autofill);
        static::assertSame([true, 3, [['type' => 'stream', 'streamId' => 4]]], [$autofill['active'], $autofill['rows'], $autofill['sources']]);
        foreach ([null, '', '{broken', '{"version":2,"active":true}'] as $stored) {
            $raw['emotion']['autofill'] = $stored;
            static::assertNull(EmotionFormat::present($raw)['autofill']);
        }
    }

    public function testStoredLists(): void
    {
        static::assertSame([4, 7], EmotionFormat::ids('|4||7|4|x|0|'));
        static::assertSame([0, 3, 4], EmotionFormat::numbers('0, 3,4'));
        static::assertSame([], EmotionFormat::ids(null));
        static::assertSame([], EmotionFormat::numbers(''));
    }

    /**
     * @param array{value: mixed, invalid?: true} $presented
     */
    #[DataProvider('values')]
    public function testValues(?string $stored, bool $json, array $presented, bool $empty): void
    {
        static::assertSame($presented, EmotionValues::present($stored, $json));
        static::assertSame($empty, EmotionValues::isEmpty($stored, $json));
        static::assertTrue(EmotionValues::isUnchanged($stored, $presented['value'], $json));
        static::assertFalse(EmotionValues::isUnchanged($stored, 'other', $json));
    }

    /**
     * @return iterable<string, array{0: string|null, 1: bool, 2: array{value: mixed, invalid?: true}, 3: bool}>
     */
    public static function values(): iterable
    {
        yield 'text' => [" a\r\n", false, ['value' => " a\r\n"], false];
        yield 'empty text' => ['', false, ['value' => ''], true];
        yield 'no text' => [null, false, ['value' => null], true];
        yield 'text that looks like JSON' => ['[1]', false, ['value' => '[1]'], false];
        yield 'list' => ['[{"b":1,"a":"\u00e4"}]', true, ['value' => [['b' => 1, 'a' => 'ä']]], false];
        yield 'empty list' => ['[]', true, ['value' => []], false];
        yield 'null' => ['null', true, ['value' => null], true];
        yield 'empty JSON' => ['', true, ['value' => null], true];
        yield 'empty JSON text' => ['""', true, ['value' => null], true];
        yield 'no JSON' => [null, true, ['value' => null], true];
        yield 'broken JSON' => ['[{', true, ['value' => '[{', 'invalid' => true], false];
    }

    public function testUnchangedValuesKeepTheirSpelling(): void
    {
        static::assertTrue(EmotionValues::isUnchanged('[ {"x": 1.0, "y": "2"} ]', [['y' => '2', 'x' => 1]], true));
        static::assertFalse(EmotionValues::isUnchanged('[{"x":1}]', [['x' => '1']], true));
        static::assertFalse(EmotionValues::isUnchanged('[1,2]', [2, 1], true));
        static::assertTrue(EmotionValues::isUnchanged('', null, false));
        static::assertFalse(EmotionValues::isUnchanged('1', '1.0', false));
    }

    public function testStorage(): void
    {
        static::assertSame('[]', EmotionValues::toStorage(null, true));
        static::assertSame('[]', EmotionValues::toStorage('', true));
        static::assertSame('[{"path":"media\/image\/\u00e4.jpg"}]', EmotionValues::toStorage([['path' => 'media/image/ä.jpg']], true));
        static::assertSame('', EmotionValues::toStorage(null, false));
        static::assertSame('5', EmotionValues::toStorage('5', false));
        $before = '[{"id":1,"plugin":{}},{"id":2,"list":[],"plugin":{"a":{}}}]';
        $sent = [['id' => 2, 'list' => [], 'plugin' => ['a' => []]], ['id' => 1, 'plugin' => [], 'title' => 'new']];
        static::assertSame('[{"id":2,"list":[],"plugin":{"a":{}}},{"id":1,"plugin":{},"title":"new"}]', EmotionValues::toStorage($sent, true, $before), 'empty objects stay objects, also in rows that moved');
        static::assertTrue(EmotionValues::isJson('JSON'));
        static::assertFalse(EmotionValues::isJson(''));
    }
}
