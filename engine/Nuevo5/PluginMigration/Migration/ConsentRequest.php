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

namespace Nuevo5\PluginMigration\Migration;

use Nuevo5\PluginMigration\Plugin\PluginInfo;

/**
 * Template for the request to the vendor for consent to adapt a plugin without a recognised open-source licence
 * (docs/handbuch/plugin-anpassen.md, section 2). Only shown to copy; the tool sends nothing.
 */
final class ConsentRequest
{
    private function __construct()
    {
    }

    public static function template(PluginInfo $plugin): string
    {
        $name = $plugin->label ?? $plugin->name;
        $version = $plugin->version !== null ? ' (Version ' . $plugin->version . ')' : '';

        return <<<TEXT
Betreff: Zustimmung zur Anpassung des Plugins „{$name}“ an PHP 8.x und nuevo5

Guten Tag,

wir nutzen das Plugin „{$name}“{$version} in unserem Shop auf Basis von Shopware 5 und stellen auf nuevo5 um, eine Weiterentwicklung von Shopware 5 für PHP 8.3 bis 8.5. Damit das Plugin dort läuft, muss sein Code angepasst werden.

Wir bitten Sie um Ihre schriftliche Zustimmung
1. zur Anpassung des Plugins an PHP 8.x und
2. zur Nutzung des angepassten Plugins unter nuevo5 in unserem eigenen Shop.

Gern nutzen wir stattdessen auch eine Fassung des Plugins für nuevo5, falls Sie eine anbieten oder planen.

Mit freundlichen Grüßen
TEXT;
    }
}
