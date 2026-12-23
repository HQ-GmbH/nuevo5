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

namespace Nuevo5\PluginSdk\Extension;

use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\Internal\SdkStatus;
use Nuevo5\PluginSdk\Internal\ServiceClasses;

/**
 * Extensions in the form of the Admin API.
 *
 * @phpstan-type ExtensionNote array{status: string, sdk: list<string>, servicesLeftOut: int, message: string|null}
 */
final class ExtensionPresenter
{
    public function __construct(
        private readonly ExtensionRegistry $extensions,
        private readonly PluginFolders $folders,
        private readonly ExtensionHash $hash,
        private readonly ServiceClasses $services,
    ) {
    }

    /**
     * What the browser needs to load an extension. Null if the plugin has none, or if the user must not know that it
     * exists.
     *
     * @param string $basePath path of the shop, empty if it is not in a subdirectory
     * @param string $language "de" or "en"
     *
     * @return array<string, mixed>|null
     */
    public function forBrowser(string $plugin, AdminApiContext $context, string $basePath, string $language): ?array
    {
        $manifest = $this->extensions->manifest($plugin);
        $directory = $this->folders->find($plugin);
        if ($manifest === null || $directory === null) {
            return null;
        }
        $managesPlugins = self::managesPlugins($context);
        $files = $hash = null;
        $problem = $this->extensions->serverProblem($plugin);
        if ($problem === null && !RegisteredRights::isAllowed($context, $manifest->rights)) {
            if (!$managesPlugins) {
                return null;
            }
            $rights = array_map(static fn (array $right): string => $right[0] . ':' . $right[1], $manifest->rights ?? []);
            $problem = new ExtensionProblem(ExtensionProblem::MISSING_RIGHTS, 'missing_rights', implode(', ', $rights));
        }
        if ($problem === null) {
            $files = ExtensionFiles::read($directory, $manifest);
            $problem = $this->extensions->filesProblem($plugin, $files);
        }
        if ($problem === null && $files !== null) {
            $hash = $this->hash->of($files);
            $problem = $hash === null ? new ExtensionProblem(ExtensionProblem::INVALID_FILES, 'unreadable', ExtensionManifest::DIRECTORY) : null;
        }

        $extension = ['prefix' => $manifest->prefix, 'status' => $problem !== null ? $problem->status : SdkStatus::OK, 'sdk' => $manifest->sdk];
        if ($problem !== null) {
            return $extension + ($managesPlugins ? ['message' => $problem->message($language)] : []);
        }

        return $extension + [
            'baseUrl' => rtrim($basePath, '/') . $this->folders->publicPath($plugin),
            'entry' => $manifest->entry,
            'styles' => $manifest->styles,
            'hash' => $hash,
        ];
    }

    /**
     * For the list of plugins: whether the extension works and how many services are left out. Null if the plugin has no
     * manifest.
     *
     * @param string $language "de" or "en"
     *
     * @return ExtensionNote|null
     */
    public function note(string $plugin, string $language): ?array
    {
        $manifest = $this->extensions->manifest($plugin);
        if ($manifest === null) {
            return null;
        }
        $serverProblem = $this->extensions->serverProblem($plugin);
        $problem = $serverProblem ?? $this->extensions->filesProblem($plugin);

        return [
            'status' => $problem !== null ? $problem->status : SdkStatus::OK,
            'sdk' => $manifest->sdk,
            'servicesLeftOut' => $serverProblem !== null && $this->folders->isActive($plugin) ? $this->services->leftOut($plugin) + $this->services->count($plugin) : 0,
            'message' => $problem?->message($language),
        ];
    }

    public static function managesPlugins(AdminApiContext $context): bool
    {
        return $context->isAllowed('pluginmanager', 'read');
    }
}
