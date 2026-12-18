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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundleES;

use HQGmbHEnterpriseSearch\Components\SettingProviderInterface;
use HQGmbHEnterpriseSearch\Components\FieldBuilder;
use HQGmbHEnterpriseSearch\Models\Relevance;
use HQGmbHEnterpriseSearch\Components\PhoneticHelper;
use Shopware\Bundle\SearchBundleES\SearchTermQueryBuilderInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use ONGR\ElasticsearchDSL\Query\Compound\BoolQuery;
use ONGR\ElasticsearchDSL\Query\FullText\MultiMatchQuery;

/**
 * Description of SearchTermQueryBuilder
 *
 * @author christopher
 */
class SearchTermQueryBuilder implements SearchTermQueryBuilderInterface {

    /**
     *
     * @var SearchTermQueryBuilderInterface
     */
    private $decorated;

    /**
     *
     * @var SettingProviderInterface
     */
    private $settingProvider;

    /**
     *
     * @var \HQGmbHEnterpriseSearch\Models\Settings
     */
    private $settings;

    /**
     *
     * @var FieldBuilder
     */
    private $fieldBuilder;

    /**
     *
     * @var \Shopware_Components_Config
     */
    private $config;

    public function __construct(SearchTermQueryBuilderInterface $decorated, SettingProviderInterface $settingProvider, FieldBuilder $fieldBuilder, \Shopware_Components_Config $config) {
        $this->decorated = $decorated;
        $this->settingProvider = $settingProvider;
        $this->fieldBuilder = $fieldBuilder;
        $this->config = $config;
    }
    
    public function buildOrigQuery(ShopContextInterface $context, $term) {
        return $this->decorated->buildQuery($context, $term);
    }

    public function buildQuery(ShopContextInterface $context, $term) {
        $boolQuery = $this->decorated->buildQuery($context, $term);
        
        $this->settings = $this->settingProvider->getSetting(); //load settings here...inside constructor there is no shop reference
        
        if ($this->settings->getReplaceDefault()) {            
            $boolQuery = new BoolQuery();
            $boolQuery->addParameter('minimum_should_match', '1');
        } else {
            foreach ($boolQuery->getQueries() as $query) {
                $query->addParameter('operator', $this->settings->getSearchOperation());
            }
        }
        $this->addQueries($boolQuery, $term);

        if ($this->settings->getBoostTopSeller() || $this->settings->getBoostNew()) {
            $booster = new BoolQuery();
            $booster->add($boolQuery, BoolQuery::MUST);
            if ($this->settings->getBoostTopSeller()) {
                //constant score and filter
                /*
                 * "constant_score": {
            "filter": {
              "term": {
                "highlight": {
                  "value": "true"
                  
                }
              }
            },"boost": 5
          }
                 * 
                 */
                $score = new \ONGR\ElasticsearchDSL\Query\Compound\ConstantScoreQuery(new \ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery('highlight', true),['boost' => $this->settings->getBoostTopSeller()]);
                
                $booster->add($score, BoolQuery::SHOULD);
//                $booster->add(new \ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery('highlight', true, ['boost' => $this->settings->getBoostTopSeller()]), BoolQuery::SHOULD);
            }

            if ($this->settings->getBoostNew()) {
                $booster->add(new \ONGR\ElasticsearchDSL\Query\TermLevel\RangeQuery('formattedCreatedAt', ["boost" => $this->settings->getBoostNew(), "gte" => "now-" . $this->config->get('markAsNew') . "d/d"]), BoolQuery::SHOULD);
            }
            $boolQuery = $booster;
        }                
        return $boolQuery;
    }

