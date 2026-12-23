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

namespace Nuevo5\AdminApi\Routing;

use InvalidArgumentException;

/**
 * Paths of the new backend and of the Admin API below the base path of the installation,
 * configurable in config.php under "admin" (docs/BACKEND-ARCHITEKTUR.md).
 */
final class AdminPaths
{
    /**
     * Path segments the Admin API and the new backend must not use, because the shop already uses them.
     */
    private const RESERVED = ['api', 'backend', 'frontend', 'widgets', 'recovery', 'web', 'media', 'files', 'templates',
        'themes', 'engine', 'custom', 'var', 'vendor', 'bin', 'sitemap', 'robots', 'admin-app', 'build', 'docs',
        'tests', 'snippets', 'tools', 'plugin-sdk', 'sbom', 'licenses', 'shopware'];

    private readonly string $adminPath;

    private readonly string $apiPath;

    /**
     * @param array{path?: string, api_path?: string} $config
     */
    public function __construct(array $config)
    {
        $this->adminPath = self::validate((string) ($config['path'] ?? 'admin'), 'admin.path');
        $this->apiPath = self::validate((string) ($config['api_path'] ?? 'admin-api'), 'admin.api_path');
        if ($this->adminPath === $this->apiPath) {
            throw new InvalidArgumentException('config.php: admin.path and admin.api_path must differ.');
        }
    }

    public function getAdminPath(): string
    {
        return $this->adminPath;
    }

    public function getApiPath(): string
    {
        return $this->apiPath;
    }

    /**
     * True for the first segment of a path that belongs to the shop software, so no shop can have it as virtual path.
     */
    public function isReserved(string $segment): bool
    {
        return $segment === $this->adminPath || $segment === $this->apiPath || \in_array($segment, self::RESERVED, true);
    }

    /**
     * True for "/<api_path>" and everything below it; $pathInfo is relative to the base path.
     */
    public function isApiRequest(string $pathInfo): bool
    {
        $prefix = '/' . $this->apiPath;

        return $pathInfo === $prefix || str_starts_with($pathInfo, $prefix . '/');
    }

    /**
     * True for "/<path>" and everything below it (page of the new backend); $pathInfo is relative to the base path.
     */
    public function isAdminRequest(string $pathInfo): bool
    {
        $prefix = '/' . $this->adminPath;

        return $pathInfo === $prefix || str_starts_with($pathInfo, $prefix . '/');
    }

    /**
     * Path below the Admin API prefix, e.g. "/v1/me" for "/admin-api/v1/me".
     */
    public function stripApiPrefix(string $pathInfo): string
    {
        $rest = substr($pathInfo, \strlen('/' . $this->apiPath));

        return $rest === '' ? '/' : $rest;
    }

    /**
     * Cookie path of the Admin API, e.g. "/shop/admin-api/" for the base URL "/shop".
     */
    public function getApiCookiePath(string $baseUrl): string
    {
        return rtrim($baseUrl, '/') . '/' . $this->apiPath . '/';
    }

    /**
     * Cookie path of the Ext JS backend session, as set by the backend auth plugin.
     */
    public static function getLegacyBackendCookiePath(string $baseUrl): string
    {
        return rtrim($baseUrl, '/') . '/backend/';
    }

    private static function validate(string $segment, string $key): string
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $segment) !== 1) {
            throw new InvalidArgumentException(sprintf('config.php: %s must be one path segment of lower case letters, digits and hyphens.', $key));
        }
        if (\in_array($segment, self::RESERVED, true)) {
            throw new InvalidArgumentException(sprintf('config.php: %s must not be "%s", the shop uses this path.', $key, $segment));
        }

        return $segment;
    }
}
