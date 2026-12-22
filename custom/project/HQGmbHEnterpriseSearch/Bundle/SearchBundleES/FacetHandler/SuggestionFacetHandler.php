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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundleES\FacetHandler;

use Shopware\Bundle\SearchBundleES\HandlerInterface;
use Shopware\Bundle\SearchBundleES\ResultHydratorInterface;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use ONGR\ElasticsearchDSL\Search;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxSuggestionFacet;
use ONGR\ElasticsearchDSL\Suggest\Suggest;
use HQGmbHEnterpriseSearch\Components\SettingProviderInterface;

/**
 * Description of SuggestionFacetHandler
 *
 * @author HQ GmbH
 */
class SuggestionFacetHandler implements HandlerInterface, ResultHydratorInterface {

    /**
     *
     * @var SettingProviderInterface
     */
    private $settingProvider;

    /**
     * @var \Shopware_Components_Snippet_Manager
     */
    private $snippetManager;

    function __construct(SettingProviderInterface $settingProvider, \Shopware_Components_Snippet_Manager $snippetManager) {
        $this->settingProvider = $settingProvider;
        $this->snippetManager = $snippetManager;
    }

    public function handle(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context) {
        $setting = $this->settingProvider->getSetting();

        /* @var $criteriaPart AjaxSuggestionFacet */
        $suggest = new Suggest($criteriaPart->getName(), 'term', $criteriaPart->getTerm(), 'name', ['size' => $setting->getSuggestTermCount(), 'min_word_length' => $setting->getSuggestWordLength()]);
        $search->addSuggest($suggest);
//        $suggest = new Suggest($criteriaPart->getName()."2", 'term', $criteriaPart->getTerm(), 'name', ['suggest_mode' => 'always', 'size' => $setting->getSuggestTermCount(),'string_distance'=>'jaro_winkler', 'min_word_length' => $setting->getSuggestWordLength()]);
//        $search->addSuggest($suggest);
//
//        $suggest = new Suggest($criteriaPart->getName() . "3", 'completion', $criteriaPart->getTerm(), 'name.suggest', ['size' => 25, "fuzzy" => ["fuzziness" => 2]]);
//        
//        $completion = new \ONGR\ElasticsearchDSL\Suggest\CompletionSuggest($criteriaPart->getName()."3", $criteriaPart->getTerm(), ['field'=>'name.suggest', 'size'=>10, 'fuzzy'=>true]);
////        $search->addSuggest($completion);
    }

    public function hydrate(array $elasticResult, ProductNumberSearchResult $result, Criteria $criteria, ShopContextInterface $context) {

        if (!$criteria->hasFacet('hq_enterprise_search_suggestion'))
            return;
//echo "<pre style='position:fixed;background:white;top:10%;left:0;overflow:auto;height:60px;width:50px;'>";print_r($elasticResult['took']);echo "</pre>";
        $setting = $this->settingProvider->getSetting();
        $suggest = [];
        $values = [];
        $suggestCount = 0;


        for ($i = 0; $i < $setting->getSuggestTermCount(); $i++) {
            $terms = [];

            foreach (['hq_enterprise_search_suggestion', 'hq_enterprise_search_suggestion2', 'hq_enterprise_search_suggestion3'] AS $key) {
                $break = true;
                $term = '';
                foreach ($elasticResult['suggest'][$key] ?? [] as $data) {
                    if ($i == 0)
                        $suggestCount += count($data['options']);

                    if (count($data['options']) == 0)
                        $term = $data['text'];
                    elseif (isset($data['options'][$i])) {
                        $term = $data['options'][$i]['text'];
                        $break = false;
                    } else
                        $term = $data['options'][0]['text'];
                    $terms[] = $term;
                }
                if ($break || $term === '')
                    break;
                $suggest[] = ['encoded' => $term, 'highlighted' => htmlspecialchars($term, ENT_QUOTES, 'UTF-8')];
                $values[] = new \Shopware\Bundle\SearchBundle\FacetResult\ValueListItem($term, $term, false);
            }
        }
        /* @var $facet AjaxSuggestionFacet */
        $facet = $criteria->getFacet('hq_enterprise_search_suggestion');

        /* @var $con \Doctrine\DBAL\Connection */
        $con = Shopware()->Container()->get('dbal_connection');
        $resultSet = $con->createQueryBuilder()
                ->select('searchTerm')
                ->from('s_plugin_hq_enterprise_search_statistics', 's')
                ->where("searchTerm LIKE CONCAT('%', :term, '%')")
                ->andWhere('searchTerm != :term')
                ->andWhere('s.shopId = :shopId') // every shop has its own row for a term
                ->andWhere('s.avgScore > 0')
                ->orderBy('avgScore', 'DESC')
                ->addOrderBy('resultsCount', 'DESC')
                ->setParameter('term', $facet->getTerm())
                ->setParameter('shopId', $context->getShop()->getId())
                ->setMaxResults(max(1, (int) $setting->getSuggestTermCount()))
                ->executeQuery();

        foreach ($resultSet->fetchAllAssociative() as $res) {
            $suggest[] = ['encoded' => $res['searchTerm'], 'highlighted' => htmlspecialchars((string) $res['searchTerm'], ENT_QUOTES, 'UTF-8')];
            $values[] = new \Shopware\Bundle\SearchBundle\FacetResult\ValueListItem($res['searchTerm'], $res['searchTerm'], false);
        }
        $label = $this->snippetManager->getNamespace('frontend/hq_enterprise_search/search/suggestion')
                ->get('filter/label', 'Suggest');
        $list = new \Shopware\Bundle\SearchBundle\FacetResult\RadioFacetResult('suggest', $setting->getDisplayResultSuggest(), $label, $values, 'sugges', [], null);
        $result->addFacet($list);
        Shopware()->Template()->assign('searchSuggestion', array_slice($suggest, 0, $setting->getSuggestTermCount()));
//        $result->addFacet(new \Shopware\Bundle\SearchBundle\FacetResult\FacetResultGroup([], '', $facet->getName(), ['suggestion' => ['count' => $suggestCount]]));
    }

    public function supports(CriteriaPartInterface $criteriaPart) {
        return $criteriaPart instanceof AjaxSuggestionFacet;
    }

}
