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

use Shopware\Components\Model\ModelEntity;
use Doctrine\ORM\Mapping as ORM;
use HQGmbHEnterpriseSearch\Components\PhoneticHelper;

/**
 * Description of Settings
 *
 * @author christopher
 * @ORM\Entity
 * @ORM\Table(name="s_plugin_hq_enterprise_search_settings")
 */
class Settings extends ModelEntity {

     
    
    /**
     * @var int
     *
     * @ORM\Id
     * @ORM\Column(type="integer")
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    private $id;

    /**
     * @var int
     *
     * @ORM\Column(type="integer");
     */
    private $shopId;

    /**
     *
     * @var float
     * @ORM\Column(type="float")
     */
    private $fuzziness=0;

    /**
     *
     * @var int
     * @ORM\Column(type="integer")
     */
    private $fuzzyExpansions=50;

    /**
     *
     * @var int
     * @ORM\Column(type="integer")
     */
    private $fuzzyPrefixLength=0;

    /**
     *
     * @var int
     * @ORM\Column(type="integer")
     */
    private $prefixExpansions=50;
    
    /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $replaceDefault=false;
    
    /**
     *
     * @var int
     * @ORM\Column(type="integer")
     */
    private $categoryMaxItems=5;
    
    /**
     *
     * @var int
     * @ORM\Column(type="integer")
     */
    private $manufacturerMaxItems=5;
    
    /**
     *
     * @var int
     * @ORM\Column(type="integer")
     */
    private $contentMaxItems=5;
    
    /**
     *
     * @var int
     * @ORM\Column(type="integer")
     */
    private $blogMaxItems=5;
    
    /**
     *
     * @var int
     * @ORM\Column(type="integer")
     */
    private $emotionMaxItems=5;
        
    /**
     *
     * @var float
     * @ORM\Column(type="float")
     */
    private $boostTopSeller=10;
    
    /**
     *
     * @var float
     * @ORM\Column(type="float")
     */
    private $boostNew=5;
    
    /**
     *
     * @var int
     * @ORM\Column(type="integer")     
     */
    private $suggestTermCount = 5;
    
    /**
     *
     * @var int
     * @ORM\Column(type="integer")
     */
    private $suggestWordLength = 4;
    
    /**
     *
     * @var string
     * @ORM\Column(type="string")
     */
    private $phoneticType = PhoneticHelper::PHONETIC_KOELNER;
    
    /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $traceAjaxSearch = true;
    
     /**
     *
     * @var string
     * @ORM\Column(type="string")
     */
    private $searchOperation = "or";
    
     /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $hidePossibleResults = false;
    
     /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displaySupplier = true;
    
     /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displayContent = true;
    
     /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displayCategories = true;
    
     /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displayBlogs = true;
    
     /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displayEmotions = true;
    
     /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displayArticleprices = true;
    
    /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displayFilter = true;
    
    /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displaySuggest = true;
    
    /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displayResultSuggest = true;
    
    /**
     *
     * @var bool
     * @ORM\Column(type="boolean")
     */
    private $displayUnit = false;
            
    function getId() {
        return $this->id;
    }

    function getShopId() {
        return $this->shopId;
    }

    function getFuzziness() {
        return $this->fuzziness;
    }

    function setShopId($shopId) {
        $this->shopId = $shopId;
    }

    function setFuzziness($fuzziness) {
        $this->fuzziness = $fuzziness;
    }    

    function getReplaceDefault() {
        return $this->replaceDefault;
    }

    function setReplaceDefault($replaceDefault) {
        $this->replaceDefault = (bool) $replaceDefault;
    }

    function getBoostTopSeller() {
        return $this->boostTopSeller;
    }

    function getBoostNew() {
        return $this->boostNew;
    }

    function setBoostTopSeller($boostTopSeller) {
        $this->boostTopSeller = $boostTopSeller;
    }

    function setBoostNew($boostNew) {
        $this->boostNew = $boostNew;
    }
    
    function getCategoryMaxItems(){
        return $this->categoryMaxItems;
    }
    function setCategoryMaxItems($categoryMaxItems){
        $this->categoryMaxItems = $categoryMaxItems;
    }
    
    function getManufacturerMaxItems(){
        return $this->manufacturerMaxItems;
    }
    function setManufacturerMaxItems($manufacturerMaxItems){
        $this->manufacturerMaxItems = $manufacturerMaxItems;
    }
    
