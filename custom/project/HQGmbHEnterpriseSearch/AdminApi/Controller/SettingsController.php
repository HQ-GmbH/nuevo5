<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\AdminApi\Input\SettingsFields;
use HQGmbHEnterpriseSearch\AdminApi\Lookup;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Settings of the Enterprise Search per shop (tab "Grundeinstellungen" of the Ext JS module).
 *
 * As in version 1.6.2, the search itself reads the settings of shop 1 for all shops (Components/SettingProvider);
 * the settings of other shops are stored like in the Ext JS module.
 */
final class SettingsController
{
    private const TABLE = 's_plugin_hq_enterprise_search_settings';

    public function __construct(
        private readonly Connection $connection,
        private readonly Lookup $lookup,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/settings', methods: ['GET'], name: 'plugin.hq_enterprise_search.settings', acl: 'hq_enterprise_search:read', query: ['shopId'])]
    public function read(Request $request, AdminApiContext $context): array
    {
        return $this->answer($this->lookup->shopFromQuery($request));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/settings', methods: ['PUT'], name: 'plugin.hq_enterprise_search.settings_save', acl: 'hq_enterprise_search:update', query: ['shopId'])]
    public function save(Request $request, AdminApiContext $context): array
    {
        $shopId = $this->lookup->shopFromQuery($request);
        $body = JsonBody::decode($request);
        $values = $body['values'] ?? null;
        if (!\is_array($values) || (array_is_list($values) && $values !== [])) {
            throw ProblemException::badRequest('"values" must be an object with the changed fields.');
        }
        $checked = SettingsFields::validate($values);
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }

        $row = $this->row($shopId);
        $merged = array_merge(SettingsFields::values($row), $checked['values']);
        $data = [];
        foreach (SettingsFields::names() as $name) {
            $value = $merged[$name];
            $data['`' . $name . '`'] = \is_bool($value) ? (int) $value : $value;
        }

        if ($row === null) {
            $data['`shopId`'] = $shopId;
            $this->connection->insert(self::TABLE, $data);
        } else {
            $this->connection->update(self::TABLE, $data, ['id' => (int) $row['id']]);
        }

        return $this->answer($shopId);
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(int $shopId): array
    {
        $row = $this->row($shopId);

        return [
            'shopId' => $shopId,
            'shops' => $this->lookup->shopList(),
            'stored' => $row !== null,
            'fields' => SettingsFields::describe(SettingsFields::values($row)),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $shopId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE shopId = :shopId ORDER BY id LIMIT 1', ['shopId' => $shopId]);

        return $row === false ? null : $row;
    }
}
