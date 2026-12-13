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

namespace Shopware\Bundle\SearchBundleDBAL;

use Doctrine\DBAL\Connection;

class QueryBuilder extends \Nuevo5\Components\Dbal\QueryBuilder
{
    private readonly Connection $searchConnection;

    /**
     * @var string[]
     */
    private $states = [];

    public function __construct(Connection $connection)
    {
        parent::__construct($connection);
        $this->searchConnection = $connection;
    }

    /**
     * Connection of the search query; part of the API of this class (Doctrine DBAL 4 removed the method of the
     * parent class, the search bundle and its handlers keep it without deprecation).
     */
    public function getConnection(): Connection
    {
        return $this->searchConnection;
    }

    /**
     * @return string[]
     */
    public function getStates()
    {
        return $this->states;
    }

    /**
     * @param string $state
     */
    public function addState($state)
    {
        $this->states[] = $state;
    }

    /**
     * @param string $state
     *
     * @return bool
     */
    public function hasState($state)
    {
        return \in_array($state, $this->states);
    }
}
