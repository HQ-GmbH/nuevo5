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

namespace Nuevo5\AdminApi\Cache;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Nuevo5\AdminApi\Entity\ContentTypes;
use Nuevo5\Components\Template\StoredTemplates;
use Shopware\Bundle\ContentTypeBundle\Field\ResolveableFieldInterface;
use Shopware\Bundle\ContentTypeBundle\Services\FrontendTypeTranslatorInterface;
use Shopware\Bundle\ContentTypeBundle\Services\RepositoryInterface;
use Shopware\Bundle\ContentTypeBundle\Services\TypeFieldResolver;
use Shopware\Bundle\ContentTypeBundle\Structs\Criteria;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ManufacturerServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Blog\Blog;
use Shopware\Models\Category\Category;
use Shopware\Models\Emotion\Emotion;
use Shopware\Models\Form\Form;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Site\Site;
use Shopware_Components_Config;
use Shopware_Components_Translation;
use Smarty_Data;
use sRewriteTable;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * SEO URL of a single record, with the templates and conditions sRewriteTable uses when it writes the URLs of all
 * records. The former URL stays and redirects (sRewriteTable::sInsertUrl).
 */
final class SeoUrls
{
    /**
     * The container gives the services that depend on the current shop, after the shop is registered.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Shopware_Components_Translation $translation,
        private readonly ContentTypes $contentTypes,
    ) {
    }

    public function write(string $kind, int $id, ?int $shopId): void
    {
        $method = match (true) {
            $kind === 'manufacturer' => $this->manufacturer(...),
            $kind === 'category' => $this->category(...),
            $kind === 'blog-article' => $this->blogArticle(...),
            $kind === 'shop-page' => $this->shopPage(...),
            $kind === 'form' => $this->form(...),
            $kind === 'emotion' => $this->emotion(...),
            str_starts_with($kind, ContentTypes::PREFIX) => fn (int $id, Shop $shop): ?array => $this->content($kind, $id, $shop),
            default => throw new InvalidArgumentException(sprintf('Unknown kind of SEO URL "%s".', $kind)),
        };

        $shopIds = $shopId !== null
            ? $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 AND (id = ? OR fallback_id = ?) ORDER BY id', [$shopId, $shopId])
            : $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY id');
        $this->inShops($shopIds, function (Shop $shop) use ($method, $id): void {
            $url = $method($id, $shop);
            if ($url === null) {
                return;
            }
            $table = $this->rewriteTable();
            $path = $table->sCleanupPath($this->render($url['template'], $url['data']));
            if ($path !== '' && isset($url['former'])) {
                // Former addresses redirect to the new one instead of showing the same page twice
                $this->connection->executeStatement(
                    'UPDATE s_core_rewrite_urls SET org_path = ?, main = 0 WHERE subshopID = ? AND org_path LIKE ? AND org_path <> ?',
                    [$url['target'], $shop->getId(), $url['former'], $url['target']]
                );
            }
            if (!($url['shared'] ?? false) || !$this->isTaken($path, $shop->getId(), $url['target'])) {
                $table->sInsertUrl($url['target'], $path);
            }
        });
    }

    /**
     * Address of the overview of a content type in every active shop. Those of its entries belong to the entries, see
     * write().
     *
     * @param callable(): Type $type makes a new object for each shop, because the core translates it in place
     */
    public function writeContentTypeOverview(callable $type): void
    {
        $this->inShops($this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY id'), function () use ($type): void {
            $this->rewriteTable()->createSingleContentTypeUrl($type());
        });
    }

    /**
     * @param array<mixed>         $shopIds
     * @param callable(Shop): void $work
     */
    private function inShops(array $shopIds, callable $work): void
    {
        try {
            foreach ($shopIds as $current) {
                $shop = $this->models->getRepository(Shop::class)->getById((int) $current);
                if (!$shop instanceof Shop) {
                    continue;
                }
                $this->container->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
                $work($shop);
            }
        } finally {
            // Texts of the backend do not depend on a shop
            $this->container->get('snippets')->resetShop();
        }
    }

    /**
     * @return array{target: string, template: string, data: array<string, mixed>}|null
     */
    private function manufacturer(int $id, Shop $shop): ?array
    {
        if (empty($this->config()->get('sSEOSUPPLIER'))) {
            return null;
        }
        $context = $this->container->get(ContextServiceInterface::class)->createShopContext($shop->getId());
        $manufacturer = $this->container->get(ManufacturerServiceInterface::class)->getList([$id], $context)[$id] ?? null;

        return $manufacturer === null ? null : [
            'target' => 'sViewport=listing&sAction=manufacturer&sSupplier=' . $id,
            'template' => (string) $this->config()->get('seoSupplierRouteTemplate'),
            'data' => ['sSupplier' => self::plain($manufacturer)],
        ];
    }

    /**
     * @return array{target: string, template: string, data: array<string, mixed>}|null
     */
    private function category(int $id, Shop $shop): ?array
    {
        $parent = $this->parentInShop($id, $shop);
        if ($parent === null) {
            return null;
        }
        foreach ($this->models->getRepository(Category::class)->getActiveChildrenList($parent, null, 1) as $category) {
            if ((int) $category['id'] === $id && empty($category['external'])) {
                return [
                    'target' => ($category['blog'] ? 'sViewport=blog&sCategory=' : 'sViewport=cat&sCategory=') . $id,
                    'template' => (string) $this->config()->get('routerCategoryTemplate'),
                    'data' => ['sCategory' => $category],
                ];
            }
        }

        return null;
    }

    /**
     * The technical address of a blog article contains its category and changes when the article is moved.
     *
     * @return array{target: string, former: string, template: string, data: array<string, mixed>}|null
     */
    private function blogArticle(int $id, Shop $shop): ?array
    {
        $categoryId = (int) $this->connection->fetchOne('SELECT category_id FROM s_blog WHERE id = ?', [$id]);
        if ($categoryId === 0 || $this->parentInShop($categoryId, $shop) === null) {
            return null;
        }
        $articles = $this->models->getRepository(Blog::class)
            ->getListQueryBuilder([$categoryId], [])
            ->andWhere('blog.id = :blogId')
            ->setParameter('blogId', $id)
            ->getQuery()
            ->getArrayResult();
        if ($articles === []) {
            return null;
        }

        return [
            'target' => 'sViewport=blog&sAction=detail&sCategory=' . $categoryId . '&blogArticle=' . $id,
            'former' => 'sViewport=blog&sAction=detail&sCategory=%&blogArticle=' . $id,
            'template' => (string) $this->config()->get('routerBlogTemplate'),
            'data' => ['blogArticle' => array_merge($articles[0], $this->translated($shop, 'blog', $id))],
        ];
    }

    /**
     * @return array{target: string, template: string, data: array<string, mixed>, shared: bool}|null
     */
    private function shopPage(int $id, Shop $shop): ?array
    {
        $exists = $this->models->getRepository(Site::class)
            ->getSitesWithoutLinkQueryBuilder($shop->getId())
            ->andWhere('site.id = :siteId')
            ->setParameter('siteId', $id)
            ->getQuery()
            ->getArrayResult() !== [];
        if (!$exists) {
            return null;
        }
        $context = $this->container->get(ContextServiceInterface::class)->createShopContext($shop->getId());
        $page = $this->container->get('shopware_storefront.shop_page_service')->getList([$id], $context)[$id] ?? null;
        if ($page === null) {
            return null;
        }
        $page = self::plain($page);

        return [
            'target' => 'sViewport=custom&sCustom=' . $id,
            'template' => (string) $this->config()->get('seoCustomSiteRouteTemplate'),
            'data' => ['site' => $page],
            'shared' => empty($page['shopIds']),
        ];
    }

    /**
     * @return array{target: string, template: string, data: array<string, mixed>, shared: bool}|null
     */
    private function form(int $id, Shop $shop): ?array
    {
        $forms = $this->models->getRepository(Form::class)
            ->getListQueryBuilder([], [])
            ->andWhere('(form.shopIds LIKE :shopId OR form.shopIds IS NULL)')
            ->andWhere('form.id = :formId')
            // An inactive form of the same name would take the address of the one in use
            ->andWhere('form.active = 1')
            ->setParameter('shopId', '%|' . $shop->getId() . '|%')
            ->setParameter('formId', $id)
            ->getQuery()
            ->getArrayResult();
        if ($forms === []) {
            return null;
        }

        return [
            'target' => 'sViewport=forms&sFid=' . $id,
            'template' => (string) $this->config()->get('seoFormRouteTemplate'),
            'data' => ['form' => $this->translated($shop, 'forms', $id) + $forms[0]],
            'shared' => empty($forms[0]['shopIds']),
        ];
    }

    /**
     * Only landing pages have an address of their own.
     *
     * @return array{target: string, template: string, data: array<string, mixed>}|null
     */
    private function emotion(int $id, Shop $shop): ?array
    {
        $emotions = $this->models->getRepository(Emotion::class)
            ->getListQueryBuilder()
            ->join('emotions.shops', 'shop', 'WITH', 'shop.id = :shopId')
            ->andWhere('emotions.isLandingPage = 1')
            ->andWhere('emotions.parentId IS NULL')
            ->andWhere('emotions.active = 1')
            ->andWhere('emotions.id = :emotionId')
            ->setParameter('shopId', $shop->getId())
            ->setParameter('emotionId', $id)
            ->getQuery()
            ->getArrayResult();
        if ($emotions === []) {
            return null;
        }

        return [
            'target' => 'sViewport=campaign&emotionId=' . $id,
            'template' => (string) $this->config()->get('routerCampaignTemplate'),
            'data' => ['campaign' => array_merge($emotions[0], $this->translated($shop, 'emotion', $id))],
        ];
    }

    /**
     * @return array{target: string, template: string, data: array<string, mixed>}|null
     */
    private function content(string $name, int $id, Shop $shop): ?array
    {
        $type = $this->contentTypes->get($name);
        if ($type === null || !$type->isShowInFrontend()) {
            return null;
        }
        $criteria = new Criteria();
        $criteria->loadAssociations = false;
        $criteria->loadTranslations = false;
        $criteria->calculateTotal = false;
        $criteria->filter = [['property' => 'id', 'value' => $id]];
        /** @var RepositoryInterface $repository */
        $repository = $this->container->get('shopware.bundle.content_type.' . $type->getInternalName());
        $items = $repository->findAll($criteria)->items;
        if ($items === []) {
            return null;
        }
        $context = $this->container->get(ContextServiceInterface::class)->createShopContext($shop->getId());
        // A copy: the core translates in place, and the next shop would start with the name of this one
        $type = $this->container->get(FrontendTypeTranslatorInterface::class)->translate(clone $type);

        return [
            'target' => sprintf('sViewport=%s&sAction=detail&id=%d', $type->getControllerName(), $id),
            'template' => $type->getSeoUrlTemplate(),
            'data' => [
                'type' => self::plain($type),
                'item' => $this->withLinkedRecords($type, array_merge($items[0], $this->translated($shop, $type->getTableName(), $id))),
                'context' => $context,
            ],
        ];
    }

    /**
     * Templates get the linked records instead of their numbers, as in sRewriteTable::createContentTypeUrls().
     *
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     */
    private function withLinkedRecords(Type $type, array $item): array
    {
        $resolvers = [];
        foreach ($type->getFields() as $field) {
            $kind = $field->getType();
            if ($kind instanceof ResolveableFieldInterface && !empty($item[$field->getName()])) {
                $resolvers[] = $kind::getResolver();
            }
        }
        if ($resolvers === []) {
            return $item;
        }
        // Both keep what they loaded, with the texts of the shop before
        $this->container->get(ContextServiceInterface::class)->initializeShopContext();
        foreach (array_unique($resolvers) as $resolver) {
            $this->container->set($resolver, null);
        }

        return (new TypeFieldResolver($this->container))->resolveFields($type, [$item])[0];
    }

    /**
     * Parent of a category below the main category of the shop, null for a category of another shop.
     */
    private function parentInShop(int $categoryId, Shop $shop): ?int
    {
        $row = $this->connection->fetchAssociative('SELECT parent, path FROM s_categories WHERE id = ?', [$categoryId]);
        $root = $shop->getCategory()?->getId();

        return $row !== false && $root !== null && str_contains((string) $row['path'], '|' . $root . '|') ? (int) $row['parent'] : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function translated(Shop $shop, string $objectType, int $id): array
    {
        return $this->translation->readWithFallback($shop->getId(), $shop->getFallback()?->getId() ?? 0, $objectType, $id);
    }

    /**
     * Whether another page or form made for this shop has the address; a record for all shops does not replace it.
     */
    private function isTaken(string $path, int $shopId, string $target): bool
    {
        $current = $this->connection->fetchOne(
            'SELECT org_path FROM s_core_rewrite_urls WHERE path = ? AND main = 1 AND subshopID = ? AND org_path <> ?',
            [$path, $shopId, $target]
        );
        foreach (['sViewport=forms&sFid=' => 's_cms_support', 'sViewport=custom&sCustom=' => 's_cms_static'] as $prefix => $table) {
            if (\is_string($current) && preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/D', $current, $match) === 1) {
                return !empty($this->connection->fetchOne('SELECT shop_ids FROM ' . $table . ' WHERE id = ?', [$match[1]]));
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(string $source, array $data): string
    {
        if ($source === '') {
            return '';
        }
        $template = $this->container->get('template');
        $variables = new Smarty_Data(null, $template);
        $variables->assign('sConfig', $this->config());
        $variables->assign('sRouter', $this->rewriteTable());
        $variables->assign('sCategoryStart', $this->container->get('shop')->getCategory()?->getId());
        $variables->assign($data);

        return StoredTemplates::fetch($template, $source, $variables);
    }

    private function rewriteTable(): sRewriteTable
    {
        $table = $this->container->get('modules')->getModule('RewriteTable');
        // Registers the Smarty functions of the templates
        $table->baseSetup();

        return $table;
    }

    private function config(): Shopware_Components_Config
    {
        return $this->container->get('config');
    }

    /**
     * @return array<string, mixed>
     */
    private static function plain(mixed $struct): array
    {
        $plain = json_decode((string) json_encode($struct), true);

        return \is_array($plain) ? $plain : [];
    }
}
