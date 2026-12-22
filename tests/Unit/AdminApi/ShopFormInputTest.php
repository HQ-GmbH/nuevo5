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

use Nuevo5\AdminApi\ShopForm\FieldInput;
use Nuevo5\AdminApi\ShopForm\FormInput;
use Nuevo5\AdminApi\ShopForm\Placeholders;
use Nuevo5\AdminApi\Usage\LinkSearch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Forms of the shop, their fields and the placeholders of their mails (docs/backend/forms.md).
 */
class ShopFormInputTest extends TestCase
{
    private const FORM = [
        'id' => 5, 'name' => ' Contact ', 'active' => 1, 'email' => 'not an address', 'email_subject' => 'Contact', 'email_template' => '', 'text' => '', 'text2' => '',
        'meta_title' => '', 'meta_keywords' => '', 'meta_description' => '', 'shop_ids' => '|1|9|',
    ];

    private const FIELD = ['id' => 3, 'name' => 'straße', 'label' => '', 'typ' => 'alphanumeric', 'class' => '1a', 'value' => '"x"', 'note' => '', 'error_msg' => '', 'required' => 0];

    public function testANewFormNeedsWhatTheMailNeeds(): void
    {
        $required = [['name', 'required'], ['email', 'required'], ['emailSubject', 'required'], ['emailTemplate', 'required']];
        static::assertSame($required, self::errors(FormInput::check([], null, [1])));
        static::assertSame($required, self::errors(FormInput::check(['name' => ' ', 'email' => '', 'emailSubject' => null, 'emailTemplate' => "\n"], null, [1])));

        $html = " <p onclick=\"a\">{x}</p>\r\n";
        $checked = FormInput::check(['name' => ' Contact ', 'email' => 'a@example.org ,b@example.org,a@example.org', 'emailSubject' => 'x', 'emailTemplate' => "a\r\n", 'text' => $html, 'shopIds' => [1, 1], 'active' => true], null, [1]);
        static::assertSame([], $checked['errors']);
        static::assertSame(['name' => 'Contact', 'email' => 'a@example.org, b@example.org', 'email_subject' => 'x', 'email_template' => "a\r\n", 'text' => $html, 'shop_ids' => '|1|', 'active' => true], $checked['values']);
    }

    public function testStoredValuesOfAFormAreAccepted(): void
    {
        $checked = FormInput::check(['name' => ' Contact ', 'email' => 'not an address', 'emailTemplate' => '', 'shopIds' => [1, 9]], self::FORM, [1]);
        static::assertSame([], $checked['errors']);
        static::assertSame(' Contact ', $checked['values']['name']);
        static::assertSame([1, 9], FormInput::shopIds('|1|9|'));
        static::assertSame([], FormInput::shopIds(null));
    }

