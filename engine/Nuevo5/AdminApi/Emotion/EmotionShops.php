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

namespace Nuevo5\AdminApi\Emotion;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The shop a preview starts with if nobody chose one.
 */
final class EmotionShops
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The active shop whose main category contains one of the categories. If there are several the default shop wins,
     * then main shops. Without one it is the default shop; null if no shop is active.
     *
     * @param list<int> $categoryIds
     */
    public function preferred(array $categoryIds): ?int
    {
        $id = $categoryIds === [] ? false : $this->connection->fetchOne(
            "SELECT s.id FROM s_core_shops s
             INNER JOIN s_categories c ON c.id = s.category_id OR c.path LIKE CONCAT('%|', s.category_id, '|%')
             WHERE s.active = 1 AND c.id IN (?)
             ORDER BY s.`default` DESC, s.main_id IS NOT NULL, s.`position`, s.id LIMIT 1",
            [$categoryIds],
            [ArrayParameterType::INTEGER]
        );
        if ($id === false) {
            $id = $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY `default` DESC, main_id IS NOT NULL, `position`, id LIMIT 1');
        }

        return $id !== false ? (int) $id : null;
    }
}
