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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticlePriceRows;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\ImportExport\ArticleExportRuns;
use Nuevo5\AdminApi\ImportExport\ArticleImporter;
use Nuevo5\AdminApi\ImportExport\ArticleImportRuns;
use Nuevo5\AdminApi\ImportExport\ArticleTableFields;
use Nuevo5\AdminApi\ImportExport\ImportExportSettings;
use Nuevo5\AdminApi\ImportExport\ImportTemplates;
use Nuevo5\AdminApi\ImportExport\ImportUnits;
use Nuevo5\AdminApi\ImportExport\RunStore;
use Nuevo5\AdminApi\ImportExport\TableException;
use Nuevo5\AdminApi\ImportExport\TableReader;
use Nuevo5\AdminApi\ImportExport\TableWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Article import (docs/ROADMAP.md, "Import und Export von Artikeln"; docs/BACKEND-ARCHITEKTUR.md): fields, upload
 * with columns and first rows, templates with example file, runs with test run, import and restore in steps.
 * Logic: {@see ArticleImportRuns}, {@see ArticleImporter}.
 *
 * Privileges: "articlelist" / "import" (migration 3180) and, for everything that leads to saving (upload, run, steps,
 * restore, templates), "article" / "save" as well, like the mass editing. Fields: "articlelist" / "read".
 */
