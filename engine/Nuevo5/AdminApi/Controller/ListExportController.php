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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\ImportExport\RunStore;
use Nuevo5\AdminApi\ListExport\ListExportLog;
use Nuevo5\AdminApi\ListExport\ListExportRuns;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Exports of any list of the Admin API as CSV or XLSX (docs/admin-api/list-exports.md). The routes are open to every
 * signed-in user, because the privilege depends on the list: each call checks the privilege of the list, and an
 * export is only visible to the user or access token that created it. Logic: {@see ListExportRuns}.
 */
final class ListExportController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly ListExportRuns $exports,
        private readonly ListExportLog $log,
    ) {
    }

    /**
     * Own exports of the last day, newest first (at most 20), with "list" only those of one list.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/list-exports', methods: ['GET'], name: 'list_exports.list', acl: 'authenticated', query: ['list'])]
    public function list(Request $request, AdminApiContext $context): array
    {
        $list = $request->query->all()['list'] ?? null;
        if ($list !== null && !\is_string($list)) {
            throw ProblemException::badRequest('"list" must be the path of a list.');
        }

        return ['items' => $this->exports->ofCaller($context, $list)];
    }

    /**
     * Exports a list. Small exports are finished in the answer (fileReady), larger ones go on in the background.
     */
    #[AdminRoute(path: '/list-exports', methods: ['POST'], name: 'list_exports.create', acl: 'authenticated')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $this->exports->cleanup();
        $id = $this->exports->create($body, $context);
        $row = $this->exports->row($id);
        if ((int) $row['personal_data'] === 1) {
            $this->log->write('created', $row, $context, $request);
        }
        $this->exports->start($id, $context);

        return ResponseFactory::json($this->exports->present($this->exports->row($id)), Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/list-exports/{id}', methods: ['GET'], name: 'list_exports.detail', acl: 'authenticated', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->exports->present($this->exports->owned((int) $request->attributes->get('id'), $context));
    }

    /**
     * One step without the background worker (body: {"limit": n}, at most 500), or {"background": true} to hand the
     * export to it (again).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/list-exports/{id}/step', methods: ['POST'], name: 'list_exports.step', acl: 'authenticated', requirements: self::ID)]
    public function step(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $row = $this->exports->owned($id, $context);
        if ($row['status'] !== 'open') {
            throw ListExportRuns::conflict('The export is finished.', 'closed');
        }
        if (RunStore::background($body)) {
            $this->exports->background($id, true);
        } else {
            $this->exports->step($id, RunStore::limit($body, ListExportRuns::STEP, ListExportRuns::STEP), $context);
        }

        return $this->exports->present($this->exports->row($id));
    }

    #[AdminRoute(path: '/list-exports/{id}/download', methods: ['GET'], name: 'list_exports.download', acl: 'authenticated', requirements: self::ID)]
    public function download(Request $request, AdminApiContext $context): Response
    {
        $row = $this->exports->owned((int) $request->attributes->get('id'), $context);
        $file = $this->exports->file($row);
        if ((int) $row['personal_data'] === 1) {
            // First the log, then the file: no download without an entry
            $this->log->write('downloaded', $row, $context, $request);
        }
        $type = $file['format'] === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv';
        $response = new BinaryFileResponse($file['path'], 200, ['Content-Type' => $type, 'Cache-Control' => 'no-store'], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file['name']);

        return $response;
    }

    /**
     * Deletes an export with its file, also one that is still running.
     */
    #[AdminRoute(path: '/list-exports/{id}', methods: ['DELETE'], name: 'list_exports.delete', acl: 'authenticated', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $this->exports->owned($id, $context);
        $this->exports->delete($id);

        return ResponseFactory::noContent();
    }
}
