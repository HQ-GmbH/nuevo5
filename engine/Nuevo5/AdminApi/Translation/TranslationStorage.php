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

namespace Nuevo5\AdminApi\Translation;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Where the translations of a type are in s_core_translations: one row per record (objectkey = id), or one
 * collective row per shop (objectkey = 1) with an entry for every id.
 */
#[PluginApi]
final class TranslationStorage
{
    public const COLLECTIVE_KEY = 1;

    public function __construct(public readonly string $objectType, public readonly bool $collective = false)
    {
    }

    public function key(int $id): int
    {
        return $this->collective ? self::COLLECTIVE_KEY : $id;
    }
}
