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
use Nuevo5\AdminApi\Form\ArticleTranslationInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\ArticlePreview\ArticlePreviewService;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Repository as ShopRepository;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;

/**
 * SEO and preview of an article in the shop (step C3c10, docs/BACKEND-ARCHITEKTUR.md).
 *
 * SEO: per active shop the SEO addresses of the article (s_core_rewrite_urls, read only; they are created by the SEO
 * refresh of the core as before) and the name and meta information the shop shows: translation of the shop, else of
 * its fallback shop, else the original. Changed in the master data (original) or the translations.
 *
 * Preview: a one-time link into the chosen shop ({@see ArticlePreviewService}) instead of the backend session of the
 * Ext JS module; also for inactive articles. Privilege "article" / "read", as the preview button there; only for
 * signed-in backend users with a session, not for integrations with an access token.
 */
final class ArticleSeoController
{
    /**
     * At most so many addresses per shop (the newest first after the main one); older ones redirect to it.
     */
    public const MAX_URLS = 10;

    /**
     * Fields the shop uses for the title and the meta tags of the article page.
     */
    public const SEO_FIELDS = ['name', 'metaTitle', 'description', 'keywords'];

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Shopware_Components_Translation $translation,
        private readonly ArticlePreviewService $preview,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/seo', methods: ['GET'], name: 'articles.seo', acl: 'article:read', requirements: self::ID)]
    public function seo(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $article = $this->connection->fetchAssociative('SELECT name, description, keywords, metaTitle, active FROM s_articles WHERE id = ?', [$id]);
        if ($article === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $original = [];
        foreach (self::SEO_FIELDS as $name) {
            $value = $article[$name];
            $original[$name] = \is_string($value) && trim($value) !== '' ? $value : null;
        }

        $urls = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT subshopID, path, main FROM s_core_rewrite_urls WHERE org_path = ? ORDER BY main DESC, id DESC',
            ['sViewport=detail&sArticle=' . $id]
        );
        foreach ($rows as $row) {
            $urls[(int) $row['subshopID']][] = ['path' => (string) $row['path'], 'main' => (int) $row['main'] === 1];
        }

        $translations = [];
        $shops = [];
        foreach ($this->activeShops() as $row) {
            $shop = $this->shop($row['id']);
            if ($shop === null) {
                continue;
            }
            $base = self::shopUrl($shop, $request);
            $own = $row['default'] ? [] : ($translations[$row['id']] ??= $this->read($row['id'], $id));
            $fallbackId = $row['fallbackId'];
            $fallback = $fallbackId !== null && $fallbackId !== $row['id'] ? ($translations[$fallbackId] ??= $this->read($fallbackId, $id)) : [];
            $texts = [];
            foreach (self::SEO_FIELDS as $name) {
                $texts[$name] = ArticleTranslationInput::effective($own, $fallback, $original[$name], $name);
            }
            $shops[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'default' => $row['default'],
                'mainId' => $row['mainId'],
                'locale' => $row['locale'],
                'fallbackName' => $row['fallbackName'],
                'inShop' => $this->inShop($id, $row['categoryId']),
                'urls' => array_map(
                    static fn (array $url): array => $url + ['url' => $base . '/' . ltrim($url['path'], '/')],
                    \array_slice($urls[$row['id']] ?? [], 0, self::MAX_URLS)
                ),
                'texts' => $texts,
            ];
        }

        return [
            'active' => (int) $article['active'] === 1,
            'shops' => $shops,
            'canPreview' => self::canPreview($context),
        ];
    }

    /**
     * One-time link (60 seconds) that shows the article in the chosen shop ("shopId", default: the default shop),
     * also if the article is inactive.
     *
     * @return array{url: string, expiresIn: int, shop: array{id: int, name: string}, active: bool, inShop: bool}
     */
    #[AdminRoute(path: '/articles/{id}/preview', methods: ['POST'], name: 'articles.preview', acl: 'article:read', requirements: self::ID)]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $identity = $context->getIdentity();
        $userId = (int) ($identity->id ?? 0);
        if (!self::canPreview($context) || $userId < 1) {
            throw ProblemException::forbidden('Only signed-in backend users can open the preview.');
        }

