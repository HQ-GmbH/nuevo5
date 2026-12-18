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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Content\Struct;

use Shopware\Bundle\StoreFrontBundle\Struct\Extendable;

/**
 * Description of Content
 *
 * @author christopher
 */
class Content extends Extendable {

    protected $id;
    protected $description;
    protected $html;
    protected $meta_title;
    protected $meta_description;
    protected $meta_keywords;
    protected $active;

    public function __construct($id, $description, $html) {
        $this->id = $id;
        $this->description = $description;
        $this->html = $html;
    }

    public function getId() {
        return $this->id;
    }

    public function getName() {
        return $this->description;
    }

    public function getHtml() {
        return $this->html;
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
    
    function getActive() {
        return $this->active;
    }
    function setActive($active) {
        $this->active = $active;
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
