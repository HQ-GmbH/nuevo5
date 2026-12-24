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

namespace Shopware\Tests\Unit\Tools;

use DateTimeImmutable;
use Nuevo5\Tools\PluginApi\ApiChanges;
use Nuevo5\Tools\PluginApi\PhpSnapshot;
use Nuevo5\Tools\PluginApi\PluginApiCheck;
use Nuevo5\Tools\PluginApi\ReleaseRules;
use Nuevo5\Tools\PluginApi\WebhookSnapshot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

foreach (['ApiChanges', 'DocTypeVisitor', 'PhpSnapshot', 'PluginApiCheck', 'ReleaseRules', 'WebhookSnapshot'] as $class) {
    require_once __DIR__ . '/../../../tools/plugin-api/' . $class . '.php';
}

/**
 * Snapshot of the public interface of the plugin SDK (tools/plugin-api/, plugin-sdk/api/README.md).
 */
class PluginApiTest extends TestCase
{
    private const SOURCES = [
        'Nuevo5\Demo\Hook' => <<<'PHP'
            <?php
            namespace Nuevo5\Demo;
            use Nuevo5\Demo\Parts\{Limits, Row as Line};
            use Nuevo5\PluginSdk\PluginApi;
            use Symfony\Component\HttpFoundation\Request;
            /** @phpstan-import-type Rights from Limits */
            #[PluginApi]
            interface Hook extends \Countable
            {
                /**
                 * @param list<Line> $rows
                 * @return Rights|null
                 */
                public function rights(Request $request, array $rows, string $kind = Limits::DEFAULT): ?array;
            }
            PHP,
        'Nuevo5\Demo\Parts\Limits' => <<<'PHP'
            <?php
            namespace Nuevo5\Demo\Parts;
            use Nuevo5\PluginSdk\PluginApi;
            /** @phpstan-type Rights list<array{0: string, 1: string}> */
            #[PluginApi]
            final class Limits
            {
                public const DEFAULT = self::ALL[0];
                public const FIRST = self::SECRET;
                /** @internal */
                public const HIDDEN = 1;
                private const SECRET = 'a';
                private const ALL = ['x'];
                protected int $invisible = 1;
                /** @internal the container creates it */
                public function __construct(public readonly int $max, private readonly Secret $secret) {}
                /**
                 * @template T
                 * @param callable(): T $work
                 * @return T
                 */
                public static function run(callable $work, int &...$numbers): mixed {}
                private function helper(): Secret {}
            }
            PHP,
        'Nuevo5\Demo\Parts\Made' => <<<'PHP'
            <?php
            namespace Nuevo5\Demo\Parts;
            use Nuevo5\PluginSdk\PluginApi;
            #[PluginApi(constructor: false)]
            final class Made
            {
                public function __construct(public readonly int $id, private readonly Secret $secret) {}
            }
            PHP,
        'Nuevo5\Demo\Parts\Row' => '<?php namespace Nuevo5\Demo\Parts; class Row {}',
    ];

    public function testSnapshotsFitTheCode(): void
    {
        static::assertSame('', implode("\n\n", (new PluginApiCheck(\dirname(__DIR__, 3)))->check()));
    }

    public function testDescribesClassesWithTheAttribute(): void
    {
        $snapshot = new PhpSnapshot(static fn (string $class): ?string => self::SOURCES[$class] ?? null);

        static::assertSame([
            'Nuevo5\Demo\Hook' => [
                'kind' => 'interface',
                'implements' => ['Countable'],
                'methods' => ['rights' => [
                    'parameters' => [
                        '$request' => 'Symfony\Component\HttpFoundation\Request',
                        '$rows' => 'array: list<Nuevo5\Demo\Parts\Row>',
                        '$kind' => 'string = self::ALL[0]',
                    ],
                    'return' => '?array: list<array{0: string, 1: string}>|null',
                ]],
            ],
            'Nuevo5\Demo\Parts\Limits' => [
                'kind' => 'final class',
                'constants' => ['DEFAULT' => 'self::ALL[0]', 'FIRST' => "'a'"],
                'properties' => ['$max' => 'readonly int'],
                'methods' => ['run' => [
                    'modifiers' => 'static',
                    'parameters' => ['$work' => 'callable: callable(): T', '&...$numbers' => 'int'],
                    'return' => 'mixed: T',
                ]],
            ],
            'Nuevo5\Demo\Parts\Made' => ['kind' => 'final class', 'properties' => ['$id' => 'readonly int']],
        ], $snapshot->describe(array_keys(self::SOURCES)));
        // Row has no attribute; Secret stands only in what is left out
        static::assertSame(['Nuevo5\Demo\Parts\Row' => 'Nuevo5\Demo\Hook::rights()'], $snapshot->internalTypes());
    }

