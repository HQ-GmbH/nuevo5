<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Functional\Components\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Media\Media;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * Sorting by a name without an alias: a field of the first entity, unless the query itself gives the name.
 */
class QueryBuilderSortingTest extends TestCase
{
    use ContainerTrait;

    /**
     * @param list<string> $select
     */
    #[DataProvider('sortings')]
    public function testNameWithoutAlias(array $select, string $property, string $expected, ?string $alias = null): void
    {
        $builder = $this->getContainer()->get(ModelManager::class)->createQueryBuilder();
        $builder->select($select)->from(Media::class, 'media')->leftJoin('media.album', 'album');
        if ($alias !== null) {
            $builder->setAlias($alias);
        }
        $builder->addOrderBy([['property' => $property, 'direction' => 'DESC']]);

        static::assertSame([$expected . ' DESC'], $builder->getDQLPart('orderBy')[0]->getParts());
        $builder->setMaxResults(1)->getQuery()->getArrayResult();
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: string, 2: string, 3?: string}>
     */
    public static function sortings(): iterable
    {
        yield 'field' => [['media', 'album'], 'name', 'media.name'];
        yield 'field of a part of the entity' => [['partial media.{id, name}'], 'name', 'media.name'];
        yield 'with alias' => [['media', 'album'], 'album.name', 'album.name'];
        yield 'name given by the query' => [['media.id', 'album.name AS name'], 'name', 'name'];
        yield 'hidden name' => [['media', 'LENGTH(media.name) AS HIDDEN name'], 'name', 'name'];
        yield 'name that is no field' => [['media', 'LENGTH(media.name) AS HIDDEN nameLength'], 'nameLength', 'nameLength'];
        yield 'alias set, several parts' => [['media', 'LENGTH(media.name) AS HIDDEN name'], 'name', 'name', 'media'];
        yield 'alias set' => [['media'], 'name', 'media.name', 'media'];
    }
}
