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

namespace Shopware\Tests\Functional\_sql\migrations;

use Nuevo5\AdminApi\Order\OrderBatchRuns;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3197Test extends TestCase
{
    use ContainerTrait;

    public function testTablesOfTheBatchRuns(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $columns = $connection->fetchFirstColumn('SHOW COLUMNS FROM ' . OrderBatchRuns::RUNS);
        foreach (['status', 'operations', 'worker_user_id', 'worker_token_id', 'background', 'background_error'] as $column) {
            static::assertContains($column, $columns);
        }
        $columns = $connection->fetchFirstColumn('SHOW COLUMNS FROM ' . OrderBatchRuns::ITEMS);
        foreach (['state', 'step', 'attempts', 'status_before', 'document_before', 'mail_state'] as $column) {
            static::assertContains($column, $columns);
        }
    }
}
