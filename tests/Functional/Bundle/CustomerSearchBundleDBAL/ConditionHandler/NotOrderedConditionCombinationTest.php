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

namespace Shopware\Tests\Functional\Bundle\CustomerSearchBundleDBAL\ConditionHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\CustomerSearchBundle\Condition\AccountModeCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\NotOrderedInShopCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\NotOrderedProductCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\NotOrderedProductOfCategoryCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\NotOrderedProductOfManufacturerCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\NotOrderedWithDeliveryCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\NotOrderedWithPaymentCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Tests\Functional\Bundle\CustomerSearchBundleDBAL\TestCase;

/**
 * The "not ordered" conditions must keep the conditions handled before them (they replaced the WHERE clause).
 */
class NotOrderedConditionCombinationTest extends TestCase
{
    /**
     * @return iterable<string, array{ConditionInterface}>
     */
    public static function conditions(): iterable
    {
        yield 'shop' => [new NotOrderedInShopCondition([3])];
        yield 'product' => [new NotOrderedProductCondition(['SW-NOT-ORDERED'])];
        yield 'category' => [new NotOrderedProductOfCategoryCondition([3])];
        yield 'manufacturer' => [new NotOrderedProductOfManufacturerCondition([2])];
        yield 'delivery' => [new NotOrderedWithDeliveryCondition([9])];
        yield 'payment' => [new NotOrderedWithPaymentCondition([5])];
    }

    #[DataProvider('conditions')]
    public function testKeepsPreviousConditions(ConditionInterface $condition): void
    {
        $criteria = new Criteria();
        $criteria->addCondition(new AccountModeCondition(0));
        $criteria->addCondition($condition);

        $this->search(
            $criteria,
            ['number1'],
            [
                ['email' => 'test1@example.com', 'number' => 'number1', 'accountmode' => 0],
                ['email' => 'test2@example.com', 'number' => 'number2', 'accountmode' => 1],
            ]
        );
    }
}
