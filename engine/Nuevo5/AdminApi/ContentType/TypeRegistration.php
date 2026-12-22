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

namespace Nuevo5\AdminApi\ContentType;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Everything the shop knows about a content type besides its table: menu entry, rights, texts of the classic pages,
 * addresses. Writes only the rows of one type; the synchronization of the core goes through all types and drops the
 * tables of those it does not know.
 *
 * @phpstan-import-type Type from TypeDefinition
 * @phpstan-import-type Field from TypeDefinition
 */
final class TypeRegistration
{
    public const PRIVILEGES = ['read', 'create', 'edit', 'delete'];

    private const MENU_NAMESPACE = 'backend/index/view/main';

    /**
     * Texts of a field in the classic form: suffix of the snippet => setting
     */
    private const FIELD_TEXTS = ['_label' => 'label', '_helpText' => 'helpText', '_description' => 'supportText'];

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function controller(string $name): string
    {
        return 'Custom' . ucfirst($name);
    }

    public static function resource(string $name): string
    {
        return 'custom' . strtolower($name);
    }

    /**
     * Main entries of the menu and those that already have a content type below them.
     *
     * @return list<array{controller: string, label: string}>
     */
    public function menuParents(): array
    {
        $parents = [];
        $rows = $this->connection->fetchAllAssociative(
            "SELECT m.controller, m.name FROM s_core_menu m
             WHERE m.controller IS NOT NULL AND m.controller <> '' AND m.content_type IS NULL
               AND (m.parent IS NULL OR m.parent = 0 OR EXISTS (SELECT 1 FROM s_core_menu c WHERE c.parent = m.id AND c.content_type IS NOT NULL))
             ORDER BY m.position, m.id"
        );
        foreach ($rows as $row) {
            $parents[(string) $row['controller']] ??= ['controller' => (string) $row['controller'], 'label' => (string) $row['name']];
        }

        return array_values($parents);
    }

