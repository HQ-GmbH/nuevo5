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

namespace Nuevo5\Components\Dbal;

use Shopware\Bundle\SearchBundleDBAL\QueryBuilder;

/**
 * Column of a free text field of articles in the query of a listing. Sortings and filters are stored with the name of the
 * field as text; here it is always a name, also if it is none of the table.
 */
final class ProductAttributeColumn
{
    public static function of(QueryBuilder $query, string $field): string
    {
        return 'productAttribute.' . $query->getConnection()->quoteSingleIdentifier(trim($field));
    }
}
