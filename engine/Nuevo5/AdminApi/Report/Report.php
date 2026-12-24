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

namespace Nuevo5\AdminApi\Report;

use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Report of the area "Auswertungen" (docs/backend/reports.md). Tag "nuevo5.admin_api.report"; plugins register their
 * reports in the same way. The page, the chart, the table and the export are made from the result, so a report needs no
 * user interface of its own.
 *
 * The queries run with a time limit, see {@see ReportRunner}.
 *
 * @phpstan-import-type Rights from RegisteredRights
 */
#[PluginApi]
interface Report
{
    /**
     * Unique name, lower case letters, digits and hyphens. Plugins put their name in front ("acme-returns"). It is part of
     * bookmarked addresses, so it should not change.
     */
    public function name(): string;

    /**
     * One of these rights is needed; checked before info() and load() are called.
     *
     * @return Rights
     */
    public function rights(): array;

    /**
     * @param string $language "de" or "en"
     */
    public function info(string $language): ReportInfo;

    /**
     * Reads the figures. Either all rows ({@see ReportResult::all()}), then sorting and paging are done for the report, or
     * one page of them ({@see ReportResult::page()}) for reports with very many rows.
     */
    public function load(ReportQuery $query): ReportResult;
}
