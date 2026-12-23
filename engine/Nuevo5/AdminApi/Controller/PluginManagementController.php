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

namespace Nuevo5\AdminApi\Controller;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Plugin\PluginActions;
use Nuevo5\AdminApi\Plugin\PluginDependencies;
use Nuevo5\AdminApi\Plugin\PluginDetails;
use Nuevo5\AdminApi\Plugin\PluginDirectories;
use Nuevo5\AdminApi\Plugin\PluginRecords;
use Nuevo5\AdminApi\Plugin\PluginSafeMode;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Nuevo5\AdminApi\Theme\ThemeNames;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;
use RuntimeException;
use Shopware\Models\Shop\Locale;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Page of one plugin, installing, updating and removing plugins, safe mode (docs/backend/plugin-management.md).
 *
 * The privileges are those of the Ext JS plugin manager: pluginmanager/read, install and update.
 *
 * @phpstan-import-type Record from PluginRecords
 * @phpstan-import-type Result from PluginActions
 */
final class PluginManagementController
{
    private const NAME = ['name' => '[A-Za-z][A-Za-z0-9_]*'];

    private const MAX_ICON_BYTES = 262144;

    public function __construct(
        private readonly PluginRecords $records,
        private readonly PluginDetails $details,
        private readonly PluginDependencies $dependencies,
        private readonly PluginDirectories $directories,
        private readonly PluginActions $actions,
        private readonly PluginSafeMode $safeMode,
        private readonly PasswordConfirmation $passwordConfirmation,
        private readonly PluginLoadCheck $loadCheck,
        private readonly ThemeNames $themeNames,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/{name}/details', methods: ['GET'], name: 'plugins.details', acl: 'pluginmanager:read', requirements: self::NAME)]
    public function details(Request $request, AdminApiContext $context): array
    {
        $locale = $context->getIdentity()->locale ?? null;

        return $this->details->present($this->plugin($request), $locale instanceof Locale ? $locale->getLocale() : 'en_GB');
    }

    #[AdminRoute(path: '/plugins/{name}/icon', methods: ['GET'], name: 'plugins.icon', acl: 'pluginmanager:read', requirements: self::NAME)]
    public function icon(Request $request, AdminApiContext $context): Response
    {
        $plugin = $this->plugin($request);
        $file = $this->directories->path($plugin['namespace'], $plugin['source'], $plugin['name']) . '/plugin.png';
        if (!is_file($file) || filesize($file) > self::MAX_ICON_BYTES || (getimagesize($file)[2] ?? null) !== IMAGETYPE_PNG) {
            throw ProblemException::notFound();
        }

        return new Response((string) file_get_contents($file), 200, ['Content-Type' => 'image/png']);
    }

    #[AdminRoute(path: '/plugins/refresh', methods: ['POST'], name: 'plugins.refresh', acl: 'pluginmanager:read')]
    public function refresh(Request $request, AdminApiContext $context): Response
    {
        $this->actions->refresh();

        return ResponseFactory::noContent();
    }

    /**
     * @return Result
     */
    #[AdminRoute(path: '/plugins/{name}/install', methods: ['POST'], name: 'plugins.install', acl: 'pluginmanager:install', requirements: self::NAME)]
    public function install(Request $request, AdminApiContext $context): array
    {
        $plugin = $this->plugin($request);
        if ($plugin['installed']) {
            throw self::conflict('already_installed', 'The plugin is already installed.');
        }
        self::requireSupport($plugin['canInstall']);
        $this->requireFiles($plugin);

        return $this->actions->install($plugin['name']);
    }

    /**
     * Body: "keepData" (required), "force" to uninstall although other active plugins need this one.
     *
     * @return Result
     */
    #[AdminRoute(path: '/plugins/{name}/uninstall', methods: ['POST'], name: 'plugins.uninstall', acl: 'pluginmanager:install', requirements: self::NAME)]
    public function uninstall(Request $request, AdminApiContext $context): array
    {
        $plugin = $this->plugin($request);
        $body = self::body($request, ['keepData', 'force']);
        if (!\is_bool($body['keepData'] ?? null)) {
            throw ProblemException::invalidFields([['field' => 'keepData', 'code' => 'required']]);
        }
        if (!$body['keepData']) {
            $this->passwordConfirmation->require($context);
        }
        if (!$plugin['installed']) {
            throw self::conflict('not_installed', 'The plugin is not installed.');
        }
        self::requireSupport($plugin['canInstall']);
        if ($body['keepData'] && !$plugin['canKeepData']) {
            throw self::conflict('cannot_keep_data', 'This plugin cannot keep its data.');
        }
        $this->requireFiles($plugin);
        $this->checkThemes($plugin['id']);
        $this->checkRequiredBy($plugin['name'], $body);

        return $this->actions->uninstall($plugin['name'], $body['keepData']);
    }

    /**
     * @return Result
     */
    #[AdminRoute(path: '/plugins/{name}/activate', methods: ['POST'], name: 'plugins.activate', acl: 'pluginmanager:install', requirements: self::NAME)]
    public function activate(Request $request, AdminApiContext $context): array
    {
        $plugin = $this->plugin($request);
        if (!$plugin['installed']) {
            throw self::conflict('not_installed', 'The plugin is not installed.');
        }
        $this->requireFiles($plugin);

        return $this->actions->activate($plugin['name']);
    }

    /**
     * Body: "force" to switch off although other active plugins need this one.
     *
     * @return Result
     */
    #[AdminRoute(path: '/plugins/{name}/deactivate', methods: ['POST'], name: 'plugins.deactivate', acl: 'pluginmanager:install', requirements: self::NAME)]
    public function deactivate(Request $request, AdminApiContext $context): array
    {
        $plugin = $this->plugin($request);
        $body = self::body($request, ['force']);
        if ($plugin['active']) {
            $this->checkRequiredBy($plugin['name'], $body);
        }

        // A plugin without files must not stay switched on
        return $this->hasFiles($plugin) ? $this->actions->deactivate($plugin['name']) : $this->actions->deactivateWithoutFiles($plugin['name']);
    }

    /**
     * @return Result
     */
    #[AdminRoute(path: '/plugins/{name}/update', methods: ['POST'], name: 'plugins.update', acl: 'pluginmanager:update', requirements: self::NAME)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $plugin = $this->plugin($request);
        if (!$plugin['installed']) {
            throw self::conflict('not_installed', 'The plugin is not installed.');
        }
        if ($plugin['updateVersion'] === null) {
            throw self::conflict('no_update', 'There is no newer version of the plugin in the plugin directory.');
        }
        self::requireSupport($plugin['canUpdate']);
        $this->requireFiles($plugin);

        return $this->actions->update($plugin['name']);
    }

