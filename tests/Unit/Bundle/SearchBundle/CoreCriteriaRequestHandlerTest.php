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

namespace Shopware\Tests\Unit\Bundle\SearchBundle;

use Enlight_Controller_Request_RequestHttp as Request;
use Nuevo5\Components\ResultLimit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\ManufacturerCondition;
use Shopware\Bundle\SearchBundle\Condition\VoteAverageCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaRequestHandler\CoreCriteriaRequestHandler;
use Shopware\Bundle\SearchBundle\SearchTermPreProcessorInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Customer\Group;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware_Components_Config;

class CoreCriteriaRequestHandlerTest extends TestCase
{
    /**
     * @param list<int>|null $expected null: no filter
     */
    #[DataProvider('lists')]
    public function testManufacturersAndCategories(mixed $value, ?array $expected): void
    {
        $criteria = $this->handle(['sSupplier' => $value, 'categoryFilter' => $value]);
        $manufacturers = $criteria->getCondition('manufacturer');
        $categories = $criteria->getCondition('category');

        static::assertSame($expected, $manufacturers instanceof ManufacturerCondition ? $manufacturers->getManufacturerIds() : null);
        static::assertSame($expected, $categories instanceof CategoryCondition ? $categories->getCategoryIds() : null);
    }

    /**
     * @return iterable<string, array{mixed, list<int>|null}>
     */
    public static function lists(): iterable
    {
        yield 'one' => ['5', [5]];
        yield 'number' => [5, [5]];
        yield 'several' => ['5|3|012', [3, 5, 12]];
        yield 'zero and negative' => ['0|-1', [-1, 0]];
        yield 'text' => ['abc', null];
        yield 'number with text' => ['3abc', null];
        yield 'some invalid' => ['abc|3||4.5', [3]];
        yield 'empty' => ['', null];
        yield 'too large' => ['99999999999999999999', null];
        yield 'line break' => ["3\n", null];
        yield 'list' => [['3'], null];
    }

    /**
     * @param list<int>|null $expected
     */
    #[DataProvider('categories')]
    public function testCategoryOfThePage(mixed $value, ?array $expected): void
    {
        $condition = $this->handle(['sCategory' => $value])->getBaseConditions()['category'] ?? null;

        static::assertSame($expected, $condition instanceof CategoryCondition ? $condition->getCategoryIds() : null);
    }

    /**
     * @return iterable<string, array{mixed, list<int>|null}>
     */
    public static function categories(): iterable
    {
        yield 'one' => ['14', [14]];
        yield 'several' => ['14|3', [3, 14]];
        yield 'not given' => ['', null];
        // Not the products of all categories
        yield 'invalid' => ['abc', [0]];
    }

    public function testRating(): void
    {
        $condition = $this->handle(['rating' => '3.5'])->getCondition('vote_average');
        static::assertInstanceOf(VoteAverageCondition::class, $condition);
        static::assertSame(3.5, $condition->getAverage());
        static::assertFalse($this->handle(['rating' => 'abc'])->hasCondition('vote_average'));
        static::assertFalse($this->handle(['rating' => ['3']])->hasCondition('vote_average'));
    }

    public function testPages(): void
    {
        foreach ([['1', 0], ['3', 24], ['0', 0], ['-4', 0], ['abc', 0], ['100000', 1199988]] as [$page, $offset]) {
            static::assertSame($offset, $this->handle(['sPage' => $page])->getOffset(), $page);
        }
        foreach (['1000000000000000000', '99999999999999999999', '9e99'] as $page) {
            $offset = $this->handle(['sPage' => $page])->getOffset();
            static::assertIsInt($offset);
            static::assertGreaterThan(2000000000, $offset);
            static::assertLessThanOrEqual(ResultLimit::MAX_OFFSET - 12, $offset);
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function handle(array $parameters): Criteria
    {
        $request = new Request();
        $request->setParams($parameters);
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturnCallback(static fn (string $name): ?int => $name === 'articlesPerPage' ? 12 : null);
        $group = new Group();
        $group->setId(1);
        $context = static::createStub(ShopContextInterface::class);
        $context->method('getCurrentCustomerGroup')->willReturn($group);
        $criteria = new Criteria();
        (new CoreCriteriaRequestHandler($config, static::createStub(SearchTermPreProcessorInterface::class)))->handleRequest($request, $criteria, $context);

        return $criteria;
    }
}
