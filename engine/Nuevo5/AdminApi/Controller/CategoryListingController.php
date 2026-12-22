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
use Nuevo5\AdminApi\Category\CategoryCopies;
use Nuevo5\AdminApi\Category\CategoryListing;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sortings and filters of the listing of a category, and duplicating categories (docs/backend/category-articles.md).
 *
 * Privileges of the resource "category": "read", "update" and "create" (duplicating).
 */
final class CategoryListingController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_NAME = 255;

    public function __construct(private readonly CategoryListing $listing, private readonly CategoryCopies $copies)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/categories/{id}/listing', methods: ['GET'], name: 'categories.listing', acl: 'category:read', requirements: self::ID)]
    public function read(Request $request, AdminApiContext $context): array
    {
        return $this->listing->read(self::id($request));
    }

    /**
     * Only the fields sent are changed. An empty list stands for the sortings or filters of the shop. "changed" is
     * that of the category, as with PUT /categories/{id}.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/categories/{id}/listing', methods: ['PUT'], name: 'categories.listing.update', acl: 'category:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $this->listing->save(self::id($request), JsonBody::decode($request));

        return $this->listing->read(self::id($request));
    }

    /**
     * Gives all categories below the stored sortings or filters ("part") of this category.
     *
     * @return array{count: int}
     */
    #[AdminRoute(path: '/categories/{id}/listing/copy', methods: ['POST'], name: 'categories.listing.copy', acl: 'category:update', requirements: self::ID)]
    public function copyDown(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $errors = self::unknown($body, ['part']);
        $part = $body['part'] ?? null;
        if (!\in_array($part, [CategoryListing::PART_SORTINGS, CategoryListing::PART_FILTERS], true)) {
            $errors[] = ['field' => 'part', 'code' => $part === null ? 'required' : 'option'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['count' => $this->listing->copyDown(self::id($request), $part === CategoryListing::PART_SORTINGS ? CategoryListing::PART_SORTINGS : CategoryListing::PART_FILTERS)];
    }

    /**
     * Duplicates the category with everything below it into "parentId" (1: top level). Answers 201 if the copy is
     * complete, 202 with "runId" (GET /background-runs/category_copy/{runId}) if the worker finishes it.
     */
    #[AdminRoute(path: '/categories/{id}/duplicate', methods: ['POST'], name: 'categories.duplicate', acl: 'category:create', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $errors = self::unknown($body, ['parentId', 'name', 'active', 'copyArticles', 'copyManualSorting']);
        $parentId = $body['parentId'] ?? null;
        if (!\is_int($parentId) || $parentId < 1) {
            $errors[] = ['field' => 'parentId', 'code' => $parentId === null ? 'required' : 'type'];
        }
        $name = $body['name'] ?? null;
        if ($name !== null) {
            $code = match (true) {
                !\is_string($name) => 'type',
                trim($name) === '' => 'required',
                mb_strlen(trim($name)) > self::MAX_NAME => 'too_long',
                default => null,
            };
            if ($code !== null) {
                $errors[] = ['field' => 'name', 'code' => $code];
            }
        }
        foreach (['active', 'copyArticles', 'copyManualSorting'] as $flag) {
            if (isset($body[$flag]) && !\is_bool($body[$flag])) {
                $errors[] = ['field' => $flag, 'code' => 'type'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $created = $this->copies->create(
            self::id($request),
            (int) $parentId,
            \is_string($name) ? trim($name) : null,
            $body['active'] ?? null,
            $body['copyArticles'] ?? true,
            $body['copyManualSorting'] ?? false
        );

        return ResponseFactory::json($created, $created['runId'] === null ? 201 : 202);
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $known
     *
     * @return list<array{field: string, code: string}>
     */
    private static function unknown(array $body, array $known): array
    {
        return array_map(static fn (int|string $name): array => ['field' => (string) $name, 'code' => 'unknown'], array_values(array_diff(array_keys($body), $known)));
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }
}
