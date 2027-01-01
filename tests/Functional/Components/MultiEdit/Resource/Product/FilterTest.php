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

namespace Shopware\Tests\Functional\Components\MultiEdit\Resource\Product;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Components\MultiEdit\Resource\Product\BatchProcess;
use Shopware\Components\MultiEdit\Resource\Product\DqlHelper;
use Shopware\Components\MultiEdit\Resource\Product\Filter;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Filter of the product list. The browser sends it as a list of tokens.
 */
class FilterTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    /**
     * @return array<string, array{list<array{type?: string, token: mixed}>, string}>
     */
    public static function usualFilters(): array
    {
        $id = ['type' => 'attribute', 'token' => 'DETAIL.ID'];

        return [
            'comparison' => [[$id, self::binary('<='), self::value('5')], 'd.id <= 5'],
            'and, or, brackets' => [
                [self::sub('('), $id, self::binary('>'), self::value('5'), self::bool('and'), $id, self::binary('<'), self::value('9'), self::sub(')'), self::bool('OR'), $id, self::binary('='), self::value('3')],
                '(d.id > 5 AND d.id < 9) OR d.id = 3',
            ],
            'list of values' => [
                [$id, self::binary('IN'), self::sub('('), self::value('3'), ['token' => ',', 'type' => ''], self::value('4'), self::sub(')')],
                'd.id IN (3, 4)',
            ],
            'not in a list' => [[$id, self::binary('NOT IN'), self::sub('('), self::value('3'), self::sub(')')], 'd.id NOT IN (3)'],
            'without a value' => [[['type' => 'nullaryOperators', 'token' => 'ISMAIN']], 'd.kind = 1'],
        ];
    }

    /**
     * @param list<array{type?: string, token: mixed}> $tokens
     */
    #[DataProvider('usualFilters')]
    public function testUsualFilters(array $tokens, string $where): void
    {
        $expected = $this->getContainer()->get(Connection::class)->fetchFirstColumn(
            'SELECT d.id FROM s_articles_details d JOIN s_articles_attributes a ON a.articledetailsID = d.id JOIN s_articles p ON p.id = d.articleID WHERE ' . $where . ' ORDER BY d.id DESC LIMIT 20'
        );
        static::assertNotEmpty($expected);

        static::assertEquals($expected, $this->find($tokens, ['property' => 'Detail_id', 'direction' => 'DESC']));
    }

    public function testDirectionIsOneOfTwo(): void
    {
        $tokens = self::usualFilters()['comparison'][0];
        $ascending = $this->find($tokens, ['property' => 'Detail_id', 'direction' => 'ASC']);

        static::assertGreaterThan(1, \count($ascending));
        static::assertSame($ascending, $this->find($tokens, ['property' => 'Detail_id', 'direction' => 'asc']));
        static::assertSame(array_reverse($ascending), $this->find($tokens, ['property' => 'Detail_id', 'direction' => 'ASC, 1']));
        static::assertSame(array_reverse($ascending), $this->find($tokens, ['property' => 'Detail_id']));
    }

    public function testRefusesUnknownOperators(): void
    {
        $helper = $this->getContainer()->get('multi_edit.product.dql_helper');
        static::assertInstanceOf(DqlHelper::class, $helper);
        foreach (['', 'detail.id', '= 1 OR', 'LIKE'] as $token) {
            try {
                $helper->getDqlFromTokens([['type' => 'attribute', 'token' => 'DETAIL.ID'], ['type' => 'binaryOperators', 'token' => $token]]);
                static::fail('The operator was used');
            } catch (RuntimeException $exception) {
                static::assertSame('The filter contains an unknown operator', $exception->getMessage());
            }
        }
    }

    public function testRegularExpression(): void
    {
        $helper = $this->getContainer()->get('multi_edit.product.dql_helper');
        static::assertInstanceOf(DqlHelper::class, $helper);
        foreach (['~' => 1, '!~' => 0] as $operator => $result) {
            [$dql, $params] = $helper->getDqlFromTokens([['type' => 'attribute', 'token' => 'DETAIL.NUMBER'], self::binary($operator), self::value('"^SW"')]);
            static::assertSame('RegExp (?0, detail.number) = ' . $result, trim($dql));
            static::assertSame(['^SW'], $params);
        }
    }

    public function testOperatorsOfPlugins(): void
    {
        $events = $this->getContainer()->get('events');
        $listener = static function (Enlight_Event_EventArgs $args): array {
            $grammar = $args->getReturn();
            $grammar['binaryOperators']['MEMBER OF'] = [];

            return $grammar;
        };
        $events->addListener('SwagMultiEdit_Product_Grammar_getGrammar_filterGrammar', $listener);
        try {
            $helper = $this->getContainer()->get('multi_edit.product.dql_helper');
            static::assertSame('MEMBER OF', $helper->getDqlFromTokens([['type' => 'binaryOperators', 'token' => 'member of']])[0]);
        } finally {
            $events->removeListener(new Enlight_Event_Handler_Default('SwagMultiEdit_Product_Grammar_getGrammar_filterGrammar', $listener));
        }
    }

    public function testExpressionOfABatchProcessUsesOnlyItsEntity(): void
    {
        $batch = $this->getContainer()->get('multi_edit.product.batch_process');
        static::assertInstanceOf(BatchProcess::class, $batch);
        $connection = $this->getContainer()->get(Connection::class);
        $id = (int) $connection->fetchOne('SELECT MIN(id) FROM s_articles_details');

        $batch->applyOperations([['column' => 'detail.supplierNumber', 'operator' => 'dql', 'value' => "CONCAT(detail.number, ' select')"]], [$id]);
        static::assertSame(
            $connection->fetchOne("SELECT CONCAT(ordernumber, ' select') FROM s_articles_details WHERE id = ?", [$id]),
            $connection->fetchOne('SELECT suppliernumber FROM s_articles_details WHERE id = ?', [$id])
        );

        $this->expectExceptionMessage('The expression must only use fields of the same entity');
        $batch->applyOperations([['column' => 'detail.supplierNumber', 'operator' => 'dql', 'value' => '(SELECT 1)']], [$id]);
    }

    /**
     * @param list<array{type?: string, token: mixed}> $tokens
     * @param array<string, string>                    $sort
     *
     * @return list<int>
     */
    private function find(array $tokens, array $sort): array
    {
        $filter = $this->getContainer()->get('multi_edit.product.filter');
        static::assertInstanceOf(Filter::class, $filter);
        [$ids] = $filter->getPaginatedResult($filter->getFilterQuery($tokens, 0, 20, $sort));

        return array_map(intval(...), array_values($ids));
    }

    /**
     * @return array{type: string, token: string}
     */
    private static function binary(string $token): array
    {
        return ['type' => 'binaryOperators', 'token' => $token];
    }

    /**
     * @return array{type: string, token: string}
     */
    private static function sub(string $token): array
    {
        return ['type' => 'subOperators', 'token' => $token];
    }

    /**
     * @return array{type: string, token: string}
     */
    private static function bool(string $token): array
    {
        return ['type' => 'boolOperators', 'token' => $token];
    }

    /**
     * @return array{type: string, token: string}
     */
    private static function value(string $token): array
    {
        return ['type' => 'values', 'token' => $token];
    }
}
