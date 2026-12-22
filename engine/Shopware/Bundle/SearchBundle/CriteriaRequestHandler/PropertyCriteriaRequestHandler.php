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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\SearchBundle\CriteriaRequestHandler;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight_Controller_Request_RequestHttp as Request;
use Nuevo5\Components\PropertySlider\PropertyRange;
use Nuevo5\Components\PropertySlider\PropertySliders;
use Shopware\Bundle\SearchBundle\Condition\PropertyCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaRequestHandlerInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

class PropertyCriteriaRequestHandler implements CriteriaRequestHandlerInterface
{
    private Connection $connection;

    private ?PropertySliders $sliders;

    public function __construct(Connection $connection, ?PropertySliders $sliders = null)
    {
        $this->connection = $connection;
        $this->sliders = $sliders;
    }

    public function handleRequest(Request $request, Criteria $criteria, ShopContextInterface $context)
    {
        $this->addPropertyCondition($request, $criteria);
    }

    private function addPropertyCondition(Request $request, Criteria $criteria): void
    {
        $filters = $request->getParam('sFilterProperties', []);
        $filters = empty($filters) ? [] : $this->getGroupedFilters(explode('|', $filters));

        // nuevo5: ranges of properties with a slider; other properties ignore these parameters
        foreach ($this->sliders !== null ? PropertyRange::fromParameters($request->getParams()) : [] as $groupId => $range) {
            $condition = $this->sliders->condition($range, $filters[$groupId] ?? []);
            if ($condition !== null) {
                $criteria->addCondition($condition);
                unset($filters[$groupId]);
            }
        }

        foreach ($filters as $filter) {
            $condition = new PropertyCondition($filter);
            $criteria->addCondition($condition);
        }
    }

    /**
     * Helper function which groups the passed filter option ids
     * by the filter group.
     * Each filter group is joined as own PropertyCondition to the criteria
     * object
     *
     * @param array $filters
     *
     * @return array
     */
    private function getGroupedFilters($filters)
    {
        $sql = "
            SELECT
                optionID,
                GROUP_CONCAT(filterValues.id SEPARATOR '|') as valueIds
            FROM s_filter_values filterValues
            WHERE filterValues.id IN (?)
            GROUP BY filterValues.optionID
        ";

        $data = $this->connection->fetchAllAssociative(
            $sql,
            [$filters],
            [ArrayParameterType::INTEGER]
        );

        $result = [];
        foreach ($data as $value) {
            $optionId = $value['optionID'];
            if (!\is_string($value['valueIds']) || $value['valueIds'] === '') {
                continue;
            }

            $result[$optionId] = explode('|', $value['valueIds']);
        }

        return $result;
    }
}