    /**
     * Deletes the files of a plugin that is not installed, and its entry.
     */
    #[AdminRoute(path: '/plugins/{name}', methods: ['DELETE'], name: 'plugins.delete', acl: 'pluginmanager:install', requirements: self::NAME)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->passwordConfirmation->require($context);
        $plugin = $this->plugin($request);
        if ($plugin['source'] === 'Default') {
            throw self::conflict('core_plugin', 'This plugin belongs to the shop and cannot be deleted.');
        }
        if ($plugin['installed']) {
            throw self::conflict('installed', 'Uninstall the plugin first.');
        }

        $this->actions->guard($plugin['name'], function () use ($plugin): void {
            try {
                $this->directories->remove($plugin['namespace'], $plugin['source'], $plugin['name']);
            } catch (RuntimeException) {
                throw self::conflict('not_writable', 'The web server must not delete the files of this plugin.');
            }
            $this->directories->forgetPrevious($plugin['name']);
            $this->actions->forget($plugin['name']);
        });

        return ResponseFactory::noContent();
    }

    /**
     * Whether the shop can try plugins before they are switched on, for the question beforehand. Starts no process.
     *
     * @return array{possible: bool, reason: string|null}
     */
    #[AdminRoute(path: '/plugin-load-check', methods: ['GET'], name: 'plugins.load_check', acl: 'pluginmanager:read')]
    public function loadCheck(Request $request, AdminApiContext $context): array
    {
        $obstacle = $this->loadCheck->knownObstacle();

        return ['possible' => $obstacle === null, 'reason' => $obstacle?->code];
    }

    /**
     * @return array{enabled: bool, switchedOff: list<array{name: string, label: string}>, active: list<array{name: string, label: string}>}
     */
    #[AdminRoute(path: '/plugin-safe-mode', methods: ['GET'], name: 'plugins.safe_mode', acl: 'pluginmanager:read')]
    public function safeMode(Request $request, AdminApiContext $context): array
    {
        return $this->safeMode->state();
    }

    /**
     * Body: "enabled".
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugin-safe-mode', methods: ['PUT'], name: 'plugins.safe_mode_set', acl: 'pluginmanager:install')]
    public function setSafeMode(Request $request, AdminApiContext $context): array
    {
        $enabled = self::body($request, ['enabled'])['enabled'] ?? null;
        if (!\is_bool($enabled)) {
            throw ProblemException::invalidFields([['field' => 'enabled', 'code' => 'required']]);
        }
        $result = $enabled ? $this->safeMode->enable() : $this->safeMode->disable();

        return $this->safeMode->state() + $result;
    }

    /**
     * @return Record
     */
    private function plugin(Request $request): array
    {
        return $this->records->find((string) $request->attributes->get('name')) ?? throw ProblemException::notFound();
    }

    /**
     * @param Record $plugin
     */
    private function requireFiles(array $plugin): void
    {
        if (!$this->hasFiles($plugin)) {
            throw self::conflict('files_missing', 'The files of the plugin are missing on the server.');
        }
    }

    /**
     * @param Record $plugin
     */
    private function hasFiles(array $plugin): bool
    {
        $path = $this->directories->path($plugin['namespace'], $plugin['source'], $plugin['name']);

        return $path !== null && is_file($path . '/' . PluginDirectories::mainFile($plugin['namespace'], $plugin['name']));
    }

    /**
     * Plugins say themselves whether they can be installed, uninstalled and updated in the backend.
     */
    private static function requireSupport(bool $supported): void
    {
        if (!$supported) {
            throw self::conflict('not_supported', 'The plugin does not allow this action.');
        }
    }

    /**
     * The themes of a plugin go with it, so a shop would be left without a design.
     */
    private function checkThemes(int $pluginId): void
    {
        $uses = $this->records->themeUses($pluginId);
        if ($uses['usedBy'] !== [] || $uses['children'] !== []) {
            $names = array_values(array_filter(array_map($this->themeNames->byId(...), $uses['children'])));
            throw new ProblemException(409, 'Conflict', 'A shop or another theme uses a theme of this plugin. Choose another one first.', extensions: ['code' => 'theme_in_use', 'usedBy' => $uses['usedBy'], 'childNames' => $names]);
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private function checkRequiredBy(string $name, array $body): void
    {
        if (($body['force'] ?? false) === true) {
            return;
        }
        $plugins = $this->dependencies->requiredBy($name);
        if ($plugins !== []) {
            throw new ProblemException(409, 'Conflict', 'Other active plugins need this one. Repeat the request with "force": true.', extensions: ['code' => 'required_by', 'plugins' => $plugins]);
        }
    }

    /**
     * JSON object with known fields only; an empty body counts as {}.
     *
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     */
    private static function body(Request $request, array $fields): array
    {
        $body = $request->getContent() === '' ? [] : JsonBody::decode($request);
        $unknown = array_diff(array_keys($body), $fields);
        if ($unknown !== []) {
            throw ProblemException::invalidFields(array_map(static fn (string $field): array => ['field' => $field, 'code' => 'unknown'], array_values($unknown)));
        }

        return $body;
    }

    private static function conflict(string $code, string $detail): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code]);
    }
}
