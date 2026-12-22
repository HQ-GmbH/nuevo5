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

namespace Nuevo5\AdminApi\Plugin;

use Doctrine\DBAL\Connection;

/**
 * Rows of s_core_plugins as the plugin management needs them.
 *
 * Plugins the shop needs itself (no "enable" capability) and the former plugin manager are not managed here, as in the
 * Ext JS plugin manager.
 *
 * @phpstan-type Record array{id: int, name: string, label: string, namespace: string, source: string, version: string|null, updateVersion: string|null, author: string|null, link: string|null, active: bool, installed: bool, installedAt: string|null, updatedAt: string|null, inSafeMode: bool, canInstall: bool, canUpdate: bool, canKeepData: bool, description: string|null, translations: array<string, mixed>, changes: array<string, mixed>}
 */
final class PluginRecords
{
    public const MANAGED = "p.capability_enable = 1 AND p.name <> 'PluginManager'";

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param bool $managedOnly false: also a plugin that cannot be switched on or off by the installer
     *
     * @return Record|null
     */
    public function find(string $name, bool $managedOnly = true): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT p.* FROM s_core_plugins p WHERE p.name = ?' . ($managedOnly ? ' AND ' . self::MANAGED : '') . ' ORDER BY p.installation_date IS NULL, p.id LIMIT 1', [$name]);

        // The collation of the column ignores the case
        return $row === false || $row['name'] !== $name ? null : self::map($row);
    }

    /**
     * Plugins that do not belong to the shop itself.
     *
     * @param bool $managedOnly see find()
     *
     * @return list<Record>
     */
    public function thirdParty(bool $managedOnly = true): array
    {
        return array_map(self::map(...), $this->connection->fetchAllAssociative(
            "SELECT p.* FROM s_core_plugins p WHERE p.source <> 'Default'" . ($managedOnly ? ' AND ' . self::MANAGED : '')
            . ' ORDER BY GREATEST(COALESCE(p.update_date, p.added), COALESCE(p.installation_date, p.added)) DESC, p.id DESC'
        ));
    }

    /**
     * @return list<Record>
     */
    public function active(): array
    {
        return array_map(self::map(...), $this->connection->fetchAllAssociative('SELECT p.* FROM s_core_plugins p WHERE p.active = 1 AND p.installation_date IS NOT NULL AND ' . self::MANAGED . ' ORDER BY p.label'));
    }

    /**
     * Main shops that show a theme of the plugin or use it for documents, and themes that extend one.
     *
     * @return array{usedBy: list<array{shopName: string}>, childNames: list<string>}
     */
    public function themeUses(int $pluginId): array
    {
        $shops = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT s.name FROM s_core_shops s JOIN s_core_templates t ON t.id IN (s.template_id, s.document_template_id) WHERE t.plugin_id = ? AND s.main_id IS NULL ORDER BY s.name',
            [$pluginId]
        );
        $children = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT c.name FROM s_core_templates c JOIN s_core_templates t ON t.id = c.parent_id WHERE t.plugin_id = :plugin AND (c.plugin_id IS NULL OR c.plugin_id <> :plugin) ORDER BY c.name',
            ['plugin' => $pluginId]
        );

        return [
            'usedBy' => array_map(static fn (mixed $name): array => ['shopName' => (string) $name], $shops),
            'childNames' => array_map(strval(...), $children),
        ];
    }

    /**
     * Switches a plugin off without running its code.
     */
    public function forceInactive(int $id): void
    {
        $this->connection->executeStatement('UPDATE s_core_plugins SET active = 0 WHERE id = ?', [$id]);
    }

    /**
     * Without the code of the plugin: back to the state before a failed update.
     */
    public function setActive(int $id): void
    {
        $this->connection->executeStatement('UPDATE s_core_plugins SET active = 1 WHERE id = ?', [$id]);
    }

    /**
     * The files of the plugin are others now, so a newer version found earlier may be gone. Reading the plugin
     * directories again sets it, but never removes it.
     */
    public function forgetUpdate(string $name): void
    {
        $this->connection->executeStatement('UPDATE s_core_plugins SET update_version = NULL, update_source = NULL WHERE name = ?', [$name]);
    }

    public function setSafeMode(int $id, bool $inSafeMode): void
    {
        $this->connection->executeStatement('UPDATE s_core_plugins SET in_safe_mode = ? WHERE id = ?', [(int) $inSafeMode, $id]);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return Record
     */
    private static function map(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'label' => (string) $row['label'],
            'namespace' => (string) $row['namespace'],
            'source' => (string) $row['source'],
            'version' => self::text($row['version']),
            'updateVersion' => self::text($row['update_version']),
            'author' => self::text($row['author']),
            'link' => self::text($row['link']),
            'active' => (int) $row['active'] === 1,
            'installed' => $row['installation_date'] !== null,
            'installedAt' => self::date($row['installation_date']),
            'updatedAt' => self::date($row['update_date']),
            'inSafeMode' => (int) $row['in_safe_mode'] === 1,
            'canInstall' => (int) $row['capability_install'] === 1,
            'canUpdate' => (int) $row['capability_update'] === 1,
            'canKeepData' => (int) $row['capability_secure_uninstall'] === 1,
            'description' => self::text($row['description']),
            'translations' => self::json($row['translations']),
            'changes' => self::json($row['changes']),
        ];
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function date(mixed $value): ?string
    {
        $date = \is_string($value) && $value !== '' ? date_create_immutable($value) : false;

        return $date !== false ? $date->format(DATE_ATOM) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(mixed $value): array
    {
        $data = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($data) ? $data : [];
    }
}
