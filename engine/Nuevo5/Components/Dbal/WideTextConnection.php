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

use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

/**
 * Driver connection of DBAL whose statements may compare any column with an emoji, see {@see WideText}.
 */
final class WideTextConnection extends AbstractConnectionMiddleware
{
    public function prepare(string $sql): Statement
    {
        return new WideTextStatement(parent::prepare($sql), $sql, fn (string $marked): Statement => parent::prepare($marked));
    }

    public function query(string $sql): Result
    {
        return WideText::run($sql, [], fn (string $sql): Result => parent::query($sql));
    }

    public function exec(string $sql): int|string
    {
        return WideText::run($sql, [], fn (string $sql): int|string => parent::exec($sql));
    }
}
