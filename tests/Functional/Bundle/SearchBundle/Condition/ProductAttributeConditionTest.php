<?php

declare(strict_types=1);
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

namespace Shopware\Tests\Functional\Bundle\SearchBundle\Condition;

use PHPUnit\Framework\Attributes\TestWith;
use Shopware\Bundle\SearchBundle\Condition\ProductAttributeCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContext;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;

class ProductAttributeConditionTest extends TestCase
{
    public function testEquals(): void
    {
        $condition = new ProductAttributeCondition(
            'attr1',
            ConditionInterface::OPERATOR_EQ,
            10
        );

        $this->search(
            [
                'First-Match' => ['attr1' => 10],
                'Not-Match' => ['attr1' => 20],
            ],
            ['First-Match'],
            null,
            [$condition]
        );
    }

    public function testContains(): void
    {
        $condition = new ProductAttributeCondition(
            'attr1',
            ConditionInterface::OPERATOR_CONTAINS,
            'Rot'
        );

        $this->search(
            [
                'First-Match' => ['attr1' => 'Dunkel-Rot'],
                'Second-Match' => ['attr1' => 'Rot'],
                'Not-Match' => ['attr1' => 'Grün'],
            ],
            ['First-Match', 'Second-Match'],
            null,
            [$condition]
        );
    }

    public function testEndsWith(): void
    {
        $condition = new ProductAttributeCondition(
            'attr1',
            ConditionInterface::OPERATOR_ENDS_WITH,
            'Grün'
        );

        $this->search(
            [
                'First-Match' => ['attr1' => 'Grün'],
                'Second-Match' => ['attr1' => 'Rot-Grün'],
                'Not-Match' => ['attr1' => 'Grün-Rot'],
                'Not-Match2' => ['attr1' => 'Dunkel-Rot'],
            ],
            ['First-Match', 'Second-Match'],
            null,
            [$condition]
        );
    }

    public function testStartsWith(): void
    {
        $condition = new ProductAttributeCondition(
            'attr1',
            ConditionInterface::OPERATOR_STARTS_WITH,
            'Grün'
        );

        $this->search(
            [
                'First-Match' => ['attr1' => 'Grün'],
                'Second-Match' => ['attr1' => 'Grün-Rot'],
                'Not-Match' => ['attr1' => 'Rot-Grün'],
                'Not-Match2' => ['attr1' => 'Dunkel-Rot'],
            ],
            ['First-Match', 'Second-Match'],
            null,
            [$condition]
        );
    }

    public function testInOperator(): void
    {
        $condition = new ProductAttributeCondition(
            'attr1',
            ConditionInterface::OPERATOR_IN,
            ['Grün', 'Rot']
        );

        $this->search(
            [
                'First-Match' => ['attr1' => 'Grün'],
                'Second-Match' => ['attr1' => 'Rot'],
                'Not-Match' => ['attr1' => 'Rot-Grün'],
                'Not-Match2' => ['attr1' => 'Dunkel-Rot'],
            ],
            ['First-Match', 'Second-Match'],
            null,
            [$condition]
        );
    }

    public function testNull(): void
    {
        $condition = new ProductAttributeCondition(
            'attr1',
            ConditionInterface::OPERATOR_EQ,
            null
        );

        $this->search(
            [
                'First-Match' => ['attr1' => null],
                'Second-Match' => ['attr1' => null],
                'Not-Match' => ['attr1' => 'Rot-Grün'],
                'Not-Match2' => ['attr1' => 'Dunkel-Rot'],
            ],
            ['First-Match', 'Second-Match'],
            null,
            [$condition]
        );
    }

    public function testNotNull(): void
    {
        $condition = new ProductAttributeCondition(
            'attr1',
            ConditionInterface::OPERATOR_NEQ,
            null
        );

        $this->search(
            [
                'First-Match' => ['attr1' => 'Grün'],
                'Second-Match' => ['attr1' => 'Rot'],
                'Not-Match' => ['attr1' => null],
                'Not-Match2' => ['attr1' => null],
            ],
            ['First-Match', 'Second-Match'],
            null,
            [$condition]
        );
    }

    /**
     * Dates in a text field: compared as a whole, not by their single parts.
     *
     * @param array{min?: string, max?: string}|string $value
     * @param list<string>                             $expected
     */
    #[TestWith([ConditionInterface::OPERATOR_LT, '2026-01-02', ['first']])]
    #[TestWith([ConditionInterface::OPERATOR_LTE, '2026-01-02', ['first', 'second']])]
    #[TestWith([ConditionInterface::OPERATOR_GT, '2026-01-02', ['third']])]
    #[TestWith([ConditionInterface::OPERATOR_GTE, '2026-01-02', ['second', 'third']])]
    #[TestWith([ConditionInterface::OPERATOR_BETWEEN, ['min' => '2026-01-02', 'max' => '2026-01-02'], ['second']])]
    public function testRangeOfText(string $operator, array|string $value, array $expected): void
    {
        $this->search(
            [
                'first' => ['attr1' => '2026-01-01'],
                'second' => ['attr1' => '2026-01-02'],
                'third' => ['attr1' => '2026-01-03'],
                'without' => ['attr1' => null],
            ],
            $expected,
            null,
            [new ProductAttributeCondition('attr1', $operator, $value)]
        );
    }

    protected function getProduct(
        string $number,
        ShopContext $context,
        ?Category $category = null,
        $attribute = ['attr1' => 10]
    ): array {
        $product = parent::getProduct($number, $context, $category);
        $product['mainDetail']['attribute'] = $attribute;

        return $product;
    }
}
