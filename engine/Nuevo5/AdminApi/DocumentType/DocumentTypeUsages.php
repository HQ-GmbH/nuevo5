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

namespace Nuevo5\AdminApi\DocumentType;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\TableUsageProvider;
use Nuevo5\AdminApi\Usage\UsageRule;

/**
 * Orders with documents of a type: they must keep it, otherwise the documents could not be found or created again.
 */
final class DocumentTypeUsages
{
    public static function create(Connection $connection): TableUsageProvider
    {
        return new TableUsageProvider($connection, 'document-type', 's_core_documents', [
            new UsageRule('order', 'blocks', 'INNER JOIN s_order_documents u ON u.type = r.id', 'u.orderID'),
        ]);
    }
}
