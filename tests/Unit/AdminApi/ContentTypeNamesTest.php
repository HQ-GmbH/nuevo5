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

use Nuevo5\AdminApi\ContentType\TypeNames;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;

class ContentTypeNamesTest extends TestCase
{
    /**
     * @param list<string>      $fields
     * @param list<string>|null $stored
     */
    #[DataProvider('names')]
    public function testFirstInvalid(string $name, array $fields, ?array $stored, ?string $expected): void
    {
        $type = (new Type())->setInternalName($name);
        $type->setFields(array_map(static fn (string $field): Field => (new Field())->setName($field), $fields));

        static::assertSame($expected, TypeNames::firstInvalid($type, $stored));
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>|null, ?string}>
     */
    public static function names(): iterable
    {
        yield 'new type' => ['recipes', ['title', 'cooking_time'], null, null];
        yield 'names made from labels' => ['3d_models', ['2nd_title', 'position'], null, null];
        yield 'old type in upper case' => ['OldRecipes', ['Title'], ['Title'], null];
        yield 'type with a space' => ['my recipes', ['title'], null, 'my recipes'];
        yield 'type without a name' => ['', ['title'], null, ''];
        yield 'stored type with a space' => ['my recipes', ['title'], ['title'], 'my recipes'];
        yield 'reserved type' => ['er', ['title'], null, 'er'];
        yield 'long type' => [str_repeat('a', 51), ['title'], null, str_repeat('a', 51)];
        yield 'long stored type' => [str_repeat('a', 51), ['title'], [], null];
        yield 'field with a quote' => ['recipes', ['title', 'cooking`time'], null, 'cooking`time'];
        yield 'stored field with a space' => ['recipes', ['cooking time'], ['cooking time'], 'cooking time'];
        yield 'column of the shop' => ['recipes', ['Created_At'], ['title'], 'Created_At'];
        yield 'stored reserved field' => ['recipes', ['search'], ['search'], null];
        yield 'long field' => ['recipes', [str_repeat('a', 65)], ['title'], str_repeat('a', 65)];
        yield 'line break at the end' => ['recipes', ["title\n"], null, "title\n"];
    }
}
