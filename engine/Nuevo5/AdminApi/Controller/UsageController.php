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
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Symfony\Component\HttpFoundation\Request;

/**
 * Preview before deleting: which records use the given ones (docs/admin-api/shared-records.md). Deleting checks again.
 */
final class UsageController
{
    private const MAX_IDS = 100;

    public function __construct(private readonly UsageCheck $check, private readonly EntityTypeRegistry $types)
    {
    }

    /**
     * Needs the right to read the type in the path.
     *
     * @return array{data: list<array<string, mixed>>, missing: list<int>}
     */
    #[AdminRoute(path: '/usages/{type}', methods: ['GET'], name: 'usages.get', acl: AdminRoute::ACL_AUTHENTICATED, requirements: ['type' => '[a-z][a-z0-9-]{0,99}'], query: ['ids'])]
    public function list(Request $request, AdminApiContext $context): array
    {
        $name = (string) $request->attributes->get('type');
        $type = $this->types->get($name);
        if ($type === null || !$this->check->supports($name)) {
            throw ProblemException::notFound('No usages for this type of record.');
        }
        RegisteredRights::assert($context, $type->rights());
        $ids = QueryValue::ids($request, 'ids', self::MAX_IDS) ?? throw ProblemException::badRequest('"ids[]" is required.');

        $existing = array_map(static fn (EntityItem $item): int => $item->id, $type->resolve($ids, 'id'));
        $found = array_values(array_intersect($ids, $existing));
        $data = [];
        foreach ($found !== [] ? $this->check->describe($name, $found, $context) : [] as $id => $described) {
            $data[] = ['id' => $id] + $described;
        }

        return ['data' => $data, 'missing' => array_values(array_diff($ids, $existing))];
    }
}
