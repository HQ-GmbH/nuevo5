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

namespace Nuevo5\AdminApi\Dashboard;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Where a tile, a task or a search hit leads: a page of the new backend by the name of its route, or an entry of the
 * menu by controller and action. The user interface opens the new page of the entry if there is one, otherwise the
 * embedded classic module, and shows no link if the role does not see the entry.
 */
#[PluginApi]
final class BackendLink
{
    /**
     * @param array<string, string> $params
     * @param array<string, string> $query
     */
    private function __construct(
        public readonly ?string $route,
        public readonly ?string $controller,
        public readonly ?string $action,
        public readonly array $params,
        public readonly array $query,
    ) {
    }

    /**
     * @param array<string, string> $params placeholders of the path of the page, e.g. ['id' => '5']
     * @param array<string, string> $query
     */
    public static function page(string $route, array $params = [], array $query = []): self
    {
        return new self($route, null, null, $params, $query);
    }

    /**
     * Entry of s_core_menu, e.g. of the plugin itself.
     */
    public static function menu(string $controller, string $action = 'Index'): self
    {
        return new self(null, $controller, $action, [], []);
    }

    /**
     * @return array{route: string|null, controller: string|null, action: string|null, params: object, query: object}
     */
    public function toArray(): array
    {
        return ['route' => $this->route, 'controller' => $this->controller, 'action' => $this->action, 'params' => (object) $this->params, 'query' => (object) $this->query];
    }
}
