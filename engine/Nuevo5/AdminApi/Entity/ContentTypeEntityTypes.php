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

namespace Nuevo5\AdminApi\Entity;

use Doctrine\DBAL\Connection;

/**
 * One entity type per content type, so that fields can select its entries.
 */
final class ContentTypeEntityTypes implements EntityTypeProvider
{
    public function __construct(private readonly Connection $connection, private readonly ContentTypes $contentTypes)
    {
    }

    public function types(): iterable
    {
        foreach ($this->contentTypes->all() as $name => $type) {
            $label = 'e.' . ContentTypes::labelColumn($type);
            $search = [$label];
            foreach ($type->getFields() as $field) {
                if ($field->isSearchAble()) {
                    $search[] = 'e.' . ContentTypes::column($field->getName());
                }
            }
            yield new TableEntityType(
                $this->connection,
                $name,
                ContentTypes::rights($type, 'read'),
                ContentTypes::table($type) . ' e',
                'e.id',
                $label,
                search: array_values(array_unique($search)),
                labelText: $type->getName(),
            );
        }
    }
}
