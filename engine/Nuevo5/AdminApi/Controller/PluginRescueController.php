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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Plugin\PluginRescue;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\CsrfToken;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Switches a plugin off that stops the shop. The kernel answers these paths without third-party plugins
 * (Shopware\Kernel::bootFor()), so they work when every other request fails.
 */
final class PluginRescueController
{
    private const NAME = ['name' => '[A-Za-z][A-Za-z0-9_]*'];

    public function __construct(private readonly PluginRescue $rescue)
    {
    }

    /**
     * With the CSRF token, because GET /me does not answer either when a plugin stops the shop.
     *
     * @return array{csrfToken: string|null, plugins: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/plugin-rescue', methods: ['GET'], name: 'plugin_rescue.list', acl: 'pluginmanager:install')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $session = $context->getSession();

        return ['csrfToken' => $session !== null ? CsrfToken::get($session) : null, 'plugins' => $this->rescue->plugins()];
    }

    /**
     * @return array{plugin: string, result: string}
     */
    #[AdminRoute(path: '/plugin-rescue/{name}/deactivate', methods: ['POST'], name: 'plugin_rescue.deactivate', acl: 'pluginmanager:install', requirements: self::NAME)]
    public function deactivate(Request $request, AdminApiContext $context): array
    {
        $name = (string) $request->attributes->get('name');
        $this->rescue->deactivate($this->rescue->find($name) ?? throw ProblemException::notFound());

        return ['plugin' => $name, 'result' => 'deactivated'];
    }

    /**
     * @return array{plugin: string, result: string}
     */
    #[AdminRoute(path: '/plugin-rescue/{name}/withdraw', methods: ['POST'], name: 'plugin_rescue.withdraw', acl: 'pluginmanager:install', requirements: self::NAME)]
    public function withdraw(Request $request, AdminApiContext $context): array
    {
        $name = (string) $request->attributes->get('name');
        $plugin = $this->rescue->find($name) ?? throw ProblemException::notFound();
        try {
            return ['plugin' => $name, 'result' => $this->rescue->withdraw($plugin, $name)];
        } catch (RuntimeException) {
            throw new ProblemException(409, 'Conflict', 'The web server must not move the files of this plugin.', extensions: ['code' => 'not_writable']);
        }
    }
}
