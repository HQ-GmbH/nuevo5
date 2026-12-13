<?php

declare(strict_types=1);

/*
 * Based on doctrine/dbal 3.10.7 (src/FetchMode.php), Copyright (c) Doctrine Project,
 * MIT license (see engine/Library/Doctrine/LICENSE).
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors) since 2026-12-13:
 * moved to the nuevo5 namespace; Doctrine DBAL 4 removed the class, nuevo5 provides the old name
 * Doctrine\DBAL\FetchMode as an alias for the bridges Result::fetch() and fetchAll()
 * (see docs/handbuch/STICHPUNKTE.md).
 * The modifications are licensed under the MIT license as well.
 */

namespace Nuevo5\Doctrine\Dbal;

/**
 * Legacy class for fetch modes of Result::fetch() and fetchAll(); the values are those of \PDO::FETCH_*.
 *
 * @deprecated use the dedicated fetch*() methods of Doctrine\DBAL\Result instead
 */
final class FetchMode
{
    /**
     * Specifies that the fetch method shall return each row as an array indexed by column name.
     */
    public const ASSOCIATIVE = 2;

    /**
     * Specifies that the fetch method shall return each row as an array indexed by column number.
     */
    public const NUMERIC = 3;

    /**
     * Specifies that the fetch method shall return only a single requested column.
     */
    public const COLUMN = 7;

    private function __construct()
    {
    }
}
