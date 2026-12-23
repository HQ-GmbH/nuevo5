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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Partner\PartnerDetails;
use Nuevo5\AdminApi\Partner\PartnerWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Partner programme: list and master data (docs/backend/banners-partners.md). Privileges of the resource "partner" as
 * in the Ext JS backend. Orders and commission of a partner: {@see PartnerStatisticController}.
 */
final class PartnerController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly PartnerDetails $details,
        private readonly PartnerWriter $writer,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'p.id', ListColumn::TYPE_INTEGER),
            new ListColumn('company', 'p.company', searchable: true),
            new ListColumn('trackingCode', 'p.idcode', searchable: true),
            new ListColumn('active', '(p.active = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('date', 'p.datum', ListColumn::TYPE_DATE),
            new ListColumn('percent', 'p.percent', ListColumn::TYPE_DECIMAL),
            new ListColumn('contact', 'p.contact', searchable: true),
            new ListColumn('email', 'p.email'),
            new ListColumn('monthTurnover', self::turnover('Y-m-01'), ListColumn::TYPE_DECIMAL, filterable: false, slowSort: true),
            new ListColumn('yearTurnover', self::turnover('Y-01-01'), ListColumn::TYPE_DECIMAL, filterable: false, slowSort: true),
        ], 'company', 'p.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/partners/schema', methods: ['GET'], name: 'partners.schema', acl: 'partner:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/partners', methods: ['GET'], name: 'partners.list', acl: 'partner:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('partner', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('p.*', self::turnover('Y-m-01') . ' AS month_turnover', self::turnover('Y-01-01') . ' AS year_turnover', PartnerDetails::CURRENCY . ' AS currency')
            ->from('s_emarketing_partner', 'p');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = [];
        foreach ($rows as $row) {
            $fields = PartnerDetails::fields($row);
            $data[] = [
                'id' => (int) $row['id'],
                'company' => $fields['company'],
                'trackingCode' => $fields['trackingCode'],
                'active' => $fields['active'],
                'date' => \is_string($row['datum']) && !str_starts_with($row['datum'], '0000') ? $row['datum'] : null,
                'percent' => $fields['percent'],
                'contact' => $fields['contact'],
                'email' => $fields['email'],
                'monthTurnover' => round((float) $row['month_turnover'], 2),
                'yearTurnover' => round((float) $row['year_turnover'], 2),
                'currency' => $row['currency'] !== null ? (string) $row['currency'] : null,
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/partners/{id}', methods: ['GET'], name: 'partners.detail', acl: 'partner:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->details->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/partners', methods: ['POST'], name: 'partners.create', acl: 'partner:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->writer->save(null, JsonBody::decode($request), $context);

        return ResponseFactory::json($this->details->load($id, $context), Response::HTTP_CREATED);
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read; 409 if someone else saved in the meantime,
     * unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/partners/{id}', methods: ['PUT'], name: 'partners.update', acl: 'partner:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->save($id, JsonBody::decode($request), $context);

        return $this->details->load($id, $context);
    }

    /**
     * 409 with the usages if there are orders or customers of the partner, unless "force" is set.
     */
    #[AdminRoute(path: '/partners/{id}', methods: ['DELETE'], name: 'partners.delete', acl: 'partner:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->writer->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context);

        return ResponseFactory::noContent();
    }

    /**
     * Net turnover since the beginning of the month or year.
     *
     * @param 'Y-m-01'|'Y-01-01' $since
     */
    private static function turnover(string $since): string
    {
        return '(SELECT COALESCE(SUM(' . PartnerDetails::NET_AMOUNT . "), 0) FROM s_order o WHERE o.partnerID = p.idcode AND p.idcode <> '' AND " . PartnerDetails::COUNTED
            . " AND o.ordertime >= '" . (new DateTimeImmutable())->format($since) . "')";
    }
}
