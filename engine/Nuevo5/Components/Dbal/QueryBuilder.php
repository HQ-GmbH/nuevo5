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

namespace Nuevo5\Components\Dbal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder as DbalQueryBuilder;
use Doctrine\DBAL\Result;
use Doctrine\DBAL\Types\Type;
use LogicException;
use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Components\ResultLimit;

/**
 * Query builder of the core connection ({@see Connection::createQueryBuilder()}).
 *
 * Bridges for plugins, each reports a deprecation (doctrine/deprecations):
 * - execute() and getConnection(), removed in Doctrine DBAL 4
 * - select(), addSelect(), groupBy() and addGroupBy() with an array of expressions
 * - update() and delete() with a table alias as second argument; delete() with alias is built in the multiple-table
 *   form "DELETE alias FROM table alias", which MySQL and MariaDB accept (MariaDB before 11.6 rejects an alias in the
 *   single-table form "DELETE FROM table alias"); the same applies without deprecation to delete("table alias") and
 *   delete("table AS alias") of Doctrine DBAL 4
 * - resetQueryPart() and resetQueryParts() for the parts "where", "groupBy", "having" and "orderBy"
 * - getQueryPart() and getQueryParts() for the part "select"
 * - parameter types as integers (\PDO::PARAM_* and the former ParameterType/Connection::PARAM_*_ARRAY values)
 * - setFirstResult() and setMaxResults() with numeric strings, floats without fractional part and (setFirstResult()) null
 *
 * Addition of nuevo5 without deprecation: getSelectExpressions() returns the select expressions, which Doctrine DBAL 4
 * no longer exposes.
 */
class QueryBuilder extends DbalQueryBuilder
{
    /**
     * Supported parts of resetQueryPart() and the replacing method of Doctrine DBAL 4.
     */
    private const RESETTABLE_PARTS = [
        'where' => 'resetWhere',
        'groupBy' => 'resetGroupBy',
        'having' => 'resetHaving',
        'orderBy' => 'resetOrderBy',
    ];

    private readonly DbalConnection $bridgeConnection;

    /**
     * Whether execute() runs a query (SELECT, UNION) or a statement (INSERT, UPDATE, DELETE).
     */
    private bool $returnsResult = true;

    /**
     * Select expressions as set by select() and addSelect().
     *
     * @var list<string>
     */
    private array $selectExpressions = [];

    /**
     * Table and alias of delete() with a table alias, null otherwise.
     *
     * @var array{table: string, alias: string}|null
     */
    private ?array $deleteAlias = null;

    public function __construct(DbalConnection $connection)
    {
        parent::__construct($connection);
        $this->bridgeConnection = $connection;
    }

    /**
     * @deprecated use {@see DbalQueryBuilder::executeQuery()} or {@see DbalQueryBuilder::executeStatement()} instead
     */
    public function execute(): Result|int|string
    {
        if ($this->returnsResult) {
            self::triggerDeprecation('dbal-querybuilder-execute', 'QueryBuilder::execute() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use QueryBuilder::executeQuery() instead.');

            return $this->executeQuery();
        }

        self::triggerDeprecation('dbal-querybuilder-execute', 'QueryBuilder::execute() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use QueryBuilder::executeStatement() instead.');

        return $this->executeStatement();
    }

    /**
     * Returns the select expressions in the order of select() and addSelect() (addition of nuevo5; Doctrine DBAL 4 no
     * longer exposes them).
     *
     * @return list<string>
     */
    public function getSelectExpressions(): array
    {
        return $this->selectExpressions;
    }

    /**
     * @deprecated use the connection that created the query builder instead
     */
    public function getConnection(): DbalConnection
    {
        self::triggerDeprecation('dbal-querybuilder-getconnection', 'QueryBuilder::getConnection() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use the connection that created the query builder instead.');

        return $this->bridgeConnection;
    }

    /**
     * DELETE with a table alias (bridge of delete() or Doctrine DBAL 4 form "table alias") uses the multiple-table form "DELETE alias FROM table alias WHERE
     * …". Doctrine DBAL builds "DELETE FROM table alias WHERE …", which MySQL accepts but MariaDB before 11.6 rejects
     * (error 1064). Doctrine DBAL never adds ORDER BY or LIMIT to a DELETE, so the multiple-table form (which allows
     * neither) changes nothing else.
     */
    public function getSQL(): string
    {
        $sql = parent::getSQL();
        if ($this->deleteAlias === null) {
            return $sql;
        }

        $target = $this->deleteAlias['table'] . ' ' . $this->deleteAlias['alias'];
        $singleTable = 'DELETE FROM ' . $target;
        $multipleTable = 'DELETE ' . $this->deleteAlias['alias'] . ' FROM ' . $target;
        if (str_starts_with($sql, $singleTable)) {
            return $multipleTable . substr($sql, \strlen($singleTable));
        }

        // comments of Doctrine DBAL (QueryBuilder::addComment()) precede the statement, separated by an empty line
        $position = strpos($sql, "\n\n" . $singleTable);
        if ($position === false) {
            return $sql;
        }

        return substr_replace($sql, "\n\n" . $multipleTable, $position, \strlen($singleTable) + 2);
    }

