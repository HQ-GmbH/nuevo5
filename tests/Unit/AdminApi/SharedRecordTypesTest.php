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

use ArrayIterator;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use LogicException;
use Nuevo5\AdminApi\Entity\EntityType;
use Nuevo5\AdminApi\Entity\EntityTypeProvider;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Entity\TableEntityType;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\AdminApi\Translation\TableTranslationType;
use Nuevo5\AdminApi\Translation\TranslationStorage;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\AdminApi\Usage\UsageProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Rules for the types modules and plugins register, usages and single query parameters.
 */
class SharedRecordTypesTest extends TestCase
{
    public function testEntityTypesOfTagsAndProviders(): void
    {
        $provider = static::createStub(EntityTypeProvider::class);
        $provider->method('types')->willReturn([$this->entityType('b'), $this->entityType('a')]);
        $registry = new EntityTypeRegistry(new ArrayIterator([$this->entityType('c')]), [$provider]);
        static::assertSame(['a', 'b', 'c'], array_keys($registry->all()));
        static::assertSame('c', $registry->get('c')?->name());
        static::assertNull($registry->get('d'));
        // A table type has a class of nuevo5, so its provider names the plugin
        static::assertSame([$provider::class, null, null], [$registry->plugin('a'), $registry->plugin('c'), $registry->plugin('d')]);
    }

    public function testWrongEntityTypes(): void
    {
        foreach ([
            'twice' => [$this->entityType('a'), $this->entityType('a')],
            'name' => [$this->entityType('A_b')],
            'empty rights' => [$this->entityType('a', [])],
            'wrong rights' => [$this->entityType('a', [['article']])],
        ] as $case => $types) {
            $this->assertLogicException(static fn () => (new EntityTypeRegistry($types, []))->all(), $case);
        }
    }

    public function testWrongTranslationTypes(): void
    {
        $registry = new TranslationTypeRegistry([$this->translationType('a', 'example')], []);
        static::assertSame(['a'], array_keys($registry->all()));
        foreach ([
            'name twice' => [$this->translationType('a', 'x'), $this->translationType('a', 'y')],
            'object type twice' => [$this->translationType('a', 'x'), $this->translationType('b', 'X')],
            'object type with its own editor' => [$this->translationType('a', 'article')],
            'object type of attributes' => [$this->translationType('a', 's_user_attributes')],
            'no object type' => [$this->translationType('a', '')],
            'empty rights' => [$this->translationType('a', 'x', [])],
        ] as $case => $types) {
            $this->assertLogicException(static fn () => (new TranslationTypeRegistry($types, []))->all(), $case);
        }
    }

    public function testRights(): void
    {
        RegisteredRights::validate('x', null, true);
        RegisteredRights::validate('x', [['article', 'read']], false);
        foreach ([[null, false], [[], true], [[['article', '']], true], [['article:read'], true]] as [$rights, $open]) {
            $this->assertLogicException(static fn () => RegisteredRights::validate('x', $rights, $open), (string) json_encode($rights));
        }
    }

    public function testUsages(): void
    {
        $check = $this->usageCheck([1 => [new Usage('order', 2, Usage::EFFECT_BLOCKS, [7], null, Usage::SUGGEST_DEACTIVATE)], 2 => [new Usage('article', 1, Usage::EFFECT_REMOVES)]], [1 => [new Usage('article', 3, Usage::EFFECT_RESETS, [], 'Beispiel')]]);
        static::assertTrue($check->supports('thing'));
        static::assertFalse($check->supports('other'));

        $described = $check->describe('thing', [1, 2, 3], null);
        static::assertSame([false, true, true], array_column($described, 'forceable'));
        static::assertSame(['deactivate', null, null], array_column($described, 'suggestion'));
        static::assertSame(['order', 'article'], array_column($described[1]['usages'], 'type'), 'blocking usages first');
        static::assertSame('Beispiel', $described[1]['usages'][1]['label']);
        static::assertSame([], $described[1]['usages'][0]['examples'], 'no names without a user');

        $check->assertDeletable('thing', 3, false);
        $check->assertDeletable('thing', 2, true);
        foreach ([[2, false], [1, false], [1, true]] as [$id, $force]) {
            try {
                $check->assertDeletable('thing', $id, $force);
                static::fail('deletable');
            } catch (ProblemException $exception) {
                static::assertSame([409, 'in_use'], [$exception->toArray()['status'], $exception->toArray()['code']]);
            }
        }
        $this->assertLogicException(static fn () => $check->describe('other', [1], null), 'type without provider');
        $this->expectException(InvalidArgumentException::class);
        new Usage('Artikel', 1, Usage::EFFECT_BLOCKS);
    }

