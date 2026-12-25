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

namespace HQGmbHEnterpriseSearch\Controllers\Backend;

use HQGmbHEnterpriseSearch\AdminApi\AclResource;
use HQGmbHEnterpriseSearch\Models\Relevance;
/**
 * Description of HQGmbHEnterpriseSearchRelevance
 *
 * @author HQ GmbH
 */
class HQGmbHEnterpriseSearchRelevance extends \Shopware_Controllers_Backend_Application {
    
    protected $model = Relevance::class;
    protected $alias = 'relevance';

    protected function initAcl(): void
    {
        $this->setAclResourceName(AclResource::NAME);
        $this->addAclPermissions(AclResource::CREATE, ['create']);
        $this->addAclPermissions(AclResource::UPDATE, ['update']);
        $this->addAclPermissions(AclResource::DELETE, ['delete']);
    }
}