    /**
     * Doctrine DBAL 4 accepts only int; numeric strings (e.g. request parameters) are converted, null becomes 0
     * (bridge, see {@see ResultLimit::normalize()}).
     *
     * @param int|string|float|null $firstResult
     */
    public function setFirstResult(mixed $firstResult): self
    {
        return parent::setFirstResult(ResultLimit::normalize($firstResult, 'dbal-querybuilder-result-limit', 'QueryBuilder::setFirstResult', false));
    }

    /**
     * Doctrine DBAL 4 accepts only int|null; numeric strings (e.g. request parameters) are converted (bridge, see
     * {@see ResultLimit::normalize()}).
     *
     * @param int|string|float|null $maxResults
     */
    public function setMaxResults(mixed $maxResults): self
    {
        return parent::setMaxResults(ResultLimit::normalize($maxResults, 'dbal-querybuilder-result-limit', 'QueryBuilder::setMaxResults', true));
    }

    public function setParameter(
        int|string $key,
        mixed $value,
        string|ParameterType|Type|ArrayParameterType|int $type = ParameterType::STRING,
    ): self {
        $type = LegacyParameterTypes::normalize($type);
        \assert(\is_string($type) || $type instanceof ParameterType || $type instanceof Type || $type instanceof ArrayParameterType);

        return parent::setParameter($key, $value, $type);
    }

    public function setParameters(array $params, array $types = []): self
    {
        /** @var array<int<0, max>, ArrayParameterType|ParameterType|Type|string>|array<string, ArrayParameterType|ParameterType|Type|string> $types */
        $types = LegacyParameterTypes::normalizeAll($types);

        return parent::setParameters($params, $types);
    }

    /**
     * @param string|array<string>|null ...$expressions
     */
    public function select(string|array|null ...$expressions): self
    {
        $this->returnsResult = true;
        if (\array_key_exists(0, $expressions) && $expressions[0] === null) {
            // Doctrine DBAL 3: select(null) kept the previous expressions
            return $this;
        }

        $list = self::expressionList('select', $expressions);
        $this->selectExpressions = $list;

        return parent::select(...$list);
    }

    /**
     * @param string|array<string>|null $expression
     * @param string|array<string>      ...$expressions
     */
    public function addSelect(string|array|null $expression = null, string|array ...$expressions): self
    {
        $this->returnsResult = true;
        $list = $expression === null ? [] : self::expressionList('addSelect', array_merge([$expression], $expressions));
        if ($list === []) {
            return $this;
        }

        $this->selectExpressions = array_merge($this->selectExpressions, $list);

        return parent::addSelect(...$list);
    }

    /**
     * @param string|array<string> $expression
     * @param string|array<string> ...$expressions
     */
    public function groupBy(string|array $expression, string|array ...$expressions): self
    {
        $list = self::expressionList('groupBy', array_merge([$expression], $expressions));
        if ($list === []) {
            return $this;
        }

        return parent::groupBy(...$list);
    }

    /**
     * @param string|array<string> $expression
     * @param string|array<string> ...$expressions
     */
    public function addGroupBy(string|array $expression, string|array ...$expressions): self
    {
        $list = self::expressionList('addGroupBy', array_merge([$expression], $expressions));
        if ($list === []) {
            return $this;
        }

        return parent::addGroupBy(...$list);
    }

    public function union(string|DbalQueryBuilder $part): self
    {
        $this->returnsResult = true;

        return parent::union($part);
    }

    public function insert(string $table): self
    {
        $this->returnsResult = false;

        return parent::insert($table);
    }

    public function update(string $table, ?string $alias = null): self
    {
        $this->returnsResult = false;

        return parent::update(self::tableWithAlias('update', $table, $alias));
    }

    public function delete(string $table, ?string $alias = null): self
    {
        $this->returnsResult = false;
        $target = self::tableWithAlias('delete', $table, $alias);
        if ($target !== $table && $alias !== null) {
            $this->deleteAlias = ['table' => $table, 'alias' => $alias];

            return parent::delete($target);
        }

        // Doctrine DBAL 4 itself takes the alias as part of the table ("table alias" or "table AS alias")
        $this->deleteAlias = self::parseTableWithAlias($table);
        if ($this->deleteAlias !== null) {
            $target = $this->deleteAlias['table'] . ' ' . $this->deleteAlias['alias'];
        }

        return parent::delete($target);
    }

