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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Emotion\Struct;

use Shopware\Bundle\StoreFrontBundle\Struct\Extendable;

/**
 * Description of Emotion
 *
 * @author christopher
 */
class Emotion extends Extendable {

    protected $id;
    protected $name;
    protected $category;
    protected $isLandingpage;
    protected $isIndex;
    protected $meta_title;
    protected $meta_description;
    protected $meta_keywords;
    protected $active;

    function __construct($id, $name) {
        $this->id = $id;
        $this->name = $name;
    }

    function getId() {
        return $this->id;
    }

    function getName() {
        return $this->name;
    }
    
    function getCategory() {
        return $this->category;
    }
    
    function setCategory($category) {
        $this->category = $category;
    }
    
    function getIsLandingpage() {
        return $this->isLandingpage;
    }
    
    function setIsLandingpage($isLandingpage) {
        $this->isLandingpage = $isLandingpage;
    }
    
    function getIsIndex() {
        return $this->isIndex;
    }
    
    function setIsIndex($isIndex) {
        $this->isIndex = $isIndex;
    }
    
    function getActive() {
        return $this->active;
    }
    
    function setActive($active) {
        $this->active = $active;
    }
    
    function getMetatitle() {
        return $this->meta_title;
    }
    function getMetadescription() {
        return $this->meta_description;
    }
    function getMetakeywords() {
        return $this->meta_keywords;
    }
    
    function setMetatitle($tit) {
        $this->meta_title = $tit;
    }
    function setMetadescription($des) {
        $this->meta_description = $des;
    }
    function setMetakeywords($key) {
        $this->meta_keywords = $key;
    }

}
