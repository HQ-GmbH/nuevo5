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
use Nuevo5\AdminApi\Emotion\EmotionInput;
use Nuevo5\AdminApi\Emotion\EmotionPresets;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Presets of shopping worlds (docs/backend/emotion-transfer.md).
 */
final class EmotionPresetController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly EmotionPresets $presets)
    {
    }

    /**
     * Own presets first, then those of plugins. A shop has a few dozen at most, so there are no pages.
     *
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/emotion-presets', methods: ['GET'], name: 'emotions.presets', acl: 'emotion:read', query: ['q', 'usable'])]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->presets->list(QueryValue::text($request, 'q', 100), QueryValue::flag($request, 'usable'), $context)];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotion-presets/{id}', methods: ['GET'], name: 'emotions.presets.detail', acl: 'emotion:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->presets->get(self::id($request), $context);
    }

    /**
     * From the saved shopping world or, with "source.draft", from an unsaved state of it, which is not saved by this.
     */
    #[AdminRoute(path: '/emotion-presets', methods: ['POST'], name: 'emotions.presets.create', acl: 'emotion:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->presets->create(JsonBody::decode($request, EmotionInput::MAX_BYTES), $context);

        return ResponseFactory::json($this->presets->get($id, $context), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotion-presets/{id}', methods: ['PUT'], name: 'emotions.presets.update', acl: 'emotion:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $this->presets->update(self::id($request), JsonBody::decode($request, EmotionInput::MAX_BYTES), $context);

        return $this->presets->get(self::id($request), $context);
    }

    #[AdminRoute(path: '/emotion-presets/{id}', methods: ['DELETE'], name: 'emotions.presets.delete', acl: 'emotion:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->presets->delete(self::id($request));

        return ResponseFactory::noContent();
    }

    /**
     * Files of the next element; to be repeated until "finished".
     *
     * @return array{done: int, total: int, finished: bool}
     */
    #[AdminRoute(path: '/emotion-presets/{id}/assets', methods: ['POST'], name: 'emotions.presets.assets', acl: 'emotion:create', requirements: self::ID)]
    public function assets(Request $request, AdminApiContext $context): array
    {
        return $this->presets->importAssets(self::id($request));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotion-presets/{id}/draft', methods: ['GET'], name: 'emotions.presets.draft', acl: 'emotion:read', requirements: self::ID)]
    public function draft(Request $request, AdminApiContext $context): array
    {
        return $this->presets->draft(self::id($request), $context);
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }
}
