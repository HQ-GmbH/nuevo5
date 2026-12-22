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

namespace Nuevo5\AdminApi\Partner;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * What is lost when a partner is deleted: its orders keep the tracking code, but have no partner any more, and orders
 * of the customers it referred no longer count for it.
 */
final class PartnerUsages implements UsageProvider
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordType(): string
    {
        return 'partner';
    }

    public function usages(array $ids): array
    {
        $usages = [];
        foreach ([
            'order' => "SELECT p.id, COUNT(*) AS number FROM s_emarketing_partner p INNER JOIN s_order o ON o.partnerID = p.idcode AND o.status <> -1 WHERE p.id IN (?) AND p.idcode <> '' GROUP BY p.id",
            'customer' => 'SELECT u.affiliate AS id, COUNT(*) AS number FROM s_user u WHERE u.affiliate IN (?) GROUP BY u.affiliate',
        ] as $type => $sql) {
            foreach ($this->connection->fetchAllAssociative($sql, [$ids], [ArrayParameterType::INTEGER]) as $row) {
                $usages[(int) $row['id']][] = new Usage($type, (int) $row['number'], Usage::EFFECT_REMOVES);
            }
        }

        return $usages;
    }
}
