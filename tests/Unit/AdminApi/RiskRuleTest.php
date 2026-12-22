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

use ArrayObject;
use Enlight_Event_EventManager;
use InvalidArgumentException;
use LogicException;
use Nuevo5\AdminApi\Payment\RiskRule;
use Nuevo5\AdminApi\Payment\RiskRuleCatalog;
use Nuevo5\AdminApi\Payment\RiskRuleOptions;
use Nuevo5\AdminApi\Payment\RiskRuleProvider;
use Nuevo5\AdminApi\Payment\RiskRuleValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RiskRuleTest extends TestCase
{
    private const TEXT = ['de' => 'Text', 'en' => 'Text'];

    public function testEveryRuleOfTheShopIsInTheCatalog(): void
    {
        preg_match_all('/public function sRisk(\w+)\(/', (string) file_get_contents(__DIR__ . '/../../../engine/Shopware/Core/sAdmin.php'), $methods);
        static::assertEqualsCanonicalizing($methods[1], array_keys($this->catalog()->all()));
    }

    public function testRulesOfPlugins(): void
    {
        $events = new Enlight_Event_EventManager();
        $loaded = 0;
        $catalog = $this->catalog([new RiskRule('ACME', 'plugin', RiskRule::NONE, self::TEXT, self::TEXT)], $events, static function () use ($events, &$loaded): object {
            if (++$loaded === 1) {
                $events->addListener('Shopware_Modules_Admin_Execute_Risk_Rule_sRiskACME', 'strlen');
            }

            return new ArrayObject();
        });
        static::assertSame('plugin', $catalog->get('ACME')?->group);
        static::assertTrue($catalog->isRunnable('ZIPCODE'));
        static::assertSame(0, $loaded);
        static::assertTrue($catalog->isRunnable('ACME'));
        static::assertFalse($catalog->isRunnable('GONE'));
        static::assertFalse($catalog->isRunnable('A-B'));
    }

    public function testPluginsCannotReplaceARule(): void
    {
        $this->expectException(LogicException::class);
        $this->catalog([new RiskRule('ZIPCODE', 'plugin', RiskRule::NONE, self::TEXT, self::TEXT)])->all();
    }

    public function testNameOfARule(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RiskRule('A-B', 'plugin', RiskRule::NONE);
    }

    #[DataProvider('newValues')]
    public function testChecksNewValues(string $rule, string $value, string $stored, ?string $error): void
    {
        $catalog = $this->catalog();
        static::assertNotNull($catalog->get($rule));
        static::assertSame(['value' => $stored, 'error' => $error], $this->values()->check($catalog->get($rule), $value));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3: string|null}>
     */
    public static function newValues(): iterable
    {
        yield 'no value' => ['DIFFER', '', '', null];
        yield 'value too much' => ['DIFFER', 'x', '', 'format'];
        yield 'encashment' => ['INKASSO', '', '1', null];
        yield 'amount' => ['ORDERVALUEMORE', ' 99,50 ', '99.50', null];
        yield 'amount with letters' => ['ORDERVALUEMORE', '99 EUR', '99 EUR', 'format'];
        yield 'negative number' => ['ORDERPOSITIONSMORE', '-1', '-1', 'format'];
        yield 'empty' => ['ZIPCODE', ' ', '', 'required'];
        yield 'no post code' => ['ZIPCODE', '-1', '-1', null];
        yield 'too long' => ['CUSTOMERNR', str_repeat('1', 256), str_repeat('1', 256), 'length'];
        yield 'customer group' => ['CUSTOMERGROUPIS', 'EK', 'EK', null];
        yield 'unknown customer group' => ['CUSTOMERGROUPIS', 'X', 'X', 'not_found'];
        yield 'several countries' => ['LANDIS', 'DE|AT', 'DE|AT', null];
        yield 'one country twice' => ['LANDIS', 'DE|DE', 'DE|DE', 'not_found'];
        yield 'several countries with not' => ['LANDISNOT', 'DE|AT', 'DE|AT', 'not_found'];
        yield 'pattern' => ['LASTNAME', 'mustermann|muster', 'mustermann|muster', null];
        yield 'broken pattern' => ['LASTNAME', '(a', '(a', 'pattern'];
        yield 'slash' => ['PREGSTREET', 'a/b', 'a/b', 'pattern'];
        yield 'attribute' => ['ATTRIS', 'attr1|x', 'attr1|x', null];
        yield 'attribute without value' => ['ATTRIS', 'attr1', 'attr1', 'format'];
        yield 'unknown attribute' => ['CUSTOMERATTRIS', 'password|x', 'password|x', 'format'];
        yield 'category' => ['ARTICLESFROM', '5', '5', null];
        yield 'unknown category' => ['ARTICLESFROM', '6', '6', 'not_found'];
    }

    #[DataProvider('storedValues')]
    public function testExplainsStoredValues(string $rule, string $value, ?string $label, ?string $issue): void
    {
        $rule = $this->catalog()->get($rule);
        static::assertNotNull($rule);
        static::assertSame([$label, $issue], [$this->values()->label($rule, $value), $this->values()->issue($rule, $value)]);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string|null, 3: string|null}>
     */
    public static function storedValues(): iterable
    {
        yield 'countries' => ['LANDIS', 'DE|AT', 'Deutschland, Österreich', null];
        yield 'pattern for countries' => ['LANDIS', 'A.', null, null];
        yield 'unknown country' => ['LANDIS', 'DE|XX', null, 'missing'];
        yield 'every country' => ['BILLINGLANDIS', '', null, 'matches_all'];
        yield 'not one of several' => ['LANDISNOT', 'DE|AT', 'Deutschland, Österreich', 'several_countries'];
        yield 'not one' => ['LANDISNOT', 'DE', 'Deutschland', null];
        yield 'broken country' => ['LANDIS', '(', null, 'invalid'];
        yield 'category' => ['ARTICLESFROM', '5', 'Schuhe', null];
        yield 'no category' => ['ARTICLESFROM', '6', null, 'missing'];
        yield 'currency in lower case' => ['CURRENCIESISOIS', 'eur', 'Euro', null];
        yield 'old attribute' => ['ATTRIS', '1|0', 'Feld 1', null];
        yield 'attribute without value' => ['ATTRIS', '1', 'Feld 1', 'invalid'];
        yield 'column of the customer' => ['CUSTOMERATTRIS', 'accountmode|1', null, null];
        yield 'amount' => ['ORDERVALUEMORE', '5,5', null, 'invalid'];
        yield 'empty pattern' => ['LASTNAME', '', null, 'matches_all'];
        yield 'nothing to say' => ['DIFFER', 'x', null, null];
    }

    /**
     * @param list<RiskRule> $rules
     */
    private function catalog(array $rules = [], ?Enlight_Event_EventManager $events = null, ?callable $plugins = null): RiskRuleCatalog
    {
        $provider = new class($rules) implements RiskRuleProvider {
            /**
             * @param list<RiskRule> $rules
             */
            public function __construct(private readonly array $rules)
            {
            }

            public function rules(): iterable
            {
                return $this->rules;
            }
        };

        return new RiskRuleCatalog([$provider], $events ?? new Enlight_Event_EventManager(), ($plugins ?? static fn (): object => new ArrayObject())(...));
    }

    private function values(): RiskRuleValues
    {
        $records = [
            RiskRule::CUSTOMER_GROUP => ['EK' => 'Shopkunden'], RiskRule::COUNTRY => ['DE' => 'Deutschland', 'AT' => 'Österreich'], RiskRule::CURRENCY => ['EUR' => 'Euro'],
            RiskRule::ARTICLE_ATTRIBUTE => ['attr1' => 'Feld 1'], RiskRule::CUSTOMER_ATTRIBUTE => ['attr1' => 'Feld 1'],
        ];
        $options = static::createStub(RiskRuleOptions::class);
        $options->method('label')->willReturnCallback(static fn (string $kind, string $value): ?string => $records[$kind][$value] ?? null);
        $options->method('category')->willReturnCallback(static fn (string $id): ?string => $id === '5' ? 'Schuhe' : null);

        return new RiskRuleValues($options);
    }
}
