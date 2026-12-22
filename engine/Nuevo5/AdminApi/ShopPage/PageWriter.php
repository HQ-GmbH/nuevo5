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
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Site\Site;
use Shopware_Components_Translation;
use Throwable;

/**
 * Creates, changes, moves and deletes shop pages through the model, so that the listeners of the core and of plugins run
 * as with the shop pages module of the Ext JS backend.
 *
 * Every change first locks the page groups ({@see PageGroups::all()}): only one request at a time changes groups and tree.
 */
final class PageWriter
{
    /**
     * Columns that concern only the page itself. All others change the menus, which stand on every page of the shop, or
     * other pages: the title of a page stands in the breadcrumb of its subpages.
     */
    private const OWN_PAGE = ['html', 'meta_keywords', 'meta_description', 'tpl1variable', 'tpl1path', 'tpl2variable', 'tpl2path', 'tpl3variable', 'tpl3path'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly PageReader $pages,
        private readonly PageGroups $groups,
        private readonly AttributeForm $attributes,
        private readonly UsageCheck $usages,
        private readonly Shopware_Components_Translation $translation,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * @param array<string, mixed> $body
     */
    public function create(array $body, AdminApiContext $context): int
    {
        $id = $this->transactional(function () use ($body, $context): int {
            ['values' => $values, 'attributes' => $attributes] = $this->check($body, null, $context);
            $values += ['position' => 1 + (int) $this->connection->fetchOne('SELECT MAX(position) FROM s_cms_static WHERE parentID = ?', [$values['parentID'] ?? 0])];
            $page = new Site();
            foreach (['html', 'link', 'target', 'page_title', 'meta_keywords', 'meta_description', 'tpl1variable', 'tpl1path', 'tpl2variable', 'tpl2path', 'tpl3variable', 'tpl3path'] as $column) {
                $values += [$column => ''];
            }
            $this->apply($page, $values + ['parentID' => 0]);
            $this->models->persist($page);
            $this->models->flush();
            $id = (int) $page->getId();
            // Also creates the row of the free text fields if none are sent
            $this->attributes->persist(PageInput::ATTRIBUTE_TABLE, $id, $attributes);

            return $id;
        });
        $this->refresh->everything();
        $this->refresh->seo('shop-page', $id);

        return $id;
    }

    /**
     * Changes the fields sent.
     *
     * @param array<string, mixed> $body
     */
    public function update(int $id, array $body, AdminApiContext $context): void
    {
        $changed = $this->transactional(function () use ($id, $body, $context): array {
            $this->groups->all(true);
            $stored = $this->pages->row($id, true) ?? throw ProblemException::notFound('Unknown shop page.');
            $body = ChangeGuard::check(PageReader::changed($stored), $body, 'The shop page was changed in the meantime.');
            ['values' => $values, 'attributes' => $attributes] = $this->check($body, $stored, $context);
            $page = $this->model($id);
            $this->apply($page, $values);
            $this->models->flush();
            if ($attributes !== []) {
                $this->attributes->persist(PageInput::ATTRIBUTE_TABLE, $id, $attributes);
            }

            return array_keys(array_filter($values, static fn (mixed $value, string $column): bool => (string) (\is_bool($value) ? (int) $value : $value) !== (string) $stored[$column], \ARRAY_FILTER_USE_BOTH));
        });
        $this->refresh->shopPage($id);
        if (array_diff($changed, self::OWN_PAGE) !== []) {
            $this->refresh->everything();
        }
        $this->refresh->seo('shop-page', $id);
    }

    /**
     * Puts a page behind $previousId (null: first) below $parentId (null: main pages). Pages with the same parent share
     * one order over all groups, so the page moves in every group it is part of.
     */
    public function move(int $id, ?int $parentId, ?int $previousId): void
    {
        $this->transactional(function () use ($id, $parentId, $previousId): void {
            $this->groups->all(true);
            $stored = $this->pages->row($id, true) ?? throw ProblemException::notFound('Unknown shop page.');
            $error = $this->parentError((int) $parentId, $id);
            if ($error !== null) {
                throw ProblemException::invalidFields([['field' => 'parentId', 'code' => $error]]);
            }
            $siblings = $this->connection->fetchAllKeyValue('SELECT id, position FROM s_cms_static WHERE parentID = ? AND id <> ? ORDER BY ' . PageReader::ORDER, [(int) $parentId, $id]);
            $order = array_map(intval(...), array_keys($siblings));
            $place = 0;
            if ($previousId !== null) {
                $index = array_search($previousId, $order, true);
                if ($index === false) {
                    throw ProblemException::invalidFields([['field' => 'previousId', 'code' => 'not_found']]);
                }
                $place = $index + 1;
            }
            array_splice($order, $place, 0, [$id]);
            $current = $siblings + [$id => $stored['position']];
            $positions = [];
            foreach ($order as $index => $page) {
                if ((int) $current[$page] !== $index + 1) {
                    $positions[$page] = $index + 1;
                }
            }
            foreach ($this->models->getRepository(Site::class)->findBy(['id' => array_keys($positions)]) as $page) {
                $page->setPosition($positions[(int) $page->getId()]);
            }
            $page = $this->model($id);
            $page->setParentId((int) $parentId);
            $page->setChanged();
            $this->models->flush();
        });
        $this->refresh->everything();
        // Its address may contain the parent page
        $this->refresh->seo('shop-page', $id);
    }

    /**
     * Subpages become main pages. 409 with the places that link to the page, unless $force is true.
     */
    public function delete(int $id, bool $force, AdminApiContext $context): void
    {
        $this->transactional(function () use ($id, $force, $context): void {
            $this->groups->all(true);
            if ($this->pages->row($id, true) === null) {
                throw ProblemException::notFound('Unknown shop page.');
            }
            $this->usages->assertDeletable('shop-page', $id, $force, $context);
            $this->models->remove($this->model($id));
            $this->models->flush();
            $this->connection->executeStatement('UPDATE s_cms_static SET parentID = 0 WHERE parentID = ?', [$id]);
            $this->translation->delete(null, 'page', $id);
            $this->translation->delete(null, PageInput::ATTRIBUTE_TABLE, $id);
        });
        $this->refresh->shopPage($id);
        $this->refresh->everything();
    }

    /**
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $stored
     *
     * @return array{values: array<string, mixed>, attributes: array<string, mixed>}
     */
    private function check(array $body, ?array $stored, AdminApiContext $context): array
    {
        $groups = array_column($this->groups->all($stored === null), 'key', 'id');
        $shops = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops'));
        $checked = PageInput::check($body, $stored, $groups, $shops);
        $id = (int) ($stored['id'] ?? 0);
        $attributes = $this->attributes->validate($this->pages->attributeFields($context), $checked['attributes'], 'attributes.', PageInput::ATTRIBUTE_TABLE, $id, $context);
        $errors = [...$checked['errors'], ...$attributes['errors']];
        $parentId = $checked['values']['parentID'] ?? null;
        if ($parentId !== null && $parentId !== (int) ($stored['parentID'] ?? 0)) {
            $error = $this->parentError((int) $parentId, $id);
            if ($error !== null) {
                $errors[] = ['field' => 'parentId', 'code' => $error];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['values' => $checked['values'], 'attributes' => $attributes['values']];
    }

    /**
     * A page below itself would vanish from every menu.
     */
    private function parentError(int $parentId, int $id): ?string
    {
        $seen = [];
        for ($current = $parentId; $current > 0 && !isset($seen[$current]);) {
            if ($current === $id) {
                return 'own_branch';
            }
            $seen[$current] = true;
            $next = $this->connection->fetchOne('SELECT parentID FROM s_cms_static WHERE id = ?', [$current]);
            if ($next === false) {
                return $current === $parentId ? 'not_found' : null;
            }
            $current = (int) $next;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $values by column
     */
    private function apply(Site $page, array $values): void
    {
        foreach ($values as $column => $value) {
            match ($column) {
                'description' => $page->setDescription($value),
                'active' => $page->setActive($value),
                'html' => $page->setHtml($value),
                'link' => $page->setLink($value),
                'target' => $page->setTarget($value),
                'page_title' => $page->setPageTitle($value),
                'meta_keywords' => $page->setMetaKeywords($value),
                'meta_description' => $page->setMetaDescription($value),
                'grouping' => $page->setGrouping($value),
                'shop_ids' => $page->setShopIds($value),
                'position' => $page->setPosition($value),
                'parentID' => $page->setParentId($value),
                'tpl1variable' => $page->setTpl1Variable($value),
                'tpl1path' => $page->setTpl1Path($value),
                'tpl2variable' => $page->setTpl2Variable($value),
                'tpl2path' => $page->setTpl2Path($value),
                'tpl3variable' => $page->setTpl3Variable($value),
                'tpl3path' => $page->setTpl3Path($value),
                default => null,
            };
        }
        $page->setChanged();
    }

    private function model(int $id): Site
    {
        return $this->models->find(Site::class, $id) ?? throw ProblemException::notFound('Unknown shop page.');
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transactional(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }
}
