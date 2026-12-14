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

namespace Shopware\Tests\Unit\PluginMigration;

use InvalidArgumentException;
use Nuevo5\PluginMigration\Rule\Outcome;
use Nuevo5\PluginMigration\Rule\RuleSet;
use Nuevo5\PluginMigration\Rule\Step;
use PHPUnit\Framework\TestCase;
use ReflectionFunction;

/**
 * Rule definitions (engine/Nuevo5/PluginMigration/Resources/rules.php) and the generated PHP function data.
 */
class RuleSetTest extends TestCase
{
    private const STICHPUNKTE = __DIR__ . '/../../../docs/handbuch/STICHPUNKTE.md';

    public function testEveryRuleLinksToAnExistingAnchor(): void
    {
        preg_match_all('/<a id="([^"]+)"><\/a>/', (string) file_get_contents(self::STICHPUNKTE), $matches);
        $anchors = array_flip($matches[1]);

        $missing = [];
        foreach (RuleSet::createDefault()->all() as $rule) {
            if (!isset($anchors[$rule->anchor])) {
                $missing[] = $rule->id . ' -> ' . $rule->anchor;
            }
        }

        static::assertSame([], $missing);
    }

    public function testEveryRuleIsListedInTheDocumentation(): void
    {
        $documentation = (string) file_get_contents(self::STICHPUNKTE);

        $missing = [];
        foreach (array_keys(RuleSet::createDefault()->all()) as $id) {
            if (!str_contains($documentation, '`' . $id . '`')) {
                $missing[] = $id;
            }
        }

        static::assertSame([], $missing);
    }

    public function testRulesCoverEveryStep(): void
    {
        $steps = [];
        foreach (RuleSet::createDefault()->all() as $rule) {
            $steps[$rule->step->value] = true;
            static::assertNotSame('', $rule->title);
            static::assertNotSame('', $rule->hint);
            static::assertNotSame(Outcome::ADAPTABLE, $rule->baseOutcome);
        }

        static::assertSame(array_map(static fn (Step $step): string => $step->value, Step::cases()), array_values(array_intersect(array_map(static fn (Step $step): string => $step->value, Step::cases()), array_keys($steps))));
    }

    public function testRuleWithFixIsAdaptable(): void
    {
        $rules = RuleSet::fromArray([
            'fixture-rule' => [
                'title' => 'Fixture',
                'step' => 'D1',
                'severity' => 'error',
                'outcome' => 'blocked',
                'anchor' => 'fixture',
                'hint' => 'Fixture',
                'match' => [['type' => 'function_call', 'functions' => ['fixture']]],
                'fix' => ['fixer' => 'fixture'],
            ],
        ]);

        static::assertSame(Outcome::ADAPTABLE, $rules->get('fixture-rule')->outcome());
        static::assertTrue($rules->get('fixture-rule')->isFixable());
    }

    /**
     * @param array<string, mixed> $definition
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidDefinitionProvider')]
    public function testInvalidDefinitionsAreRejected(string $id, array $definition): void
    {
        $this->expectException(InvalidArgumentException::class);

        RuleSet::fromArray([$id => $definition]);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function invalidDefinitionProvider(): iterable
    {
        $valid = [
            'title' => 'Fixture',
            'step' => 'D1',
            'severity' => 'error',
            'outcome' => 'blocked',
            'anchor' => 'fixture',
            'hint' => 'Fixture',
            'match' => [['type' => 'function_call', 'functions' => ['fixture']]],
        ];

        yield 'invalid identifier' => ['Fixture_Rule', $valid];
        yield 'missing hint' => ['fixture-rule', array_diff_key($valid, ['hint' => true])];
        yield 'adaptable set by hand' => ['fixture-rule', ['outcome' => 'adaptable'] + $valid];
        yield 'unknown matcher' => ['fixture-rule', ['match' => [['type' => 'eval']]] + $valid];
        yield 'no matcher' => ['fixture-rule', ['match' => []] + $valid];
        yield 'unknown reference' => ['fixture-rule', ['match' => [['type' => 'function_call', 'functions' => '@php-functions:unknown']]] + $valid];
        yield 'unknown step' => ['fixture-rule', ['step' => 'D9'] + $valid];
        yield 'fix without fixer' => ['fixture-rule', ['fix' => ['rector' => 'Fixture']] + $valid];
    }

    /**
     * The generated data must agree with the running PHP version (build/plugin-migration/generate-php-functions.php).
     */
    public function testPhpFunctionDataMatchesRunningPhp(): void
    {
        $data = require __DIR__ . '/../../../engine/Nuevo5/PluginMigration/Resources/php-functions.php';
        $current = \PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION;

        foreach ($data['removed'] as $function) {
            static::assertFalse(\function_exists($function), $function . ' exists');
        }
        foreach ($data['deprecatedSince'] as $name => $since) {
            $function = (string) $name;
            if (!\function_exists($function) || version_compare($current, $since, '<')) {
                continue;
            }
            static::assertTrue((new ReflectionFunction($function))->isDeprecated(), $function . ' is not deprecated');
        }
        // Only extensions loaded when the data was generated are covered (other PHP builds may load more).
        $extensions = array_map('strval', $data['extensions']);
        foreach (get_defined_functions()['internal'] as $function) {
            $reflection = new ReflectionFunction($function);
            if ($reflection->isDeprecated() && \in_array(strtolower((string) $reflection->getExtensionName()), $extensions, true)) {
                static::assertArrayHasKey($function, $data['deprecatedSince'], $function . ' is missing; run build/plugin-migration/generate-php-functions.php');
            }
        }
    }
}
