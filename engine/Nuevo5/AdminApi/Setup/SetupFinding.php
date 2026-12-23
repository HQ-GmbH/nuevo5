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

namespace Nuevo5\AdminApi\Setup;

/**
 * Something that is still missing in the shop. The texts are in the user interface, by the code.
 */
final class SetupFinding
{
    /**
     * @param int         $count how many shops, pages or methods it is about
     * @param string|null $check key of the system check it comes from, null for one of the checklist itself
     * @param list<int>   $shops ids of the shops it is about, empty if it does not belong to certain shops
     */
    public function __construct(
        public readonly string $code,
        public readonly int $count = 1,
        public readonly ?string $check = null,
        public readonly array $shops = [],
    ) {
    }
}