    #[DataProvider('invalidForms')]
    public function testInvalidForms(string $field, mixed $value, string $code): void
    {
        static::assertSame([[$field, $code]], self::errors(FormInput::check([$field => $value], self::FORM, [1])));
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function invalidForms(): iterable
    {
        yield 'one of the addresses' => ['email', 'a@example.org, b', 'invalid'];
        yield 'trailing comma' => ['email', 'a@example.org,', 'invalid'];
        yield 'line break in the subject' => ['emailSubject', "a\nBcc: b@example.org", 'invalid'];
        yield 'too long' => ['metaTitle', str_repeat('a', 256), 'length'];
        yield 'number as text' => ['name', 5, 'type'];
        yield 'emoji' => ['name', "Contact \u{1F600}", 'characters'];
        yield 'unknown shop' => ['shopIds', [2], 'not_found'];
        yield 'shop as text' => ['shopIds', ['1'], 'type'];
        yield 'active as number' => ['active', 1, 'type'];
        yield 'unknown field' => ['isocode', 'de', 'unknown'];
    }

    public function testDefaultsOfANewField(): void
    {
        $checked = FieldInput::check(['name' => 'city', 'label' => ' City '], null, []);
        static::assertSame([], $checked['errors']);
        static::assertSame(['name' => 'city', 'label' => 'City', 'typ' => 'text', 'class' => 'normal', 'value' => ''], self::sorted($checked['values']));
        static::assertSame('1', FieldInput::check(['name' => 'ok', 'label' => 'Ok', 'type' => 'checkbox'], null, [])['values']['value']);

        $pair = FieldInput::check(['name' => 'zip;city', 'label' => 'Zip;City', 'type' => 'text2', 'value' => 'x'], null, ['street']);
        static::assertSame([], $pair['errors']);
        static::assertSame(['strasse;nr', ''], [$pair['values']['class'], $pair['values']['value']]);
        static::assertSame('A;B', FieldInput::check(['name' => 'a', 'label' => 'A', 'type' => 'radio', 'value' => ' A ;;B;A'], null, [])['values']['value']);
    }

    /**
     * Also a type of a plugin and names and values that are no longer allowed.
     */
    public function testStoredValuesOfAFieldAreAccepted(): void
    {
        $checked = FieldInput::check(['name' => 'straße', 'type' => 'alphanumeric', 'class' => '1a', 'value' => '"x"', 'label' => '', 'note' => 'New'], self::FIELD, ['other']);
        static::assertSame([], $checked['errors']);
        static::assertSame('New', $checked['values']['note']);
        // Another type looks at everything that depends on it
        static::assertSame([['name', 'invalid'], ['class', 'invalid'], ['value', 'invalid']], self::errors(FieldInput::check(['type' => 'text'], self::FIELD, [])));
    }

    public function testAnotherTypeGetsItsClass(): void
    {
        $stored = ['name' => 'street;no', 'label' => 'Street;No', 'typ' => 'text2', 'class' => 'strasse;nr'] + self::FIELD;
        $checked = FieldInput::check(['type' => 'text', 'name' => 'street', 'value' => ''], $stored, []);
        static::assertSame([], $checked['errors']);
        static::assertSame('normal', $checked['values']['class']);
        static::assertSame([['name', 'pair'], ['class', 'invalid']], self::errors(FieldInput::check(['type' => 'text2', 'class' => 'normal'], ['name' => 'a', 'label' => 'A', 'typ' => 'text', 'class' => 'normal', 'value' => ''] + self::FIELD, [])));
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidFields')]
    public function testInvalidFields(array $body, string $field, string $code): void
    {
        static::assertSame([[$field, $code]], self::errors(FieldInput::check($body + ['name' => 'a', 'label' => 'A'], null, ['Email', 'zip', 'city'])));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidFields(): iterable
    {
        yield 'no name' => [['name' => ''], 'name', 'required'];
        yield 'taken without regard to case' => [['name' => 'email'], 'name', 'taken'];
        yield 'one of two taken' => [['name' => 'street;ZIP', 'type' => 'text2'], 'name', 'taken'];
        yield 'twice the same' => [['name' => 'x;X', 'type' => 'text2'], 'name', 'taken'];
        yield 'parameter of the page' => [['name' => 'Submit'], 'name', 'reserved'];
        yield 'space' => [['name' => 'my name'], 'name', 'invalid'];
        yield 'dot' => [['name' => 'my.name'], 'name', 'invalid'];
        yield 'markup' => [['name' => 'a"><script>'], 'name', 'invalid'];
        yield 'two names for one input' => [['name' => 'x;y'], 'name', 'invalid'];
        yield 'one name for two inputs' => [['type' => 'text2'], 'name', 'pair'];
        yield 'markup in class' => [['class' => 'a" onfocus="b'], 'class', 'invalid'];
        yield 'markup in value' => [['value' => '"><b>'], 'value', 'invalid'];
        yield 'no answers' => [['type' => 'select', 'value' => ' ; '], 'value', 'required'];
        yield 'answer 0' => [['type' => 'radio', 'value' => '0;1'], 'value', 'zero'];
        yield 'checkbox without value' => [['type' => 'checkbox', 'value' => ''], 'value', 'required'];
        yield 'checkbox with 0' => [['type' => 'checkbox', 'value' => '0'], 'value', 'zero'];
        yield 'no date' => [['type' => 'date', 'value' => '2026-02-30'], 'value', 'invalid'];
        yield 'type the shop does not send' => [['type' => 'file'], 'type', 'option'];
        yield 'no label' => [['label' => ' '], 'label', 'required'];
        yield 'two inputs without labels' => [['name' => 'x;y', 'type' => 'text2', 'label' => ';'], 'label', 'required'];
        yield 'second input without a label' => [['name' => 'x;y', 'type' => 'text2', 'label' => 'X; '], 'label', 'required'];
        yield 'required but invisible' => [['type' => 'hidden', 'required' => true], 'required', 'hidden'];
        yield 'too long' => [['note' => str_repeat('a', 256)], 'note', 'length'];
        yield 'required as number' => [['required' => 1], 'required', 'type'];
        yield 'unknown field' => [['position' => 1], 'position', 'unknown'];
    }

    public function testFindsWhatTheShopDoesNotReplace(): void
    {
        $names = ['Email', 'zip', 'city'];
        static::assertSame(['zip', 'city'], Placeholders::names('text2', 'zip;city'));
        static::assertSame([], Placeholders::problems('emailTemplate', "{sVars.Email} {sVars.zip} {sIP} {sDateTime} {sShopname}\n{ } { x: 1 } 3 < 4", $names));

        $text = "Shop {\$sShopname}\n{sVars.email} {Email}\n{sVars.zip;city}\n{sVars.gone}\n{if \$x}a{else}b{/if}\n<b>x</b>{config name=shopName}";
        static::assertSame([
            ['unknown', 1, '{$sShopname}', '{sShopname}'],
            ['unknown', 2, '{sVars.email}', '{sVars.Email}'],
            ['unknown', 2, '{Email}', '{sVars.Email}'],
            ['unknown', 3, '{sVars.zip;city}', '{sVars.zip} {sVars.city}'],
            ['unknown', 4, '{sVars.gone}', null],
            ['smarty', 5, '{if $x}', null],
            ['smarty', 5, '{else}', null],
            ['smarty', 5, '{/if}', null],
            ['html', 6, '<b>', null],
            ['html', 6, '</b>', null],
            ['unknown', 6, '{config name=shopName}', '{sShopname}'],
        ], array_map(static fn (array $problem): array => [$problem['code'], $problem['line'], $problem['text'], $problem['suggestion']], Placeholders::problems('emailTemplate', $text, $names)));
    }

    public function testRenamesAndFillsPlaceholders(): void
    {
        static::assertSame('{sVars.b} {sVars.a} {sVars.ab}', Placeholders::rename('{sVars.a} {sVars.b} {sVars.ab}', ['a' => 'b', 'b' => 'a']));
        static::assertSame('(A) x N5 {if}', Placeholders::fill('{sVars.a} <b>x</b> {sShopname} {if}', ['a' => '(A)'], ['sShopname' => 'N5']));
    }

    public function testFindsLinksToForms(): void
    {
        static::assertSame([5, 16, 8, 45], LinkSearch::linkedIds('sFid', 'shopware.php?sViewport=forms&sFid=5 {url controller=forms sFid=16} {url controller=\'forms\' sFid=\'8\'} /forms/index/sFid/45 sCustom=9'));
    }

    /**
     * @param array{errors: list<array{field: string, code: string}>, ...} $checked
     *
     * @return list<array{string, string}>
     */
    private static function errors(array $checked): array
    {
        return array_map(static fn (array $error): array => [$error['field'], $error['code']], $checked['errors']);
    }

    /**
     * @param array<string, string|int> $values
     *
     * @return array<string, string|int>
     */
    private static function sorted(array $values): array
    {
        return array_replace(array_intersect_key(['name' => '', 'label' => '', 'typ' => '', 'class' => '', 'value' => ''], $values), $values);
    }
}
