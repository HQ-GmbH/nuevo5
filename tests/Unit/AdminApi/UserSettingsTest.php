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

use InvalidArgumentException;
use LogicException;
use Nuevo5\AdminApi\UserSettings\BackendUserSettings;
use Nuevo5\AdminApi\UserSettings\SettingSchema;
use Nuevo5\AdminApi\UserSettings\UserSetting;
use Nuevo5\AdminApi\UserSettings\UserSettingProviderInterface;
use Nuevo5\AdminApi\UserSettings\UserSettingRegistry;
use Nuevo5\AdminApi\UserSettings\UserSettingStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Schemas of the personal settings (docs/backend/user-settings.md).
 */
class UserSettingsTest extends TestCase
{
    /**
     * @param array<array-key, mixed>                  $value
     * @param list<array{field: string, code: string}> $errors
     */
    #[DataProvider('values')]
    public function testValuesAreChecked(string $name, array $value, array $errors): void
    {
        $setting = self::setting($name);

        static::assertSame($errors, SettingSchema::check($value, $setting->schema));
        static::assertSame($errors === [] ? $value : null, UserSettingStore::decode(json_encode($value, JSON_THROW_ON_ERROR), $setting));
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>, list<array{field: string, code: string}>}>
     */
    public static function values(): iterable
    {
        $view = ['id' => 'a1', 'name' => 'Länder 🌍', 'path' => '/customers', 'query' => ['filter[countryId]' => '2', 'sort' => '-id'], 'hidden' => ['email'], 'extra' => ['ext.acme-reviews.rating']];
        yield 'empty' => ['nuevo5.shell', [], []];
        yield 'shell' => ['nuevo5.shell', ['theme' => 'dark', 'menuHints' => false, 'favorites' => ['orders', 'view:/customers:a1']], []];
        yield 'unknown option' => ['nuevo5.shell', ['theme' => 'pink'], [['field' => 'value.theme', 'code' => 'option']]];
        yield 'wrong type' => ['nuevo5.shell', ['menuHints' => 1], [['field' => 'value.menuHints', 'code' => 'type']]];
        yield 'unknown property' => ['nuevo5.shell', ['x' => 1], [['field' => 'value.x', 'code' => 'unknown']]];
        yield 'name with markup' => ['nuevo5.shell', ['<b>' => 1], [['field' => 'value', 'code' => 'unknown']]];
        yield 'list instead of object' => ['nuevo5.shell', [1], [['field' => 'value', 'code' => 'type']]];
        yield 'twice' => ['nuevo5.shell', ['favorites' => ['a', 'a']], [['field' => 'value.favorites', 'code' => 'duplicate']]];
        yield 'too many' => ['nuevo5.shell', ['favorites' => array_map(strval(...), range(1, 21))], [['field' => 'value.favorites', 'code' => 'max']]];
        yield 'columns' => ['nuevo5.lists', ['hidden' => ['/content-types/0/entries' => ['attr.text1']]], []];
        yield 'columns of no list' => ['nuevo5.lists', ['hidden' => ['../etc' => ['a']]], [['field' => 'value.hidden', 'code' => 'unknown']]];
        yield 'view' => ['nuevo5.views', ['lists' => ['/customers' => [$view]]], []];
        yield 'view without name' => ['nuevo5.views', ['lists' => ['/customers' => [array_diff_key($view, ['name' => 1])]]], [['field' => 'value.lists./customers.0.name', 'code' => 'required']]];
        yield 'view of a foreign page' => ['nuevo5.views', ['lists' => ['/customers' => [['path' => 'https://example.org/'] + $view]]], [['field' => 'value.lists./customers.0.path', 'code' => 'format']]];
        yield 'files per page' => ['nuevo5.media', ['limit' => 1000], [['field' => 'value.limit', 'code' => 'option']]];
    }

    public function testStoredValuesOfAnyKindAreNoError(): void
    {
        $setting = self::setting('nuevo5.media');
        foreach (['', 'x', 'null', '3', '"a"', '[1]', '{"view":"grid"', '{"view":"list"}', str_repeat(' ', 2000) . '{}'] as $json) {
            static::assertNull(UserSettingStore::decode($json, $setting), $json);
        }
    }

    public function testEncodingIsAsciiAndKeepsObjects(): void
    {
        $setting = self::setting('nuevo5.views');
        $value = ['lists' => ['/customers' => [['id' => 'a', 'name' => '🌍', 'path' => '/', 'query' => []]]]];

        static::assertSame('{"lists":{"\/customers":[{"id":"a","name":"\ud83c\udf0d","path":"\/","query":{}}]}}', UserSettingStore::encode($value, $setting));
        static::assertSame('{"lists":{}}', UserSettingStore::encode(['lists' => []], $setting));
    }

    public function testNamesAreUnique(): void
    {
        $this->expectException(LogicException::class);
        (new UserSettingRegistry([new BackendUserSettings(), new BackendUserSettings()]))->all();
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $default
     */
    #[DataProvider('mistakes')]
    public function testMistakesOfTheDeveloper(string $name, array $schema, array $default): void
    {
        $this->expectException(InvalidArgumentException::class);
        new UserSetting($name, $schema, $default);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, array<string, mixed>}>
     */
    public static function mistakes(): iterable
    {
        $schema = ['type' => 'object', 'properties' => ['a' => ['type' => 'boolean']]];
        yield 'foreign name' => ['example', $schema, []];
        yield 'no object' => ['nuevo5.x', ['type' => 'array'], []];
        yield 'required property' => ['nuevo5.x', $schema + ['required' => ['a']], ['a' => true]];
        yield 'wrong default' => ['nuevo5.x', $schema, ['a' => 'yes']];
    }

    public function testUnknownKeywordsAreReported(): void
    {
        $this->expectException(LogicException::class);
        SettingSchema::check('x', ['type' => 'string', 'format' => 'email']);
    }

    public function testAModuleAddsItsOwnSettings(): void
    {
        $provider = new class() implements UserSettingProviderInterface {
            public function getUserSettings(): array
            {
                return [new UserSetting('nuevo5.example', ['type' => 'object', 'properties' => []], [])];
            }
        };

        static::assertContains('nuevo5.example', array_keys((new UserSettingRegistry([new BackendUserSettings(), $provider]))->all()));
    }

    private static function setting(string $name): UserSetting
    {
        $setting = (new UserSettingRegistry([new BackendUserSettings()]))->get($name);
        static::assertNotNull($setting);

        return $setting;
    }
}
