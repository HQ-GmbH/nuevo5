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
 * Several translation types at once, e.g. types that depend on the configuration (service tag
 * "nuevo5.admin_api.translation_type_provider"). Asked when a type is needed, not when the container is built.
 */
#[PluginApi]
interface TranslationTypeProvider
{
    /**
     * @return iterable<TranslationType>
     */
    public function types(): iterable;
}
