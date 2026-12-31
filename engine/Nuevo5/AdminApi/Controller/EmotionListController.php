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
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Emotion\EmotionList;
use Nuevo5\AdminApi\Emotion\EmotionStatus;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * List of the shopping worlds with the fields that can be changed there (docs/backend/emotions.md).
 */
final class EmotionListController
{
    public function __construct(
        private readonly EmotionList $emotions,
        private readonly EmotionStatus $status,
    ) {
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/emotions/schema', methods: ['GET'], name: 'emotions.schema', acl: 'emotion:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return EmotionList::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/emotions', methods: ['GET'], name: 'emotions.list', acl: 'emotion:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('einkaufswelten', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = EmotionList::definition();

        return $this->emotions->list($definition->parse($request));
    }

    /**
     * Changes "active" and "position". "changed" is "statusChanged" of the last read; 409 if someone else changed one of
     * the two in the meantime, unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotions/{id}/status', methods: ['PATCH'], name: 'emotions.status', acl: 'emotion:update', requirements: ['id' => '[1-9][0-9]{0,9}'])]
    public function status(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $warnings = $this->status->change($id, JsonBody::decode($request), $context);

        return $this->emotions->row($id) + ['warnings' => $warnings];
    }
}
