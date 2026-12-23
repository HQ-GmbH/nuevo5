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

namespace Nuevo5\AdminApi\Emotion;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Listing\ListQuery;

/**
 * List of the shopping worlds. Copies made for the preview (preview_id) are not shopping worlds of their own.
 */
final class EmotionList
{
    /**
     * Categories named per row; "categoryCount" has the number of all
     */
    private const MAX_CATEGORIES = 5;

    /**
     * Time of the database and limits as in the shop (Shopware_Components_Emotion_DeviceConfiguration)
     */
    private const STATE = "CASE WHEN COALESCE(e.active, 0) = 0 THEN 'inactive' WHEN e.valid_to < NOW() THEN 'expired' WHEN e.valid_from > NOW() THEN 'scheduled' ELSE 'active' END";

    /**
     * The table of the assigned shops has no index for the shopping world. DISTINCT makes the database build the list once
     * per query and index it, instead of reading the whole table for every shopping world.
     */
    private const SHOPS = '(SELECT DISTINCT emotion_id, shop_id FROM s_emotion_shops)';
    private const ASSIGNED = '(SELECT DISTINCT emotion_id FROM s_emotion_shops)';

    /**
     * The shop does not use the visibility of landing pages
     */
    private const LISTING_VISIBILITY = 'CASE WHEN e.is_landingpage = 1 THEN NULL ELSE e.listing_visibility END';

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'e.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'e.name', searchable: true),
            new ListColumn('modifiedAt', 'e.modified', ListColumn::TYPE_DATETIME),
            new ListColumn('position', 'e.position', ListColumn::TYPE_INTEGER),
            new ListColumn('active', 'COALESCE(e.active, 0)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('state', self::STATE, sortable: false, operators: ['eq', 'ne', 'in']),
            new ListColumn('landingPage', 'e.is_landingpage', ListColumn::TYPE_BOOLEAN),
            // Landing page that others can belong to
            new ListColumn('master', '(e.is_landingpage = 1 AND e.parent_id IS NULL)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('parentId', 'e.parent_id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in']),
            new ListColumn('validFrom', 'e.valid_from', ListColumn::TYPE_DATETIME),
            new ListColumn('validTo', 'e.valid_to', ListColumn::TYPE_DATETIME),
            new ListColumn('template', 't.name'),
            new ListColumn('templateId', 'e.template_id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in']),
            new ListColumn('mode', 'e.mode'),
            new ListColumn('listingVisibility', self::LISTING_VISIBILITY),
            new ListColumn('device', 'd.id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in'], exists: 'FROM (SELECT 0 AS id UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4) d WHERE FIND_IN_SET(d.id, e.device) > 0'),
            // Assigned to the category or to any category below it
            new ListColumn('categoryId', 'a.id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in'], exists: "FROM s_emotion_categories ec INNER JOIN s_categories c ON c.id = ec.category_id INNER JOIN s_categories a ON (a.id = c.id OR c.path LIKE CONCAT('%|', a.id, '|%')) WHERE ec.emotion_id = e.id"),
            new ListColumn('categoryName', 'c.description', sortable: false, searchable: true, operators: ['eq', 'contains'], exists: 'FROM s_emotion_categories ec INNER JOIN s_categories c ON c.id = ec.category_id WHERE ec.emotion_id = e.id'),
            // Without an assignment a shopping world belongs to every shop, but a landing page to none; one for other devices is where its master is
            new ListColumn('shopId', 's.id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in'], exists: 'FROM s_core_shops s LEFT JOIN ' . self::SHOPS . ' es ON es.shop_id = s.id AND es.emotion_id = CASE WHEN e.is_landingpage = 1 THEN COALESCE(e.parent_id, e.id) ELSE e.id END WHERE (es.emotion_id IS NOT NULL OR (e.is_landingpage = 0 AND NOT EXISTS (SELECT 1 FROM ' . self::ASSIGNED . ' n WHERE n.emotion_id = e.id)))'),
        ], '-modifiedAt', 'e.id');
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    public function list(ListQuery $query): array
    {
        $builder = $this->query();
        $total = self::definition()->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result($this->present($rows), $total, $query, $rows);
    }

    /**
     * One shopping world as in the list.
     *
     * @return array<string, mixed>
     */
    public function row(int $id): array
    {
        $rows = $this->query()->andWhere('e.id = :id')->setParameter('id', $id)->executeQuery()->fetchAllAssociative();

        return $this->present($rows)[0] ?? throw ProblemException::notFound('Unknown shopping world.');
    }

    /**
     * Value for the next change of the state in the list. Only of the fields changed there, so that a change of the
     * elements is no conflict.
     *
     * @param array<string, mixed> $row columns "active" and "position"
     */
    public static function statusChanged(array $row): string
    {
        return ChangeGuard::fingerprint(['active' => (int) $row['active'], 'position' => (int) $row['position']]);
    }

    private function query(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select(
                'e.id',
                'e.name',
                'e.active',
                'e.position',
                'e.is_landingpage',
                'e.parent_id',
                'e.valid_from',
                'e.valid_to',
                'e.device',
                'e.customer_stream_ids',
                'e.modified',
                'e.mode',
                'e.template_id',
                'p.name AS parent_name',
                't.name AS template_name',
                self::STATE . ' AS state',
                self::LISTING_VISIBILITY . ' AS visibility'
            )
            ->from('s_emotion', 'e')
            ->leftJoin('e', 's_emotion', 'p', 'p.id = e.parent_id')
            ->leftJoin('e', 's_emotion_templates', 't', 't.id = e.template_id')
            ->where('e.preview_id IS NULL');
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function present(array $rows): array
    {
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        // Once per page: the column has no index
        $children = $ids === [] ? [] : $this->connection->fetchAllKeyValue(
            'SELECT parent_id, COUNT(*) FROM s_emotion WHERE parent_id IN (?) AND is_landingpage = 1 AND preview_id IS NULL GROUP BY parent_id',
            [$ids],
            [ArrayParameterType::INTEGER]
        );
        $categories = $this->names(
            'SELECT DISTINCT ec.emotion_id, c.id, c.description AS name FROM s_emotion_categories ec INNER JOIN s_categories c ON c.id = ec.category_id WHERE ec.emotion_id IN (?) ORDER BY c.description, c.id',
            $ids
        );
        $shops = $this->names(
            'SELECT DISTINCT es.emotion_id, s.id, s.name, s.position FROM s_emotion_shops es INNER JOIN s_core_shops s ON s.id = es.shop_id WHERE es.emotion_id IN (?) ORDER BY s.position, s.id',
            array_map(self::shopOwner(...), $rows)
        );

        return array_map(static function (array $row) use ($categories, $children, $shops): array {
            $id = (int) $row['id'];
            $assigned = $categories[$id] ?? [];

            return [
                'id' => $id,
                'name' => (string) $row['name'],
                'landingPage' => (int) $row['is_landingpage'] === 1,
                'parentId' => (int) $row['parent_id'] ?: null,
                'parentName' => $row['parent_name'] !== null ? (string) $row['parent_name'] : null,
                'childCount' => (int) ($children[$id] ?? 0),
                'active' => (int) $row['active'] === 1,
                'position' => (int) $row['position'],
                'statusChanged' => self::statusChanged($row),
                'state' => (string) $row['state'],
                'validFrom' => self::time($row['valid_from']),
                'validTo' => self::time($row['valid_to']),
                'devices' => EmotionFormat::numbers($row['device']),
                'categories' => \array_slice($assigned, 0, self::MAX_CATEGORIES),
                'categoryCount' => \count($assigned),
                'shops' => $shops[self::shopOwner($row)] ?? [],
                'streams' => EmotionFormat::numbers($row['customer_stream_ids']) !== [],
                'modifiedAt' => self::time($row['modified']),
                'mode' => (string) $row['mode'],
                'editable' => \in_array($row['mode'], EmotionFormOptions::MODES, true),
                'templateId' => (int) $row['template_id'] ?: null,
                'template' => $row['template_name'] !== null ? (string) $row['template_name'] : null,
                'listingVisibility' => $row['visibility'] !== null ? (string) $row['visibility'] : null,
            ];
        }, $rows);
    }

    /**
     * A landing page for other devices appears in the shops of its master.
     *
     * @param array<string, mixed> $row
     */
    private static function shopOwner(array $row): int
    {
        return (int) $row['is_landingpage'] === 1 ? ((int) $row['parent_id'] ?: (int) $row['id']) : (int) $row['id'];
    }

    /**
     * @param list<int> $emotionIds
     *
     * @return array<int, list<array{id: int, name: string}>> by shopping world
     */
    private function names(string $sql, array $emotionIds): array
    {
        $names = [];
        foreach ($emotionIds === [] ? [] : $this->connection->fetchAllAssociative($sql, [array_values(array_unique($emotionIds))], [ArrayParameterType::INTEGER]) as $row) {
            $names[(int) $row['emotion_id']][] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }

        return $names;
    }

    private static function time(mixed $stored): ?string
    {
        return \is_string($stored) && $stored !== '' && !str_starts_with($stored, '0000') ? (new DateTimeImmutable($stored))->format(\DATE_ATOM) : null;
    }
}
