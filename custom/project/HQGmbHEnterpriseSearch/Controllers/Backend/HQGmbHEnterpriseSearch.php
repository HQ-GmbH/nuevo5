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
 * Description of HQGmbHEnterpriseSearch
 *
 * @author HQ GmbH
 */
class HQGmbHEnterpriseSearch extends \Shopware_Controllers_Backend_ExtJs {

    //put your code here


    public function getSearchFieldsAction() {
        /* @var $analyzer \HQGmbHEnterpriseSearch\Components\MappingAnalyzer */
        $analyzer = $this->container->get('h_q_gmb_h_enterprise_search.mapping_analyzer');
        $repo = Shopware()->Container()->get('models')->getRepository(\Shopware\Models\Shop\Shop::class);
        $shop = $repo->getActiveById(1);
        $struct = \Shopware\Bundle\StoreFrontBundle\Struct\Shop::createFromShopEntity($shop);
        $struct->setLocale(new \Shopware\Bundle\StoreFrontBundle\Struct\Locale());
        $data = $analyzer->getMappingData($struct);

        $this->View()->assign([
            'success' => true,
            'data' => $data
        ]);
    }

    public function getQueryTypeAction() {
        /*@var $snippets \Shopware_Components_Snippet_Manager*/
        $snippets = $this->container->get('snippets');
        $snippet = $snippets->getNamespace('backend/plugins/hq_enterprise_search/main');
        $this->View()->assign([
            'success' => true,
            'data' =>  [
            ['type'=>\HQGmbHEnterpriseSearch\Models\Relevance::QUERY_FUZZY, 'label'=>$snippet->get('relevanceDetail/queryType/fuzzy','fuzzy')],
            ['type'=>\HQGmbHEnterpriseSearch\Models\Relevance::QUERY_PREFIX, 'label'=>$snippet->get('relevanceDetail/queryType/prefix','prefix')],
            ['type'=>\HQGmbHEnterpriseSearch\Models\Relevance::QUERY_MATCH, 'label'=>$snippet->get('relevanceDetail/queryType/match','match')],
        ]]);
    }

    protected function initAcl(): void
    {
        $this->setAclResourceName(AclResource::NAME);
    }
}
