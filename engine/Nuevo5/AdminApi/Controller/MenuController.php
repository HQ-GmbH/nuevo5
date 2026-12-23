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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Legacy\EmbeddedModuleResolver;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\PluginSdk\Extension\ExtensionState;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\HttpFoundation\Request;

/**
 * Main menu of the backend from s_core_menu, filtered by the privileges of the role
 * with the same rules as the Ext JS menu (backend/index/menu.tpl).
 *
 * Every entry still opens the Ext JS module ("target": "legacy"), in the new backend embedded via
 * "/backend/?nuevo5Embed=<id>" (compatibility mode, C1c); Vue modules follow with C2/C3.
 */
final class MenuController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Snippet_Manager $snippets,
    ) {
    }

    /**
     * "extensions" changes when plugins are switched on or off or updated, so that an open backend notices it.
     *
     * @return array{items: list<array<string, mixed>>, extensions: string}
     */
    #[AdminRoute(path: '/menu', methods: ['GET'], name: 'menu', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function menu(Request $request, AdminApiContext $context): array
    {
        $locale = $context->getIdentity()->locale ?? null;
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT m.id, m.parent, m.name, m.onclick, m.class, m.controller, m.action, m.shortcut, m.content_type, p.name AS plugin
             FROM s_core_menu m
             LEFT JOIN s_core_plugins p ON p.id = m.pluginID
             WHERE m.active = 1 AND (m.pluginID IS NULL OR p.active = 1)
             ORDER BY m.parent, m.position, m.id'
        );

        $byParent = [];
        foreach ($rows as $row) {
            $byParent[(int) ($row['parent'] ?? 0)][] = $row;
        }

        return ['items' => $this->build($byParent, 0, $context), 'extensions' => ExtensionState::read($this->connection)];
    }

    /**
     * @param array<int, list<array<string, mixed>>> $byParent
     *
     * @return list<array<string, mixed>>
     */
    private function build(array $byParent, int $parentId, AdminApiContext $context, int $depth = 0): array
    {
        $items = [];
        if ($depth > 10) {
            return $items;
        }

        foreach ($byParent[$parentId] ?? [] as $row) {
            if (!EmbeddedModuleResolver::isEntryVisible($row, $context)) {
                continue;
            }
            $controller = (string) ($row['controller'] ?? '');
            $action = (string) ($row['action'] ?? '');

            $children = $this->build($byParent, (int) $row['id'], $context, $depth + 1);
            $opensModule = $controller !== '' && $action !== '';
            // Categories without visible entries are left out (the Ext JS menu shows them empty).
            if (!$opensModule && $children === [] && empty($row['onclick'])) {
                continue;
            }

            $items[] = [
                'id' => (int) $row['id'],
                'label' => $this->translate($row),
                'icon' => $row['class'] !== null ? (string) $row['class'] : null,
                'controller' => $controller !== '' ? $controller : null,
                'action' => $action !== '' ? $action : null,
                'shortcut' => $row['shortcut'] !== null ? (string) $row['shortcut'] : null,
                // Technical name of the content type whose entries the menu entry opens
                'contentType' => $row['content_type'] !== null && $row['content_type'] !== '' ? (string) $row['content_type'] : null,
                // Technical name of the plugin the menu entry belongs to
                'plugin' => $row['plugin'] !== null ? (string) $row['plugin'] : null,
                'target' => 'legacy',
                'hasLegacyHandler' => !empty($row['onclick']),
                'children' => $children,
            ];
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function translate(array $row): string
    {
        $label = (string) $row['name'];
        $controller = (string) ($row['controller'] ?? '');
        if ($controller === '') {
            return $label;
        }
        $action = (string) ($row['action'] ?? '');
        $name = $action !== '' && $action !== 'Index' ? $controller . '/' . $action : $controller;

        return (string) $this->snippets->getNamespace('backend/index/view/main')->get($name, $label);
    }
}
