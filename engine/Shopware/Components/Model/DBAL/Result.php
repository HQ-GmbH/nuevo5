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

namespace Shopware\Components\Model\DBAL;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result as DbalResult;
use InvalidArgumentException;
use Nuevo5\Components\Dbal\GroupedResult;
use Nuevo5\Components\Dbal\QueryBuilder as Nuevo5QueryBuilder;
use PDO;

/**
 * Class Result which allows to paginate dbal queries.
 */
class Result
{
    /**
     * Contains the data result of the pdo statement.
     *
     * @var array
     */
    protected $data;

    /**
     * Contains the result of the executed query builder.
     *
     * @var DbalResult
     */
    protected $statement;

    /**
     * Contains the total count of the executed query, if no max result would be set.
     * Use this value for pagination.
     *
     * @var int
     */
    protected $totalCount;

    /**
     * The PDO fetch mode that defines the structure of getData(). Supported: PDO::FETCH_ASSOC, PDO::FETCH_NUM,
     * PDO::FETCH_COLUMN, PDO::FETCH_KEY_PAIR, PDO::FETCH_GROUP (optionally with PDO::FETCH_ASSOC),
     * PDO::FETCH_GROUP | PDO::FETCH_COLUMN and PDO::FETCH_GROUP | PDO::FETCH_UNIQUE (optionally with PDO::FETCH_ASSOC).
     *
     * @var int
     */
    protected $fetchMode;

    /**
     * Class constructor which expects the DBAL query builder object.
     *
     * @param QueryBuilder $builder       the DBAL\Query builder object
     * @param int          $fetchMode     Allows to define the data result structure
     * @param bool         $useCountQuery allows to disable or enable the total count query
     *
     * @internal param array $data
     */
    public function __construct(QueryBuilder $builder, $fetchMode = PDO::FETCH_ASSOC, $useCountQuery = true)
    {
        $builder = clone $builder;

        $this->fetchMode = $fetchMode;

        if ($useCountQuery) {
            $this->addTotalCountSelect($builder);
        }

        $this->statement = $builder->executeQuery();

        if ($useCountQuery) {
            // Doctrine DBAL 4 removed QueryBuilder::getConnection(); the core connections share one PDO connection,
            // so FOUND_ROWS() refers to the query above
            $this->totalCount = (int) Shopware()->Container()->get(Connection::class)->fetchOne(
                'SELECT FOUND_ROWS() as count'
            );
        }
    }

    /**
     * Returns the data result of the statement
     *
     * @return array
     */
    public function getData()
    {
        if ($this->data === null) {
            $this->data = $this->fetchAll();
        }

        return $this->data;
    }

    /**
     * Returns the total count of the statement
     * without using the LIMIT condition.
     *
     * @return int
     */
    public function getTotalCount()
    {
        return $this->totalCount;
    }

    /**
     * Fetches all rows in the structure of the former PDO fetch mode; DBAL 3 no longer accepts fetch modes.
     *
     * @throws InvalidArgumentException if the fetch mode is not supported
     *
     * @return array<mixed>
     */
    private function fetchAll(): array
    {
        switch ($this->fetchMode) {
            case PDO::FETCH_ASSOC:
                return $this->statement->fetchAllAssociative();
            case PDO::FETCH_NUM:
                return $this->statement->fetchAllNumeric();
            case PDO::FETCH_COLUMN:
                return $this->statement->fetchFirstColumn();
            case PDO::FETCH_KEY_PAIR:
                return $this->statement->fetchAllKeyValue();
            case PDO::FETCH_GROUP:
            case PDO::FETCH_GROUP | PDO::FETCH_ASSOC:
                return GroupedResult::fetchAllAssociativeGrouped($this->statement);
            case PDO::FETCH_GROUP | PDO::FETCH_COLUMN:
                return GroupedResult::fetchAllColumnGrouped($this->statement);
            case PDO::FETCH_GROUP | PDO::FETCH_UNIQUE:
            case PDO::FETCH_GROUP | PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC:
                return $this->statement->fetchAllAssociativeIndexed();
            default:
                throw new InvalidArgumentException(sprintf('Fetch mode %d is not supported.', $this->fetchMode));
        }
    }

    /**
     * Modifies the passed DBAL query builder object to calculate
     * the total count.
     *
     * @return $this
     */
    private function addTotalCountSelect(QueryBuilder $builder)
    {
        // Doctrine DBAL 4 only exposes the select expressions with the query builder of nuevo5
        if (!$builder instanceof Nuevo5QueryBuilder) {
            throw new InvalidArgumentException(sprintf('The total count needs a query builder of the core connection (%s); pass $useCountQuery = false for other query builders.', Nuevo5QueryBuilder::class));
        }
        $select = $builder->getSelectExpressions();
        $select[0] = ' SQL_CALC_FOUND_ROWS ' . $select[0];
        $builder->select(...$select);

        return $this;
    }
}