    public function testChecksumOfASchemaIgnoresComments(): void
    {
        $schema = '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">%s<xs:element name="a"%s/></xs:schema>';

        static::assertSame(
            PhpSnapshot::schema(sprintf($schema, '', '')),
            PhpSnapshot::schema(sprintf($schema, "\n  <!-- a -->\n  <xs:annotation><xs:documentation>a</xs:documentation></xs:annotation>\n  ", ''))
        );
        static::assertNotSame(PhpSnapshot::schema(sprintf($schema, '', '')), PhpSnapshot::schema(sprintf($schema, '', ' type="xs:string"')));
    }

    public function testDescribesWebhooks(): void
    {
        $webhooks = WebhookSnapshot::describe();

        static::assertContains('webhook.test', $webhooks['types']);
        static::assertSame('int', $webhooks['fields']['order.updated']['data.status.paymentTo?'] ?? null);
        static::assertSame('string', $webhooks['fields']['order.updated']['type'] ?? null);
        static::assertArrayNotHasKey('data.status.paymentTo?', $webhooks['fields']['article.updated']);
    }

    /**
     * @param array<string, mixed>|null $before   description of the class
     * @param array<string, mixed>|null $after
     * @param array<string, bool>       $expected symbol => can break plugins
     */
    #[DataProvider('phpChanges')]
    public function testChangesOfClasses(?array $before, ?array $after, array $expected): void
    {
        $classes = static fn (?array $class): array => ['classes' => $class === null ? [] : ['A' => $class]];

        static::assertSame($expected, array_column(ApiChanges::php($classes($before), $classes($after)), 'breaking', 'symbol'));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: array<string, bool>}>
     */
    public static function phpChanges(): iterable
    {
        $method = static fn (string $kind, array $parameters, string $return = 'int'): array => ['kind' => $kind, 'methods' => ['m' => ['parameters' => $parameters, 'return' => $return]]];
        $one = ['$a' => 'int'];

        yield 'nothing' => [$method('interface', $one), $method('interface', $one), []];
        yield 'new class' => [null, ['kind' => 'class'], ['A' => false]];
        yield 'class removed' => [['kind' => 'class'], null, ['A' => true]];
        yield 'class becomes final' => [['kind' => 'class'], ['kind' => 'final class'], ['A' => true]];
        yield 'class no longer final' => [['kind' => 'final class'], ['kind' => 'class'], ['A' => false]];
        yield 'new method of a class' => [['kind' => 'class'], $method('class', $one), ['A::m()' => false]];
        yield 'new method of an interface' => [['kind' => 'interface'], $method('interface', $one), ['A::m()' => true]];
        yield 'new abstract method' => [['kind' => 'abstract class'], ['kind' => 'abstract class', 'methods' => ['m' => ['modifiers' => 'abstract']]], ['A::m()' => true]];
        yield 'new optional parameter' => [$method('final class', $one), $method('final class', $one + ['$b' => 'int = 1']), ['A::m()' => false]];
        yield 'new optional parameter of an interface' => [$method('interface', $one), $method('interface', $one + ['$b' => 'int = 1']), ['A::m()' => true]];
        yield 'new parameter' => [$method('final class', $one), $method('final class', $one + ['$b' => 'int']), ['A::m()' => true]];
        yield 'parameter renamed' => [$method('final class', $one), $method('final class', ['$b' => 'int']), ['A::m()' => true]];
        yield 'other return type' => [$method('final class', $one), $method('final class', $one, 'string'), ['A::m()' => true]];
        yield 'new case' => [['kind' => 'enum: string', 'cases' => ['X' => "'x'"]], ['kind' => 'enum: string', 'cases' => ['X' => "'x'", 'Y' => "'y'"]], ['A::Y' => false]];
        yield 'other value' => [['kind' => 'class', 'constants' => ['X' => '1']], ['kind' => 'class', 'constants' => ['X' => '2']], ['A::X' => true]];
        yield 'interface gets a parent' => [['kind' => 'interface'], ['kind' => 'interface', 'implements' => ['Countable']], ['A implements' => true]];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, bool>  $expected
     */
    #[DataProvider('treeChanges')]
    public function testChangesOfTypes(array $before, array $after, array $expected): void
    {
        static::assertSame($expected, array_column(ApiChanges::tree(['types' => $before], ['types' => $after]), 'breaking', 'symbol'));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, bool>}>
     */
    public static function treeChanges(): iterable
    {
        yield 'property the plugin gets' => [['CellProps' => ['a' => '1']], ['CellProps' => ['a' => '1', 'b' => '2']], ['types.CellProps.b' => false]];
        yield 'property the plugin must give' => [['PageDefinition' => ['a' => '1']], ['PageDefinition' => ['a' => '1', 'b' => '2']], ['types.PageDefinition.b' => true]];
        yield 'property the plugin can give' => [['PageDefinition' => ['a' => '1']], ['PageDefinition' => ['a' => '1', 'b?' => '2']], ['types.PageDefinition.b?' => false]];
        yield 'property of a component' => [['SdkComponents' => ['X' => ['props' => ['a' => '1']]]], ['SdkComponents' => ['X' => ['props' => ['a' => '1', 'b' => '2']]]], ['types.SdkComponents.X.props.b' => true]];
        yield 'no longer optional' => [['PageDefinition' => ['a?' => '1']], ['PageDefinition' => ['a' => '1']], ['types.PageDefinition.a?' => true]];
        yield 'new type' => [['A' => '1'], ['A' => '1', 'B' => ['c' => '1']], ['types.B' => false]];
        yield 'order of a list' => [['A' => ['x', 'y']], ['A' => ['y', 'x']], []];
        yield 'value of a list removed' => [['A' => ['x', 'y']], ['A' => ['x']], ['types.A' => true]];
    }

    /**
     * @param list<array{0: string, 1: bool}>                            $changes  symbol and whether it can break plugins
     * @param array{kind: string, symbol: string, release?: string}|null $entry
     * @param list<string>                                               $expected part of each problem
     */
    #[DataProvider('releases')]
    public function testRulesSinceTheLastRelease(array $changes, string $current, ?array $entry, array $expected): void
    {
        $changes = array_map(static fn (array $change): array => ['symbol' => $change[0], 'kind' => 'changed', 'from' => 'a', 'to' => 'b', 'breaking' => $change[1]], $changes);
        [$entries, $wrong] = ReleaseRules::entries(['changes' => $entry === null ? [] : [$entry + ['reason' => 'There is no other way.', 'release' => $current]]]);
        static::assertSame([], $wrong);
        $problems = ReleaseRules::check($changes, '1.2', $current, $entries);

        static::assertCount(\count($expected), $problems, implode("\n", $problems));
        foreach ($expected as $number => $start) {
            static::assertStringContainsString($start, $problems[$number]);
        }
    }

    /**
     * @return iterable<string, array{0: list<array{0: string, 1: bool}>, 1: string, 2: array{kind: string, symbol: string, release?: string}|null, 3: list<string>}>
     */
    public static function releases(): iterable
    {
        yield 'no change' => [[], '1.2', null, []];
        yield 'older version' => [[], '1.1', null, ['SdkVersion says 1.1']];
        yield 'addition' => [[['A::m()', false]], '1.3', null, []];
        yield 'addition without a new version' => [[['A::m()', false]], '1.2', null, ['The interface has changed since SDK 1.2']];
        yield 'break without a reason' => [[['A::m()', true]], '2.0', null, ['These changes can break plugins']];
        yield 'break with a reason' => [[['A::m()', true]], '2.0', ['kind' => 'break', 'symbol' => 'A'], []];
        yield 'reason, but not yet the new version' => [[['A::m()', true]], '1.2', ['kind' => 'break', 'symbol' => 'A', 'release' => '2.0'], ['These changes need a new major version']];
        yield 'reason for an older version' => [[['A::m()', true]], '2.0', ['kind' => 'break', 'symbol' => 'A', 'release' => '1.2'], ['These changes can break plugins']];
        yield 'reason for another class' => [[['Ab::m()', true]], '2.0', ['kind' => 'break', 'symbol' => 'A'], ['These changes can break plugins']];
        yield 'break without a new major version' => [[['A::m()', true]], '1.3', ['kind' => 'break', 'symbol' => 'A::m()'], ['These changes need a new major version']];
        yield 'does no harm' => [[['types.A.b', true]], '1.3', ['kind' => 'compatible', 'symbol' => 'types.A'], []];
        yield 'security' => [[['A::m()', true]], '1.3', ['kind' => 'security', 'symbol' => 'A::m()'], []];
    }

    public function testLongChangesAreShownFromTheFirstDifference(): void
    {
        $line = ApiChanges::line(['symbol' => 'A::m()', 'kind' => 'changed', 'from' => str_repeat('a', 300) . 'old', 'to' => str_repeat('a', 300) . 'new', 'breaking' => true]);

        static::assertMatchesRegularExpression('/from: … a{60}old\n +to:   … a{60}new$/D', $line);
    }

    public function testWrongEntriesAreNamed(): void
    {
        [$entries, $problems] = ReleaseRules::entries(['changes' => [['symbol' => 'A', 'kind' => 'other', 'reason' => 'x', 'announced' => 'soon', 'release' => '2']]]);

        static::assertSame([], $entries);
        static::assertCount(1, $problems);
        static::assertStringContainsString('kind, reason, announced, release', $problems[0]);
    }

    public function testNotesForANewMajorVersion(): void
    {
        [$entries] = ReleaseRules::entries(['changes' => [['symbol' => 'A', 'kind' => 'break', 'reason' => 'There is no other way.', 'announced' => '2028-01-10', 'release' => '2.0']]]);
        $versions = ['1.0' => '2027-03-01', '1.1' => '2027-12-01'];

        static::assertCount(2, ReleaseRules::notes('2.0', $versions, $entries, new DateTimeImmutable('2028-02-01')));
        static::assertSame([], ReleaseRules::notes('2.0', $versions, $entries, new DateTimeImmutable('2028-05-01')));
        static::assertSame([], ReleaseRules::notes('1.2', $versions, $entries, new DateTimeImmutable('2028-02-01')));
        static::assertSame([], ReleaseRules::notes('1.0', [], [], new DateTimeImmutable('2027-01-01')));
    }
}
