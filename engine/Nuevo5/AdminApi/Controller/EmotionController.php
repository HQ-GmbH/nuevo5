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
use Nuevo5\AdminApi\Emotion\ComponentLibrary;
use Nuevo5\AdminApi\Emotion\EmotionFormOptions;
use Nuevo5\AdminApi\Emotion\EmotionInput;
use Nuevo5\AdminApi\Emotion\EmotionReader;
use Nuevo5\AdminApi\Emotion\EmotionWarnings;
use Nuevo5\AdminApi\Emotion\EmotionWriter;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shopping worlds: a whole shopping world with its elements, and what the forms and the designer need to know about
 * settings and elements (docs/backend/emotions.md).
 */
final class EmotionController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly EmotionReader $reader,
        private readonly EmotionFormOptions $formOptions,
        private readonly ComponentLibrary $components,
        private readonly EmotionWriter $writer,
        private readonly EmotionWarnings $warnings,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotions/form-options', methods: ['GET'], name: 'emotions.form_options', acl: 'emotion:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        return $this->formOptions->describe($context->getIdentity()->locale ?? null);
    }

    /**
     * All kinds of elements; a shop has a few dozen at most, so there are no pages.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotions/components', methods: ['GET'], name: 'emotions.components', acl: 'emotion:read')]
    public function components(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->components->all($context->getIdentity()->locale ?? null)];
    }

    /**
     * With "warnings" as after saving, so that the forms can show them before anyone saves.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotions/{id}', methods: ['GET'], name: 'emotions.detail', acl: 'emotion:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $components = array_column($this->components->all($context->getIdentity()->locale ?? null), null, 'id');

        return $this->reader->detail($id, $request, $context) + ['warnings' => $this->warnings->find($this->reader->raw($id), $components)];
    }

    /**
     * The whole shopping world; settings that are not sent get the presets of /emotions/form-options.
     */
    #[AdminRoute(path: '/emotions', methods: ['POST'], name: 'emotions.create', acl: 'emotion:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $saved = $this->writer->create(JsonBody::decode($request, EmotionInput::MAX_BYTES), $context);

        return ResponseFactory::json($this->saved($saved, $request, $context), 201);
    }

    /**
     * Changes what is sent; "elements" is the complete list, elements that are missing in it are deleted. "changed" is
     * the value of the last read; 409 if someone else saved in the meantime, unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotions/{id}', methods: ['PUT'], name: 'emotions.update', acl: 'emotion:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request, EmotionInput::MAX_BYTES);

        return $this->saved($this->writer->update((int) $request->attributes->get('id'), $body, $context), $request, $context);
    }

    /**
     * Copies a shopping world. "name" and "devices" are those of the copy; without a name it gets "… (Kopie)".
     */
    #[AdminRoute(path: '/emotions/{id}/duplicate', methods: ['POST'], name: 'emotions.duplicate', acl: 'emotion:create', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $saved = $this->writer->duplicate((int) $request->attributes->get('id'), JsonBody::decode($request), $context);

        return ResponseFactory::json($this->saved($saved, $request, $context), 201);
    }

    /**
     * @param array{id: int, created: array<array-key, int>, warnings: list<array<string, mixed>>} $saved
     *
     * @return array<string, mixed>
     */
    private function saved(array $saved, Request $request, AdminApiContext $context): array
    {
        return $this->reader->detail($saved['id'], $request, $context) + ['created' => (object) $saved['created'], 'warnings' => $saved['warnings']];
    }
}
