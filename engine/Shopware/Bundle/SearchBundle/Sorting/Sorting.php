<?php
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
 * since 2027-01-01; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\SearchBundle\Sorting;

use Shopware\Bundle\SearchBundle\SortingInterface;

abstract class Sorting implements SortingInterface
{
    protected const NAME = 'CHANGE ME';

    /**
     * @var string
     */
    protected $direction;

    /**
     * @param string $direction
     */
    public function __construct($direction = SortingInterface::SORT_ASC)
    {
        $this->direction = strtoupper($direction);
    }

    /**
     * @param string $direction
     */
    public function setDirection($direction)
    {
        $this->direction = $direction;
    }

    /**
     * @return string
     */
    public function getDirection()
    {
        // nuevo5: stored sortings contain it as text, and it becomes part of the query
        return strtoupper(trim((string) $this->direction)) === SortingInterface::SORT_DESC ? SortingInterface::SORT_DESC : SortingInterface::SORT_ASC;
    }

    public function getName()
    {
        return static::NAME;
    }
}
