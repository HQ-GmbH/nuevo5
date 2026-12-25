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

/**
 * @autor marcus
 */
class HQGmbHEnterpriseSearchProductStreams extends \Shopware_Controllers_Backend_Application
{
    /**
     * @var string
     */
    protected $model = \Shopware\Models\ProductStream\ProductStream::class;

    /**
     * @var string
     */
    protected $alias = 'productStreams';

//    public function createAction()
//    {
//    }
//
//    public function updateAction()
//    {
//    }
//
//    public function deleteAction()
//    {
//    }

    protected function initAcl(): void
    {
        $this->setAclResourceName(AclResource::NAME);
        // The streams belong to the shop, not to the search
        $this->addAclPermissions('create', ['create'], 'productstream');
        $this->addAclPermissions('update', ['update'], 'productstream');
        $this->addAclPermissions('delete', ['delete'], 'productstream');
    }
}