        $id = (int) $request->attributes->get('id');
        $active = $this->preview->isActive($id);
        if ($active === null) {
            throw ProblemException::notFound('Unknown article.');
        }

        $body = JsonBody::decode($request);
        $shopId = $body['shopId'] ?? null;
        foreach (array_keys($body) as $key) {
            if ($key !== 'shopId') {
                throw ProblemException::invalidFields([['field' => (string) $key, 'code' => 'unknown']]);
            }
        }
        if ($shopId !== null && !\is_int($shopId)) {
            throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'type']]);
        }
        $shopId ??= (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $shop = $this->shop($shopId);
        if ($shop === null) {
            throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'not_found']]);
        }

        $token = $this->preview->issue($userId, $id, (int) $shop->getId(), $request);

        return [
            'url' => self::shopUrl($shop, $request) . '/articlepreview?' . http_build_query(['articleId' => $id, 'token' => $token, '__shop' => (int) $shop->getId()]),
            'expiresIn' => ArticlePreviewService::TTL,
            'shop' => ['id' => (int) $shop->getId(), 'name' => (string) $shop->getName()],
            'active' => $active,
            'inShop' => $this->inShop($id, (int) $shop->getCategory()?->getId()),
        ];
    }

    private static function canPreview(AdminApiContext $context): bool
    {
        return $context->getIntegrationTokenId() === null && $context->getSession() !== null;
    }

    /**
     * Base URL of the shop or language shop without trailing slash; the host of the request if the shop has none
     * (as Shopware_Controllers_Backend_Customer::performOrderAction() and the customer login of step C3a8).
     */
    private static function shopUrl(Shop $shop, Request $request): string
    {
        $host = (string) $shop->getHost();
        $origin = $host !== ''
            ? ($shop->getSecure() ? 'https://' : 'http://') . $host
            : $request->getSchemeAndHttpHost();

        return $origin . rtrim((string) $shop->getBaseUrl(), '/');
    }

    /**
     * Active shops, main shops first, each followed by its language shops.
     *
     * @return list<array{id: int, name: string, default: bool, mainId: int|null, locale: string|null, fallbackId: int|null, fallbackName: string|null, categoryId: int}>
     */
    private function activeShops(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, s.`default`, s.main_id, s.fallback_id, s.category_id, l.locale, f.name AS fallback_name
             FROM s_core_shops s
             LEFT JOIN s_core_locales l ON l.id = s.locale_id
             LEFT JOIN s_core_shops f ON f.id = s.fallback_id
             WHERE s.active = 1
             ORDER BY s.`default` DESC, COALESCE(s.main_id, s.id), s.main_id IS NOT NULL, s.position, s.id'
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'default' => (int) $row['default'] === 1,
            'mainId' => $row['main_id'] !== null ? (int) $row['main_id'] : null,
            'locale' => \is_string($row['locale']) ? $row['locale'] : null,
            'fallbackId' => $row['fallback_id'] !== null ? (int) $row['fallback_id'] : null,
            'fallbackName' => \is_string($row['fallback_name']) ? $row['fallback_name'] : null,
            'categoryId' => (int) $row['category_id'],
        ], $rows);
    }

    private function shop(int $shopId): ?Shop
    {
        /** @var ShopRepository $shops */
        $shops = $this->models->getRepository(Shop::class);

        return $shops->getActiveById($shopId);
    }

    /**
     * Whether the article is in a category of the shop; otherwise the shop shows its error page.
     */
    private function inShop(int $articleId, int $categoryId): bool
    {
        return $categoryId > 0
            && $this->connection->fetchOne('SELECT 1 FROM s_articles_categories_ro WHERE articleID = ? AND categoryID = ? LIMIT 1', [$articleId, $categoryId]) !== false;
    }

    /**
     * @return array<mixed>
     */
    private function read(int $shopId, int $articleId): array
    {
        $stored = $this->translation->read($shopId, 'article', $articleId);

        return \is_array($stored) ? $stored : [];
    }
}
