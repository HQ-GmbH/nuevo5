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
use Nuevo5\AdminApi\Emotion\EmotionTemplates;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Templates of the shopping worlds (docs/backend/emotions.md).
 *
 * @phpstan-import-type Template from EmotionTemplates
 */
final class EmotionTemplateController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly EmotionTemplates $templates)
    {
    }

    /**
     * All templates. A shop has a handful, so there are no pages.
     *
     * @return array{data: list<Template>}
     */
    #[AdminRoute(path: '/emotion-templates', methods: ['GET'], name: 'emotions.templates', acl: 'emotion:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->templates->all()];
    }

    /**
     * @return Template
     */
    #[AdminRoute(path: '/emotion-templates/{id}', methods: ['GET'], name: 'emotions.templates.detail', acl: 'emotion:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->templates->get((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/emotion-templates', methods: ['POST'], name: 'emotions.templates.create', acl: 'emotion:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->templates->get($this->templates->create(JsonBody::decode($request))), 201);
    }

    /**
     * @return Template
     */
    #[AdminRoute(path: '/emotion-templates/{id}', methods: ['PUT'], name: 'emotions.templates.update', acl: 'emotion:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->templates->update($id, JsonBody::decode($request));

        return $this->templates->get($id);
    }

    #[AdminRoute(path: '/emotion-templates/{id}/duplicate', methods: ['POST'], name: 'emotions.templates.duplicate', acl: 'emotion:create', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->templates->get($this->templates->duplicate((int) $request->attributes->get('id'))), 201);
    }

    /**
     * "force" also deletes with usages that do not block deleting; the core has none, plugins may add some.
     */
    #[AdminRoute(path: '/emotion-templates/{id}', methods: ['DELETE'], name: 'emotions.templates.delete', acl: 'emotion:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->templates->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context);

        return ResponseFactory::noContent();
    }

    /**
     * Deletes up to 100 templates, each on its own: one that cannot be deleted does not stop the others.
     *
     * @return array{results: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/emotion-templates/batch-delete', methods: ['POST'], name: 'emotions.templates.batch.delete', acl: 'emotion:delete')]
    public function batchDelete(Request $request, AdminApiContext $context): array
    {
        $results = [];
        foreach (JsonBody::ids(JsonBody::decode($request), 100) as $id) {
            try {
                $this->templates->delete($id, false, $context);
                $results[] = ['id' => $id, 'status' => 'deleted'];
            } catch (ProblemException $problem) {
                $answer = $problem->toArray();
                $code = $answer['code'] ?? null;
                $results[] = match (true) {
                    $problem->getStatus() === 404 => ['id' => $id, 'status' => 'not_found'],
                    $code === 'protected' => ['id' => $id, 'status' => 'protected'],
                    $code === 'in_use' => ['id' => $id, 'status' => 'blocked', 'usages' => $answer['usages'] ?? []],
                    default => throw $problem,
                };
            }
        }

        return ['results' => $results];
    }
}
