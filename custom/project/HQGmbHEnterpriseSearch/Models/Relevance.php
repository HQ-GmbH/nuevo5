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

namespace HQGmbHEnterpriseSearch\Models;

use Doctrine\ORM\Mapping AS ORM;
use Shopware\Components\Model\ModelEntity;

/**
 * Description of Relevance
 *
 * @author christopher
 * @ORM\Entity
 * @ORM\Table(name="s_plugin_hq_enterprise_search_relevance")
 */
class Relevance extends ModelEntity {

    const QUERY_MATCH = 'match';
    const QUERY_PREFIX = 'prefix';
    const QUERY_FUZZY = 'fuzzy';

    /**
     * @var int
     *
     * @ORM\Id
     * @ORM\Column(type="integer")
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    private $id;

    /**
     *
     * @var string
     * 
     * @ORM\Column(type="string")
     */
    private $name;

    /**
     *
     * @var float
     * @ORM\Column(type="float")
     */
    private $boost;

    /**
     *
     * @var string
     * @ORM\Column(type="string")
     */
    private $field;

    /**
     *
     * @var string
     * @ORM\Column(type="string")
     */
    private $queryType;

    /**
     * @var int
     *
     * @ORM\Column(type="integer")
     */
    private $shopId;
    
    /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $active;
    

    function getId() {
        return $this->id;
    }

    function getName() {
        return $this->name;
    }

    function getBoost() {
        return $this->boost;
    }

    function getField() {
        return $this->field;
    }

    function getShopId() {
        return $this->shopId;
    }

    function setName($name) {
        $this->name = $name;
    }

    function setBoost($boost) {
        $this->boost = $boost;
    }

    function setField($field) {
        $this->field = $field;
    }

    function setShopId($shopId) {
        $this->shopId = $shopId;
    }

    function getQueryType() {
        return $this->queryType;
    }

    function setQueryType($queryType) {
        $this->queryType = $queryType;
    }

    function getActive() {
        return $this->active;
    }

    function setActive($active) {
        $this->active = $active;
    }

}
