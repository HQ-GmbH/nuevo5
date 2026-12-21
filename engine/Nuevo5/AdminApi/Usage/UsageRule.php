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

namespace Nuevo5\AdminApi\Usage;

/**
 * One kind of usage in the database. All SQL comes from the code that creates the rule.
 */
final class UsageRule
{
    /**
     * @param string                       $type       type of the using records
     * @param 'blocks'|'removes'|'resets'  $effect
     * @param string                       $join       joins from the used record "r" to the using records
     * @param string                       $id         expression of the id of a using record
     * @param 'deactivate'|'reassign'|null $suggestion
     */
    public function __construct(
        public readonly string $type,
        public readonly string $effect,
        public readonly string $join,
        public readonly string $id = 'u.id',
        public readonly ?string $suggestion = null,
    ) {
    }
}
