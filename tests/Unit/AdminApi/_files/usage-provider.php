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

namespace AcmeUsages;

use Nuevo5\AdminApi\Usage\UsageProvider;
use RuntimeException;

/**
 * Like the class of a plugin: cannot be created, but knows its type.
 */
final class Provider implements UsageProvider
{
    public function __construct(string $setting)
    {
        if ($setting === '') {
            throw new RuntimeException('The setting is missing.');
        }
    }

    public function recordType(): string
    {
        return 'voucher';
    }

    public function usages(array $ids): array
    {
        return array_fill_keys($ids, []);
    }
}
