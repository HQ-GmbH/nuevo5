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

namespace Nuevo5\AdminApi\Shipping;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Query\QueryBuilder;
use Enlight_Event_EventManager;
use Nuevo5\Components\Dbal\Connection;
use PDO;
use PDOException;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware_Components_Config;
use Throwable;

/**
 * Tries the own SQL of a shipping method before it is saved. One faulty statement breaks the query for all shipping
 * methods, so customers could no longer order.
 *
 * The trial runs on a connection of its own in a read-only transaction with a time limit; it uses the same tables and
 * names as the shop ({@see \sAdmin::sGetDispatchBasket()}, {@see \sAdmin::sGetPremiumDispatches()}) and a made-up basket
 * with one article. Nothing of the shop's data is part of the answer.
 *
 * @phpstan-type Problem array{code: string, term: string|null}
 * @phpstan-type Sample array{customer: bool, applies?: bool, value?: float|null}
 * @phpstan-type Result array{problem: Problem|null, samples: list<Sample>, exportProblem: Problem|null}
 */
class SqlProbe
{
    public const TIME_LIMIT = 2;

    private const SESSION = 'nuevo5-trial';

    /**
     * Columns the shop adds to the basket after its query
     */
    private const CONTEXT = ['max_tax' => '19', 'basketStateId' => '0', 'countryID' => '2', 'paymentID' => '5', 'customergroupID' => '1', 'multishopID' => '1', 'sessionID' => self::SESSION];

    /**
     * Columns of the basket that product exports do not have
     */
    private const NOT_IN_EXPORTS = ['amount_net', 'amount_display', 'length', 'height', 'width', 'basketStateId', 'sessionID'];

    private const ERRORS = [
        1064 => 'syntax', 1149 => 'syntax', 1054 => 'unknown_column', 1109 => 'unknown_table', 1146 => 'unknown_table', 1305 => 'unknown_function', 1630 => 'unknown_function',
        1128 => 'unknown_function', 1052 => 'ambiguous', 1242 => 'several_rows', 1241 => 'several_columns', 1111 => 'aggregate', 1582 => 'parameters', 1583 => 'parameters',
        1969 => 'timeout', 3024 => 'timeout', 1317 => 'timeout', 1205 => 'timeout', 1792 => 'not_allowed', 1142 => 'not_allowed', 1143 => 'not_allowed', 1044 => 'not_allowed',
        1370 => 'not_allowed', 1227 => 'not_allowed',
    ];

    /**
     * Errors whose message names a word of the statement
     */
    private const NAMED = [1054, 1109, 1146, 1305, 1630, 1128, 1052, 1582, 1583];

