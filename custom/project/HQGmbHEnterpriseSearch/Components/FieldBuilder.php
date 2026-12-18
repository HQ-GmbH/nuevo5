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

namespace HQGmbHEnterpriseSearch\Components;

use Shopware\Components\Model\ModelManager;
use HQGmbHEnterpriseSearch\Models\Relevance;
/**
 * Description of FieldBuilder
 *
 * @author christopher
 */
class FieldBuilder {
    
    private $mm;
    
    public function __construct(ModelManager $mm) {
        $this->mm = $mm;
    }
    
    /**
     * 
     * @return Relevance[]
     */
    public function getFields(){
        return $this->mm->getRepository(Relevance::class)->findBy(['active'=>true]);        
    }
    
}
