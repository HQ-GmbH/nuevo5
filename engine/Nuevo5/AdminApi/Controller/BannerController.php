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
use Nuevo5\AdminApi\Banner\BannerDetails;
use Nuevo5\AdminApi\Banner\BannerWriter;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Report\DayRange;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Banners of categories: list, master data, deleting, views and clicks (docs/backend/banners-partners.md). Privileges
 * of the resource "banner" as in the Ext JS backend.
 */
final class BannerController
{
    public const MAX_DELETE = 100;

    public const MAX_DAYS = 366;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly BannerDetails $details,
        private readonly BannerWriter $writer,
        private readonly MediaLibrary $media,
        private readonly EntityTypeRegistry $entities,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'b.id', ListColumn::TYPE_INTEGER),
            new ListColumn('description', 'b.description', searchable: true),
            new ListColumn('categoryId', 'b.categoryID', ListColumn::TYPE_INTEGER),
            new ListColumn('category', 'c.description', searchable: true),
            new ListColumn('status', BannerDetails::status(), operators: ['eq', 'in']),
            new ListColumn('link', 'b.link', searchable: true),
            new ListColumn('validFrom', 'b.valid_from', ListColumn::TYPE_DATETIME),
            new ListColumn('validTo', 'b.valid_to', ListColumn::TYPE_DATETIME),
            new ListColumn('views', self::sum('views'), ListColumn::TYPE_INTEGER, slowSort: true),
            new ListColumn('clicks', self::sum('clicks'), ListColumn::TYPE_INTEGER, slowSort: true),
        ], '-id', 'b.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/banners/schema', methods: ['GET'], name: 'banners.schema', acl: 'banner:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/banners', methods: ['GET'], name: 'banners.list', acl: 'banner:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('banner', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('b.*', BannerDetails::status() . ' AS status', self::sum('views') . ' AS views', self::sum('clicks') . ' AS clicks')
            ->from('s_emarketing_banners', 'b')
            ->leftJoin('b', 's_categories', 'c', 'c.id = b.categoryID');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        $media = $this->media->byPaths(array_values(array_filter(array_map(static fn (array $row): string => (string) $row['img'], $rows), static fn (string $path): bool => $path !== '')));
        $categories = [];
        foreach ($this->entities->get('category')?->resolve(array_values(array_unique(array_map(static fn (array $row): int => (int) $row['categoryID'], $rows))), 'id') ?? [] as $item) {
            $categories[$item->id] = $item;
        }
        $data = [];
        foreach ($rows as $row) {
            $fields = BannerDetails::fields($row);
            $medium = $fields['image'] !== null ? $media[$fields['image']] ?? null : null;
            $category = $categories[(int) $row['categoryID']] ?? null;
            $data[] = [
                'id' => (int) $row['id'],
                'description' => (string) $fields['description'],
                'image' => $medium !== null ? ['type' => $medium['type'], 'path' => $medium['path'], 'previewPath' => $medium['previewPath']] : null,
                'categoryId' => $fields['categoryId'],
                // Null if the category was deleted
                'category' => $category?->label,
                'categoryPath' => $category?->description,
                'status' => (string) $row['status'],
                'link' => $fields['link'],
                'validFrom' => $fields['validFrom'],
                'validTo' => $fields['validTo'],
                'views' => (int) $row['views'],
                'clicks' => (int) $row['clicks'],
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/banners/{id}', methods: ['GET'], name: 'banners.detail', acl: 'banner:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->details->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Views and clicks per day, days without any included; the last 30 days without "from" and "to".
     *
     * @return array{from: string, to: string, views: int, clicks: int, days: list<array{day: string, views: int, clicks: int}>}
     */
    #[AdminRoute(path: '/banners/{id}/statistic', methods: ['GET'], name: 'banners.statistic', acl: 'banner:read', requirements: self::ID, query: ['from', 'to'])]
    public function statistic(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT 1 FROM s_emarketing_banners WHERE id = ?', [$id]) === false) {
            throw ProblemException::notFound('Unknown banner.');
        }
        $range = DayRange::fromRequest($request, '-29 days', self::MAX_DAYS);
        $counts = $this->connection->fetchAllAssociativeIndexed(
            'SELECT display_date, SUM(views) AS views, SUM(clicks) AS clicks FROM s_emarketing_banners_statistics
             WHERE bannerID = ? AND display_date >= ? AND display_date < ? GROUP BY display_date',
            [$id, $range->from->format('Y-m-d'), $range->until()]
        );
        $days = [];
        foreach ($range->steps('day') as $day) {
            $key = $day->format('Y-m-d');
            $days[] = ['day' => $key, 'views' => (int) ($counts[$key]['views'] ?? 0), 'clicks' => (int) ($counts[$key]['clicks'] ?? 0)];
        }

        return [
            'from' => $range->from->format('Y-m-d'),
            'to' => $range->to->format('Y-m-d'),
            'views' => array_sum(array_column($days, 'views')),
            'clicks' => array_sum(array_column($days, 'clicks')),
            'days' => $days,
        ];
    }

    #[AdminRoute(path: '/banners', methods: ['POST'], name: 'banners.create', acl: 'banner:create')]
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
    #[AdminRoute(path: '/banners/{id}', methods: ['PUT'], name: 'banners.update', acl: 'banner:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->save($id, JsonBody::decode($request), $context);

        return $this->details->load($id, $context);
    }

    #[AdminRoute(path: '/banners/{id}', methods: ['DELETE'], name: 'banners.delete', acl: 'banner:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if ($this->writer->delete([(int) $request->attributes->get('id')])['deleted'] === []) {
            throw ProblemException::notFound('Unknown banner.');
        }

        return ResponseFactory::noContent();
    }

    /**
     * @return array{deleted: list<int>, notFound: list<int>}
     */
    #[AdminRoute(path: '/banners/delete', methods: ['POST'], name: 'banners.delete_many', acl: 'banner:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        return $this->writer->delete(JsonBody::ids(JsonBody::decode($request), self::MAX_DELETE));
    }

    /**
     * @param 'views'|'clicks' $column
     */
    private static function sum(string $column): string
    {
        return '(SELECT COALESCE(SUM(bs.' . $column . '), 0) FROM s_emarketing_banners_statistics bs WHERE bs.bannerID = b.id)';
    }
}
