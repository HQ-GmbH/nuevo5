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

namespace Nuevo5\AdminApi\ShopPage;

use Nuevo5\AdminApi\Settings\SettingsPage;
use Nuevo5\AdminApi\Settings\SettingsPageProvider;

/**
 * The page groups in the settings tree; the page needs the right of the shop pages, not the one of the settings.
 */
final class ShopPageSettingsPages implements SettingsPageProvider
{
    public function pages(): iterable
    {
        yield new SettingsPage(
            name: 'PageGroup',
            label: ['de' => 'Seitengruppen', 'en' => 'Page groups'],
            description: ['de' => 'Menüs des Shops, in denen Shopseiten wie Impressum und AGB stehen.', 'en' => 'Menus of the shop that contain shop pages like the imprint.'],
            group: 'Frontend',
            keywords: ['de' => 'Shopseiten Fußzeile Menü', 'en' => 'shop pages footer menu'],
            rights: [['site', 'read']],
        );
    }
}
