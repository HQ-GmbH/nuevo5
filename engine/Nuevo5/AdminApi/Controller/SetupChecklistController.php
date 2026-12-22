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
use Nuevo5\AdminApi\Form\TextInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Setup\SetupChecklist;
use Nuevo5\AdminApi\Setup\SetupItem;
use Nuevo5\AdminApi\Setup\SetupItems;
use Nuevo5\AdminApi\Setup\SetupSkips;
use Symfony\Component\HttpFoundation\Request;

/**
 * Setup checklist (docs/backend/setup-checklist.md). Every answer is the whole list, as one item can depend on others.
 *
 * @phpstan-import-type Entry from SetupChecklist
 * @phpstan-import-type Counts from SetupChecklist
 */
final class SetupChecklistController
{
    public function __construct(
        private readonly SetupChecklist $checklist,
        private readonly SetupItems $items,
        private readonly SetupSkips $skips,
    ) {
    }

    /**
     * @return array{complete: bool, counts: Counts, items: list<Entry>}
     */
    #[AdminRoute(path: '/setup-checklist', methods: ['GET'], name: 'setup_checklist.read', acl: 'config:read')]
    public function read(Request $request, AdminApiContext $context): array
    {
        return $this->checklist->read($context);
    }

    /**
     * Hides an item that this shop does not need; the reason is for the colleagues.
     *
     * @return array{complete: bool, counts: Counts, items: list<Entry>}
     */
    #[AdminRoute(path: '/setup-checklist/items/{key}/skip', methods: ['POST'], name: 'setup_checklist.skip', acl: 'config:update', requirements: ['key' => '[a-z][a-z-]*'])]
    public function skip(Request $request, AdminApiContext $context): array
    {
        $item = $this->item($request, $context);
        $body = JsonBody::decode($request);
        $errors = array_map(static fn (int|string $name): array => ['field' => (string) $name, 'code' => 'unknown'], array_keys(array_diff_key($body, ['reason' => 0])));
        [$reason, $error] = TextInput::check($body['reason'] ?? null, SetupSkips::MAX_REASON, required: true, multiline: true);
        if ($error !== null) {
            $errors[] = ['field' => 'reason', 'code' => $error];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $userId = $context->getIntegrationTokenId() === null ? (int) ($context->getIdentity()->id ?? 0) : 0;
        $this->skips->add($item->key, (string) $reason, $userId > 0 ? $userId : null);

        return $this->checklist->read($context);
    }

    /**
     * @return array{complete: bool, counts: Counts, items: list<Entry>}
     */
    #[AdminRoute(path: '/setup-checklist/items/{key}/skip/delete', methods: ['POST'], name: 'setup_checklist.skip.delete', acl: 'config:update', requirements: ['key' => '[a-z][a-z-]*'])]
    public function restore(Request $request, AdminApiContext $context): array
    {
        $this->skips->remove($this->item($request, $context)->key);

        return $this->checklist->read($context);
    }

    private function item(Request $request, AdminApiContext $context): SetupItem
    {
        $item = $this->items->get((string) $request->attributes->get('key'));
        if (!$item->isAllowed($context)) {
            throw ProblemException::forbidden('The right for this item of the checklist is missing.');
        }

        return $item;
    }
}
