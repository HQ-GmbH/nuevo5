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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\ImageCheck\MissingImages;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Variants without a picture and pictures without a file (docs/backend/missing-images.md). Both lists only read; the
 * files are looked for by the maintenance run "image-files".
 */
final class MissingImageController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly MissingImages $images,
        private readonly MaintenanceRuns $runs,
    ) {
    }

    /**
     * Sorted by the id only: that stays fast with hundreds of thousands of variants.
     */
    public static function variantsDefinition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'd.id', ListColumn::TYPE_INTEGER),
            new ListColumn('number', 'd.ordernumber', searchable: true, slowSort: true),
            new ListColumn('article', 'a.name', searchable: true, slowSort: true),
            new ListColumn('manufacturerId', 'a.supplierID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('articleImage', MissingImages::ARTICLE_HAS_IMAGE, ListColumn::TYPE_BOOLEAN, sortable: false),
            new ListColumn('othersHaveImage', MissingImages::OTHERS_HAVE_IMAGE, ListColumn::TYPE_BOOLEAN, sortable: false),
        ], 'id', 'd.id');
    }

    public static function originalsDefinition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'i.id', ListColumn::TYPE_INTEGER),
            new ListColumn('article', 'a.name', searchable: true, slowSort: true),
            new ListColumn('number', 'd.ordernumber', searchable: true, slowSort: true),
            new ListColumn('path', 'm.path', searchable: true, slowSort: true),
            new ListColumn('active', '(a.active = 1)', ListColumn::TYPE_BOOLEAN, sortable: false),
            new ListColumn('cover', '(i.main = 1)', ListColumn::TYPE_BOOLEAN, sortable: false),
        ], 'id', 'i.id');
    }

    /**
     * When the files were looked for last, and the latest run: the same as the entry in GET /v1/maintenance-runs, but
     * readable with the privilege for articles.
     *
     * @return array{kind: string, lastUpdate: string|null, run: array<string, mixed>|null}
     */
    #[AdminRoute(path: '/missing-images/overview', methods: ['GET'], name: 'missing_images.overview', acl: 'article:read')]
    public function overview(Request $request, AdminApiContext $context): array
    {
        $run = $this->runs->latest(MaintenanceKind::IMAGES);

        return [
            'kind' => MaintenanceKind::IMAGES,
            'lastUpdate' => $this->images->searchedAt(),
            'run' => $run !== null ? $this->runs->present($run) : null,
        ];
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/missing-images/variants/schema', methods: ['GET'], name: 'missing_images.variants.schema', acl: 'article:read')]
    public function variantsSchema(Request $request, AdminApiContext $context): array
    {
        return self::variantsDefinition()->describe();
    }

    /**
     * Active variants of active articles with variants that have no picture of their own.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/missing-images/variants', methods: ['GET'], name: 'missing_images.variants', acl: 'article:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('varianten-ohne-bild', personalData: false)]
    public function variants(Request $request, AdminApiContext $context): array
    {
        $definition = self::variantsDefinition();
        $query = $definition->parse($request);
        // In the order of the variants, the database can stop after one page. Otherwise it would read and sort all of
        // them again for every page, which an export of a large shop asks for one after the other.
        $inOrder = $query->search === null && $query->sort[0]['column']->name === 'id';
        $builder = $this->connection->createQueryBuilder()
            ->select(($inOrder ? 'STRAIGHT_JOIN ' : '') . 'd.id', 'd.ordernumber', 'd.additionaltext', 'a.id AS article_id', 'a.name', 's.name AS manufacturer')
            ->from('s_articles_details', 'd')
            ->innerJoin('d', 's_articles', 'a', 'a.id = d.articleID')
            ->leftJoin('a', 's_articles_supplier', 's', 's.id = a.supplierID')
            ->where('a.active = 1 AND d.active = 1 AND a.configurator_set_id IS NOT NULL AND NOT ' . MissingImages::VARIANT_HAS_IMAGE);
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        // For the rows of the page only: before sorting, the database would ask this for every variant
        $images = $this->connection->fetchAllAssociativeIndexed(
            'SELECT d.id, ' . MissingImages::ARTICLE_HAS_IMAGE . ' AS article_image, ' . MissingImages::OTHERS_HAVE_IMAGE . ' AS others
             FROM s_articles_details d JOIN s_articles a ON a.id = d.articleID WHERE d.id IN (?)',
            [array_map(static fn (array $row): int => (int) $row['id'], $rows)],
            [ArrayParameterType::INTEGER]
        );

        return ListDefinition::result(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'articleId' => (int) $row['article_id'],
            'article' => (string) $row['name'],
            'variant' => (string) $row['additionaltext'] !== '' ? (string) $row['additionaltext'] : null,
            'number' => (string) $row['ordernumber'],
            'manufacturer' => $row['manufacturer'] !== null ? (string) $row['manufacturer'] : null,
            'articleImage' => (int) ($images[(int) $row['id']]['article_image'] ?? 0) === 1,
            'othersHaveImage' => (int) ($images[(int) $row['id']]['others'] ?? 0) === 1,
        ], $rows), $total, $query, $rows);
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/missing-images/originals/schema', methods: ['GET'], name: 'missing_images.originals.schema', acl: 'article:read')]
    public function originalsSchema(Request $request, AdminApiContext $context): array
    {
        return self::originalsDefinition()->describe();
    }

    /**
     * Pictures of articles without a medium, or whose file the last search did not find.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/missing-images/originals', methods: ['GET'], name: 'missing_images.originals', acl: 'article:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('bilder-ohne-datei', personalData: false)]
    public function originals(Request $request, AdminApiContext $context): array
    {
        $definition = self::originalsDefinition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('i.id', 'i.main', 'i.media_id', 'i.img', 'i.extension', 'a.id AS article_id', 'a.name', 'a.active', 'd.ordernumber', 'm.id AS medium', 'm.path')
            ->from('s_articles_img', 'i')
            ->innerJoin('i', 's_articles', 'a', 'a.id = i.articleID')
            ->leftJoin('a', 's_articles_details', 'd', 'd.id = a.main_detail_id')
            ->leftJoin('i', 's_media', 'm', 'm.id = i.media_id')
            ->leftJoin('i', MissingImages::TABLE, 'x', 'x.media_id = i.media_id')
            ->where(MissingImages::FILE_MISSING);
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'articleId' => (int) $row['article_id'],
            'article' => (string) $row['name'],
            'number' => $row['ordernumber'] !== null ? (string) $row['ordernumber'] : null,
            'active' => (int) $row['active'] === 1,
            'cover' => (int) $row['main'] === 1,
            'path' => $row['path'] !== null ? (string) $row['path'] : ((string) $row['img'] !== '' ? $row['img'] . '.' . $row['extension'] : null),
            // no_record: the medium was deleted; no_file: only its file is gone
            'reason' => $row['medium'] === null ? 'no_record' : 'no_file',
        ], $rows), $total, $query, $rows);
    }
}
