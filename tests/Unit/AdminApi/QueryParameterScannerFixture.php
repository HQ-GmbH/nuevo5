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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Listing\ListQuery;
use Symfony\Component\HttpFoundation\Request;

/**
 * Ways of reading the query, for QueryParameterDeclarationTest::testScannerFindsEveryWayOfReading().
 */
final class QueryParameterScannerFixture
{
    public function __construct(private readonly ListDefinition $definition)
    {
    }

    /**
     * @return list<mixed>
     */
    public function direct(Request $request): array
    {
        $query = $request->query;

        return [$request->query->get('a'), $request->query->getBoolean('b'), $request->query->all()['c'] ?? null, $query->get('d')];
    }

    /**
     * @return list<mixed>
     */
    public function helpers(Request $request): array
    {
        return [self::number($request, 'e'), $this->forward($request, 'f'), $this->definition->parse($request), self::entry($request, 'h')];
    }

    public function factory(Request $request): ListQuery
    {
        $definition = self::definition();

        return $definition->parse($request);
    }

    public function everything(Request $request): int
    {
        return \count($request->query->all());
    }

    public function chained(Request $request): ListQuery
    {
        return self::definition()->parse($request);
    }

    public function computed(Request $request): mixed
    {
        $name = 'g';

        return $request->query->get($name);
    }

    private function forward(Request $request, string $name): int
    {
        return self::number($request, $name);
    }

    private static function number(Request $request, string $name): int
    {
        return (int) $request->query->get($name);
    }

    private static function entry(Request $request, string $name): mixed
    {
        return $request->query->all()[$name] ?? null;
    }

    private static function definition(): ListDefinition
    {
        return new ListDefinition([new ListColumn('id', 'id', ListColumn::TYPE_INTEGER, sortable: true)], 'id', 'id');
    }
}