    private function addQueries(BoolQuery $boolQuery, $term) {
        
        $relevances = $this->fieldBuilder->getFields();
        $fuzzy = $match = $prefix = [];
        $phoneticField = PhoneticHelper::getField($this->settings->getPhoneticType());
        $termLength = strlen($term);
        $ngramScoreDivider = 3; //je größer das wort, desto kleiner muss ngram werden, da expotentiell mehr ngram gefunden wird
        $synonymMultiplicator = 3; //synonyme sollen möglichst ganz oben stehen
//        $decompoundMultiplicator = 5; //decompounds die gefunden werden, sollen auch ganz oben stehenl 

        if ($termLength >= 5) {
            $ngramScoreDivider = 6;
        } elseif ($termLength >= 8) {
            $ngramScoreDivider = 12;
        }
        // ###ngram und phonetic raus für suche nach ersatzteilen, hersteller, etc.###
        foreach ($relevances as $rel) {
            switch ($rel->getQueryType()) {
                case Relevance::QUERY_FUZZY:
                    $fuzzy[] = $rel->getField() . "^" . $rel->getBoost();
                    $fuzzy[] = $rel->getField() . ".suffix_analyzer^" . $rel->getBoost();
                    $fuzzy[] = $rel->getField() . ".synonym_analyzer^" . $rel->getBoost() * $synonymMultiplicator;
                    $fuzzy[] = $rel->getField() . ".german_analyzer^" . $rel->getBoost();
//                    $fuzzy[] = $rel->getField() . ".$phoneticField^" . $rel->getBoost();
                    if ($rel->getField() == "name") {
//                        $fuzzy[] = $rel->getField() . ".autocomplete^" . $rel->getBoost() / $ngramScoreDivider;
                    }
                    break;
                case Relevance::QUERY_MATCH:
                    $match[] = $rel->getField() . "^" . $rel->getBoost();
                    $match[] = $rel->getField() . ".suffix_analyzer^" . $rel->getBoost();
                    $match[] = $rel->getField() . ".synonym_analyzer^" . $rel->getBoost() * $synonymMultiplicator;
                    $match[] = $rel->getField() . ".german_analyzer^" . $rel->getBoost();
//                    $match[] = $rel->getField() . ".$phoneticField^" . $rel->getBoost();
                    if ($rel->getField() == "name") {
//                        $match[] = $rel->getField() . ".autocomplete^" . $rel->getBoost() / $ngramScoreDivider;
                    }
                    break;
                case Relevance::QUERY_PREFIX:
                    $prefix[] = $rel->getField() . "^" . $rel->getBoost();
                    $prefix[] = $rel->getField() . ".suffix_analyzer^" . $rel->getBoost();
                    $prefix[] = $rel->getField() . ".synonym_analyzer^" . $rel->getBoost() * $synonymMultiplicator;
                    $prefix[] = $rel->getField() . ".german_analyzer^" . $rel->getBoost();
//                    $prefix[] = $rel->getField() . ".$phoneticField^" . $rel->getBoost();
                    break;
            }
        }        
        if (count($match) > 0) {
            $boolQuery->add(new MultiMatchQuery($match, $term, ["type" => "best_fields",'minimum_should_match' => '50%', 'tie_breaker' => 0.3, "operator" => $this->settings->getSearchOperation()]), BoolQuery::SHOULD);
        }
        if (count($prefix) > 0) {
            $boolQuery->add(new MultiMatchQuery($prefix, $term, ['type' => 'phrase_prefix', 'max_expansions' => $this->settings->getPrefixExpansions()]), BoolQuery::SHOULD);
        }
        if (count($fuzzy) > 0) {
            $boolQuery->add(new MultiMatchQuery($fuzzy, $term, ["type" => "best_fields", 'minimum_should_match' => '50%', 'tie_breaker' => 0.3, "operator" => $this->settings->getSearchOperation(), 'fuzziness' => $this->settings->getFuzziness() > 0 ? $this->settings->getFuzziness() : 'AUTO', 'prefix_length' => $this->settings->getFuzzyPrefixLength(), 'max_expansions'=>$this->settings->getFuzzyExpansions()]), BoolQuery::SHOULD);
        }
    }

}