    /**
     * @deprecated use {@see getSelectExpressions()} instead; other parts are no longer available with Doctrine DBAL 4
     *
     * @return list<string>
     */
    public function getQueryPart(string $queryPartName): array
    {
        self::triggerDeprecation('dbal-querybuilder-getquerypart', 'QueryBuilder::getQueryPart() was removed in Doctrine DBAL 4; nuevo5 keeps it for "select". Use getSelectExpressions() instead.');

        if ($queryPartName !== 'select') {
            throw new LogicException(sprintf('QueryBuilder::getQueryPart("%s") is not supported with Doctrine DBAL 4, only the part "select".', $queryPartName));
        }

        return $this->selectExpressions;
    }

    /**
     * @deprecated use {@see getSelectExpressions()} instead; other parts are no longer available with Doctrine DBAL 4
     *
     * @return array{select: list<string>}
     */
    public function getQueryParts(): array
    {
        self::triggerDeprecation('dbal-querybuilder-getqueryparts', 'QueryBuilder::getQueryParts() was removed in Doctrine DBAL 4; nuevo5 keeps it with the part "select" only. Use getSelectExpressions() instead.');

        return ['select' => $this->selectExpressions];
    }

    /**
     * @deprecated use resetWhere(), resetGroupBy(), resetHaving() or resetOrderBy() instead
     */
    public function resetQueryPart(string $queryPartName): self
    {
        self::triggerDeprecation('dbal-querybuilder-resetquerypart', 'QueryBuilder::resetQueryPart() was removed in Doctrine DBAL 4; nuevo5 keeps it for "where", "groupBy", "having" and "orderBy". Use resetWhere(), resetGroupBy(), resetHaving() or resetOrderBy() instead.');

        $method = self::RESETTABLE_PARTS[$queryPartName] ?? null;
        if ($method === null) {
            throw new LogicException(sprintf('QueryBuilder::resetQueryPart("%s") is not supported with Doctrine DBAL 4, only the parts "%s".', $queryPartName, implode('", "', array_keys(self::RESETTABLE_PARTS))));
        }

        return $this->$method();
    }

    /**
     * @deprecated use resetWhere(), resetGroupBy(), resetHaving() or resetOrderBy() instead
     *
     * @param list<string> $queryPartNames
     */
    public function resetQueryParts(array $queryPartNames): self
    {
        foreach ($queryPartNames as $queryPartName) {
            $this->resetQueryPart($queryPartName);
        }

        return $this;
    }

    /**
     * @param array<string|array<string>|null> $expressions
     *
     * @return list<string>
     */
    private static function expressionList(string $method, array $expressions): array
    {
        $first = $expressions[0] ?? null;
        if (!\is_array($first)) {
            return array_values(array_filter($expressions, '\is_string'));
        }

        self::triggerDeprecation('dbal-querybuilder-array-' . strtolower($method), sprintf('Passing an array to QueryBuilder::%s() is not supported by Doctrine DBAL 4; nuevo5 accepts it. Pass each expression as an individual argument instead.', $method));

        // Doctrine DBAL 3 only used the array and ignored further arguments
        return array_values($first);
    }

    private static function tableWithAlias(string $method, string $table, ?string $alias): string
    {
        if ($alias === null || $alias === '') {
            return $table;
        }

        self::triggerDeprecation('dbal-querybuilder-alias-' . $method, sprintf('QueryBuilder::%s() with a table alias is not supported by Doctrine DBAL 4; nuevo5 accepts it. Pass the table only and use its name in the conditions.', $method));

        return $table . ' ' . $alias;
    }

    /**
     * Splits the simple forms "table alias" and "table AS alias" (table optionally with database, unquoted
     * identifiers), null for every other table expression.
     *
     * @return array{table: string, alias: string}|null
     */
    private static function parseTableWithAlias(string $table): ?array
    {
        if (!preg_match('/^\s*([A-Za-z0-9_$]+(?:\.[A-Za-z0-9_$]+)?)\s+(?:AS\s+)?([A-Za-z_][A-Za-z0-9_$]*)\s*$/i', $table, $matches)) {
            return null;
        }

        if (strtoupper($matches[2]) === 'AS') {
            return null;
        }

        return ['table' => $matches[1], 'alias' => $matches[2]];
    }

    private static function triggerDeprecation(string $bridge, string $message): void
    {
        BridgeDeprecation::trigger($bridge, '%s', $message);
    }
}
