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

namespace Shopware\Tests\Unit\Bundle\ContentTypeBundle\FieldResolver;

use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Field\TypeGrid;
use Shopware\Bundle\ContentTypeBundle\FieldResolver\TypeResolver;
use Shopware\Bundle\ContentTypeBundle\Services\RepositoryInterface;
use Shopware\Bundle\ContentTypeBundle\Services\TypeFieldResolver;
use Shopware\Bundle\ContentTypeBundle\Structs\Criteria;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;
use Shopware\Bundle\ContentTypeBundle\Structs\SearchResult;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Symfony\Component\DependencyInjection\Container;

/**
 * Entries that link to entries of a content type, here of their own.
 */
class TypeResolverTest extends TestCase
{
    public function testEntriesThatLinkToEachOtherComeToAnEnd(): void
    {
        $items = $this->resolve([1 => '|2|', 2 => '|1|'], [1]);

        static::assertSame([2], array_column($items[0]['related'], 'id'));
        // "1" is being loaded: below "2" it is left out instead of loaded again and again
        $below = $items[0]['related'][0]['related'];
        static::assertSame([1], array_column($below, 'id'));
        static::assertSame([], $below[0]['related']);
    }

    public function testNoLinkedEntryIsMissing(): void
    {
        // "2" is known from the first entry when the second one names it before "3"
        $items = $this->resolve([1 => '|2|', 2 => '', 3 => '', 4 => '|2|3|'], [1, 4]);
        static::assertSame([2, 3], array_column($items[1]['related'], 'id'));

        // More than the default number of a page
        $links = array_fill(2, 15, '');
        $items = $this->resolve([1 => '|' . implode('|', array_keys($links)) . '|'] + $links, [1]);
        static::assertCount(15, $items[0]['related']);
    }

    /**
     * @param array<int, string> $links linked entries by the number of the entry
     * @param list<int>          $ids   entries to load
     *
     * @return list<array<string, mixed>>
     */
    private function resolve(array $links, array $ids): array
    {
        $field = (new Field())->setName('related')->setTypeName('faq-grid')->setType(new TypeGrid());
        $type = (new Type())->setFields([$field]);
        $container = new Container();
        $fields = new TypeFieldResolver($container);
        $container->set(TypeResolver::class, new TypeResolver($container));
        $load = static function (array $ids) use ($links, $fields, $type): array {
            return $fields->resolveFields($type, array_map(static fn (int $id): array => ['id' => $id, 'related' => $links[$id]], $ids));
        };

        $calls = 0;
        $repository = static::createStub(RepositoryInterface::class);
        $repository->method('findAll')->willReturnCallback(static function (Criteria $criteria) use ($load, &$calls): SearchResult {
            static::assertLessThan(20, ++$calls, 'Loading comes to an end');
            $result = new SearchResult();
            $result->items = $load(\array_slice(array_map(intval(...), array_values($criteria->filter[0]['value'])), 0, $criteria->limit));

            return $result;
        });
        $container->set('shopware.bundle.content_type.faq', $repository);

        return array_values($load($ids));
    }
}
