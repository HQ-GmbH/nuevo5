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

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Legal\GpsrCheck;
use Shopware\Components\Api\Resource\Manufacturer as ManufacturerResource;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Manufacturers: list and deleting (docs/backend/manufacturers.md). Privileges of the resource "supplier" as in the
 * Ext JS backend: "read" for the list, "delete" for deleting.
 *
 * A manufacturer with articles is never deleted; the Ext JS backend checked this in the browser only.
 */
final class ManufacturerController
{
    public const MAX_DELETE = 100;

    private const ARTICLES = '(SELECT COUNT(*) FROM s_articles a WHERE a.supplierID = s.id)';

    private const GPSR_INCOMPLETE = '(' . GpsrCheck::NO_ADDRESS . ' OR ' . GpsrCheck::NO_EMAIL . ' OR ' . GpsrCheck::NO_RESPONSIBLE_PERSON . ')';

    private const MAX_EXCERPT = 160;

    /**
     * @param Closure(): ManufacturerResource $manufacturers
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $manufacturers,
        private readonly UsageCheck $usages,
        private readonly MediaLibrary $media,
        private readonly Shopware_Components_Translation $translation,
        private readonly ContentRefresh $refresh,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 's.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 's.name', searchable: true),
            new ListColumn('articles', self::ARTICLES, ListColumn::TYPE_INTEGER, slowSort: true),
            new ListColumn('hasArticles', 'EXISTS (SELECT 1 FROM s_articles a WHERE a.supplierID = s.id)', ListColumn::TYPE_BOOLEAN, sortable: false),
            new ListColumn('link', 's.link'),
            new ListColumn('hasLogo', "(COALESCE(s.img, '') <> '')", ListColumn::TYPE_BOOLEAN),
            new ListColumn('description', 's.description', sortable: false, filterable: false, searchable: true),
            new ListColumn('gpsrIncomplete', self::GPSR_INCOMPLETE, ListColumn::TYPE_BOOLEAN),
            new ListColumn('changed', 's.changed', ListColumn::TYPE_DATETIME),
        ], 'name', 's.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/manufacturers/schema', methods: ['GET'], name: 'manufacturers.schema', acl: 'supplier:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/manufacturers', methods: ['GET'], name: 'manufacturers.list', acl: 'supplier:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('hersteller', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                's.id',
                's.name',
                's.link',
                's.img',
                's.description',
                's.changed',
                self::ARTICLES . ' AS articles',
                GpsrCheck::NO_ADDRESS . ' AS no_address',
                GpsrCheck::NO_EMAIL . ' AS no_email',
                GpsrCheck::NO_RESPONSIBLE_PERSON . ' AS no_rp'
            )
            ->from('s_articles_supplier', 's')
            ->leftJoin('s', 's_articles_supplier_attributes', 'sa', 'sa.supplierID = s.id');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        $paths = [];
        foreach ($rows as $row) {
            if ((string) $row['img'] !== '') {
                $paths[] = (string) $row['img'];
            }
        }
        $logos = $this->media->byPaths($paths);

        $data = [];
        foreach ($rows as $row) {
            $image = (string) $row['img'];
            $logo = $logos[$image] ?? null;
            $data[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'articles' => (int) $row['articles'],
                'link' => (string) $row['link'] !== '' ? (string) $row['link'] : null,
                'hasLogo' => $image !== '',
                'logo' => $logo !== null ? ['type' => $logo['type'], 'path' => $logo['path'], 'previewPath' => $logo['previewPath']] : null,
                'description' => self::excerpt((string) $row['description']),
                'gpsrMissing' => GpsrCheck::missing($row),
                'changed' => self::dateTime($row['changed']),
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * 409 with the usages if articles or vouchers need the manufacturer. Assignments to product exports are removed
     * with it, after a confirmation ("force").
     */
    #[AdminRoute(path: '/manufacturers/{id}', methods: ['DELETE'], name: 'manufacturers.delete', acl: 'supplier:delete', requirements: ['id' => '[1-9][0-9]{0,9}'], query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if (!$this->deleteManufacturer((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context)) {
            throw ProblemException::notFound('Unknown manufacturer.');
        }
        $this->refreshShopPages();

        return ResponseFactory::noContent();
    }

    /**
     * Deletes several manufacturers, each on its own: those in use stay and are named in the answer.
     *
     * @return array{deleted: list<int>, notFound: list<int>, inUse: list<array{id: int, name: string, forceable: bool}>}
     */
    #[AdminRoute(path: '/manufacturers/delete', methods: ['POST'], name: 'manufacturers.delete_many', acl: 'supplier:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $ids = JsonBody::ids($body, self::MAX_DELETE);
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }

        $result = ['deleted' => [], 'notFound' => [], 'inUse' => []];
        foreach ($ids as $id) {
            try {
                $result[$this->deleteManufacturer($id, $force, $context) ? 'deleted' : 'notFound'][] = $id;
            } catch (ProblemException $exception) {
                $problem = $exception->toArray();
                if (($problem['code'] ?? null) !== 'in_use') {
                    throw $exception;
                }
                $name = $this->connection->fetchOne('SELECT name FROM s_articles_supplier WHERE id = ?', [$id]);
                $result['inUse'][] = ['id' => $id, 'name' => (string) $name, 'forceable' => ($problem['forceable'] ?? false) === true];
            }
        }
        if ($result['deleted'] !== []) {
            $this->refreshShopPages();
        }

        return $result;
    }

    /**
     * Stored time of the last change ("YYYY-MM-DD HH:MM:SS"), null for the zero date of old records.
     */
    public static function dateTime(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? $value : null;
    }

    /**
     * Main categories of the shops: their cache ids stand on the home page and on the pages of the manufacturers.
     *
     * @return list<int>
     */
    public static function shopCategories(Connection $connection): array
    {
        return array_map(intval(...), $connection->fetchFirstColumn('SELECT DISTINCT category_id FROM s_core_shops WHERE active = 1 AND category_id IS NOT NULL'));
    }

    private function deleteManufacturer(int $id, bool $force, AdminApiContext $context): bool
    {
        $resource = ($this->manufacturers)();
        $this->connection->beginTransaction();
        try {
            if ($this->connection->fetchOne('SELECT id FROM s_articles_supplier WHERE id = ? FOR UPDATE', [$id]) === false) {
                $this->connection->rollBack();

                return false;
            }
            $this->usages->assertDeletable('manufacturer', $id, $force, $context);
            $resource->delete($id);
            // The Ext JS backend left these rows behind
            $this->connection->executeStatement('DELETE FROM s_export_suppliers WHERE supplierID = ?', [$id]);
            $this->translation->delete(null, 'supplier', $id);
            $this->translation->delete(null, 's_articles_supplier_attributes', $id);
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $resource->getManager()->clear();
            throw $exception;
        }
    }

    /**
     * Pages with a list of the manufacturers. Its articles need no renewal: there are none.
     */
    private function refreshShopPages(): void
    {
        foreach (self::shopCategories($this->connection) as $id) {
            $this->refresh->category($id);
        }
    }

    private static function excerpt(string $html): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($text === '') {
            return null;
        }

        return mb_strlen($text) > self::MAX_EXCERPT ? rtrim(mb_substr($text, 0, self::MAX_EXCERPT)) . '…' : $text;
    }
}
