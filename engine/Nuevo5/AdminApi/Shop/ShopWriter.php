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

namespace Nuevo5\AdminApi\Shop;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Api\Resource\Shop as ShopResource;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Currency;
use Shopware\Models\Shop\Shop;

/**
 * Saves shops with the shop resource of the REST API, so that plugins get the same events, and clears the caches a
 * change makes outdated.
 */
final class ShopWriter
{
    /**
     * SEO URLs have to be created again
     */
    public const NOTICE_SEO_URLS = 'seo_urls';

    public const NOTICE_CACHE_FAILED = 'cache_failed';

    /**
     * @param Closure(): ShopResource $shops
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Closure $shops,
        private readonly ShopRemoval $removal,
        private readonly CacheCleaner $cacheCleaner,
    ) {
    }

    /**
     * Call it in a transaction.
     *
     * @return int ID of the shop
     */
    public function save(ShopData $shop): int
    {
        $parameters = $this->parameters($shop);
        if ($shop->id === null) {
            return (int) ($this->shops)()->create($parameters)->getId();
        }
        if ($shop->mainId !== null) {
            // A language shop has none of its own: they go to the new main shop
            $this->connection->update('s_core_shops', ['main_id' => $shop->mainId], ['main_id' => $shop->id]);
        }
        $model = $this->models->find(Shop::class, $shop->id);
        if ($model !== null) {
            // It can be loaded already, with values from before the lock
            $this->models->refresh($model);
        }
        ($this->shops)()->update($shop->id, $parameters);

        return $shop->id;
    }

    /**
     * Call it in a transaction, after the check that nothing blocks it.
     */
    public function delete(int $id): void
    {
        $shop = $this->models->find(Shop::class, $id) ?? throw ProblemException::notFound('Unknown shop.');
        $this->removal->removeAssignments($id);
        // Not with the resource: that calls ShopDeletion
        $this->models->remove($shop);
        $this->models->flush();
    }

    /**
     * Call it after the transaction.
     *
     * @param ShopData|null $old null: new shop
     * @param ShopData|null $new null: deleted
     *
     * @return list<self::NOTICE_*>
     */
    public function clearCaches(?ShopData $old, ?ShopData $new): array
    {
        $caches = [CacheCleaner::CONFIG, CacheCleaner::HTTP];
        $urls = static fn (?ShopData $shop): ?array => $shop === null ? null
            : [$shop->mainId, $shop->active, $shop->host, $shop->basePath, $shop->baseUrl, $shop->categoryId, $shop->localeId, $shop->fallbackId, $shop->pageGroupIds];
        $design = static fn (?ShopData $shop): ?array => $shop === null ? null : [$shop->mainId, $shop->active, $shop->templateId, $shop->localeId];
        $urlsChanged = $urls($old) !== $urls($new);
        if ($urlsChanged) {
            array_push($caches, CacheCleaner::SEARCH, CacheCleaner::ROUTER);
        }
        if ($design($old) !== $design($new)) {
            array_push($caches, CacheCleaner::TEMPLATE, CacheCleaner::THEME);
        }
        $result = $this->cacheCleaner->clear($caches);
        $notices = $urlsChanged && $new?->active === true ? [self::NOTICE_SEO_URLS] : [];
        if ($result === null || $result['failed'] !== []) {
            $notices[] = self::NOTICE_CACHE_FAILED;
        }

        return $notices;
    }

    /**
     * @return array<string, mixed> parameters of the shop resource
     */
    private function parameters(ShopData $shop): array
    {
        $parameters = [
            'name' => $shop->name,
            'title' => self::optional($shop->title),
            'position' => $shop->position,
            'active' => $shop->active,
            'host' => self::optional($shop->host),
            'basePath' => self::optional($shop->basePath),
            'baseUrl' => self::optional($shop->baseUrl),
            'hosts' => implode("\n", $shop->aliases),
            'secure' => $shop->secure,
            'customerScope' => $shop->customerScope,
            'categoryId' => $shop->categoryId,
            'localeId' => $shop->localeId,
            'currencyId' => $shop->currencyId,
            'customerGroupId' => $shop->customerGroupId,
            'fallbackId' => $shop->fallbackId,
            'currencies' => $this->models->getRepository(Currency::class)->findBy(['id' => $shop->currencyIds]),
            'pages' => $shop->pageGroupIds,
        ];
        // The resource ignores an empty ID, the shop itself takes null
        foreach (['mainId' => 'main', 'templateId' => 'template', 'documentTemplateId' => 'documentTemplate'] as $field => $association) {
            $parameters += $shop->{$field} !== null ? [$field => $shop->{$field}] : [$association => null];
        }

        return $parameters;
    }

    private static function optional(string $value): ?string
    {
        return $value !== '' ? $value : null;
    }
}
