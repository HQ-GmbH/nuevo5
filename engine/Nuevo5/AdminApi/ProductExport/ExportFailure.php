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

namespace Nuevo5\AdminApi\ProductExport;

use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\AdminApi\Sql\SqlTrial;
use RuntimeException;
use Throwable;

/**
 * Why a product export could not be generated or previewed.
 *
 * @phpstan-import-type Problem from SqlTrial
 */
final class ExportFailure extends RuntimeException
{
    /**
     * The export is switched off or is generated with every request, so there is no file
     */
    public const INACTIVE = 'inactive';
    public const LIVE = 'live';

    /**
     * The shop is inactive or was deleted
     */
    public const SHOP = 'shop';

    /**
     * Currency or customer group were deleted
     */
    public const SETTINGS = 'settings';
    public const TEMPLATE = 'template';

    /**
     * The query of the articles failed, usually because of the own filter
     */
    public const SQL = 'sql';
    public const DIRECTORY = 'directory';

    /**
     * Saved while the file was being generated
     */
    public const CHANGED = 'changed';
    public const CANCELLED = 'cancelled';
    public const MISSING = 'missing';

    /**
     * The worker ended several times while it generated the file, e.g. for lack of memory
     */
    public const CRASHED = 'crashed';

    /**
     * @param self::*      $reason
     * @param Problem|null $sqlProblem
     */
    public function __construct(
        public readonly string $reason,
        public readonly ?MailTemplateError $templateError = null,
        public readonly ?array $sqlProblem = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Product export: ' . $reason, 0, $previous);
    }
}
