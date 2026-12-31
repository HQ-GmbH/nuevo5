<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Unit\Plugin\Frontend\InputFilter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use Shopware_Plugins_Frontend_InputFilter_Bootstrap;
use voku\helper\AntiXSS;

class FilterTest extends TestCase
{
    /**
     * @var \PHPUnit\Framework\MockObject\Stub&Shopware_Plugins_Frontend_InputFilter_Bootstrap
     */
    private \PHPUnit\Framework\MockObject\Stub $inputFilter;

    /**
     * {@inheritdoc}
     */
    public function setUp(): void
    {
        $this->inputFilter = static::createStub(Shopware_Plugins_Frontend_InputFilter_Bootstrap::class);
    }

    public static function sqlProvider(): array
    {
        return [
            ['SELECT * FROM s_core_auth'],
            ['SELECT * FROM s_order_details'],
            ['SELECT * FROM benchmark.foo'],
            ["INSERT INTO foo (bar) VALUES ('moo')"],
            ["REPLACE INSERT INTO foo (bar) VALUES ('moo')"],
            ["REPLACE INTO foo (bar) VALUES ('moo')"],
            ['UPDATE foo SET a=2 WHERE x=y'],
            ['DELETE FROM foo WHERE id > 1'],
            ['ALTER TABLE foo ADD COLUMN bar int(1)'],
            ['RENAME TABLE foo TO foobar'],
            ['CREATE TABLE foobar (id int(11))'],
            ['DROP TABLE foobar'],
            ['TRUNCATE TABLE foobar'],
            ['ALTER DATABASE `shopware` UPGRADE DATA DIRECTORY NAME;'],
            ['RENAME DATABASE shopware TO shopware_foo'],
            ['SELECT * FROM s_user UNION ALL SELECT * FROM s_user_addresses'],
            ["SELECT CONCAT(CHAR(60),CHAR(63),CHAR(112),CHAR(104),CHAR(112),CHAR(32),CHAR(115),CHAR(121),CHAR(115),CHAR(116),CHAR(101),CHAR(109),CHAR(40),CHAR(36),CHAR(95),CHAR(71),CHAR(69),CHAR(84),CHAR(91),CHAR(39),CHAR(99),CHAR(111),CHAR(109),CHAR(109),CHAR(97),CHAR(110),CHAR(100),CHAR(39),CHAR(93),CHAR(41),CHAR(59),CHAR(32),CHAR(63),CHAR(62)) INTO   OUTFILE '/var/www/backdoor.php'"],
            ["SELECT CONCAT(CHAR(60),CHAR(63),CHAR(112),CHAR(104),CHAR(112),CHAR(32),CHAR(115),CHAR(121),CHAR(115),CHAR(116),CHAR(101),CHAR(109),CHAR(40),CHAR(36),CHAR(95),CHAR(71),CHAR(69),CHAR(84),CHAR(91),CHAR(39),CHAR(99),CHAR(111),CHAR(109),CHAR(109),CHAR(97),CHAR(110),CHAR(100),CHAR(39),CHAR(93),CHAR(41),CHAR(59),CHAR(32),CHAR(63),CHAR(62)) INTO   OUTFILE '/var/www/backdoor.php'"],
            ["SELECT CONCAT(CHAR(60),CHAR(63),CHAR(112),CHAR(104),CHAR(112),CHAR(32),CHAR(115),CHAR(121),CHAR(115),CHAR(116),CHAR(101),CHAR(109),CHAR(40),CHAR(36),CHAR(95),CHAR(71),CHAR(69),CHAR(84),CHAR(91),CHAR(39),CHAR(99),CHAR(111),CHAR(109),CHAR(109),CHAR(97),CHAR(110),CHAR(100),CHAR(39),CHAR(93),CHAR(41),CHAR(59),CHAR(32),CHAR(63),CHAR(62)) INTO OUTFILE '/var/www/backdoor.php'"],
            ["SELECT CONCAT(CHAR(60),CHAR(63),CHAR(112),CHAR(104),CHAR(112),CHAR(32),CHAR(115),CHAR(121),CHAR(115),CHAR(116),CHAR(101),CHAR(109),CHAR(40),CHAR(36),CHAR(95),CHAR(71),CHAR(69),CHAR(84),CHAR(91),CHAR(39),CHAR(99),CHAR(111),CHAR(109),CHAR(109),CHAR(97),CHAR(110),CHAR(100),CHAR(39),CHAR(93),CHAR(41),CHAR(59),CHAR(32),CHAR(63),CHAR(62)) INTO   DUMPFILE '/var/www/backdoor.php'"],
            ["SELECT CONCAT(CHAR(60),CHAR(63),CHAR(112),CHAR(104),CHAR(112),CHAR(32),CHAR(115),CHAR(121),CHAR(115),CHAR(116),CHAR(101),CHAR(109),CHAR(40),CHAR(36),CHAR(95),CHAR(71),CHAR(69),CHAR(84),CHAR(91),CHAR(39),CHAR(99),CHAR(111),CHAR(109),CHAR(109),CHAR(97),CHAR(110),CHAR(100),CHAR(39),CHAR(93),CHAR(41),CHAR(59),CHAR(32),CHAR(63),CHAR(62)) INTO   DUMPFILE '/var/www/backdoor.php'"],
            ["SELECT CONCAT(CHAR(60),CHAR(63),CHAR(112),CHAR(104),CHAR(112),CHAR(32),CHAR(115),CHAR(121),CHAR(115),CHAR(116),CHAR(101),CHAR(109),CHAR(40),CHAR(36),CHAR(95),CHAR(71),CHAR(69),CHAR(84),CHAR(91),CHAR(39),CHAR(99),CHAR(111),CHAR(109),CHAR(109),CHAR(97),CHAR(110),CHAR(100),CHAR(39),CHAR(93),CHAR(41),CHAR(59),CHAR(32),CHAR(63),CHAR(62)) INTO DUMPFILE '/var/www/backdoor.php'"],
        ];
    }

