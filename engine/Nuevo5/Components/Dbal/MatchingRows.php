<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

use Doctrine\DBAL\Connection;

/**
 * For conditions with a text from a request: the rows are found with SELECT and deleted by their id, because the database
 * refuses a DELETE that compares a column with an emoji, see {@see WideText}.
 */
final class MatchingRows
{
    /**
     * @param array<mixed> $parameters
     *
     * @return int number of deleted rows
     */
    public static function delete(Connection $connection, string $table, string $condition, array $parameters): int
    {
        $ids = $connection->fetchFirstColumn('SELECT id FROM ' . $table . ' WHERE ' . $condition, $parameters);

        return $ids === [] ? 0 : (int) $connection->executeStatement('DELETE FROM ' . $table . ' WHERE id IN (' . implode(', ', array_map(intval(...), $ids)) . ')');
    }
}
