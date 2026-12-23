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

namespace Shopware\Tests\Functional\Components\Model;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query;
use Nuevo5\Components\Model\RecordPaginator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Model\QueryBuilder;
use Shopware\Models\Article\Detail;
use Shopware\Models\Customer\Customer;
use Shopware\Models\CustomerStream\Mapping;
use Shopware\Models\Property\Value;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\TestReflectionHelper;

/**
 * The pages have to be the same as those of the paginator of Doctrine, which reads all joined tables.
 */
class RecordPaginatorTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    /**
     * @return iterable<string, array{0: callable(QueryBuilder): QueryBuilder, 1: bool}> list, only the table of the records is read
     */
    public static function lists(): iterable
    {
        $variants = static fn (QueryBuilder $builder): QueryBuilder => $builder->select(['detail', 'prices', 'customerGroup'])
            ->from(Detail::class, 'detail')
            ->leftJoin('detail.prices', 'prices')
            ->innerJoin('prices.customerGroup', 'customerGroup')
            ->leftJoin('detail.attribute', 'attribute')
            ->innerJoin('detail.article', 'article')
            ->setAlias('detail');
        $customers = static fn (QueryBuilder $builder): QueryBuilder => $builder->select('entity.id')
            ->from(Customer::class, 'entity')
            ->innerJoin('entity.defaultBillingAddress', 'billing')
            ->innerJoin('entity.group', 'customerGroup');

        yield 'variants' => [static fn (QueryBuilder $builder): QueryBuilder => $variants($builder)->addTieBreaker('detail.id'), true];
        yield 'variants by stock' => [static fn (QueryBuilder $builder): QueryBuilder => $variants($builder)->orderBy('detail.inStock', 'DESC')->addTieBreaker('detail.id'), true];
        yield 'variants with filters' => [static fn (QueryBuilder $builder): QueryBuilder => $variants($builder)
            ->addFilter(['active' => true])
            ->addFilter([['property' => 'number', 'value' => 'SW1000%', 'operator' => 'OR'], ['property' => 'kind', 'value' => [1, 2]]])
            ->addTieBreaker('detail.id'), true];
        yield 'variants of an article' => [static fn (QueryBuilder $builder): QueryBuilder => $variants($builder)->addFilter(['article.name' => '%a%'])->addTieBreaker('detail.id'), false];
        yield 'variants by name' => [static fn (QueryBuilder $builder): QueryBuilder => $variants($builder)->orderBy('article.name')->addTieBreaker('detail.id'), false];
        yield 'variants without a result' => [static fn (QueryBuilder $builder): QueryBuilder => $variants($builder)->addFilter(['number' => 'none'])->addTieBreaker('detail.id'), true];
        yield 'customers' => [static fn (QueryBuilder $builder): QueryBuilder => $customers($builder)->addTieBreaker('entity.id'), true];
        yield 'customers of a stream' => [static fn (QueryBuilder $builder): QueryBuilder => $customers($builder)
            ->innerJoin(Mapping::class, 'mapping', 'WITH', 'mapping.customerId = entity.id AND mapping.streamId = :streamId')
            ->setParameter('streamId', 1)
            ->addTieBreaker('entity.id'), false];
        yield 'property values' => [static fn (QueryBuilder $builder): QueryBuilder => $builder->select('entity.id')
            ->from(Value::class, 'entity')
            ->innerJoin('entity.option', 'option')
            ->addTieBreaker('entity.id'), true];
    }

    /**
     * @param callable(QueryBuilder): QueryBuilder $list
     */
    #[DataProvider('lists')]
    public function testPagesAreTheSame(callable $list, bool $ownTableOnly): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        // Records which the inner joins leave out, at the beginning of the lists
        $variants = array_map('intval', $connection->fetchFirstColumn('SELECT id FROM s_articles_details ORDER BY id LIMIT 6'));
        $connection->executeStatement('DELETE FROM s_articles_prices WHERE articledetailsID = ?', [$variants[1]]);
        $connection->executeStatement("UPDATE s_articles_prices SET pricegroup = 'none' WHERE articledetailsID = ?", [$variants[2]]);
        $connection->executeStatement("INSERT INTO s_articles_prices (pricegroup, `from`, `to`, articleID, articledetailsID, price) SELECT 'H', `from`, `to`, articleID, articledetailsID, price FROM s_articles_prices WHERE articledetailsID = ?", [$variants[3]]);
        $connection->executeStatement('UPDATE s_articles_details SET articleID = 99999999 WHERE id = ?', [$variants[4]]);
        $customers = $connection->fetchFirstColumn('SELECT id FROM s_user ORDER BY id LIMIT 2');
        $connection->executeStatement("UPDATE s_user SET customergroup = 'none' WHERE id = ?", [$customers[0]]);

        $manager = $this->getContainer()->get(ModelManager::class);
        foreach ([[0, 3], [1, 4], [10, 25], [100000, 5]] as [$offset, $limit]) {
            $builder = $list($manager->createQueryBuilder())->setFirstResult($offset)->setMaxResults($limit);
            /** @var Query<array<string, mixed>> $query */
            $query = $builder->getQuery();
            $query->setHydrationMode(AbstractQuery::HYDRATE_ARRAY);
            $expected = $manager->createPaginator($query);
            /** @var RecordPaginator<array<string, mixed>> $paginator */
            $paginator = new RecordPaginator($builder, AbstractQuery::HYDRATE_ARRAY);

            static::assertSame($ownTableOnly, TestReflectionHelper::getMethod(RecordPaginator::class, 'createIdBuilder')->invoke($paginator) !== null);
            // As JSON, because dates are different objects
            static::assertSame(json_encode(iterator_to_array($expected), JSON_THROW_ON_ERROR), json_encode(iterator_to_array($paginator), JSON_THROW_ON_ERROR));
            static::assertCount($expected->count(), $paginator);
        }
    }

    public function testRecordsAsModels(): void
    {
        $builder = $this->getContainer()->get(ModelManager::class)->getRepository(Detail::class)->createQueryBuilder('detail')
            ->innerJoin('detail.article', 'article')
            ->orderBy('detail.number', 'DESC')
            ->setMaxResults(2);

        $variants = iterator_to_array(new RecordPaginator($builder, AbstractQuery::HYDRATE_OBJECT));

        static::assertSame(
            $this->getContainer()->get(Connection::class)->fetchFirstColumn('SELECT ordernumber FROM s_articles_details ORDER BY ordernumber DESC LIMIT 2'),
            array_map(static fn (Detail $variant): ?string => $variant->getNumber(), $variants)
        );
    }
}
