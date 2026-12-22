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

namespace Nuevo5\AdminApi\ListExport;

use LogicException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * A list of the Admin API that may be exported ({@see ListExport}), found by its path ({@see ExportableLists}).
 */
final class ExportableList
{
    /**
     * Parameters of the list the export sets itself.
     */
    private const PAGING = ['after', 'limit', 'page'];

    /**
     * @param array<string, mixed> $attributes values of the placeholders of the path, e.g. ["id" => "12"]
     * @param list<string>         $query      query parameters the list reads
     */
    public function __construct(
        public readonly string $path,
        public readonly string $route,
        public readonly ListExport $export,
        private readonly object $controller,
        private readonly string $method,
        private readonly string $acl,
        private readonly array $attributes,
        private readonly array $query,
    ) {
    }

    /**
     * May the caller read the list and export it? Same check as for a request to the list.
     */
    public function isAllowed(AdminApiContext $context): bool
    {
        foreach ([$this->acl, $this->export->acl] as $acl) {
            if ($acl === null || $acl === AdminRoute::ACL_PUBLIC || $acl === AdminRoute::ACL_AUTHENTICATED) {
                continue;
            }
            [$resource, $privilege] = explode(':', $acl, 2);
            $resource = (string) preg_replace_callback(
                '/\{(\w+)\}/',
                fn (array $match): string => strtolower((string) ($this->attributes[$match[1]] ?? '')),
                $resource
            );
            if (!$context->isAllowed($resource, $privilege)) {
                return false;
            }
        }

        return $context->isAuthenticated();
    }

    /**
     * Refuses parameters the list does not know, as a request to the list would.
     *
     * @param array<int|string, mixed> $parameters
     */
    public function checkQuery(array $parameters): void
    {
        $allowed = array_values(array_diff($this->query, self::PAGING));
        $unknown = array_values(array_diff(array_map('strval', array_keys($parameters)), $allowed));
        if ($unknown !== []) {
            throw ProblemException::unknownQueryParameters(
                array_map(static fn (string $name): string => mb_substr(mb_scrub($name, 'UTF-8'), 0, 64), \array_slice($unknown, 0, 20)),
                $allowed
            );
        }
    }

    /**
     * One page of the list. Without $count the list does not count its hits again (meta.total is 0), which would cost
     * as much as reading for every page of a large table.
     *
     * @param array<int|string, mixed> $parameters filters, search and sort
     *
     * @return array{data: list<array<string, mixed>>, total: int, next: string|null}
     */
    public function page(array $parameters, ?string $after, int $limit, bool $count, AdminApiContext $context): array
    {
        $request = Request::create('/v1' . $this->path, 'GET', ['limit' => (string) $limit] + ($after !== null ? ['after' => $after] : []) + $parameters);
        $request->attributes->add($this->attributes);
        $request->attributes->set(ListDefinition::ATTR_EXPORT, true);
        $request->attributes->set(ListDefinition::ATTR_COUNT, $count);

        $result = $this->controller->{$this->method}($request, $context);
        if (!\is_array($result) || !\is_array($result['data'] ?? null) || !\is_array($result['meta'] ?? null)) {
            throw new LogicException(\sprintf('The list "%s" does not answer rows with a list definition.', $this->route));
        }
        $next = $result['meta']['next'] ?? null;

        return [
            'data' => array_values($result['data']),
            'total' => (int) ($result['meta']['total'] ?? 0),
            'next' => \is_string($next) ? $next : null,
        ];
    }
}