    /**
     * Whether another menu entry in the same place has this name: the table allows it only once.
     */
    public function isLabelTaken(string $label, string $parent, ?string $name): bool
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM s_core_menu WHERE name = ? AND parent = ? AND (content_type IS NULL OR content_type <> ?)',
            [$label, $this->parentId($parent), $name ?? '']
        ) > 0;
    }

    public function hasResource(string $name): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_acl_resources WHERE name = ?', [self::resource($name)]) > 0;
    }

    public function menuId(string $name): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_core_menu WHERE content_type = ? ORDER BY active DESC, id LIMIT 1', [$name]);

        return $id !== false ? (int) $id : null;
    }

    /**
     * Menu entry and rights. The entry keeps its row and whether it is active.
     *
     * @param Type $type
     */
    public function write(array $type): void
    {
        $entry = [
            'parent' => $this->parentId($type['menuParent']),
            'name' => $type['label'],
            'class' => $type['menuIcon'],
            'position' => $type['menuPosition'],
            'controller' => self::controller($type['name']),
            'action' => 'index',
        ];
        $id = $this->menuId($type['name']);
        if ($id !== null) {
            $this->connection->update('s_core_menu', $entry, ['id' => $id]);
        } else {
            $this->connection->insert('s_core_menu', $entry + ['active' => 1, 'content_type' => $type['name']]);
        }

        $resource = self::resource($type['name']);
        $resourceId = $this->connection->fetchOne('SELECT id FROM s_core_acl_resources WHERE name = ?', [$resource]);
        if ($resourceId === false) {
            $this->connection->insert('s_core_acl_resources', ['name' => $resource]);
            $resourceId = $this->connection->lastInsertId();
        }
        $existing = $this->connection->fetchFirstColumn('SELECT name FROM s_core_acl_privileges WHERE resourceID = ?', [(int) $resourceId]);
        foreach (array_diff(self::PRIVILEGES, $existing) as $privilege) {
            $this->connection->insert('s_core_acl_privileges', ['resourceID' => (int) $resourceId, 'name' => $privilege]);
        }
    }

    /**
     * Texts of the classic pages. They are copies of the definition, and as soon as they exist the classic pages show
     * them instead of it. A text somebody has changed stays.
     *
     * @param Type|null $before
     * @param Type      $type
     */
    public function writeTexts(?array $before, array $type): void
    {
        $controller = self::controller($type['name']);
        $menu = $controller . '/index';
        if ($before !== null && $before['label'] !== $type['label']) {
            $this->replaceText(self::MENU_NAMESPACE, $menu, $before['label'], $type['label']);
            $this->replaceText($this->frontendNamespace($type['name']), 'name', $before['label'], $type['label']);
        }
        $locale = $this->connection->fetchOne("SELECT id FROM s_core_locales WHERE locale = 'en_GB'");
        if ($locale !== false && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_snippets WHERE namespace = ? AND name = ? AND localeID = ?', [self::MENU_NAMESPACE, $menu, (int) $locale]) === 0) {
            $this->connection->insert('s_core_snippets', [
                'namespace' => self::MENU_NAMESPACE, 'shopID' => 1, 'localeID' => (int) $locale, 'name' => $menu, 'value' => $type['label'],
                'created' => date('Y-m-d H:i:s'), 'updated' => date('Y-m-d H:i:s'),
            ]);
        }

        $fields = array_column($type['fields'], null, 'name');
        foreach ($before['fields'] ?? [] as $old) {
            $new = $fields[$old['name']] ?? null;
            $prefix = strtolower($old['name']);
            if ($new === null) {
                $names = array_map(static fn (string $suffix): string => $prefix . $suffix, array_keys(self::FIELD_TEXTS));
                $this->connection->executeStatement(
                    'DELETE FROM s_core_snippets WHERE namespace IN (?) AND name IN (?)',
                    [[$this->backendNamespace($type['name']), $this->frontendNamespace($type['name'])], $names],
                    [ArrayParameterType::STRING, ArrayParameterType::STRING]
                );
                continue;
            }
            foreach (self::FIELD_TEXTS as $suffix => $setting) {
                if ($old[$setting] !== $new[$setting] && $old[$setting] !== '') {
                    $this->replaceText($this->backendNamespace($type['name']), $prefix . $suffix, $old[$setting], $new[$setting]);
                }
            }
            if ($old['label'] !== $new['label']) {
                $this->replaceText($this->frontendNamespace($type['name']), $prefix . '_label', $old['label'], $new['label']);
            }
        }
    }

    /**
     * Roles that have a right for the entries of the type.
     *
     * @return list<int>
     */
    public function roles(string $name): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT DISTINCT a.roleID FROM s_core_acl_roles a INNER JOIN s_core_acl_resources r ON r.id = a.resourceID WHERE r.name = ? ORDER BY a.roleID',
            [self::resource($name)]
        ));
    }

    public function remove(string $name): void
    {
        $this->connection->delete('s_core_menu', ['content_type' => $name]);

        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_core_acl_resources WHERE name = ?', [self::resource($name)]) as $id) {
            $this->connection->executeStatement(
                'DELETE q FROM s_core_acl_privilege_requirements q INNER JOIN s_core_acl_privileges p ON p.id IN (q.privilege_id, q.required_privilege_id) WHERE p.resourceID = ?',
                [(int) $id]
            );
            $this->connection->delete('s_core_acl_roles', ['resourceID' => (int) $id]);
            $this->connection->delete('s_core_acl_privileges', ['resourceID' => (int) $id]);
            $this->connection->delete('s_core_acl_resources', ['id' => (int) $id]);
        }

        $this->connection->executeStatement(
            'DELETE FROM s_core_snippets WHERE namespace IN (?)',
            [[$this->backendNamespace($name), $this->frontendNamespace($name)]],
            [ArrayParameterType::STRING]
        );
        $this->connection->delete('s_core_snippets', ['namespace' => self::MENU_NAMESPACE, 'name' => self::controller($name) . '/index']);

        $path = 'sViewport=' . self::controller($name);
        $this->connection->executeStatement('DELETE FROM s_core_rewrite_urls WHERE org_path = ? OR org_path LIKE ?', [$path, addcslashes($path, '\\%_') . '&%']);
    }

    private function parentId(string $controller): ?int
    {
        // The same entry the synchronization of the core finds, but a main entry first
        $id = $this->connection->fetchOne('SELECT id FROM s_core_menu WHERE controller = ? ORDER BY (parent IS NULL OR parent = 0) DESC, id LIMIT 1', [$controller]);

        return $id !== false ? (int) $id : null;
    }

    private function replaceText(string $namespace, string $name, string $from, string $to): void
    {
        if ($to === '') {
            $this->connection->executeStatement('DELETE FROM s_core_snippets WHERE namespace = ? AND name = ? AND BINARY value = ?', [$namespace, $name, $from]);

            return;
        }
        $this->connection->executeStatement(
            'UPDATE s_core_snippets SET value = ?, updated = NOW() WHERE namespace = ? AND name = ? AND BINARY value = ?',
            [$to, $namespace, $name, $from]
        );
    }

    private function backendNamespace(string $name): string
    {
        return 'backend/' . self::resource($name) . '/main';
    }

    private function frontendNamespace(string $name): string
    {
        return 'frontend/' . self::resource($name) . '/main';
    }
}
