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

namespace Nuevo5\AdminApi\Category;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Repository as ShopRepository;
use Shopware\Models\Shop\Shop;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads a category with everything its page shows.
 */
final class CategoryDetails
{
    /**
     * Names of shopping worlds in one answer
     */
    private const MAX_EMOTIONS = 50;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly CategoryPaths $paths,
        private readonly CategoryRuns $runs,
    ) {
    }

    /**
     * @param bool $lock keeps others from changing the category until the end of the transaction
     *
     * @return array<string, mixed>|null row of s_categories, null for the root and unknown categories
     */
    public function row(int $id, bool $lock = false): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM s_categories WHERE id = ? AND parent IS NOT NULL' . ($lock ? ' FOR UPDATE' : ''), [$id]) ?: null;
    }

    /**
     * Fields that can be changed, with their stored values.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function values(array $row): array
    {
        return [
            'name' => (string) $row['description'],
            'active' => (int) $row['active'] === 1,
            'blog' => (int) $row['blog'] === 1,
            'hideTop' => (int) $row['hidetop'] === 1,
            'external' => self::text($row['external']),
            'externalTarget' => self::text($row['external_target']),
            'template' => self::text($row['template']),
            'productBoxLayout' => self::text($row['product_box_layout']),
            'streamId' => (int) $row['stream_id'] ?: null,
            'mediaId' => (int) $row['mediaID'] ?: null,
            'cmsHeadline' => self::text($row['cmsheadline']),
            'cmsText' => self::text($row['cmstext']),
            'metaTitle' => self::text($row['meta_title']),
            'metaDescription' => self::text($row['metadescription']),
            'metaKeywords' => self::text($row['metakeywords']),
            'shopIds' => array_values(array_filter(array_map('intval', explode('|', (string) $row['shops'])))),
            'blockedCustomerGroupIds' => array_map('intval', $this->connection->fetchFirstColumn(
                'SELECT customergroupID FROM s_categories_avoid_customergroups WHERE categoryID = ? ORDER BY customergroupID',
                [(int) $row['id']]
            )),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function read(int $id, AdminApiContext $context, Request $request): ?array
    {
        $row = $this->row($id);
        if ($row === null) {
            return null;
        }
        $ancestors = $this->paths->ancestors($id);
        $names = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, description FROM s_categories WHERE id IN (?)', [$ancestors ?: [0]], [ArrayParameterType::INTEGER]) as $parent) {
            $names[(int) $parent['id']] = (string) $parent['description'];
        }
        $fields = $this->attributes->describe(CategoryInput::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];

        return ['id' => $id] + $this->values($row) + [
            'parentId' => (int) $row['parent'],
            'path' => array_map(static fn (int $parent): array => ['id' => $parent, 'name' => $names[$parent] ?? ''], array_reverse($ancestors)),
            'changed' => self::time($row['changed']),
            'added' => self::time($row['added']),
            'childCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_categories WHERE parent = ?', [$id]),
            'descendantCount' => \count($this->paths->subtree($id)) - 1,
            'articleCount' => $this->paths->assignmentCount([$id]),
            'mainCategoryOf' => $this->shopsOf($id),
            'emotions' => $this->emotions($id),
            'links' => (int) $row['active'] === 1 ? $this->links($id, $ancestors, (int) $row['blog'] === 1, $request) : [],
            'runId' => $this->runs->openRun($id),
            'copyRunId' => $this->copyRun($id),
            // An object in JSON, also without fields
            'attributes' => (object) $this->attributes->values(CategoryInput::ATTRIBUTE_TABLE, $id, $fields),
        ];
    }

    /**
     * Shops whose navigation starts with this category.
     *
     * @return list<array{id: int, name: string}>
     */
    public function shopsOf(int $id): array
    {
        return array_map(
            static fn (array $shop): array => ['id' => (int) $shop['id'], 'name' => (string) $shop['name']],
            $this->connection->fetchAllAssociative('SELECT id, name FROM s_core_shops WHERE category_id = ? ORDER BY position, id', [$id])
        );
    }

    /**
     * Unfinished run that creates this category as a copy, so that its page says that something is still missing.
     */
    private function copyRun(int $id): ?int
    {
        $run = $this->connection->fetchOne('SELECT id FROM ' . CategoryCopies::TABLE . " WHERE target_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1", [$id]);

        return $run !== false ? (int) $run : null;
    }

    /**
     * Shopping worlds shown in the category.
     *
     * @return list<array{id: int, name: string, active: bool, limited: bool}>
     */
    private function emotions(int $id): array
    {
        return array_map(
            static fn (array $emotion): array => [
                'id' => (int) $emotion['id'],
                'name' => (string) $emotion['name'],
                'active' => (int) $emotion['active'] === 1,
                // Only for some customer streams: the shop then always uses the template customer_stream.tpl
                'limited' => trim((string) $emotion['customer_stream_ids'], '|') !== '',
            ],
            $this->connection->fetchAllAssociative(
                'SELECT DISTINCT e.id, e.name, e.active, e.customer_stream_ids, e.position FROM s_emotion_categories c JOIN s_emotion e ON e.id = c.emotion_id AND e.preview_id IS NULL
                 WHERE c.category_id = ? ORDER BY e.position, e.id LIMIT ' . self::MAX_EMOTIONS,
                [$id]
            )
        );
    }

    /**
     * Address of the category in every active shop that contains it.
     *
     * @param list<int> $ancestors
     *
     * @return list<array{shopId: int, shopName: string, url: string}>
     */
    private function links(int $id, array $ancestors, bool $blog, Request $request): array
    {
        $controller = $blog ? 'blog' : 'cat';
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, s.category_id,
                    (SELECT u.path FROM s_core_rewrite_urls u WHERE u.org_path = ? AND u.main = 1 AND u.subshopID = s.id ORDER BY u.id DESC LIMIT 1) AS path
             FROM s_core_shops s
             WHERE s.active = 1 AND s.category_id IN (?)
             ORDER BY s.`default` DESC, s.position, s.id',
            ['sViewport=' . $controller . '&sCategory=' . $id, [$id, ...$ancestors]],
            [ParameterType::STRING, ArrayParameterType::INTEGER]
        );
        /** @var ShopRepository $shops */
        $shops = $this->models->getRepository(Shop::class);
        $links = [];
        foreach ($rows as $row) {
            $shop = $shops->getActiveById((int) $row['id']);
            if (!$shop instanceof Shop) {
                continue;
            }
            $host = (string) $shop->getHost();
            $origin = $host !== '' ? ($shop->getSecure() ? 'https://' : 'http://') . $host : $request->getSchemeAndHttpHost();
            $path = match (true) {
                (int) $row['category_id'] === $id => '',
                \is_string($row['path']) && $row['path'] !== '' => ltrim($row['path'], '/'),
                default => $controller . '/index/sCategory/' . $id,
            };
            $links[] = [
                'shopId' => (int) $row['id'],
                'shopName' => (string) $row['name'],
                'url' => $origin . rtrim((string) $shop->getBaseUrl(), '/') . '/' . $path,
            ];
        }

        return $links;
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function time(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000') ? $value : null;
    }
}