    function getContentMaxItems(){
        return $this->contentMaxItems;
    }
    function setContentMaxItems($contentMaxItems){
        $this->contentMaxItems = $contentMaxItems;
    }
    
    function getBlogMaxItems(){
        return $this->blogMaxItems;
    }
    function setBlogMaxItems($blogMaxItems){
        $this->blogMaxItems = $blogMaxItems;
    }
    
    function getEmotionMaxItems(){
        return $this->emotionMaxItems;
    }
    function setEmotionMaxItems($emotionMaxItems){
        $this->emotionMaxItems = $emotionMaxItems;
    }

    function getFuzzyExpansions() {
        return $this->fuzzyExpansions;
    }

    function getFuzzyPrefixLength() {
        return $this->fuzzyPrefixLength;
    }

    function getPrefixExpansions() {
        return $this->prefixExpansions;
    }

    function setFuzzyExpansions($fuzzyExpansions) {
        $this->fuzzyExpansions = $fuzzyExpansions;
    }

    function setFuzzyPrefixLength($fuzzyPrefixLength) {
        $this->fuzzyPrefixLength = $fuzzyPrefixLength;
    }

    function setPrefixExpansions($prefixExpansions) {
        $this->prefixExpansions = $prefixExpansions;
    }

    function getSuggestTermCount() {
        return $this->suggestTermCount;
    }

    function setSuggestTermCount($suggestTermCount) {
        $this->suggestTermCount = $suggestTermCount;
    }

    function getSuggestWordLength() {
        return $this->suggestWordLength;
    }

    function setSuggestWordLength($suggestWordLength) {
        $this->suggestWordLength = $suggestWordLength;
    }
    
    function getPhoneticType() {
        return $this->phoneticType;
    }

    function setPhoneticType($phoneticType) {
        $this->phoneticType = $phoneticType;
    }

    function getTraceAjaxSearch() {
        return $this->traceAjaxSearch;
    }

    function setTraceAjaxSearch($traceAjaxSearch) {
        $this->traceAjaxSearch = $traceAjaxSearch;
    }
    
    function getSearchOperation() {
        return $this->searchOperation;
    }

    function setSearchOperation($searchOperation) {
        $this->searchOperation = $searchOperation;
    }
    
    function getDisplaySupplier() {
        return $this->displaySupplier;
    }

    function setDisplaySupplier($displaySupplier) {
        $this->displaySupplier = $displaySupplier;
    }
    
    function getDisplayContent() {
        return $this->displayContent;
    }

    function setDisplayContent($displayContent) {
        $this->displayContent = $displayContent;
    }
    
    function getDisplayCategories() {
        return $this->displayCategories;
    }

    function setDisplayCategories($displayCategories) {
        $this->displayCategories = $displayCategories;
    }
    
    function getDisplayBlogs() {
        return $this->displayBlogs;
    }

    function setDisplayBlogs($displayBlogs) {
        $this->displayBlogs = $displayBlogs;
    }
    
    function getDisplayEmotions() {
        return $this->displayEmotions;
    }

    function setDisplayEmotions($displayEmotions) {
        $this->displayEmotions = $displayEmotions;
    }
    
    function getDisplayArticleprices() {
        return $this->displayArticleprices;
    }

    function setDisplayArticleprices($displayArticleprices) {
        $this->displayArticleprices = $displayArticleprices;
    }
    
    function getHidePossibleResults() {
        return $this->hidePossibleResults;
    }

    function setHidePossibleResults($hidePossibleResults) {
        $this->hidePossibleResults = $hidePossibleResults;
    }
    
    function getDisplayFilter() {
        return $this->displayFilter;
    }

    function setDisplayFilter($displayFilter) {
        $this->displayFilter = $displayFilter;
    }
    
    function getDisplaySuggest() {
        return $this->displaySuggest;
    }

    function setDisplaySuggest($displaySuggest) {
        $this->displaySuggest = $displaySuggest;
    }
    
    function getDisplayResultSuggest() {
        return $this->displayResultSuggest;
    }

    function setDisplayResultSuggest($displayResultSuggest) {
        $this->displayResultSuggest = $displayResultSuggest;
    }
    
    function getDisplayUnit() {
        return $this->displayUnit;
    }

    function setDisplayUnit($displayUnit) {
        $this->displayUnit = $displayUnit;
    }
}
