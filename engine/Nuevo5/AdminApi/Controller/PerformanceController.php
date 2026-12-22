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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Performance\PerformanceSettings;
use Nuevo5\AdminApi\Performance\ProductionMode;
use Nuevo5\AdminApi\Performance\SystemChecks;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Settings\SettingsStore;
use Shopware\Models\Shop\Locale;
use Symfony\Component\HttpFoundation\Request;

/**
 * Production mode, checks of the server and the performance settings per shop (docs/admin-api/caches.md). Privileges
 * as in Shopware_Controllers_Backend_Performance.
 *
 * @phpstan-import-type ShopInfo from PerformanceSettings
 */
final class PerformanceController
{
    public function __construct(
        private readonly ProductionMode $mode,
        private readonly SystemChecks $checks,
        private readonly PerformanceSettings $settings,
    ) {
    }

    /**
     * @return array{available: bool, active: bool, serverEnabled: bool}
     */
    #[AdminRoute(path: '/performance/mode', methods: ['GET'], name: 'performance.mode', acl: 'performance:read')]
    public function mode(Request $request, AdminApiContext $context): array
    {
        return $this->mode->state();
    }

    /**
     * @return array{available: bool, active: bool, serverEnabled: bool}
     */
    #[AdminRoute(path: '/performance/mode', methods: ['PUT'], name: 'performance.mode.update', acl: 'performance:update')]
    public function setMode(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        if (array_keys($body) !== ['active'] || !\is_bool($body['active'])) {
            throw ProblemException::badRequest('The body must be {"active": true} or {"active": false}.');
        }
        if (!$this->mode->set($body['active'])) {
            throw new ProblemException(409, 'Conflict', 'The plugin "HttpCache" is missing.', extensions: ['code' => 'plugin_missing']);
        }

        return $this->mode->state();
    }

    /**
     * @return array{data: list<array{name: string, status: string, value: string|null}>}
     */
    #[AdminRoute(path: '/performance/checks', methods: ['GET'], name: 'performance.checks', acl: 'performance:read')]
    public function checks(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->checks->all()];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/performance/settings', methods: ['GET'], name: 'performance.settings', acl: 'performance:read', query: ['shopId'])]
    public function settings(Request $request, AdminApiContext $context): array
    {
        return $this->settings->read($this->shop($request), self::language($context));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/performance/settings', methods: ['PUT'], name: 'performance.settings.update', acl: 'performance:update', query: ['shopId'])]
    public function updateSettings(Request $request, AdminApiContext $context): array
    {
        return $this->settings->save($this->shop($request), JsonBody::decode($request), self::language($context));
    }

    /**
     * @return ShopInfo
     */
    private function shop(Request $request): array
    {
        $value = $request->query->get('shopId') ?? (string) SettingsStore::DEFAULT_SHOP_ID;
        $shop = \is_string($value) && ctype_digit($value) ? $this->settings->shop((int) $value) : null;
        if ($shop === null) {
            throw ProblemException::badRequest('"shopId" must be the id of a shop.');
        }

        return $shop;
    }

    private static function language(AdminApiContext $context): string
    {
        $locale = $context->getIdentity()->locale ?? null;

        return $locale instanceof Locale ? $locale->getLocale() : 'en_GB';
    }
}