    public function testQueryValues(): void
    {
        $request = Request::create('/x', 'GET', ['n' => '5', 'q' => ' a ', 'f' => '0', 'ids' => ['3', '3', '4'], 'e' => ' ']);
        static::assertSame([5, 9], [QueryValue::int($request, 'n', 1, 1, 10), QueryValue::int($request, 'x', 9, 1, 10)]);
        static::assertSame(['a', null, null], [QueryValue::text($request, 'q', 5), QueryValue::text($request, 'e', 5), QueryValue::text($request, 'x', 5)]);
        static::assertSame([false, null], [QueryValue::flag($request, 'f'), QueryValue::flag($request, 'x')]);
        static::assertSame([3, 4], QueryValue::ids($request, 'ids', 3));
        static::assertNull(QueryValue::ids($request, 'x', 3));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: callable(Request): mixed}>
     */
    public static function wrongQueryValues(): iterable
    {
        $int = static fn (Request $request): int => QueryValue::int($request, 'v', 1, 1, 10);
        yield 'int too large' => [['v' => '11'], $int];
        yield 'int not a number' => [['v' => '1a'], $int];
        yield 'int as list' => [['v' => ['1']], $int];
        yield 'text too long' => [['v' => 'abc'], static fn (Request $request): ?string => QueryValue::text($request, 'v', 2)];
        yield 'flag' => [['v' => 'true'], static fn (Request $request): ?bool => QueryValue::flag($request, 'v')];
        $ids = static fn (Request $request): ?array => QueryValue::ids($request, 'v', 2);
        yield 'ids as text' => [['v' => '1,2'], $ids];
        yield 'too many ids' => [['v' => ['1', '2', '3']], $ids];
        yield 'id 0' => [['v' => ['0']], $ids];
        yield 'ids with keys' => [['v' => ['a' => '1']], $ids];
    }

    /**
     * @param array<string, mixed>     $query
     * @param callable(Request): mixed $read
     */
    #[DataProvider('wrongQueryValues')]
    public function testWrongQueryValuesAreRejected(array $query, callable $read): void
    {
        $this->expectException(ProblemException::class);
        $read(Request::create('/x', 'GET', $query));
    }

    /**
     * @param array<int, list<Usage>> ...$usages one provider each
     */
    private function usageCheck(array ...$usages): UsageCheck
    {
        $providers = [];
        foreach ($usages as $found) {
            $provider = static::createStub(UsageProvider::class);
            $provider->method('recordType')->willReturn('thing');
            $provider->method('usages')->willReturn($found);
            $providers[] = $provider;
        }

        return new UsageCheck($providers, new EntityTypeRegistry([$this->entityType('thing')], []));
    }

    /**
     * @param array<mixed>|null $rights
     */
    private function entityType(string $name, ?array $rights = null): EntityType
    {
        /** @var list<array{0: string, 1: string}>|null $given also wrong ones, as a plugin could name them */
        $given = $rights;

        return new TableEntityType(static::createStub(Connection::class), $name, $given, 'x', 'x.id', 'x.name');
    }

    /**
     * @param list<array{0: string, 1: string}> $rights
     */
    private function translationType(string $name, string $objectType, array $rights = [['article', 'read']]): TableTranslationType
    {
        return new TableTranslationType(static::createStub(Connection::class), $name, $rights, $rights, new TranslationStorage($objectType), 'x', 'name', []);
    }

    private function assertLogicException(callable $call, string $case): void
    {
        try {
            $call();
        } catch (LogicException) {
            static::addToAssertionCount(1);

            return;
        }
        static::fail('accepted: ' . $case);
    }
}
