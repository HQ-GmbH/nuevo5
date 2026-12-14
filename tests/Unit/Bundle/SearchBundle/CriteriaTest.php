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

namespace Shopware\Tests\Unit\Bundle\SearchBundle;

use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Criteria;

class CriteriaTest extends TestCase
{
    /**
     * @param int $limit
     */
    #[DataProvider('invalidCriteriaLimit')]
    public function testInvalidCriteriaLimit($limit): void
    {
        $this->expectException('InvalidArgumentException');
        $criteria = new Criteria();
        $criteria->limit($limit);
    }

    /**
     * @param int $limit
     */
    #[DataProvider('validCriteriaLimit')]
    public function testValidCriteriaLimit($limit): void
    {
        $criteria = new Criteria();
        $criteria->limit($limit);
        static::assertEquals($criteria->getLimit(), $limit);
    }

    /**
     * @param int $offset
     */
    #[DataProvider('invalidCriteriaOffset')]
    public function testInvalidCriteriaOffset($offset): void
    {
        $this->expectException('InvalidArgumentException');
        $criteria = new Criteria();
        $criteria->offset($offset);
    }

    /**
     * @param int $offset
     */
    #[DataProvider('validCriteriaOffset')]
    public function testValidCriteriaOffset($offset): void
    {
        $criteria = new Criteria();
        $criteria->offset($offset);
        static::assertEquals($offset, $criteria->getOffset());
    }

    public static function validCriteriaLimit(): array
    {
        return [
            [1],
            [null],
            [200],
        ];
    }

    public static function validCriteriaOffset(): array
    {
        return [
            [0],
            [1],
            [20],
        ];
    }

    public static function invalidCriteriaOffset(): array
    {
        return [
            [-1],
            ['123-2'],
            ['asfkln'],
            [null],
            [new DateTime()],
        ];
    }

    public static function invalidCriteriaLimit(): array
    {
        return [
            [0],
            [-1],
            ['123-2'],
            ['asfkln'],
            [new DateTime()],
        ];
    }
}
