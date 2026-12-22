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

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Sitemap\SitemapEntries;
use Nuevo5\AdminApi\Sitemap\SitemapStatus;
use Symfony\Component\HttpFoundation\Request;

/**
 * Sitemap: state per shop, own addresses and exclusions (docs/admin-api/caches.md). How often it is generated is one of
 * the performance settings.
 *
 * @phpstan-import-type CustomUrl from SitemapEntries
 * @phpstan-import-type Exclusion from SitemapEntries
 * @phpstan-import-type ShopSitemap from SitemapStatus
 */
final class SitemapController
{
    public function __construct(private readonly SitemapEntries $entries, private readonly SitemapStatus $status)
    {
    }

    /**
     * @return array{data: list<ShopSitemap>}
     */
    #[AdminRoute(path: '/sitemap/shops', methods: ['GET'], name: 'sitemap.shops', acl: 'performance:read')]
    public function shops(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->status->shops()];
    }

    /**
     * @return array{changed: string, items: list<CustomUrl>}
     */
    #[AdminRoute(path: '/sitemap/custom-urls', methods: ['GET'], name: 'sitemap.custom_urls', acl: 'performance:read')]
    public function customUrls(Request $request, AdminApiContext $context): array
    {
        return $this->entries->customUrls();
    }

    /**
     * @return array{changed: string, items: list<CustomUrl>}
     */
    #[AdminRoute(path: '/sitemap/custom-urls', methods: ['PUT'], name: 'sitemap.custom_urls.update', acl: 'performance:update')]
    public function updateCustomUrls(Request $request, AdminApiContext $context): array
    {
        return $this->entries->saveCustomUrls(JsonBody::decode($request));
    }

    /**
     * @return array{changed: string, items: list<Exclusion>}
     */
    #[AdminRoute(path: '/sitemap/exclusions', methods: ['GET'], name: 'sitemap.exclusions', acl: 'performance:read')]
    public function exclusions(Request $request, AdminApiContext $context): array
    {
        return $this->entries->exclusions();
    }

    /**
     * @return array{changed: string, items: list<Exclusion>}
     */
    #[AdminRoute(path: '/sitemap/exclusions', methods: ['PUT'], name: 'sitemap.exclusions.update', acl: 'performance:update')]
    public function updateExclusions(Request $request, AdminApiContext $context): array
    {
        return $this->entries->saveExclusions(JsonBody::decode($request));
    }
}
