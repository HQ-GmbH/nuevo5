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

namespace Nuevo5\AdminApi\Plugin\Extension;

/**
 * Extension point: a source of plugin packages, e.g. the own package server of an operator. nuevo5 contains no
 * implementation and contacts no server.
 *
 * Services with the tag "nuevo5.plugin_package_source" are asked for the page of a plugin, so answer offers() from
 * local data. A fetched package passes the same checks as an uploaded ZIP file before anything is installed.
 */
interface PluginPackageSource
{
    /**
     * Permanent identifier, lower case letters, digits and hyphens.
     */
    public function id(): string;

    /**
     * Name for the user.
     */
    public function label(): string;

    /**
     * Newest version this source offers for a plugin, null if there is none.
     */
    public function offers(string $pluginName, ?string $installedVersion): ?PluginPackage;

    /**
     * Writes the ZIP file of this version to $targetFile. Throws an exception if that fails.
     */
    public function fetch(string $pluginName, string $version, string $targetFile): void;
}
