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

use Nuevo5\AdminApi\Article\ArticleFilterFields;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\ImportExport\ArticleExportRuns;
use Nuevo5\AdminApi\ImportExport\RunStore;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Article export (docs/ROADMAP.md, "Import und Export von Artikeln"; docs/BACKEND-ARCHITEKTUR.md): the variants of a
 * filter of the article overview (filter builder, as the mass editing) or chosen variants, with the fields of the
 * import, as CSV or XLSX; collected in steps, then downloaded. Logic: {@see ArticleExportRuns}.
 *
 * Privilege: "articlelist" / "export" (migration 3180).
 */
final class ArticleExportController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly ArticleExportRuns $runs,
        private readonly ArticleFilterFields $filterFields,
    ) {
    }

    /**
     * Runs, newest first (at most 50).
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/articles/export/runs', methods: ['GET'], name: 'articles.export.runs', acl: 'articlelist:export')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['items' => $this->runs->list()];
    }

    /**
     * Creates an export. Body: "conditions" (filter builder) with "mainVariantsOnly", or "variantIds" (at most 1000);
     * "fields" (names, default: all fields without free text fields); "options" (format, delimiter, encoding,
     * decimal). Answers 201; the rows follow with POST …/step.
     */
    #[AdminRoute(path: '/articles/export/runs', methods: ['POST'], name: 'articles.export.runs.create', acl: 'articlelist:export')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['conditions', 'mainVariantsOnly', 'variantIds', 'fields', 'options', 'background'], true)) {
                throw ProblemException::invalidFields([['field' => (string) $key, 'code' => 'unknown']]);
            }
        }
        $identity = $context->getIdentity();
        $userId = (int) ($identity->id ?? 0);
        $userName = ArticleImportController::userName($context);
        $owner = $context->getIntegrationTokenId() === null && $userId > 0 ? $userId : null;
        $background = RunStore::createInBackground($body);

        if (\array_key_exists('variantIds', $body)) {
            if (\array_key_exists('conditions', $body)) {
                throw ProblemException::invalidFields([['field' => 'conditions', 'code' => 'unknown']]);
            }
            $ids = self::variantIds($body['variantIds']);
            $runId = $this->runs->create(null, false, $ids, ['variants' => \count($ids)], $body['fields'] ?? null, $body['options'] ?? [], $owner, $userName, $background);
        } else {
            $mainVariantsOnly = $body['mainVariantsOnly'] ?? false;
            if (!\is_bool($mainVariantsOnly)) {
                throw ProblemException::invalidFields([['field' => 'mainVariantsOnly', 'code' => 'type']]);
            }
            $conditions = $this->filterFields->check($body['conditions'] ?? ['match' => 'all', 'conditions' => []]);
            $runId = $this->runs->create($conditions, $mainVariantsOnly, null, ['conditions' => $conditions->toArray(), 'mainVariantsOnly' => $mainVariantsOnly], $body['fields'] ?? null, $body['options'] ?? [], $owner, $userName, $background);
        }

        return ResponseFactory::json($this->runs->present($runId), Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/export/runs/{id}', methods: ['GET'], name: 'articles.export.runs.detail', acl: 'articlelist:export', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->runs->present((int) $request->attributes->get('id'));
    }

    /**
     * One step (body: {"limit": n}, default 200, at most 500); the last step writes the file. With
     * {"background": true} the background worker does the steps instead.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/export/runs/{id}/step', methods: ['POST'], name: 'articles.export.runs.step', acl: 'articlelist:export', requirements: self::ID)]
    public function step(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        if (RunStore::background($body)) {
            $this->runs->background($id);

            return $this->runs->present($id);
        }
        $processed = $this->runs->step($id, RunStore::limit($body, ArticleExportRuns::DEFAULT_STEP, ArticleExportRuns::MAX_STEP));

        return $this->runs->present($id) + ['processed' => $processed];
    }

    /**
     * Pauses an export in the background; continue with {"background": true} on …/step.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/export/runs/{id}/pause', methods: ['POST'], name: 'articles.export.runs.pause', acl: 'articlelist:export', requirements: self::ID)]
    public function pause(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        ArticleImportController::refuseBody($request);
        $this->runs->pause($id);

        return $this->runs->present($id);
    }

    #[AdminRoute(path: '/articles/export/runs/{id}/download', methods: ['GET'], name: 'articles.export.runs.download', acl: 'articlelist:export', requirements: self::ID)]
    public function download(Request $request, AdminApiContext $context): Response
    {
        $file = $this->runs->file((int) $request->attributes->get('id'));
        $type = $file['format'] === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv';
        $response = new BinaryFileResponse($file['path'], 200, ['Content-Type' => $type, 'Cache-Control' => 'no-store'], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file['name']);

        return $response;
    }

    #[AdminRoute(path: '/articles/export/runs/{id}', methods: ['DELETE'], name: 'articles.export.runs.delete', acl: 'articlelist:export', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->runs->delete((int) $request->attributes->get('id'));

        return ResponseFactory::noContent();
    }

    /**
     * @return list<int>
     */
    private static function variantIds(mixed $ids): array
    {
        if (!\is_array($ids) || !array_is_list($ids) || $ids === [] || \count($ids) > ArticleMassEditController::MAX_SELECTION) {
            throw ProblemException::invalidFields([['field' => 'variantIds', 'code' => \is_array($ids) && \count($ids) > ArticleMassEditController::MAX_SELECTION ? 'length' : 'type']]);
        }
        $checked = [];
        foreach ($ids as $index => $id) {
            if (!\is_int($id) || $id < 1) {
                throw ProblemException::invalidFields([['field' => 'variantIds.' . $index, 'code' => 'type']]);
            }
            $checked[$id] = $id;
        }

        return array_values($checked);
    }
}
