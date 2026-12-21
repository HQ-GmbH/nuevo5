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

/*
 * Admin API, module "article-import-export": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    // Import and export of articles: own privileges (migration 3180); saving also checks article/save
    'articles.import_export.fields' => ['GET /v1/articles/import-export/fields', 'articlelist:read'],
    'articles.import.templates' => ['GET /v1/articles/import-templates', 'articlelist:import'],
    'articles.import.templates.create' => ['POST /v1/articles/import-templates', 'articlelist:import'],
    'articles.import.templates.update' => ['PUT /v1/articles/import-templates/{id}', 'articlelist:import'],
    'articles.import.templates.delete' => ['DELETE /v1/articles/import-templates/{id}', 'articlelist:import'],
    'articles.import.example' => ['GET /v1/articles/import/example', 'articlelist:import'],
    'articles.import.files.create' => ['POST /v1/articles/import/uploads', 'articlelist:import'],
    'articles.import.files.analyze' => ['POST /v1/articles/import/uploads/{fileId}', 'articlelist:import'],
    'articles.import.runs' => ['GET /v1/articles/import/runs', 'articlelist:import'],
    'articles.import.runs.create' => ['POST /v1/articles/import/runs', 'articlelist:import'],
    'articles.import.runs.detail' => ['GET /v1/articles/import/runs/{id}', 'articlelist:import'],
    'articles.import.runs.rows' => ['GET /v1/articles/import/runs/{id}/rows', 'articlelist:import'],
    'articles.import.runs.check' => ['POST /v1/articles/import/runs/{id}/check', 'articlelist:import'],
    'articles.import.runs.step' => ['POST /v1/articles/import/runs/{id}/step', 'articlelist:import'],
    'articles.import.runs.restore' => ['POST /v1/articles/import/runs/{id}/restore', 'articlelist:import'],
    'articles.import.runs.pause' => ['POST /v1/articles/import/runs/{id}/pause', 'articlelist:import'],
    'articles.import.runs.delete' => ['DELETE /v1/articles/import/runs/{id}', 'articlelist:import'],
    'articles.export.runs' => ['GET /v1/articles/export/runs', 'articlelist:export'],
    'articles.export.runs.create' => ['POST /v1/articles/export/runs', 'articlelist:export'],
    'articles.export.runs.detail' => ['GET /v1/articles/export/runs/{id}', 'articlelist:export'],
    'articles.export.runs.step' => ['POST /v1/articles/export/runs/{id}/step', 'articlelist:export'],
    'articles.export.runs.pause' => ['POST /v1/articles/export/runs/{id}/pause', 'articlelist:export'],
    'articles.export.runs.download' => ['GET /v1/articles/export/runs/{id}/download', 'articlelist:export'],
    'articles.export.runs.delete' => ['DELETE /v1/articles/export/runs/{id}', 'articlelist:export'],
];
