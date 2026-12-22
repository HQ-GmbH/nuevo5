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

use Closure;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;

/**
 * One item of the setup checklist. It recognises by the data of the shop whether it is done.
 */
final class SetupItem
{
    /**
     * @param array{0: string, 1: string}       $right  needed for the details and for hiding the item
     * @param Closure(): iterable<SetupFinding> $find   what only the checklist looks for
     * @param list<string>                      $checks keys of system checks that look for the rest
     * @param (Closure(): list<string>)|null    $facts  what the shop has already, e.g. names of tax rates
     */
    public function __construct(
        public readonly string $key,
        public readonly array $right,
        public readonly Closure $find,
        public readonly array $checks = [],
        public readonly ?Closure $facts = null,
    ) {
        RegisteredRights::validate(sprintf('Setup item "%s"', $key), [$right], false);
    }

    public function isAllowed(AdminApiContext $context): bool
    {
        return $context->isAllowed(...$this->right);
    }
}
