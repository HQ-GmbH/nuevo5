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

namespace Nuevo5\AdminApi\ShopPage;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Listing\ListQuery;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Shop;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads the shop pages for tree, list and form.
 */
final class PageReader
{
    /**
     * Order of the menus of the shop (Shopware\Components\SitePageMenu), the id makes it unique
     */
    public const ORDER = 'position, description, id';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly PageGroups $groups,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'p.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'p.description', searchable: true),
            new ListColumn('active', 'p.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('position', 'p.position', ListColumn::TYPE_INTEGER),
            new ListColumn('parentId', 'p.parentID', ListColumn::TYPE_INTEGER),
            new ListColumn('hasLink', "(p.link <> '')", ListColumn::TYPE_BOOLEAN),
            new ListColumn('link', 'p.link'),
            new ListColumn('html', 'p.html', sortable: false, filterable: false, searchable: true),
            new ListColumn('changed', 'p.changed', ListColumn::TYPE_DATETIME),
            new ListColumn('groupId', 'g.id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in'], exists: "FROM s_cms_static_groups g WHERE g.`key` <> '' AND LOCATE(CONCAT('|', g.`key`, '|'), CONCAT('|', p.`grouping`, '|')) > 0"),
            // Pages without a selection of shops belong to every shop
            new ListColumn('shopId', 's.id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in'], exists: "FROM s_core_shops s WHERE (COALESCE(p.shop_ids, '') = '' OR LOCATE(CONCAT('|', s.id, '|'), p.shop_ids) > 0)"),
        ], 'name', 'p.id');
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    public function list(ListQuery $query): array
    {
        $builder = $this->connection->createQueryBuilder()
            ->select('p.id', 'p.description', 'p.active', 'p.position', 'p.parentID', 'p.link', 'p.shop_ids', 'p.changed', 'p.`grouping`', 'q.description AS parent')
            ->from('s_cms_static', 'p')
            ->leftJoin('p', 's_cms_static', 'q', 'q.id = p.parentID');
        $total = self::definition()->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $all = $this->groups->all();
        $groups = array_column($all, null, 'id');
        $shops = $this->connection->fetchAllKeyValue('SELECT id, name FROM s_core_shops');

        return ListDefinition::result(array_map(static function (array $row) use ($all, $groups, $shops): array {
            $ids = PageGroups::idsOf((string) $row['grouping'], $all);
            $shopIds = PageInput::shopIds($row['shop_ids']);

            return self::summary($row, $ids) + [
                'parent' => $row['parent'] !== null ? (string) $row['parent'] : null,
                'groups' => array_map(static fn (int $id): string => $groups[$id]['name'], $ids),
                'shopIds' => $shopIds,
                'shops' => array_map(static fn (int $id): string => (string) ($shops[$id] ?? '#' . $id), $shopIds),
                'changed' => self::changed($row),
            ];
        }, $rows), $total, $query, $rows);
    }

    /**
     * All pages in the order of the menus; the client builds one tree for each group.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(): array
    {
        $groups = $this->groups->all();

        return array_map(
            static fn (array $row): array => self::summary($row, PageGroups::idsOf((string) $row['grouping'], $groups)),
            $this->connection->fetchAllAssociative('SELECT id, description, active, position, parentID, link, `grouping` FROM s_cms_static ORDER BY ' . self::ORDER)
        );
    }

    /**
     * @return array<string, mixed>|null row of s_cms_static
     */
    public function row(int $id, bool $lock = false): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM s_cms_static WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]) ?: null;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id, Request $request, AdminApiContext $context): array
    {
        $row = $this->row($id) ?? throw ProblemException::notFound('Unknown shop page.');
        $templates = [];
        for ($number = 1; $number <= 3; ++$number) {
            $templates[] = ['variable' => (string) $row['tpl' . $number . 'variable'], 'path' => (string) $row['tpl' . $number . 'path']];
        }

        return self::summary($row, PageGroups::idsOf((string) $row['grouping'], $this->groups->all())) + [
            'html' => (string) $row['html'],
            'target' => (string) $row['target'],
            'pageTitle' => (string) $row['page_title'],
            'metaKeywords' => (string) $row['meta_keywords'],
            'metaDescription' => (string) $row['meta_description'],
            'shopIds' => PageInput::shopIds($row['shop_ids']),
            'templates' => $templates,
            'attributes' => (object) $this->attributes->values(PageInput::ATTRIBUTE_TABLE, $id, $this->attributeFields($context)),
            'children' => array_map(
                static fn (array $child): array => ['id' => (int) $child['id'], 'name' => (string) $child['description']],
                $this->connection->fetchAllAssociative('SELECT id, description FROM s_cms_static WHERE parentID = ? AND id <> ? ORDER BY ' . self::ORDER, [$id, $id])
            ),
            'addresses' => $this->addresses($row, $request),
            'changed' => self::changed($row),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attributeFields(AdminApiContext $context): array
    {
        return $this->attributes->describe(PageInput::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * Stored time of the last change, null for the zero date of old records.
     *
     * @param array<string, mixed> $row
     */
    public static function changed(array $row): ?string
    {
        $value = $row['changed'] ?? null;

        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? $value : null;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<int>            $groupIds
     *
     * @return array<string, mixed>
     */
    private static function summary(array $row, array $groupIds): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['description'],
            'active' => (int) $row['active'] === 1,
            'position' => (int) $row['position'],
            'parentId' => (int) $row['parentID'] > 0 ? (int) $row['parentID'] : null,
            'link' => (string) $row['link'],
            'groupIds' => $groupIds,
        ];
    }

    /**
     * Address of the page in the active shops that show it; none for an inactive page. A page with a link redirects to it.
     *
     * @param array<string, mixed> $row
     *
     * @return list<array{shopId: int, shop: string, url: string, seo: bool}>
     */
    private function addresses(array $row, Request $request): array
    {
        if ((int) $row['active'] !== 1) {
            return [];
        }
        $id = (int) $row['id'];
        $only = PageInput::shopIds($row['shop_ids']);
        $paths = $this->connection->fetchAllKeyValue(
            'SELECT subshopID, path FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1 ORDER BY id',
            ['sViewport=custom&sCustom=' . $id]
        );
        $repository = $this->models->getRepository(Shop::class);
        $addresses = [];
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY `default` DESC, position, id') as $shopId) {
            $shop = $only === [] || \in_array((int) $shopId, $only, true) ? $repository->getActiveById((int) $shopId) : null;
            if ($shop === null) {
                continue;
            }
            $host = (string) $shop->getHost();
            $base = ($host !== '' ? ($shop->getSecure() ? 'https://' : 'http://') . $host : $request->getSchemeAndHttpHost())
                . rtrim((string) $shop->getBaseUrl(), '/');
            $path = $paths[$shopId] ?? null;
            $addresses[] = [
                'shopId' => (int) $shopId,
                'shop' => (string) $shop->getName(),
                'url' => $base . '/' . ($path !== null ? ltrim((string) $path, '/') : 'custom/index/sCustom/' . $id),
                'seo' => $path !== null,
            ];
        }

        return $addresses;
    }
}
