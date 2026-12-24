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

namespace Nuevo5\AdminApi\Attribute;

use Attribute;
use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Declares a method of an Admin API controller as an endpoint.
 *
 * The path is relative to the version prefix, e.g. "/me" becomes "/admin-api/v1/me".
 * Every route needs either an ACL rule ("resource:privilege"), ACL_AUTHENTICATED (any signed-in
 * backend user) or ACL_PUBLIC (no sign-in). There is no default: a route without a decision is rejected
 * when the routes are loaded.
 *
 * The method receives the request and the {@see \Nuevo5\AdminApi\Security\AdminApiContext}
 * and returns an array (sent as JSON) or a Symfony response.
 *
 * "query" lists the query parameters the route reads, by their root name ("filter" also allows "filter[active]=1").
 * Any other query parameter is answered with 400 before the method is called, so that a typo such as "search"
 * instead of "q" does not silently return an unfiltered list. Default: no query parameters.
 */
#[PluginApi]
#[Attribute(Attribute::TARGET_METHOD)]
final class AdminRoute
{
    public const ACL_PUBLIC = 'public';
    public const ACL_AUTHENTICATED = 'authenticated';

    /**
     * @param list<string>          $methods
     * @param array<string, string> $requirements regular expressions for path placeholders, e.g. ["id" => "[1-9][0-9]*"], so
     *                                            that "/customers/{id}" does not match "/customers/schema"
     * @param list<string>          $query        query parameters the route reads (root names, e.g. "filter" for
     *                                            "filter[active]"); all others are rejected with 400
     */
    public function __construct(
        public readonly string $path,
        public readonly array $methods,
        public readonly string $name,
        public readonly string $acl,
        public readonly int $version = 1,
        public readonly array $requirements = [],
        public readonly array $query = [],
    ) {
        if ($path === '' || $path[0] !== '/') {
            throw new InvalidArgumentException(sprintf('Admin API route "%s": the path must start with "/".', $name));
        }
        if ($methods === []) {
            throw new InvalidArgumentException(sprintf('Admin API route "%s": at least one HTTP method is required.', $name));
        }
        if (preg_match('/^[a-z0-9_.]+$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Admin API route "%s": the name may contain a-z, 0-9, "_" and "." only.', $name));
        }
        // Privileges of the core may be camel case, e.g. "order:deleteDocument"
        if ($acl !== self::ACL_PUBLIC && $acl !== self::ACL_AUTHENTICATED
            && preg_match('/^[a-z0-9_]+:[a-zA-Z0-9_]+$/', $acl) !== 1) {
            throw new InvalidArgumentException(sprintf('Admin API route "%s": acl must be "public", "authenticated" or "resource:privilege".', $name));
        }
        foreach ($query as $parameter) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $parameter) !== 1) {
                throw new InvalidArgumentException(sprintf('Admin API route "%s": query parameters are names of letters, digits and "_".', $name));
            }
        }
        if (\count(array_unique($query)) !== \count($query)) {
            throw new InvalidArgumentException(sprintf('Admin API route "%s": a query parameter is listed twice.', $name));
        }
        if ($version < 1) {
            throw new InvalidArgumentException(sprintf('Admin API route "%s": the version starts at 1.', $name));
        }
    }
}
