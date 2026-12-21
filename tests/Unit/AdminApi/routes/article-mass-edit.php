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
 * Admin API, module "article-mass-edit": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    // Filter builder, filter templates and mass editing (C3c12); running and restoring also check article/save
    'articles.filter_fields' => ['GET /v1/articles/filter-fields', 'articlelist:read'],
    'articles.filter_templates' => ['GET /v1/articles/filter-templates', 'articlelist:read'],
    'articles.filter_templates.create' => ['POST /v1/articles/filter-templates', 'articlelist:createFilters'],
    'articles.filter_templates.update' => ['PUT /v1/articles/filter-templates/{id}', 'articlelist:editFilters'],
    'articles.filter_templates.delete' => ['DELETE /v1/articles/filter-templates/{id}', 'articlelist:deleteFilters'],
    'articles.mass_edit.fields' => ['GET /v1/articles/mass-edit/fields', 'articlelist:read'],
    'articles.mass_edit.preview' => ['POST /v1/articles/mass-edit/preview', 'articlelist:read'],
    'articles.mass_edit.runs' => ['GET /v1/articles/mass-edit/runs', 'articlelist:read'],
    'articles.mass_edit.runs.detail' => ['GET /v1/articles/mass-edit/runs/{id}', 'articlelist:read'],
    'articles.mass_edit.runs.create' => ['POST /v1/articles/mass-edit/runs', 'articlelist:doMultiEdit'],
    'articles.mass_edit.runs.step' => ['POST /v1/articles/mass-edit/runs/{id}/step', 'articlelist:doMultiEdit'],
    'articles.mass_edit.runs.restore' => ['POST /v1/articles/mass-edit/runs/{id}/restore', 'articlelist:doBackup'],
    'articles.mass_edit.runs.delete' => ['DELETE /v1/articles/mass-edit/runs/{id}', 'articlelist:doBackup'],
    // Pausing a run in the background: doMultiEdit or doBackup, checked in the controller
    'articles.mass_edit.runs.pause' => ['POST /v1/articles/mass-edit/runs/{id}/pause', 'articlelist:read'],
    'articles.rows.update' => ['PUT /v1/articles/rows/{id}', 'articlelist:editSingleArticle'],
];
