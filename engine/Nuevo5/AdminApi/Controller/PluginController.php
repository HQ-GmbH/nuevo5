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
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Plugin\PluginRecords;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\PluginSdk\Extension\ExtensionPresenter;
use Shopware\Models\Shop\Locale;
use Symfony\Component\HttpFoundation\Request;

/**
 * Plugins as a list (step C2b, first list of the list schema).
 *
 * Privilege "pluginmanager" / "read", which shows the plugin manager in the Ext JS backend.
 */
final class PluginController
{
    private const UPDATE_AVAILABLE = "(p.installation_date IS NOT NULL AND COALESCE(p.update_version, '') <> '')";

    private const IN_SAFE_MODE = '(p.installation_date IS NOT NULL AND p.active = 0 AND p.in_safe_mode = 1)';

    public function __construct(private readonly Connection $connection, private readonly ExtensionPresenter $extensions)
    {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('name', 'p.name', searchable: true),
            new ListColumn('label', 'p.label', searchable: true),
            new ListColumn('version', 'p.version', filterable: false),
            new ListColumn('author', 'p.author', searchable: true),
            new ListColumn('source', 'p.source'),
            new ListColumn('core', "(p.source = 'Default')", ListColumn::TYPE_BOOLEAN),
            new ListColumn('managed', '(' . PluginRecords::MANAGED . ')', ListColumn::TYPE_BOOLEAN),
            new ListColumn('active', 'p.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('installed', '(p.installation_date IS NOT NULL)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('updateVersion', 'p.update_version', filterable: false),
            new ListColumn('updateAvailable', self::UPDATE_AVAILABLE, ListColumn::TYPE_BOOLEAN),
            new ListColumn('inSafeMode', self::IN_SAFE_MODE, ListColumn::TYPE_BOOLEAN),
            new ListColumn('installedAt', 'p.installation_date', ListColumn::TYPE_DATETIME),
            new ListColumn('updatedAt', 'p.update_date', ListColumn::TYPE_DATETIME),
            new ListColumn('hasConfig', '(EXISTS (SELECT 1 FROM s_core_config_forms f JOIN s_core_config_elements e ON e.form_id = f.id WHERE f.plugin_id = p.id))', ListColumn::TYPE_BOOLEAN, sortable: false),
        ], 'label', 'p.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/plugins/schema', methods: ['GET'], name: 'plugins.schema', acl: 'pluginmanager:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/plugins', methods: ['GET'], name: 'plugins.list', acl: 'pluginmanager:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('plugins', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'p.name',
                'p.label',
                'p.translations',
                'p.version',
                'p.author',
                'p.source',
                'p.active',
                'p.update_version',
                self::UPDATE_AVAILABLE . ' AS update_available',
                self::IN_SAFE_MODE . ' AS safe_mode',
                '(' . PluginRecords::MANAGED . ') AS managed',
                'p.installation_date',
                'p.update_date',
                '(EXISTS (SELECT 1 FROM s_core_config_forms f JOIN s_core_config_elements e ON e.form_id = f.id WHERE f.plugin_id = p.id)) AS has_config'
            )
            ->from('s_core_plugins', 'p');
        $total = $definition->apply($builder, $query);

        $locale = $context->getIdentity()->locale ?? null;
        $language = $locale instanceof Locale ? $locale->getLocale() : 'en_GB';
        $data = [];
        $rows = $builder->executeQuery()->fetchAllAssociative();
        foreach ($rows as $row) {
            $data[] = [
                'name' => (string) $row['name'],
                'label' => PluginConfigService::pluginLabel((string) $row['label'], $row['translations'], $language),
                'version' => (string) $row['version'],
                'author' => $row['author'] !== null ? (string) $row['author'] : null,
                'source' => (string) $row['source'],
                'core' => $row['source'] === 'Default',
                'managed' => (int) $row['managed'] === 1,
                'active' => (int) $row['active'] === 1,
                'installed' => $row['installation_date'] !== null,
                'updateVersion' => $row['update_version'] !== null && $row['update_version'] !== '' ? (string) $row['update_version'] : null,
                'updateAvailable' => (int) $row['update_available'] === 1,
                'inSafeMode' => (int) $row['safe_mode'] === 1,
                'installedAt' => self::date($row['installation_date']),
                'updatedAt' => self::date($row['update_date']),
                'hasConfig' => (int) $row['has_config'] === 1,
                // Whether its extension of the backend works, null without one
                'extension' => $this->extensions->note((string) $row['name'], str_starts_with($language, 'de') ? 'de' : 'en'),
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    private static function date(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        $date = date_create_immutable($value);

        return $date !== false ? $date->format(DATE_ATOM) : null;
    }
}
