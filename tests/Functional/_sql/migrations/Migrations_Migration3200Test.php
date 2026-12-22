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

use Nuevo5\AdminApi\ListExport\ListExportStore;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3200Test extends TestCase
{
    use ContainerTrait;

    public function testTableOfTheListExports(): void
    {
        $columns = array_map('strval', $this->getContainer()->get('dbal_connection')->fetchFirstColumn(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [ListExportStore::TABLE]
        ));

        static::assertSame([], array_values(array_diff(
            ['id', 'user_id', 'token_id', 'user_name', 'list_path', 'list_query', 'fields', 'options', 'format', 'personal_data', 'status', 'background', 'background_error', 'total', 'done', 'file_size', 'next_cursor', 'created_at', 'finished_at'],
            $columns
        )));
    }
}
