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

use PDOStatement;
use Zend_Db_Statement_Pdo;

/**
 * Statement of Shopware()->Db() that may compare any column with an emoji, see {@see WideText}. Applies to the values
 * given to execute(), as all methods of the adapter do, and to texts in the SQL; values bound one by one stay as they are.
 */
final class ZendStatement extends Zend_Db_Statement_Pdo
{
    private ?PDOStatement $prepared = null;

    /**
     * @param array<mixed>|null $params
     */
    public function _execute(?array $params = null)
    {
        $this->prepared ??= $this->_stmt;
        $original = (string) $this->prepared?->queryString;

        return WideText::run($original, $params ?? [], function (string $sql) use ($params, $original): bool {
            if ($sql === $original) {
                $this->_stmt = $this->prepared;
            } else {
                $this->_prepare($sql);
            }

            return parent::_execute($params);
        });
    }
}
