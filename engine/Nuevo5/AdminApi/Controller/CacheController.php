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
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Cache\CacheOverview;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Symfony\Component\HttpFoundation\Request;

/**
 * Overview of the caches and the common endpoint to clear them (docs/admin-api/caches.md).
 *
 * @phpstan-import-type CacheInfo from CacheOverview
 */
final class CacheController
{
    public function __construct(private readonly CacheCleaner $cleaner, private readonly CacheOverview $overview)
    {
    }

    /**
     * @return array{data: list<CacheInfo>}
     */
    #[AdminRoute(path: '/caches', methods: ['GET'], name: 'caches.list', acl: 'performance:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->overview->all()];
    }

    /**
     * Several rights open this endpoint, so the route itself only requires a signed-in user.
     *
     * @return array{cleared: list<string>, failed: list<string>}
     */
    #[AdminRoute(path: '/caches/clear', methods: ['POST'], name: 'caches.clear', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function clear(Request $request, AdminApiContext $context): array
    {
        RegisteredRights::assert($context, CacheCleaner::RIGHTS);

        $result = $this->cleaner->clear(self::selection(JsonBody::decode($request)));
        if ($result === null) {
            throw new ProblemException(409, 'Conflict', 'Another request is clearing caches.', extensions: ['code' => 'running']);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private static function selection(array $body): array
    {
        if (array_diff(array_keys($body), ['caches']) !== []) {
            throw ProblemException::badRequest('The body may only contain "caches".');
        }
        if (!\array_key_exists('caches', $body)) {
            return CacheCleaner::SHOP;
        }
        $caches = $body['caches'];
        if (!\is_array($caches) || !array_is_list($caches)) {
            throw ProblemException::invalidFields([['field' => 'caches', 'code' => 'type']]);
        }
        if ($caches === []) {
            throw ProblemException::invalidFields([['field' => 'caches', 'code' => 'required']]);
        }
        foreach ($caches as $cache) {
            if (!\in_array($cache, CacheCleaner::ALL, true)) {
                throw ProblemException::invalidFields([['field' => 'caches', 'code' => 'option']]);
            }
        }

        return array_values(array_unique($caches));
    }
}
