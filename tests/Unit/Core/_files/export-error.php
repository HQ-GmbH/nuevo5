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

use Psr\Log\AbstractLogger;
use Shopware\Components\DependencyInjection\Container;

/*
 * A feed whose query fails ends PHP; ExportErrorTest reads the answer and, on the error output, the log.
 */
require __DIR__ . '/../../../../autoload.php';

$logger = new class() extends AbstractLogger {
    /**
     * @param array<string, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        fwrite(\STDERR, $level . ': ' . $message . ' (feed ' . $context['feedId'] . ')');
    }
};
$container = new class($logger) extends Container {
    public function __construct(private readonly AbstractLogger $logger)
    {
        parent::__construct();
    }

    public function get(string $name, int $invalidBehavior = self::EXCEPTION_ON_INVALID_REFERENCE): ?object
    {
        return $name === 'corelogger' ? $this->logger : parent::get($name, $invalidBehavior);
    }
};
new Shopware($container);

$database = new class() extends Enlight_Components_Db_Adapter_Pdo_Mysql {
    public function __construct()
    {
    }

    /**
     * @return array<string, string>
     */
    public function fetchPairs($sql, $bind = [])
    {
        return [];
    }

    public function fetchRow($sql, $bind = [], $fetchMode = null)
    {
        throw new RuntimeException('marker of the database');
    }
};
$export = (new ReflectionClass(sExport::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($export, 'db'))->setValue($export, $database);
$export->sFeedID = 7;
$export->sCurrency = ['factor' => 1];
$export->sGetDispatchBasket(['articleID' => 1, 'ordernumber' => 'n5', 'shippingfree' => 0, 'price' => 1, 'netprice' => 1, 'esd' => 0]);
echo 'not reached';
