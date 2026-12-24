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

namespace Shopware\Components\DependencyInjection\Bridge;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Enlight_Components_Db_Adapter_Pdo_Mysql;
use InvalidArgumentException;
use Nuevo5\Components\Dbal\Connection as NuevoConnection;
use Nuevo5\Components\Dbal\SchemaToolTableFilter;
use Nuevo5\Components\Dbal\SharedPdoMySqlDriver;
use Nuevo5\PluginSdk\Internal\ChangeCollector;
use PDO;
use PDOException;
use RuntimeException;
use Zend_Db_Table_Abstract;

class Db
{
    /**
     * @param array<string, mixed> $dbConfig
     *
     * @return PDO
     */
    public static function createPDO(array $dbConfig)
    {
        if (isset($dbConfig['factory']) && class_exists($dbConfig['factory'])) {
            $factory = $dbConfig['factory'];

            return $factory::createPDO($dbConfig);
        }

        $password = $dbConfig['password'] ?? '';
        $connectionString = self::buildConnectionString($dbConfig);

        try {
            $conn = new PDO(
                'mysql:' . $connectionString,
                $dbConfig['username'],
                $password,
                $dbConfig['pdoOptions'] ?? null
            );

            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $conn->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);

            // Reset sql_mode "STRICT_TRANS_TABLES" that will be default in MySQL 5.6
            $conn->exec('SET @@session.sql_mode = ""');

            if (isset($dbConfig['timezone'])) {
                $conn->exec(sprintf('SET @@session.time_zone = %s;', $conn->quote($dbConfig['timezone'])));
            }

            foreach (($dbConfig['session'] ?? []) as $sessionKey => $sessionValue) {
                if (\is_int($sessionValue)) {
                    $conn->exec(sprintf('SET @@session.`%s` = %d;', $sessionKey, $sessionValue));
                } elseif (\is_float($sessionValue)) {
                    $conn->exec(sprintf('SET @@session.`%s` = %f;', $sessionKey, $sessionValue));
                } elseif (\is_string($sessionValue)) {
                    $conn->exec(sprintf('SET @@session.`%s` = %s;', $sessionKey, $conn->quote($sessionValue)));
                } elseif ($sessionValue === null) {
                    $conn->exec(sprintf('SET @@session.`%s` = NULL;', $sessionKey));
                } else {
                    throw new InvalidArgumentException(
                        sprintf('Unexpected database session value for %s: %s', $sessionKey, serialize($sessionValue))
                    );
                }
            }
        } catch (PDOException $e) {
            $message = str_replace(
                [
                    $dbConfig['username'],
                    $dbConfig['password'],
                ],
                '******',
                $e->getMessage()
            );

            throw new RuntimeException(sprintf('Could not connect to database. Message from SQL Server: %s', $message));
        }

        return $conn;
    }

    /**
     * @param array<string, mixed> $options
     * @param PDO                  $pdo
     *
     * @return Connection
     */
    public static function createDbalConnection(
        array $options,
        Configuration $config,
        EventManager $eventManager,
        $pdo,
        ?ChangeCollector $changes = null
    ) {
        // DBAL 3 no longer accepts a user-provided PDO instance; SharedPdoMySqlDriver wraps the shared connection.
        $options[SharedPdoMySqlDriver::PARAM_PDO] = $pdo;

        $options['driver'] = $options['adapter'];
        $options['driverClass'] = $options['driverClass'] ?? SharedPdoMySqlDriver::class;
        $options['wrapperClass'] = $options['wrapperClass'] ?? NuevoConnection::class;
        $options['user'] = $options['username'];

        unset($options['username'], $options['adapter']);

        // Doctrine DBAL 4 only reads "collation" of the table options; Shopware and existing config.php files use "collate"
        if (isset($options['defaultTableOptions']['collate'])) {
            $options['defaultTableOptions']['collation'] ??= $options['defaultTableOptions']['collate'];
            unset($options['defaultTableOptions']['collate']);
        }
        // A config.php that only changes the character set keeps the collation of the default configuration, which would
        // not fit; without it, the database uses the default collation of the character set
        if (isset($options['defaultTableOptions']['charset'], $options['defaultTableOptions']['collation'])
            && self::characterSet($options['defaultTableOptions']['collation']) !== self::characterSet($options['defaultTableOptions']['charset'])) {
            unset($options['defaultTableOptions']['collation']);
        }

        // SchemaTool::updateSchema() of a plugin must not drop the tables of the shop
        $config->setSchemaAssetsFilter(new SchemaToolTableFilter($config->getSchemaAssetsFilter()));

        // Doctrine DBAL 4 no longer has an event manager; the argument stays for compatibility (used by the ORM only)
        $connection = DriverManager::getConnection($options, $config);
        if ($changes !== null && $changes->mayBeActive() && $connection instanceof NuevoConnection) {
            $connection->observeTransactions($changes);
            $changes->observe();
        }

        return $connection;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return Enlight_Components_Db_Adapter_Pdo_Mysql
     */
    public static function createEnlightDbAdapter(Connection $connection, array $options)
    {
        $options = ['dbname' => $options['dbname'], 'username' => null, 'password' => null];

        $db = Enlight_Components_Db_Adapter_Pdo_Mysql::createFromDbalConnectionAndConfig($connection, $options);

        Zend_Db_Table_Abstract::setDefaultAdapter($db);

        return $db;
    }

    /**
     * Character set of a collation ("utf8mb4_unicode_ci") or a character set; "utf8" is the old name of "utf8mb3".
     */
    private static function characterSet(string $name): string
    {
        $characterSet = strtolower(explode('_', $name, 2)[0]);

        return $characterSet === 'utf8' ? 'utf8mb3' : $characterSet;
    }

    /**
     * @param array<string, mixed> $dbConfig
     */
    private static function buildConnectionString(array $dbConfig): string
    {
        if (!isset($dbConfig['host']) || empty($dbConfig['host'])) {
            $dbConfig['host'] = 'localhost';
        }

        $connectionSettings = [
            'host=' . $dbConfig['host'],
        ];

        if (!empty($dbConfig['socket'])) {
            $connectionSettings[] = 'unix_socket=' . $dbConfig['socket'];
        }

        if (!empty($dbConfig['port'])) {
            $connectionSettings[] = 'port=' . $dbConfig['port'];
        }

        if (!empty($dbConfig['charset'])) {
            $connectionSettings[] = 'charset=' . $dbConfig['charset'];
        }

        if (!empty($dbConfig['dbname'])) {
            $connectionSettings[] = 'dbname=' . $dbConfig['dbname'];
        }

        return implode(';', $connectionSettings);
    }
}
