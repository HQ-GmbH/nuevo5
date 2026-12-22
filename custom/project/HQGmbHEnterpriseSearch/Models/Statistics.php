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

use DateTime;
use Shopware\Components\Model\ModelEntity;
use Doctrine\ORM\Mapping AS ORM;
/**
 * Searches of the visitors: one row per shop and search term
 *
 * @author HQ GmbH
 */
#[ORM\Entity(repositoryClass: Repository::class)]
#[ORM\Table(name: 's_plugin_hq_enterprise_search_statistics')]
// Not as argument of Table: Doctrine ORM 3 ignores it there
#[ORM\UniqueConstraint(name: Statistics::UNIQUE_INDEX, columns: ['shopId', 'searchTerm'])]
class Statistics extends ModelEntity{

    public const UNIQUE_INDEX = 'shop_search_term';

    /**
     * @var int
     */
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private $id;

    /**
     * @var int
     */
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private $shopId;

    /**
     * @var
     */
    #[ORM\ManyToOne(targetEntity: \Shopware\Models\Shop\Shop::class)]
    #[ORM\JoinColumn(name: 'shopId', referencedColumnName: 'id')]
    private $shop;

    /**
     * @var string
     */
    #[ORM\Column(type: 'string')]
    private $searchTerm;

    /**
     * @var DateTime
     */
    #[ORM\Column(type: 'datetime')]
    private $firstSearchDate;

    /**
     * @var DateTime
     */
    #[ORM\Column(type: 'datetime')]
    private $lastSearchDate;

    /**
     * @var int
     */
    #[ORM\Column(type: 'integer')]
    private $searchesCount;

    /**
     * @var int
     */
    #[ORM\Column(type: 'integer')]
    private $resultsCount;
    
    /**
     *
     * @var float
     */
    #[ORM\Column(type: 'float')]
    private $minScore;
    /**
     *
     * @var float
     */
    #[ORM\Column(type: 'float')]
    private $avgScore;/**
     *
     * @var float
     */
#[ORM\Column(type: 'float')]
private $maxScore;
    /**
     *
     * @var int
     */
    #[ORM\Column(type: 'integer')]
    private $suggestions;
    
    function getId() {
        return $this->id;
    }

    function getShop() {
        return $this->shop;
    }

    function getSearchTerm() {
        return $this->searchTerm;
    }

    function getFirstSearchDate(){
        return $this->firstSearchDate;
    }

    function getLastSearchDate(){
        return $this->lastSearchDate;
    }

    function getSearchesCount() {
        return $this->searchesCount;
    }

    function getResultsCount() {
        return $this->resultsCount;
    }

    
    function setShop($shop) {
        $this->shop = $shop;
    }

    function setSearchTerm($searchTerm) {
        $this->searchTerm = $searchTerm;
    }

    function setFirstSearchDate(DateTime $firstSearchDate) {
        $this->firstSearchDate = $firstSearchDate;
    }

    function setLastSearchDate(DateTime $lastSearchDate) {
        $this->lastSearchDate = $lastSearchDate;
    }

    function setSearchesCount($searchesCount) {
        $this->searchesCount = $searchesCount;
    }

    function setResultsCount($resultsCount) {
        $this->resultsCount = $resultsCount;
    }

    
    function getSuggestions() {
        return $this->suggestions;
    }

    function setSuggestions($suggestions) {
        $this->suggestions = $suggestions;
    }

    function getMinScore() {
        return $this->minScore;
    }

    function getAvgScore() {
        return $this->avgScore;
    }

    function getMaxScore() {
        return $this->maxScore;
    }

    function setMinScore($minScore) {
        $this->minScore = $minScore;
    }

    function setAvgScore($avgScore) {
        $this->avgScore = $avgScore;
    }

    function setMaxScore($maxScore) {
        $this->maxScore = $maxScore;
    }



    
}
