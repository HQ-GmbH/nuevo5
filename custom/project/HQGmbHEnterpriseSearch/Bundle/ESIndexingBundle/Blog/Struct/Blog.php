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
namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Blog\Struct;

use Shopware\Bundle\StoreFrontBundle\Struct\Extendable;
/**
 * Description of Blog
 *
 * @author christopher
 */
class Blog extends Extendable{
    
    protected $id;
    protected $title;
    protected $category;
    protected $categoryid;
    protected $description;
    protected $meta_title;
    protected $meta_description;
    protected $meta_keywords;
    protected $active;
    
    function __construct($id, $title) {
        $this->id = $id;
        $this->title = $title;
    }

    public function getId() {
        return $this->id;
    }

    public function getName() {
        return $this->title;
    }
    
    public function getCategory() {
        return $this->category;
    }
    
    public function getCategoryId() {
        return $this->categoryid;
    }
    
    public function getActive() {
        return $this->active;
    }
    
    public function setActive($active) {
        $this->active = $active;
    }
    
    public function setCategory($category) {
        $this->category = $category;
    }
    
    public function setCategoryId($categoryid) {
        $this->categoryid = $categoryid;
    }
    
     public function setDescription($des) {
        $this->description = $des;
    }
    
    public function getDescription() {
        return $this->description;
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
