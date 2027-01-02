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

use Doctrine\DBAL\Driver\AbstractMySQLDriver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\PDO\Connection as PdoDriverConnection;
use InvalidArgumentException;
use PDO;
use SensitiveParameter;

/**
 * MySQL driver for Doctrine DBAL that uses the PDO connection created by the kernel.
 *
 * Shopware 5 opens one PDO connection (service "db_connection", factory Shopware\Components\DependencyInjection\Bridge\Db::createPDO())
 * and shares it between Doctrine DBAL, the Doctrine ORM and Zend_Db. Up to DBAL 2 the instance was passed in the
 * connection parameter "pdo". DBAL 3 no longer accepts a user-provided PDO instance; this driver restores the shared
 * connection: it reads the PDO instance from the connection parameter "pdo" and wraps it in the PDO connection of DBAL.
 * The connection parameters, the session settings from config.php and an optional custom PDO factory therefore keep
 * working unchanged.
 */
final class SharedPdoMySqlDriver extends AbstractMySQLDriver
{
    /**
     * Connection parameter that holds the shared PDO instance.
     */
    public const PARAM_PDO = 'pdo';

    /**
     * @param array<string, mixed> $params
     */
    public function connect(
        #[SensitiveParameter]
        array $params
    ): DriverConnection {
        $pdo = $params[self::PARAM_PDO] ?? null;

        if (!$pdo instanceof PDO) {
            throw new InvalidArgumentException(sprintf('The connection parameter "%s" must contain the shared PDO instance.', self::PARAM_PDO));
        }

        return new WideTextConnection(new PdoDriverConnection($pdo)); // @phpstan-ignore method.internal (wraps the PDO connection shared with Zend_Db; DBAL offers no public way)
    }
}
