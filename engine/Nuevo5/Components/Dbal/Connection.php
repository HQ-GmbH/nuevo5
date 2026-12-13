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

use Doctrine\DBAL\Cache\QueryCacheProfile;
use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\DBAL\Result;
use Doctrine\Deprecations\Deprecation;

/**
 * Connection class of the core (service "dbal_connection", class Doctrine\DBAL\Connection).
 *
 * Bridge for plugins: up to DBAL 2, named parameters could be passed with a leading colon, e.g.
 * ['id' => 1] or [':id' => 1] for "WHERE id = :id", also via QueryBuilder::setParameter('id', 1). DBAL 3 only accepts
 * names without the colon and fails with "Named parameter "id" does not have a bound value". This class removes the
 * leading colon from parameter and type names before the query is executed, so that such calls keep working. The core
 * itself passes names without a colon; with enabled Doctrine deprecations (doctrine/deprecations), every call that
 * still relies on the bridge is reported.
 */
class Connection extends DbalConnection
{
    /**
     * {@inheritDoc}
     */
    public function executeQuery(
        string $sql,
        array $params = [],
        $types = [],
        ?QueryCacheProfile $qcp = null
    ): Result {
        return parent::executeQuery($sql, self::normalizeNames($params), self::normalizeNames($types), $qcp);
    }

    /**
     * {@inheritDoc}
     */
    public function executeCacheQuery($sql, $params, $types, QueryCacheProfile $qcp): Result
    {
        return parent::executeCacheQuery($sql, self::normalizeNames($params), self::normalizeNames($types), $qcp);
    }

    /**
     * {@inheritDoc}
     */
    public function executeStatement($sql, array $params = [], array $types = [])
    {
        return parent::executeStatement($sql, self::normalizeNames($params), self::normalizeNames($types));
    }

    /**
     * Removes a leading colon from string keys; positional parameters stay unchanged.
     *
     * @template T
     *
     * @param array<T> $values
     *
     * @return array<T>
     */
    private static function normalizeNames(array $values): array
    {
        $normalized = null;
        foreach ($values as $key => $value) {
            if (!\is_string($key) || !str_starts_with($key, ':')) {
                continue;
            }

            $normalized ??= $values;
            unset($normalized[$key]);
            $normalized[substr($key, 1)] = $value;
        }

        if ($normalized === null) {
            return $values;
        }

        Deprecation::trigger(
            'nuevo5/nuevo5',
            'docs/handbuch/STICHPUNKTE.md',
            'Parameter names with a leading colon are not supported by Doctrine DBAL 3; nuevo5 removes the colon. Pass the names without a colon, e.g. "id" instead of ":id".'
        );

        return $normalized;
    }
}