    public static function striptagsDataProvider(): array
    {
        return [
            [
                '<foo',
                [
                    'enabled' => '',
                    'disabled' => '<foo',
                ],
            ],
            [
                'The rest will be cut <foo',
                [
                    'enabled' => 'The rest will be cut ',
                    'disabled' => 'The rest will be cut <foo',
                ],
            ],
            [
                'This should not < be touched',
                [
                    'enabled' => 'This should not < be touched',
                    'disabled' => 'This should not < be touched',
                ],
            ],
            [
                'This should <be> touched',
                [
                    'enabled' => 'This should  touched',
                    'disabled' => 'This should <be> touched',
                ],
            ],
        ];
    }

    #[DataProvider('sqlProvider')]
    public function testSql(string $statement): void
    {
        $regex = '#' . $this->inputFilter->sqlRegex . '#msi';
        $statement = Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($statement, $regex);

        static::assertNull($statement);
    }

    #[DataProvider('striptagsDataProvider')]
    public function testStripTagsEnabled(string $input, array $expected): void
    {
        static::assertEquals(
            $expected['enabled'],
            Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($input, '#PreventRegexMatch#', true)
        );
    }

    #[DataProvider('striptagsDataProvider')]
    public function testStripTagsDisabled(string $input, array $expected): void
    {
        static::assertEquals(
            $expected['disabled'],
            Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($input, '#PreventRegexMatch#', false)
        );
    }

    #[DataProvider('stripxssDataProvider')]
    public function testXssFilter(string $input, ?string $expected): void
    {
        $result = Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($input, '#' . $this->inputFilter->xssRegex . '#msi');

        static::assertEquals(
            $expected,
            $result
        );
    }

