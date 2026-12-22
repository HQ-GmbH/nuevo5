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

namespace Nuevo5\AdminApi\ContentEntry;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Entity\ContentTypes;
use Nuevo5\AdminApi\Usage\UsageProviderSource;

/**
 * Finds out for every content type where its entries are selected.
 */
final class EntryUsages implements UsageProviderSource
{
    public function __construct(private readonly Connection $connection, private readonly ContentTypes $contentTypes)
    {
    }

    public function providers(): iterable
    {
        $types = $this->contentTypes->all();
        foreach ($types as $recordType => $type) {
            yield new EntryUsageProvider($this->connection, $recordType, $type->getInternalName(), $types);
        }
    }
}
