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

use HQGmbHEnterpriseSearch\AdminApi\AclResource;
use HQGmbHEnterpriseSearch\AdminApi\Input\RelevanceInput;
use HQGmbHEnterpriseSearch\AdminApi\Input\SettingsFields;
use HQGmbHEnterpriseSearch\AdminApi\Lookup;
use HQGmbHEnterpriseSearch\AdminApi\SearchFields;
use HQGmbHEnterpriseSearch\Components\CheckElasticsearch;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Selections of the forms and the privileges of the signed-in role, so the new backend can hide what the role may
 * not do (the server checks every request anyway).
 */
final class OptionsController
{
    public function __construct(
        private readonly Lookup $lookup,
        private readonly SearchFields $searchFields,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/options', methods: ['GET'], name: 'plugin.hq_enterprise_search.options', acl: 'hq_enterprise_search:read')]
    public function options(Request $request, AdminApiContext $context): array
    {
        $privileges = [];
        foreach (AclResource::PRIVILEGES as $privilege) {
            $privileges[$privilege] = $context->isAllowed(AclResource::NAME, $privilege);
        }

        return [
            'shops' => $this->lookup->shopList(),
            'emotions' => $this->lookup->emotions(),
            'productStreams' => $this->lookup->productStreams(),
            'queryTypes' => RelevanceInput::QUERY_TYPES,
            'phoneticTypes' => SettingsFields::PHONETIC_TYPES,
            'searchOperations' => SettingsFields::SEARCH_OPERATIONS,
            'searchFields' => $this->searchFields->names(),
            'indexTypes' => CheckElasticsearch::CHECK_INDICES,
            'privileges' => $privileges,
        ];
    }
}
