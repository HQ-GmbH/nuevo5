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

use Closure;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Schema asset filter of the core connection: SchemaTool::updateSchema() only compares the tables of the given classes.
 *
 * Doctrine ORM 2 had a second parameter ($saveMode = true) that kept all other tables; plugins create their tables with
 * updateSchema($classes, true). Doctrine ORM 3 dropped the parameter and PHP ignores the extra argument, so the call
 * would drop every table that does not belong to the given classes, i.e. the whole shop. SchemaTool allows the tables
 * of the given classes itself and asks this filter for all others; the answer is "no" for SchemaTool only. Everyone
 * else (listTableNames(), tablesExist(), introspectSchema()) still sees all tables.
 */
final class SchemaToolTableFilter
{
    private readonly Closure $inner;

    /**
     * @param callable(mixed): bool $inner filter that decides for all other callers
     */
    public function __construct(callable $inner)
    {
        $this->inner = $inner(...);
    }

    public function __invoke(mixed $asset): bool
    {
        // Frame 0 is this call, frame 1 the function that made it (the filter closure of SchemaTool)
        $caller = debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['class'] ?? null;
        if ($caller === SchemaTool::class) {
            return false;
        }

        return ($this->inner)($asset);
    }
}
