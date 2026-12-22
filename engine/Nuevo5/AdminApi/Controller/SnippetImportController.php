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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\ImportExport\TableException;
use Nuevo5\AdminApi\ImportExport\TableReader;
use Nuevo5\AdminApi\ImportExport\TableWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Snippet\SnippetImportRuns;
use Nuevo5\AdminApi\Snippet\SnippetSets;
use Nuevo5\AdminApi\Snippet\SnippetTable;
use Nuevo5\AdminApi\Snippet\SnippetWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Text snippets as a file: export of all sets or some of them, import with a preview (docs/backend/snippets.md).
 * An import adds and changes texts, so it needs the privileges snippet/create and snippet/update.
 */
final class SnippetImportController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_SETS = 90;

    public function __construct(
        private readonly SnippetSets $sets,
        private readonly SnippetTable $table,
        private readonly SnippetImportRuns $runs,
    ) {
    }

    /**
     * File with a row per snippet; ?sets[]=<shop>-<locale> (default: all), ?namespace=… with everything below it,
     * ?customized=1 only snippets the shop has changed, ?format=csv|xlsx.
     */
    #[AdminRoute(path: '/snippets/export', methods: ['GET'], name: 'snippets.export', acl: 'snippet:read', query: ['customized', 'format', 'namespace', 'sets'])]
    public function export(Request $request, AdminApiContext $context): Response
    {
        $format = QueryValue::text($request, 'format', 10) ?? 'csv';
        if (!\in_array($format, TableReader::FORMATS, true)) {
            throw ProblemException::badRequest('"format" must be csv or xlsx.');
        }
        $chosen = QueryValue::texts($request, 'sets', self::MAX_SETS, 21);
        $sets = array_values(array_filter($this->sets->all(), static fn (array $set): bool => $chosen === null || \in_array($set['shopId'] . '-' . $set['localeId'], $chosen, true)));
        if ($sets === [] || ($chosen !== null && \count($sets) !== \count($chosen))) {
            throw ProblemException::badRequest('Unknown shop or language in "sets".');
        }
        $sets = \array_slice($sets, 0, self::MAX_SETS);
        $rows = $this->table->rows($sets, QueryValue::text($request, 'namespace', SnippetWriter::MAX_NAME), QueryValue::flag($request, 'customized') === true);

        $path = tempnam(sys_get_temp_dir(), 'nuevo5-snippets-');
        if ($path === false) {
            throw new ProblemException(500, 'Internal Server Error', 'The file cannot be written.');
        }
        try {
            TableWriter::write($path, $format, SnippetTable::header($sets), $rows, ';', 'UTF-8', ',', 'Textbausteine');
        } catch (TableException $exception) {
            @unlink($path);
            throw new ProblemException(500, 'Internal Server Error', $exception->getMessage());
        }
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8'], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'textbausteine-' . date('Y-m-d') . '.' . $format);
        $response->deleteFileAfterSend(true);

        return $response;
    }

    /**
     * Upload (multipart/form-data, field "file") that creates a run and compares its texts with the shop. Nothing is
     * saved yet.
     */
    #[AdminRoute(path: '/snippets/imports', methods: ['POST'], name: 'snippets.imports.create', acl: 'snippet:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        self::requireUpdate($context);
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            throw ProblemException::badRequest('Send the file as multipart/form-data in the field "file".');
        }
        if (!$file->isValid()) {
            if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
                throw new ProblemException(413, 'Content Too Large', 'The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).', extensions: ['code' => 'size']);
            }
            throw ProblemException::badRequest('The upload failed.');
        }
        $identity = $context->getIdentity();
        $userId = (int) ($identity->id ?? 0);
        $id = $this->runs->create(
            $file->getPathname(),
            $file->getClientOriginalName(),
            $context->getIntegrationTokenId() === null && $userId > 0 ? $userId : null,
            (string) ($identity->name ?? $identity->username ?? '')
        );
        $this->runs->work($id);

        return ResponseFactory::json($this->runs->present($id), Response::HTTP_CREATED);
    }

    /**
     * Imports, newest first (at most 50).
     *
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/snippets/imports', methods: ['GET'], name: 'snippets.imports.list', acl: 'snippet:create')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->runs->list()];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/imports/{id}', methods: ['GET'], name: 'snippets.imports.detail', acl: 'snippet:create', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->runs->present((int) $request->attributes->get('id'));
    }

    /**
     * Texts of an import with the text before and the result of the check (?filter=new|change|unchanged|rejected|failed).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/imports/{id}/rows', methods: ['GET'], name: 'snippets.imports.rows', acl: 'snippet:create', requirements: self::ID, query: ['filter', 'page'])]
    public function rows(Request $request, AdminApiContext $context): array
    {
        return $this->runs->rows((int) $request->attributes->get('id'), QueryValue::text($request, 'filter', 20), QueryValue::int($request, 'page', 1, 1, 100000));
    }

    /**
     * Saves the new and changed texts after the check, or continues a run that was stopped.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/imports/{id}/start', methods: ['POST'], name: 'snippets.imports.start', acl: 'snippet:create', requirements: self::ID)]
    public function start(Request $request, AdminApiContext $context): array
    {
        self::requireUpdate($context);
        $id = (int) $request->attributes->get('id');
        $this->runs->start($id);
        $this->runs->work($id);

        return $this->runs->present($id);
    }

    /**
     * Stops an import that is worked on in the background. Texts saved so far stay.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/imports/{id}/pause', methods: ['POST'], name: 'snippets.imports.pause', acl: 'snippet:create', requirements: self::ID)]
    public function pause(Request $request, AdminApiContext $context): array
    {
        self::requireUpdate($context);
        $id = (int) $request->attributes->get('id');
        $this->runs->pause($id);

        return $this->runs->present($id);
    }

    /**
     * Removes an import with its preview; texts saved by it stay.
     */
    #[AdminRoute(path: '/snippets/imports/{id}', methods: ['DELETE'], name: 'snippets.imports.delete', acl: 'snippet:create', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        self::requireUpdate($context);
        $this->runs->delete((int) $request->attributes->get('id'));

        return ResponseFactory::noContent();
    }

    private static function requireUpdate(AdminApiContext $context): void
    {
        if (!$context->isAllowed('snippet', 'update')) {
            throw ProblemException::forbidden('Missing privilege "update" on "snippet".');
        }
    }
}
