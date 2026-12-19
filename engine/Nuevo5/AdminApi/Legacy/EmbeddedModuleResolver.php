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

namespace Nuevo5\AdminApi\Legacy;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Compatibility mode of the new backend (docs/BACKEND-ARCHITEKTUR.md, C1c): resolves the menu entry
 * whose Ext JS module the classic backend opens when it is embedded in the new backend
 * ("/backend/?nuevo5Embed=<menu entry id>").
 *
 * The same rules as for the menu of the Admin API apply (GET /v1/menu): the entry and its plugin are
 * active, the role may read the resource, "detail" entries need the privilege "create".
 */
final class EmbeddedModuleResolver
{
    private const NAME = '/^[A-Za-z][A-Za-z0-9_]{0,99}$/';

    /**
     * Modules that open one record directly ("?nuevo5Embed=<menu entry id>&nuevo5Record=<id>"), with the name of
     * the parameter their Ext JS application reads, e.g. the order module opens the detail window of "orderId", the
     * article module (menu entry "Anlegen") the article "articleId" instead of a new one (since C3c1).
     */
    private const RECORD_PARAMETERS = ['Order/Index' => 'orderId', 'Article/Detail' => 'articleId'];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Menu semantics of the Ext JS backend: a resource without ACL entry is visible.
     *
     * @param array<string, mixed> $row s_core_menu row with "controller" and "action"
     */
    public static function isEntryVisible(array $row, AdminApiContext $context): bool
    {
        $resource = strtolower((string) ($row['controller'] ?? ''));
        if ($resource !== '' && !$context->isVisible($resource, 'read')) {
            return false;
        }

        return strtolower((string) ($row['action'] ?? '')) !== 'detail' || $context->isVisible($resource, 'create');
    }

    /**
     * Name of the parameter with which the module of a resolved entry opens one record, or null if it cannot.
     */
    public static function recordParameter(?string $controller, ?string $action): ?string
    {
        if ($controller === null || $action === null) {
            return null;
        }

        return self::RECORD_PARAMETERS[$controller . '/' . $action] ?? null;
    }

    /**
     * Null if the entry does not exist, is inactive, opens nothing or is not allowed for the role.
     *
     * With $forRecord (one record of a module of RECORD_PARAMETERS, "&nuevo5Record=<id>"), the read privilege of the
     * resource is enough also for a "detail" entry: the entry then opens an existing record instead of creating one,
     * e.g. the article "Anlegen" entry opens an article for roles that may read articles (decided 19.12.2026). What
     * the role may change is still checked by the Ext JS module itself (e.g. article/save).
     *
     * @return array{id: int, name: string, controller: string|null, action: string|null, onclick: string|null}|null
     */
    public function resolve(int $menuId, AdminApiContext $context, bool $forRecord = false): ?array
    {
        if ($menuId <= 0 || !$context->isAuthenticated()) {
            return null;
        }

        /** @var array<string, mixed>|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT m.id, m.name, m.onclick, m.controller, m.action
             FROM s_core_menu m
             LEFT JOIN s_core_plugins p ON p.id = m.pluginID
             WHERE m.id = :id AND m.active = 1 AND (m.pluginID IS NULL OR p.active = 1)',
            ['id' => $menuId]
        );
        if ($row === false) {
            return null;
        }
        $opensRecord = $forRecord && self::recordParameter((string) ($row['controller'] ?? ''), (string) ($row['action'] ?? '')) !== null;
        $resource = strtolower((string) ($row['controller'] ?? ''));
        if ($opensRecord ? ($resource !== '' && !$context->isVisible($resource, 'read')) : !self::isEntryVisible($row, $context)) {
            return null;
        }

        $controller = (string) ($row['controller'] ?? '');
        $action = (string) ($row['action'] ?? '');
        $onclick = trim((string) ($row['onclick'] ?? ''));
        $opensModule = preg_match(self::NAME, $controller) === 1 && preg_match(self::NAME, $action) === 1;
        if (!$opensModule && $onclick === '') {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'controller' => $opensModule ? $controller : null,
            'action' => $opensModule ? $action : null,
            'onclick' => $onclick !== '' ? $onclick : null,
        ];
    }
}