final class ArticleImportController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const FILE_ID = ['fileId' => '[0-9a-f]{32}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ArticleImportRuns $runs,
        private readonly ArticleImporter $importer,
        private readonly ImportTemplates $templates,
        private readonly ImportExportSettings $settings,
    ) {
    }

    /**
     * Fields of import and export, customer groups, limits, default options and what the user may do.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/import-export/fields', methods: ['GET'], name: 'articles.import_export.fields', acl: 'articlelist:read')]
    public function fields(Request $request, AdminApiContext $context): array
    {
        $taxInputs = ArticlePriceRows::taxInputs($this->connection);

        return [
            'fields' => ArticleTableFields::describe($this->importer->fields($context->getIdentity()->locale ?? null)),
            'customerGroups' => array_map(
                static fn (array $row): array => ['key' => (string) $row['groupkey'], 'name' => (string) $row['description'], 'taxInput' => $taxInputs[(string) $row['groupkey']] ?? false],
                $this->connection->fetchAllAssociative('SELECT groupkey, description FROM s_core_customergroups ORDER BY id')
            ),
            'requiredCustomerGroups' => ArticlePriceRows::requiredGroups($this->connection),
            'taxRates' => array_map('floatval', $this->connection->fetchFirstColumn('SELECT tax FROM s_core_tax ORDER BY id')),
            'limits' => [
                'maxFileSize' => $this->settings->maxFileSize(),
                'maxImportRows' => $this->settings->maxImportRows(),
                'maxExportRows' => $this->settings->maxExportRows(),
                'maxSelection' => ArticleMassEditController::MAX_SELECTION,
            ],
            'formats' => TableReader::FORMATS,
            'delimiters' => TableReader::DELIMITERS,
            'encodings' => TableReader::ENCODINGS,
            'importOptions' => ArticleImportRuns::DEFAULT_OPTIONS,
            'exportOptions' => ['format' => 'csv'] + ArticleExportRuns::DEFAULT_OPTIONS,
            'canImport' => $context->isAllowed('articlelist', 'import') && $context->isAllowed('article', 'save'),
            'canExport' => $context->isAllowed('articlelist', 'export'),
        ];
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/articles/import-templates', methods: ['GET'], name: 'articles.import.templates', acl: 'articlelist:import')]
    public function templates(Request $request, AdminApiContext $context): array
    {
        return ['items' => $this->templates->list()];
    }

    #[AdminRoute(path: '/articles/import-templates', methods: ['POST'], name: 'articles.import.templates.create', acl: 'articlelist:import')]
    public function createTemplate(Request $request, AdminApiContext $context): Response
    {
        self::requireSave($context);
        $id = $this->templates->save(null, JsonBody::decode($request), $this->importer->fields(), self::userName($context));

        return ResponseFactory::json($this->templates->get($id), Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/import-templates/{id}', methods: ['PUT'], name: 'articles.import.templates.update', acl: 'articlelist:import', requirements: self::ID)]
    public function updateTemplate(Request $request, AdminApiContext $context): array
    {
        self::requireSave($context);
        $id = $this->templates->save((int) $request->attributes->get('id'), JsonBody::decode($request), $this->importer->fields(), self::userName($context));

        return $this->templates->get($id);
    }

    #[AdminRoute(path: '/articles/import-templates/{id}', methods: ['DELETE'], name: 'articles.import.templates.delete', acl: 'articlelist:import', requirements: self::ID)]
    public function deleteTemplate(Request $request, AdminApiContext $context): Response
    {
        self::requireSave($context);
        $this->templates->delete((int) $request->attributes->get('id'));

        return ResponseFactory::noContent();
    }

    /**
     * Example file: the columns of a template (?template=id) or the default columns, with two example rows.
     * ?format=csv|xlsx (default csv), CSV with the options of the template or ";", UTF-8 and ",".
     */
    #[AdminRoute(path: '/articles/import/example', methods: ['GET'], name: 'articles.import.example', acl: 'articlelist:import', query: ['format', 'template'])]
    public function example(Request $request, AdminApiContext $context): Response
    {
        $format = $request->query->get('format', 'csv');
        if (!\in_array($format, TableReader::FORMATS, true)) {
            throw ProblemException::invalidFields([['field' => 'format', 'code' => 'option']]);
        }
        $template = null;
        $templateId = $request->query->get('template');
        if ($templateId !== null && $templateId !== '') {
            if (!\is_string($templateId) || preg_match('/^[1-9]\d{0,9}$/', $templateId) !== 1) {
                throw ProblemException::invalidFields([['field' => 'template', 'code' => 'type']]);
            }
            $template = $this->templates->get((int) $templateId);
        }
        $options = ArticleImportRuns::DEFAULT_OPTIONS;
        if ($template !== null) {
            $options = array_merge($options, array_intersect_key($template['options'], $options));
        }
        $mapping = null;
        if ($template !== null) {
            $mapping = [];
            foreach ($template['mapping'] as $field => $header) {
                $mapping[(string) $field] = \is_scalar($header) ? (string) $header : '';
            }
        }
        $taxRate = (float) ($this->connection->fetchOne('SELECT tax FROM s_core_tax ORDER BY id LIMIT 1') ?: 19);
        $decimal = (string) $options['decimal'];
        $example = ImportTemplates::example($this->importer->fields(), $mapping, $taxRate, ArticlePriceRows::requiredGroups($this->connection), $decimal, (new ImportUnits($this->connection))->first());

        $path = tempnam(sys_get_temp_dir(), 'nuevo5-example-');
        if ($path === false) {
            throw new ProblemException(500, 'Internal Server Error', 'The example file cannot be written.');
        }
        try {
            TableWriter::write($path, $format, $example['header'], $example['rows'], (string) $options['delimiter'], (string) $options['encoding'], $decimal);
        } catch (TableException $exception) {
            @unlink($path);
            throw new ProblemException(500, 'Internal Server Error', $exception->getMessage());
        }
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=' . $options['encoding']], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'artikel-import-beispiel.' . $format);
        $response->deleteFileAfterSend(true);

        return $response;
    }

    /**
     * Upload of a CSV or XLSX file (multipart/form-data, field "file"); answers 201 with the columns, the first rows,
     * the detected CSV options and a proposed assignment.
     */
    #[AdminRoute(path: '/articles/import/uploads', methods: ['POST'], name: 'articles.import.files.create', acl: 'articlelist:import')]
    public function upload(Request $request, AdminApiContext $context): Response
    {
        self::requireSave($context);
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            throw ProblemException::badRequest('Send the file as multipart/form-data in the field "file".');
        }
        if (!$file->isValid()) {
            if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
                throw new ProblemException(413, 'Content Too Large', 'The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).', 'about:blank', [], null, ['code' => 'size']);
            }
            throw ProblemException::badRequest('The upload failed.');
        }

        return ResponseFactory::json($this->runs->upload($file->getPathname(), $file->getClientOriginalName(), self::owner($context), true), Response::HTTP_CREATED);
    }

    /**
     * Reads an upload again with other CSV options (body: {"delimiter": …, "encoding": …}).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/import/uploads/{fileId}', methods: ['POST'], name: 'articles.import.files.analyze', acl: 'articlelist:import', requirements: self::FILE_ID)]
    public function analyze(Request $request, AdminApiContext $context): array
    {
        self::requireSave($context);

        return $this->runs->analyze((string) $request->attributes->get('fileId'), self::owner($context), JsonBody::decode($request));
    }

    /**
     * Runs, newest first (at most 50).
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/articles/import/runs', methods: ['GET'], name: 'articles.import.runs', acl: 'articlelist:import')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['items' => $this->runs->list(self::mayImport($context))];
    }

    /**
     * Creates a run from an upload (body: fileId, mapping {field: column header}, options) and answers 201 with the
     * run in status "checking"; the test run follows with POST …/check.
     */
    #[AdminRoute(path: '/articles/import/runs', methods: ['POST'], name: 'articles.import.runs.create', acl: 'articlelist:import')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        self::requireSave($context);
        $body = JsonBody::decode($request);
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['fileId', 'mapping', 'options', 'background'], true)) {
                throw ProblemException::invalidFields([['field' => (string) $key, 'code' => 'unknown']]);
            }
        }
        $fileId = $body['fileId'] ?? null;
        if (!\is_string($fileId)) {
            throw ProblemException::invalidFields([['field' => 'fileId', 'code' => 'required']]);
        }
        $identity = $context->getIdentity();
        $userId = (int) ($identity->id ?? 0);
        $runId = $this->runs->create($fileId, self::owner($context), $body['mapping'] ?? null, $body['options'] ?? [], $context->getIntegrationTokenId() === null && $userId > 0 ? $userId : null, self::userName($context), RunStore::createInBackground($body));

        return ResponseFactory::json($this->runs->present($runId, self::mayImport($context)), Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/import/runs/{id}', methods: ['GET'], name: 'articles.import.runs.detail', acl: 'articlelist:import', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->runs->present((int) $request->attributes->get('id'), self::mayImport($context));
    }

    /**
     * Rows of a run with test result, state, changes, errors and warnings (?filter=…&page=…, 50 per page).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/import/runs/{id}/rows', methods: ['GET'], name: 'articles.import.runs.rows', acl: 'articlelist:import', requirements: self::ID, query: ['filter', 'page'])]
    public function rows(Request $request, AdminApiContext $context): array
    {
        $filter = $request->query->get('filter');
        $page = $request->query->get('page', '1');
        if (!\is_string($page) || preg_match('/^[1-9]\d{0,5}$/', $page) !== 1) {
            throw ProblemException::invalidFields([['field' => 'page', 'code' => 'type']]);
        }

        return $this->runs->rows((int) $request->attributes->get('id'), \is_string($filter) && $filter !== '' ? $filter : null, (int) $page);
    }

    /**
     * One step of the test run (body: {"limit": n}, default 25, at most 200); with {"background": true} the background worker does it instead.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/import/runs/{id}/check', methods: ['POST'], name: 'articles.import.runs.check', acl: 'articlelist:import', requirements: self::ID)]
    public function check(Request $request, AdminApiContext $context): array
    {
        self::requireSave($context);
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        if (RunStore::background($body)) {
            $this->runs->background($id, 'check');

            return $this->runs->present($id, self::mayImport($context));
        }
        $processed = $this->runs->check($id, RunStore::limit($body, ArticleImportRuns::DEFAULT_STEP, ArticleImportRuns::MAX_STEP));

        return $this->runs->present($id, self::mayImport($context)) + ['processed' => $processed];
    }

    /**
     * One step of the import after the test run (body: {"limit": n}); with {"background": true} the background worker does it instead.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/import/runs/{id}/step', methods: ['POST'], name: 'articles.import.runs.step', acl: 'articlelist:import', requirements: self::ID)]
    public function step(Request $request, AdminApiContext $context): array
    {
        self::requireSave($context);
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        if (RunStore::background($body)) {
            $this->runs->background($id, 'step');

            return $this->runs->present($id, self::mayImport($context));
        }
        $processed = $this->runs->execute($id, RunStore::limit($body, ArticleImportRuns::DEFAULT_STEP, ArticleImportRuns::MAX_STEP));

        return $this->runs->present($id, self::mayImport($context)) + ['processed' => $processed];
    }

    /**
     * One step of restoring the values before the import (body: {"limit": n}); with {"background": true} the background worker does it instead.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/import/runs/{id}/restore', methods: ['POST'], name: 'articles.import.runs.restore', acl: 'articlelist:import', requirements: self::ID)]
    public function restore(Request $request, AdminApiContext $context): array
    {
        self::requireSave($context);
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        if (RunStore::background($body)) {
            $this->runs->background($id, 'restore');

            return $this->runs->present($id, self::mayImport($context));
        }
        $processed = $this->runs->restore($id, RunStore::limit($body, ArticleImportRuns::DEFAULT_STEP, ArticleImportRuns::MAX_STEP));

        return $this->runs->present($id, self::mayImport($context)) + ['processed' => $processed];
    }

    /**
     * Pauses a run in the background (test run, import or restoring); continue with {"background": true}.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/import/runs/{id}/pause', methods: ['POST'], name: 'articles.import.runs.pause', acl: 'articlelist:import', requirements: self::ID)]
    public function pause(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        self::refuseBody($request);
        $this->runs->pause($id);

        return $this->runs->present($id, self::mayImport($context));
    }

    #[AdminRoute(path: '/articles/import/runs/{id}', methods: ['DELETE'], name: 'articles.import.runs.delete', acl: 'articlelist:import', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->runs->delete((int) $request->attributes->get('id'));

        return ResponseFactory::noContent();
    }

    /**
     * Owner of uploads: the backend user or the access key.
     */
    public static function owner(AdminApiContext $context): string
    {
        $tokenId = $context->getIntegrationTokenId();

        return $tokenId !== null ? 't' . $tokenId : 'u' . (int) ($context->getIdentity()->id ?? 0);
    }

    public static function userName(AdminApiContext $context): string
    {
        $identity = $context->getIdentity();

        return (string) ($identity->name ?? $identity->username ?? '');
    }

    /**
     * A body without fields (an empty object or none).
     */
    public static function refuseBody(Request $request): void
    {
        foreach (array_keys(JsonBody::decode($request)) as $key) {
            throw ProblemException::invalidFields([['field' => (string) $key, 'code' => 'unknown']]);
        }
    }

    private static function mayImport(AdminApiContext $context): bool
    {
        return $context->isAllowed('articlelist', 'import') && $context->isAllowed('article', 'save');
    }

    private static function requireSave(AdminApiContext $context): void
    {
        if (!$context->isAllowed('article', 'save')) {
            throw ProblemException::forbidden('Importing articles needs the privilege article/save.');
        }
    }
}
