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
namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Category\Struct;

use Shopware\Bundle\StoreFrontBundle\Struct\Extendable;
/**
 * Description of Category
 *
 * @author christopher
 */
class Category extends Extendable{
    
    protected $id;
    
    /**
     * @var bool
     */
    protected $blog;
    
    protected $description;
    protected $meta_title;
    protected $metadescription;
    protected $metakeywords;
    protected $active;


    public function __construct($id, $description) {
        $this->id = $id;
        $this->description = $description;
    }
    
    function getId() {
        return $this->id;
    }

    function getName() {
        return $this->description;
    }

    function getBlog() {
        return $this->blog;
    }
    function getMetatitle() {
        return $this->meta_title;
    }
    function getMetadescription() {
        return $this->metadescription;
    }
    function getMetakeywords() {
        return $this->metakeywords;
    }
    function getActive() {
        return $this->active;
    }
    
    /**
     * @param bool $blog
     */
    function setBlog($blog) {
        $this->blog = $blog;
    }
    function setMetatitle($tit) {
        $this->meta_title = $tit;
    }
    function setMetadescription($des) {
        $this->metadescription = $des;
    }
    function setMetakeywords($key) {
        $this->metakeywords = $key;
    }
    function setActive($active) {
        $this->active = $active;
    }

}