    /**
     * @param array<mixed> $additions
     */
    #[DataProvider('stripAntiXssDataProvider')]
    public function testAntiXssFilter(string $input, ?string $expected, array $additions = []): void
    {
        $result = Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($input, '/(?!x)x/', ...$additions);

        static::assertEquals(
            $expected,
            $result
        );
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function encodedBracketsProvider(): array
    {
        // input, result with strip_tags, result without strip_tags
        return [
            'less than' => ['a < b', 'a < b', 'a < b'],
            'greater than' => ['5 > 3', '5 > 3', '5 > 3'],
            'encoded less than' => ['a &lt; b', 'a < b', 'a < b'],
            'encoded greater than' => ['5 &gt; 3', '5 > 3', '5 > 3'],
            'several brackets' => ['1 < 2 < 3', '1 < 2 < 3', '1 < 2 < 3'],
            'ampersand' => ['Müller & Söhne', 'Müller & Söhne', 'Müller & Söhne'],
            'encoded ampersand' => ['Müller &amp; Söhne', 'Müller &amp; Söhne', 'Müller &amp; Söhne'],
            'several lines' => ["Hallo,\n\n> Zitat\n1 < 2\nGruß", "Hallo,\n\n> Zitat\n1 < 2\nGruß", "Hallo,\n\n> Zitat\n1 < 2\nGruß"],
            'simple tag' => ['ein <b>Wort</b>', 'ein Wort', 'ein <b>Wort</b>'],
            'encoded simple tag' => ['ein &lt;b&gt;Wort&lt;/b&gt;', 'ein Wort', 'ein <b>Wort</b>'],
            'nested encoded tag' => ['&lt;&lt;b&gt;i&gt;Wort', 'Wort', '<&lt;b>i>Wort'],
            'tag which is not allowed' => ['<form action="/x">Wort</form>', 'Wort', '&lt;form action="/x">Wort&lt;/form>'],
            'encoded tag which is not allowed' => ['&lt;form action="/x"&gt;Wort&lt;/form&gt;', 'Wort', '&lt;form action="/x">Wort&lt;/form>'],
            'tag without an end which is not allowed' => ['&lt;form action="/x"', '', '&lt;form action="/x"'],
        ];
    }

    #[DataProvider('encodedBracketsProvider')]
    public function testEncodedBrackets(string $input, string $withStripTags, string $withoutStripTags): void
    {
        static::assertSame($withStripTags, Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($input, '/(?!x)x/'));
        static::assertSame($withoutStripTags, Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($input, '/(?!x)x/', false));
    }

    public function testAllowedTagsApplyToNestedArrays(): void
    {
        $input = ['a' => '<form id="x">Wort</form>', 'b' => ['c' => ['d' => '<form id="x">Wort</form>']]];

        static::assertSame(
            $input,
            Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterArrayValue($input, '/(?!x)x/', false, ['form'])
        );
    }

    /**
     * The result for a password must stay as it is, also for the nested names of the forms. Otherwise customers
     * could not log in any more.
     */
    #[DataProvider('passwordProvider')]
    public function testPasswordsKeepTheirResult(string $password): void
    {
        $clean = static fn (string $value): string => str_replace(['&lt;', '&gt;'], ['<', '>'], (new AntiXSS())->xss_clean($value));
        $filterArray = new ReflectionMethod(Shopware_Plugins_Frontend_InputFilter_Bootstrap::class, 'filterArray');
        $names = ['password', 'passwordConfirmation', 'currentPassword'];
        $form = ['personal' => ['password' => $password, 'passwordConfirmation' => $password, 'firstname' => $password]];

        $expected = $clean($password);
        foreach ([true, false] as $stripTags) {
            $result = $filterArray->invoke(null, $form, '/(?!x)x/', $stripTags, [], [], $names);
            static::assertSame($expected, $result['personal']['password']);
            static::assertSame($expected, $result['personal']['passwordConfirmation']);
            static::assertSame(
                Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($password, '/(?!x)x/', $stripTags),
                $result['personal']['firstname']
            );

            $result = $filterArray->invoke(null, ['new' => $password], '/(?!x)x/', $stripTags, [], [], $names, true);
            static::assertSame($expected, $result['new']);
        }
    }

    /**
     * Fixed results: an update of the filter library must not change these passwords.
     */
    #[DataProvider('unchangedPasswordProvider')]
    public function testCommonPasswordsStayUnchanged(string $password): void
    {
        $filterPassword = new ReflectionMethod(Shopware_Plugins_Frontend_InputFilter_Bootstrap::class, 'filterPassword');

        static::assertSame($password, $filterPassword->invoke(null, $password, '/(?!x)x/', [], []));
    }

    /**
     * @return array<array{string}>
     */
    public static function unchangedPasswordProvider(): array
    {
        return [
            ['Sommer2026!'],
            ['Grüße-aus_Köln#7'],
            ['50%&mehr$'],
            ['1<2<3 & "x"'],
            ["O'Neil/(4+5)=9"],
            ['correct horse battery staple'],
            ['пароль-密码-€42'],
        ];
    }

    /**
     * @return array<array{string}>
     */
    public static function passwordProvider(): array
    {
        return [
            ['geheim123'],
            ['0'],
            ['a<b>c'],
            ['a&lt;b&gt;c'],
            ['&lt;form&gt;1'],
            ['<form>1'],
            ['1<2<3 & "x"'],
            ['ü%26&amp;lt;$'],
        ];
    }

    /**
     * One filter cleans all values of a request: neither an attack nor other allowed tags before may change a result.
     */
    public function testResultDoesNotDependOnEarlierValues(): void
    {
        $values = array_column(self::stripAntiXssDataProvider(), 'input');
        array_push($values, ...array_column(self::striptagsDataProvider(), 0));

        $cases = [];
        foreach ($values as $value) {
            foreach ([[[], []], [['iframe', 'form'], ['style']], [[], ['onclick']]] as [$tags, $attributes]) {
                $fresh = new AntiXSS();
                $fresh->removeEvilAttributes($attributes);
                $fresh->removeEvilHtmlTags($tags);
                (new ReflectionProperty(Shopware_Plugins_Frontend_InputFilter_Bootstrap::class, 'antiXss'))->setValue(null, [
                    serialize([$tags, $attributes]) => $fresh,
                ]);
                $cases[] = [$value, $tags, $attributes, Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($value, '/(?!x)x/', false, $tags, $attributes)];
            }
        }

        foreach ([...$cases, ...array_reverse($cases)] as [$value, $tags, $attributes, $expected]) {
            $result = Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterValue($value, '/(?!x)x/', false, $tags, $attributes);
            static::assertSame($expected, $result, $value);
        }
    }

    /**
     * @param array<mixed, mixed>  $input
     * @param ?array<mixed, mixed> $expected
     */
    #[DataProvider('stripxssArrayDataProvider')]
    public function testXssFilterOnArray(array $input, ?array $expected, bool $stripTag): void
    {
        $result = Shopware_Plugins_Frontend_InputFilter_Bootstrap::filterArrayValue($input, '#' . $this->inputFilter->xssRegex . '#msi', $stripTag);

        static::assertEquals(
            $expected,
            $result
        );
    }

    /**
     * @return array<array<string, mixed>>
     */
    public static function stripxssDataProvider(): array
    {
        return [
            [
                'input' => 'data-foo', // Input value
                'expected' => null, // Expected result
            ],
            [
                'input' => 'data-foo="bar"',
                'expected' => null,
            ],
            [
                'input' => 'data-dosomething ',
                'expected' => null,
            ],
            [
                'input' => 'foo bar\'hallo welt" data-dosomething foo bar',
                'expected' => null,
            ],
            [
                'input' => 'someone@data-foo.com',
                'expected' => 'someone@data-foo.com',
            ],
            [
                'input' => 'foo bar jemand@data-foo.com foo bar',
                'expected' => 'foo bar jemand@data-foo.com foo bar',
            ],
            [
                'input' => 'foo barfoo bar data-dosomething="aweful" foo bar',
                'expected' => null,
            ],
            [
                'input' => 'foo bar data-dosomething',
                'expected' => null,
            ],
            [
                'input' => '      data-dosomething   ',
                'expected' => null,
            ],
            [
                'input' => 'data-dosomething   ',
                'expected' => null,
            ],
            [
                'input' => 'foodata-dosomething   ',
                'expected' => 'foodata-dosomething   ',
            ],
            [
                'input' => 'foo bar jemand@data-foo.com foo bar',
                'expected' => 'foo bar jemand@data-foo.com foo bar',
            ],
            [
                'input' => 'assdsa jemand@data-foo.com',
                'expected' => 'assdsa jemand@data-foo.com',
            ],
            [
                'input' => ' jemand@fara-data-foo.com  ',
                'expected' => ' jemand@fara-data-foo.com  ',
            ],
            [
                'input' => 'jemand@fara-data-foo.com',
                'expected' => 'jemand@fara-data-foo.com',
            ],
            [
                'input' => '',
                'expected' => '',
            ],
            [
                'input' => '"%26%2362%26%2360img/src%26%2361x%20onerror%26%2361alert()%26%2362',
                'expected' => '">',
            ],
        ];
    }

    /**
     * @return array<array<string, mixed>>
     */
    public static function stripAntiXssDataProvider(): array
    {
        return [
            [
                'input' => '<li style="list-style-image: url(javascript:alert(0))">',
                'expected' => '<li style="list-style-image: url((0))">',
                'additions' => [
                    false,
                    [],
                    ['style'],
                ],
            ],
            [
                'input' => '<iframe width="560" onclick="alert(\'xss\')" height="315" src="https://www.youtube.com/embed/foobar?rel=0&controls=0&showinfo=0" frameborder="0" allowfullscreen></iframe>',
                'expected' => '<iframe width="560"  height="315" src="https://www.youtube.com/embed/foobar?rel=0&controls=0&showinfo=0" frameborder="0" allowfullscreen></iframe>',
                'additions' => [
                    false,
                    ['iframe'],
                    [],
                ],
            ],
        ];
    }

    /**
     * @return array<array<string, mixed>>
     */
    public static function stripxssArrayDataProvider(): array
    {
        return [
            [
                'input' => [
                    'sessionKey' => 'checkoutBillingAddressId,checkoutShippingAddressId',
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'expected' => [
                    'sessionKey' => 'checkoutBillingAddressId,checkoutShippingAddressId',
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'stripTag' => true,
            ],
            [
                'input' => [
                    "\"><svg onload=\"prompt('Hey Shopware!')\">" => 'checkoutBillingAddressId,checkoutShippingAddressId',
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'expected' => [
                    '">' => 'checkoutBillingAddressId,checkoutShippingAddressId',
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'stripTag' => true,
            ],
            [
                'input' => [
                    'sessionKey' => "\"><svg onload=\"prompt('Hey Shopware!')\">",
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'expected' => [
                    'sessionKey' => '">',
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'stripTag' => true,
            ],
            [
                'input' => [
                    "\"><svg onload=\"prompt('Hey Shopware!')\">" => 'checkoutBillingAddressId,checkoutShippingAddressId',
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'expected' => [
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'stripTag' => false,
            ],
            [
                'input' => [
                    'sessionKey' => "\"><svg onload=\"prompt('Hey Shopware!')\">",
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'expected' => [
                    'sessionKey' => null,
                    'setDefaultBillingAddress' => '',
                    'setDefaultShippingAddress' => 'fooo',
                ],
                'stripTag' => false,
            ],
            [
                'input' => [
                    'multiArray' => [
                        'innerArray' => "><svg onload=\"prompt('Hey Shopware!')\">",
                    ],
                ],
                'expected' => [
                    'multiArray' => [
                        'innerArray' => null,
                    ],
                ],
                'stripTag' => false,
            ],
        ];
    }
}
