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
use Nuevo5\AdminApi\Entity\EntityItem;
use Nuevo5\AdminApi\Entity\EntityQuery;
use Nuevo5\AdminApi\Entity\EntityType;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Entity\InvalidEntityFilterException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\HttpFoundation\Request;

/**
 * Record search for selection fields and names of stored ids (docs/admin-api/shared-records.md). The right depends
 * on the type in the path, so the route requires a signed-in user and the controller checks the right of the type
 * before it reads anything.
 */
final class EntityController
{
    private const TYPE = ['type' => '[a-z][a-z0-9-]{0,99}'];

    private const MAX_VALUES = 100;

    private const MAX_PAGE = 100000;

    public function __construct(
        private readonly EntityTypeRegistry $types,
        private readonly Shopware_Components_Snippet_Manager $snippets,
    ) {
    }

    /**
     * Types the user may search.
     *
     * @return array{data: list<array{type: string, label: string|null, keys: list<string>, filters: list<string>, tree: bool, plugin: string|null}>}
     */
    #[AdminRoute(path: '/entities', methods: ['GET'], name: 'entities.types', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function types(Request $request, AdminApiContext $context): array
    {
        $locale = $this->useLocale($context);
        $types = [];
        foreach ($this->types->all() as $name => $type) {
            if (RegisteredRights::isAllowed($context, $type->rights())) {
                $types[] = [
                    'type' => $name,
                    'label' => $type->label($locale),
                    'keys' => $type->keys(),
                    'filters' => $type->filters(),
                    'tree' => $name === 'category',
                    'plugin' => self::plugin($type),
                ];
            }
        }

        return ['data' => $types];
    }

    /**
     * Searches records of a type, or returns the records of stored values ("ids[]").
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/entities/{type}', methods: ['GET'], name: 'entities.search', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::TYPE, query: ['filter', 'ids', 'key', 'limit', 'page', 'q'])]
    public function search(Request $request, AdminApiContext $context): array
    {
        $type = $this->types->get((string) $request->attributes->get('type')) ?? throw ProblemException::notFound('Unknown type of record.');
        RegisteredRights::assert($context, $type->rights());
        $locale = $this->useLocale($context);

        $key = $request->query->all()['key'] ?? 'id';
        if (($key !== 'id' && $key !== 'number') || !\in_array($key, $type->keys(), true)) {
            throw ProblemException::badRequest('"key" must be one of: ' . implode(', ', $type->keys()) . '.');
        }
        if ($request->query->has('ids')) {
            if ($request->query->has('q') || $request->query->has('page') || $request->query->has('limit') || $request->query->has('filter')) {
                throw ProblemException::badRequest('"ids[]" cannot be combined with "q", "page", "limit" or "filter".');
            }

            return $this->resolve($type, $request, $key);
        }

        $search = new EntityQuery(
            QueryValue::text($request, 'q', 100) ?? '',
            QueryValue::int($request, 'page', 1, 1, self::MAX_PAGE),
            QueryValue::int($request, 'limit', EntityQuery::DEFAULT_LIMIT, 1, EntityQuery::MAX_LIMIT),
            self::filters($type, $request->query->all()['filter'] ?? []),
            $key,
            $locale
        );
        try {
            $page = $type->search($search);
        } catch (InvalidEntityFilterException $exception) {
            throw ProblemException::badRequest($exception->getMessage());
        }

        return [
            'data' => array_map(static fn (EntityItem $item): array => $item->toArray(), $page->items),
            'meta' => ['total' => $page->total, 'page' => $search->page, 'limit' => $search->limit],
        ];
    }

    /**
     * @return array{data: list<array<string, mixed>>, missing: list<int|string>}
     */
    private function resolve(EntityType $type, Request $request, string $key): array
    {
        $values = $key === 'id'
            ? QueryValue::ids($request, 'ids', self::MAX_VALUES) ?? []
            : QueryValue::texts($request, 'ids', self::MAX_VALUES, 255) ?? [];
        $items = [];
        foreach ($type->resolve($values, $key) as $item) {
            // The database compares numbers without case
            $items[mb_strtolower((string) $item->value)] = $item;
        }
        $data = [];
        $missing = [];
        foreach ($values as $value) {
            $item = $items[mb_strtolower((string) $value)] ?? null;
            if ($item === null) {
                $missing[] = $value;
            } else {
                $data[] = $item->withValue($value)->toArray();
            }
        }

        return ['data' => $data, 'missing' => $missing];
    }

    /**
     * filter[<name>][eq]=<value>
     *
     * @return array<string, string>
     */
    private static function filters(EntityType $type, mixed $input): array
    {
        if (!\is_array($input)) {
            throw ProblemException::badRequest('Filters have the form filter[<name>][eq]=<value>.');
        }
        $filters = [];
        foreach ($input as $name => $condition) {
            if (!\in_array($name, $type->filters(), true)) {
                throw ProblemException::badRequest(sprintf(
                    'Unknown filter. Allowed: %s.',
                    $type->filters() !== [] ? implode(', ', $type->filters()) : 'none'
                ));
            }
            if (!\is_array($condition) || array_keys($condition) !== ['eq'] || !\is_string($condition['eq'])) {
                throw ProblemException::badRequest('Filters have the form filter[<name>][eq]=<value>.');
            }
            $filters[$name] = $condition['eq'];
        }

        return $filters;
    }

    /**
     * Texts of the types in the language of the user.
     */
    private function useLocale(AdminApiContext $context): string
    {
        $locale = $context->getIdentity()->locale ?? null;
        if (!$locale instanceof Locale) {
            return 'en_GB';
        }
        $this->snippets->setLocale($locale);

        return $locale->getLocale();
    }

    /**
     * Name of the plugin a type comes from: the first part of the class name.
     */
    private static function plugin(EntityType $type): ?string
    {
        $namespace = explode('\\', $type::class)[0];

        return \in_array($namespace, ['Nuevo5', 'Shopware'], true) ? null : $namespace;
    }
}
