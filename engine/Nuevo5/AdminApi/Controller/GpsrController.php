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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Legal\GpsrCheck;
use Symfony\Component\HttpFoundation\Request;

/**
 * Overview "articles with missing manufacturer details" (GPSR, Art. 19 Regulation (EU) 2023/988; roadmap R4).
 *
 * Privilege "article" / "read". Reports only, nothing is blocked.
 */
final class GpsrController
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'a.id', ListColumn::TYPE_INTEGER),
            new ListColumn('number', 'd.ordernumber', searchable: true),
            new ListColumn('name', 'a.name', searchable: true),
            new ListColumn('manufacturerId', 's.id', ListColumn::TYPE_INTEGER),
            new ListColumn('manufacturer', 's.name', searchable: true),
            new ListColumn('noManufacturer', GpsrCheck::NO_MANUFACTURER, ListColumn::TYPE_BOOLEAN),
            new ListColumn('noAddress', GpsrCheck::NO_ADDRESS, ListColumn::TYPE_BOOLEAN),
            new ListColumn('noEmail', GpsrCheck::NO_EMAIL, ListColumn::TYPE_BOOLEAN),
            new ListColumn('noResponsiblePerson', GpsrCheck::NO_RESPONSIBLE_PERSON, ListColumn::TYPE_BOOLEAN),
        ], 'name', 'a.id');
    }

    /**
     * @return array{active: bool, articles: int, manufacturers: int}
     */
    #[AdminRoute(path: '/legal/gpsr/status', methods: ['GET'], name: 'legal.gpsr.status', acl: 'article:read')]
    public function status(Request $request, AdminApiContext $context): array
    {
        $check = new GpsrCheck($this->connection);

        return [
            'active' => $check->isActive(),
            'articles' => $check->countArticles(),
            'manufacturers' => $check->countManufacturers(),
        ];
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/legal/gpsr/articles/schema', methods: ['GET'], name: 'legal.gpsr.articles.schema', acl: 'article:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/legal/gpsr/articles', methods: ['GET'], name: 'legal.gpsr.articles.list', acl: 'article:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('fehlende-herstellerangaben', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'a.id',
                'd.ordernumber',
                'a.name',
                's.id AS supplier_id',
                's.name AS supplier_name',
                GpsrCheck::NO_MANUFACTURER . ' AS no_manufacturer',
                GpsrCheck::NO_ADDRESS . ' AS no_address',
                GpsrCheck::NO_EMAIL . ' AS no_email',
                GpsrCheck::NO_RESPONSIBLE_PERSON . ' AS no_rp'
            )
            ->from('s_articles', 'a')
            ->leftJoin('a', 's_articles_details', 'd', 'd.id = a.main_detail_id')
            ->leftJoin('a', 's_articles_supplier', 's', 's.id = a.supplierID')
            ->leftJoin('s', 's_articles_supplier_attributes', 'sa', 'sa.supplierID = s.id')
            ->where('a.active = 1')
            ->andWhere(GpsrCheck::anyMissing());
        $total = $definition->apply($builder, $query);

        $data = [];
        $rows = $builder->executeQuery()->fetchAllAssociative();
        foreach ($rows as $row) {
            $data[] = [
                'id' => (int) $row['id'],
                'number' => $row['ordernumber'] !== null ? (string) $row['ordernumber'] : null,
                'name' => (string) $row['name'],
                'manufacturerId' => $row['supplier_id'] !== null ? (int) $row['supplier_id'] : null,
                'manufacturer' => $row['supplier_name'] !== null ? (string) $row['supplier_name'] : null,
                'missing' => GpsrCheck::missing($row),
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }
}