    /**
     * @param array<string, mixed> $dbConfig
     */
    public function __construct(
        private readonly array $dbConfig,
        private readonly Enlight_Event_EventManager $events,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    /**
     * Condition (column bind_sql): does the shipping method apply?
     *
     * @param int|null $id stored shipping method, whose row the condition may use as "d"
     *
     * @return Result
     */
    public function condition(string $sql, ?int $id): array
    {
        return $this->guarded($sql, function (Connection $connection) use ($sql, $id): array {
            $samples = [];
            $calculations = $connection->fetchFirstColumn('SELECT id FROM s_premium_dispatch WHERE calculation = 3 AND active = 1');
            foreach ($this->customers($connection) as $customer) {
                $basket = $this->basket($connection, $customer, null) + array_fill_keys(array_map(static fn (mixed $method): string => 'calculation_value_' . (int) $method, $calculations), '0') + self::CONTEXT;
                $samples[] = ['customer' => $customer !== null, 'applies' => $this->applies($connection, $sql, $id, $basket, $customer)];
            }

            return ['problem' => null, 'samples' => $samples, 'exportProblem' => self::attempt(function () use ($connection, $sql, $id, $calculations): void {
                $this->applies($connection, $sql, $id, array_diff_key($this->basket($connection, null, null), array_flip(self::NOT_IN_EXPORTS))
                    + array_fill_keys(array_map(static fn (mixed $method): string => 'calculation_value_' . (int) $method, $calculations), '0') + ['articleID' => '0'] + array_diff_key(self::CONTEXT, array_flip(self::NOT_IN_EXPORTS)), null);
            })];
        });
    }

    /**
     * Own calculation (column calculation_sql): the value the cost table is applied to.
     *
     * @return Result
     */
    public function calculation(string $sql): array
    {
        return $this->guarded($sql, function (Connection $connection) use ($sql): array {
            $samples = [];
            foreach ($this->customers($connection) as $customer) {
                $value = $this->basket($connection, $customer, $sql)['calculation_value_0'] ?? null;
                if ($value !== null && !is_numeric($value)) {
                    return ['problem' => ['code' => 'not_numeric', 'term' => null], 'samples' => [], 'exportProblem' => null];
                }
                $samples[] = ['customer' => $customer !== null, 'value' => $value !== null ? (float) $value : null];
            }

            return ['problem' => null, 'samples' => $samples, 'exportProblem' => self::attempt(fn () => $this->basket($connection, null, $sql, true))];
        });
    }

    /**
     * The query of the shop for the values of the basket, {@see \sAdmin::getBasketQueryBuilder()}.
     */
    public static function basketQuery(QueryBuilder $builder, string $basket = 's_order_basket'): QueryBuilder
    {
        $amount = 'b.quantity*CAST(b.price as DECIMAL(10,2))';
        $netAmount = 'b.quantity*ROUND(CAST(b.price as DECIMAL(10,2))/(100+t.tax)*100,2)';

        return $builder
            ->select(
                'MIN(d.instock>=b.quantity) as instock',
                'MIN(d.instock>=(b.quantity+d.stockmin)) as stockmin',
                'MIN(a.laststock) as laststock',
                'SUM(d.weight*b.quantity) as weight',
                'SUM(IF(a.id,b.quantity,0)) as count_article',
                'MAX(b.shippingfree) as shippingfree',
                'SUM(IF(b.modus=0,' . $amount . '/b.currencyFactor,0)) as amount',
                'SUM(IF(b.modus=0,' . $netAmount . '/b.currencyFactor,0)) as amount_net',
                'SUM(CAST(b.price as DECIMAL(10,2))*b.quantity) as amount_display',
                'MAX(d.length) as `length`',
                'MAX(d.height) as height',
                'MAX(d.width) as width',
                'u.id as userID',
            )
            ->from($basket, 'b')
            ->leftJoin('b', 's_articles', 'a', 'b.articleID = a.id AND b.modus = 0 AND b.esdarticle = 0')
            ->leftJoin('a', 's_articles_details', 'd', '(d.ordernumber = b.ordernumber) AND d.articleID = a.id')
            ->leftJoin('d', 's_articles_attributes', 'at', 'at.articledetailsID = d.id')
            ->leftJoin('a', 's_core_tax', 't', 't.id = a.taxID')
            ->leftJoin('b', 's_user', 'u', 'u.id = :userId AND u.active = 1')
            ->leftJoin('u', 's_user_addresses', 'ub', 'ub.user_id = u.id AND ub.id = :billingAddressId')
            ->leftJoin('u', 's_user_addresses', 'us', 'us.user_id = u.id AND us.id = :shippingAddressId')
            ->where('b.sessionID = :sessionId')
            ->groupBy('b.sessionID');
    }

    /**
     * @param callable(Connection): Result $trial
     *
     * @return Result
     */
    private function guarded(string $sql, callable $trial): array
    {
        $problem = SqlGuard::check($sql);
        if ($problem !== null) {
            return ['problem' => $problem, 'samples' => [], 'exportProblem' => null];
        }
        $connection = $this->connect();
        try {
            return $trial($connection);
        } catch (Throwable $exception) {
            return ['problem' => self::problem($exception) ?? throw $exception, 'samples' => [], 'exportProblem' => null];
        } finally {
            $connection->close();
        }
    }

    /**
     * Whether the condition lets a basket through. It stands where the shop puts it, in the WHERE of the query.
     *
     * @param array<string, string|null>                                         $basket
     * @param array{id: int, billingAddressId: int, shippingAddressId: int}|null $customer
     */
    private function applies(Connection $connection, string $sql, ?int $id, array $basket, ?array $customer): bool
    {
        $columns = [];
        foreach ($basket as $name => $value) {
            $columns[] = $connection->quote((string) $value) . ' as ' . $connection->quoteSingleIdentifier($name);
        }

        return self::inTime(static fn (): mixed => $connection->fetchOne(
            'SELECT 1
             FROM (SELECT ' . implode(', ', $columns) . ') b
             LEFT JOIN s_premium_dispatch d ON d.id = :probedDispatch
             LEFT JOIN s_premium_dispatch_countries dc ON d.id = dc.dispatchID AND dc.countryID = b.countryID
             LEFT JOIN s_premium_dispatch_paymentmeans dp ON d.id = dp.dispatchID AND dp.paymentID = b.paymentID
             LEFT JOIN s_premium_holidays h ON h.date = CURDATE()
             LEFT JOIN s_premium_dispatch_holidays dh ON d.id = dh.dispatchID AND h.id = dh.holidayID
             LEFT JOIN (SELECT dispatchID FROM s_premium_dispatch_categories WHERE 1 = 0) dk ON dk.dispatchID = d.id
             LEFT JOIN s_user u ON u.id = :userId AND u.active = 1
             LEFT JOIN s_user_addresses ub ON ub.user_id = u.id AND ub.id = :billingAddressId
             LEFT JOIN s_user_addresses us ON us.user_id = u.id AND us.id = :shippingAddressId
             WHERE (' . $sql . ')
             LIMIT 1',
            ['probedDispatch' => $id ?? 0] + self::parameters($customer)
        )) !== false;
    }

    /**
     * Values of the made-up basket as the shop calculates them.
     *
     * @param array{id: int, billingAddressId: int, shippingAddressId: int}|null $customer
     *
     * @return array<string, string|null>
     */
    private function basket(Connection $connection, ?array $customer, ?string $calculation, bool $export = false): array
    {
        $table = '(' . $this->basketRow($connection, $customer, $export) . ')';
        $additional = (string) $this->config->get('sPREMIUMSHIPPIUNGASKETSELECT');
        $builder = self::basketQuery($connection->createQueryBuilder(), $table)->setParameters(self::parameters($customer) + ['sessionId' => self::SESSION]);
        if ($additional !== '') {
            $builder->addSelect($additional);
        }
        try {
            $this->events->notify('Shopware_Modules_Admin_GetDispatchBasket_QueryBuilder', [
                'queryBuilder' => $builder,
                'amount' => 'b.quantity*CAST(b.price as DECIMAL(10,2))',
                'amount_net' => 'b.quantity*ROUND(CAST(b.price as DECIMAL(10,2))/(100+t.tax)*100,2)',
            ]);
            $row = (clone $builder)->executeQuery()->fetchAssociative();
        } catch (Throwable) {
            // Columns of a plugin that only work in the checkout; its own columns are unknown to the trial then
            $builder = self::basketQuery($connection->createQueryBuilder(), $table)->setParameters(self::parameters($customer) + ['sessionId' => self::SESSION]);
            $row = null;
        }
        if ($calculation !== null) {
            $row = self::inTime(static fn (): array|false => $builder->addSelect('(' . $calculation . ') as calculation_value_0')->executeQuery()->fetchAssociative());
        }
        $row ??= $builder->executeQuery()->fetchAssociative();

        return array_map(static fn (mixed $value): ?string => $value !== null ? (string) $value : null, $row !== false ? $row : []);
    }

    /**
     * One row with the columns of s_order_basket, without writing to it. COALESCE keeps type and collation of the column.
     *
     * @param array{id: int, billingAddressId: int, shippingAddressId: int}|null $customer
     */
    private function basketRow(Connection $connection, ?array $customer, bool $export): string
    {
        $article = $connection->fetchAssociative('SELECT d.articleID, d.ordernumber, a.name FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.active = 1 ORDER BY a.id LIMIT 1');
        $values = [
            'id' => '0', 'sessionID' => self::SESSION, 'userID' => (string) ($customer['id'] ?? 0), 'articlename' => (string) ($article['name'] ?? ''),
            'articleID' => (string) ($article['articleID'] ?? 0), 'ordernumber' => (string) ($article['ordernumber'] ?? ''), 'shippingfree' => '0', 'quantity' => '1',
            'price' => '49.9', 'netprice' => '41.932773109244', 'tax_rate' => '19', 'modus' => '0', 'esdarticle' => '0', 'partnerID' => '', 'lastviewport' => '',
            'useragent' => '', 'config' => '', 'currencyFactor' => '1', 'datum' => '2026-01-01 12:00:00',
        ];
        $columns = [];
        foreach ($connection->fetchAllAssociative('SHOW COLUMNS FROM s_order_basket') as $column) {
            $name = (string) $column['Field'];
            if ($export && !\in_array($name, ['sessionID', 'articleID', 'ordernumber', 'shippingfree', 'quantity', 'price', 'netprice', 'modus', 'esdarticle', 'config', 'currencyFactor'], true)) {
                continue;
            }
            $quoted = $connection->quoteSingleIdentifier($name);
            $columns[] = isset($values[$name]) ? 'COALESCE(probe_basket.' . $quoted . ', ' . $connection->quote($values[$name]) . ') as ' . $quoted : 'probe_basket.' . $quoted;
        }
        if ($export) {
            array_push($columns, ...array_map(static fn (int $number): string => "'' as ob_attr" . $number, range(1, 6)));
        }

        return 'SELECT ' . implode(', ', $columns) . ' FROM (SELECT 1 as probe_row) probe_start LEFT JOIN s_order_basket probe_basket ON 1 = 0';
    }

    /**
     * A guest and, if there is one, a customer with addresses.
     *
     * @return non-empty-list<array{id: int, billingAddressId: int, shippingAddressId: int}|null>
     */
    private function customers(Connection $connection): array
    {
        $row = $connection->fetchAssociative('SELECT id, default_billing_address_id AS billing, default_shipping_address_id AS shipping FROM s_user WHERE active = 1 AND default_billing_address_id > 0 AND default_shipping_address_id > 0 ORDER BY id LIMIT 1');

        return $row !== false ? [null, ['id' => (int) $row['id'], 'billingAddressId' => (int) $row['billing'], 'shippingAddressId' => (int) $row['shipping']]] : [null];
    }

    /**
     * @param array{id: int, billingAddressId: int, shippingAddressId: int}|null $customer
     *
     * @return array{userId: int, billingAddressId: int, shippingAddressId: int}
     */
    private static function parameters(?array $customer): array
    {
        return ['userId' => $customer['id'] ?? 0, 'billingAddressId' => $customer['billingAddressId'] ?? 0, 'shippingAddressId' => $customer['shippingAddressId'] ?? 0];
    }

    private function connect(): Connection
    {
        // Never a shared connection: its limits would stay for the next request
        $pdo = Db::createPDO(['pdoOptions' => [PDO::ATTR_PERSISTENT => false] + (\is_array($this->dbConfig['pdoOptions'] ?? null) ? $this->dbConfig['pdoOptions'] : [])] + $this->dbConfig);
        $mariaDb = str_contains(strtolower((string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION)), 'mariadb');
        $pdo->exec($mariaDb ? 'SET SESSION max_statement_time = ' . self::TIME_LIMIT : 'SET SESSION max_execution_time = ' . self::TIME_LIMIT * 1000);
        $pdo->exec('SET SESSION lock_wait_timeout = 1');
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $pdo->exec('START TRANSACTION READ ONLY');
        $connection = Db::createDbalConnection($this->dbConfig, new Configuration(), new EventManager(), $pdo);
        \assert($connection instanceof Connection);

        return $connection;
    }

    /**
     * MySQL does not always report the time limit: a subquery cut off early can count as an empty result.
     *
     * @template T
     *
     * @param callable(): T $query
     *
     * @return T
     */
    private static function inTime(callable $query): mixed
    {
        $start = hrtime(true);
        $result = $query();
        if (hrtime(true) - $start >= self::TIME_LIMIT * 1_000_000_000) {
            $timeout = new PDOException('Time limit reached');
            $timeout->errorInfo = ['HY000', 3024, 'Time limit reached'];
            throw $timeout;
        }

        return $result;
    }

    /**
     * @param callable(): mixed $work
     *
     * @return Problem|null
     */
    private static function attempt(callable $work): ?array
    {
        try {
            $work();

            return null;
        } catch (Throwable $exception) {
            return self::problem($exception) ?? throw $exception;
        }
    }

    /**
     * Code instead of the message of the database, which names tables and parts of the query.
     *
     * @return Problem|null null if it is no error of the database
     */
    private static function problem(Throwable $exception): ?array
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException) {
                $number = (int) ($cause->errorInfo[1] ?? 0);
                $term = null;
                if (\in_array($number, self::NAMED, true) && preg_match('/(?:[\'"`]|^FUNCTION )([^\'"`\s]{1,100})(?:[\'"`]| does not exist)/', (string) ($cause->errorInfo[2] ?? ''), $match) === 1) {
                    // "database.table" and "database.function"
                    $term = \in_array($number, [1146, 1305, 1630], true) ? substr((string) strrchr('.' . $match[1], '.'), 1) : $match[1];
                }

                return ['code' => self::ERRORS[$number] ?? 'other', 'term' => $term];
            }
        }

        return null;
    }
}
