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

namespace Nuevo5\AdminApi\Category;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Dbal\ShopLock;

/**
 * Only one process changes the category tree at a time: two moves could form a circle, and a run in the background
 * would write the paths and articles of the place a category had before.
 */
class CategoryLock
{
    public const NAME = 'nuevo5_category_tree';

    /**
     * How long a request and the background worker wait
     */
    public const SECONDS = 10;

    public const WORKER_SECONDS = 2;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Answers 409 (code "busy") if somebody else still changes the tree after the given seconds.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work, int $seconds = self::SECONDS): mixed
    {
        if (!ShopLock::acquire($this->connection, self::NAME, $seconds)) {
            throw new ProblemException(409, 'Conflict', 'Somebody else changes the category tree at the moment.', extensions: ['code' => 'busy']);
        }
        try {
            return $work();
        } finally {
            ShopLock::release($this->connection, self::NAME);
        }
    }
}
