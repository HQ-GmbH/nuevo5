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

use Enlight_Event_EventManager;
use Psr\Log\LoggerInterface;
use Shopware\Components\CacheManager;
use Throwable;

/**
 * Renews the pages of the shop after a change: single pages of the HTTP cache and single SEO URLs instead of the
 * whole cache. Call it after the commit. An error is logged and never reaches the caller, because the change is
 * saved already.
 */
final class ContentRefresh
{
    /**
     * More articles at once clear the whole HTTP cache
     */
    public const MAX_SINGLE = 100;

    public function __construct(
        private readonly Enlight_Event_EventManager $events,
        private readonly CacheManager $cacheManager,
        private readonly SeoUrls $seoUrls,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function article(int $id): void
    {
        $this->invalidate('a', $id);
    }

    /**
     * Also the pages of a blog category and its articles.
     */
    public function category(int $id): void
    {
        $this->invalidate('c', $id);
    }

    public function emotion(int $id): void
    {
        $this->invalidate('e', $id);
    }

    /**
     * Sliders and lists that load the articles of a product stream on their own, on any page. The pages of its
     * categories and shopping worlds have their own ids.
     */
    public function productStream(int $id): void
    {
        $this->invalidate('ps', $id);
    }

    public function shopPage(int $id): void
    {
        $this->invalidate('s', $id);
    }

    public function form(int $id): void
    {
        $this->invalidate('f', $id);
    }

    /**
     * @param array<int> $ids
     */
    public function articles(array $ids): void
    {
        $ids = array_unique($ids);
        if (\count($ids) > self::MAX_SINGLE) {
            $this->everything();

            return;
        }
        foreach ($ids as $id) {
            $this->article($id);
        }
    }

    /**
     * Whole HTTP cache, for changes that concern every page, e.g. taxes, currencies and customer groups.
     */
    public function everything(): void
    {
        $this->attempt('HTTP cache', function (): void {
            $this->cacheManager->clearHttpCache();
        });
    }

    /**
     * Writes the SEO URL of a record again: "manufacturer", "category", "blog-article", "shop-page", "form",
     * "emotion" or "content-type-<name>". A shop id also covers the shops that fall back to this shop; null means
     * every shop.
     *
     * Registers the shops as resources of the running request, like the SEO jobs of the core do, so call it last.
     */
    public function seo(string $kind, int $id, ?int $shopId = null): void
    {
        $this->attempt('SEO URL ' . $kind . ' ' . $id, function () use ($kind, $id, $shopId): void {
            $this->seoUrls->write($kind, $id, $shopId);
        });
    }

    private function invalidate(string $prefix, int $id): void
    {
        $this->attempt('HTTP cache ' . $prefix . $id, function () use ($prefix, $id): void {
            $this->events->notify('Shopware_Plugins_HttpCache_InvalidateCacheId', ['cacheId' => $prefix . $id]);
        });
    }

    /**
     * @param callable(): void $refresh
     */
    private function attempt(string $what, callable $refresh): void
    {
        try {
            $refresh();
        } catch (Throwable $exception) {
            // Without the message: it can contain texts of the record
            $this->logger->error('Refreshing the shop after a change failed.', [
                'what' => $what,
                'exception' => $exception::class,
                'at' => basename($exception->getFile()) . ':' . $exception->getLine(),
            ]);
        }
    }
}
