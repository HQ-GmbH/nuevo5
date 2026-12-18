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

namespace HQGmbHEnterpriseSearch\Subscriber;

use Enlight\Event\SubscriberInterface;
use HQGmbHEnterpriseSearch\Components\SynonymService;
use HQGmbHEnterpriseSearch\Components\CheckElasticsearch;
use Shopware\Components\Logger;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Description of AjaxSearch
 *
 * @author christopher
 */
class AjaxSearch implements SubscriberInterface {

    private $pluginPath;
    private $synonymService;
    private $pluginLogger;
    private $container;
    
    /**
     * @var CheckElasticsearch
     */
    private $checkElasticsearch;

    public function __construct($pluginPath, Logger $pluginLogger, SynonymService $synonymService, ContainerInterface $container, CheckElasticsearch $checkElasticsearch) {
        $this->pluginPath = $pluginPath;
        $this->synonymService = $synonymService;
        $this->pluginLogger = $pluginLogger;
        $this->container = $container;
        $this->checkElasticsearch = $checkElasticsearch;
    }

    public static function getSubscribedEvents(){
        return [
            'Enlight_Controller_Action_PreDispatch' => ['addTemplateDir', -1000], //Überscheibe andere Plugins
            'Enlight_Controller_Dispatcher_ControllerPath_Widgets_EnterpriseSearch' => ['getSearchController'],
            'Enlight_Controller_Action_PostDispatchSecure_Frontend_Search' => ['onSearch'],
            'Enlight_Controller_Action_PreDispatch_Frontend_Search' => ['onPreSearch'],
        ];
    }

    public function getSearchController(\Enlight_Event_EventArgs $args) {
        return \HQGmbHEnterpriseSearch\Controllers\Widgets\Search::class;
    }

    public function onSearch(\Enlight_Event_EventArgs $args) {
        $controller = $args->get('subject');
        $view = $controller->View();
        $request = $controller->Request();

        $shopId = Shopware()->Shop()->getId();
        $term = $request->getParam('sSearch', '');

        $synGroups = $this->synonymService->getSynonymGroups($term, $shopId);
        
        if (!$this->checkElasticsearch->check()) {
            return;
        }

        $view->addTemplateDir($this->pluginDirectory . '/Resources/views/frontend/search/fuzzy.tpl');
        $view->assign('HQGmbHEnterpriseSearchSynonymGroups', $synGroups);
    }

    public function onPreSearch(\Enlight_Event_EventArgs $args) {
        $controller = $args->get('subject');
        $request = $controller->Request();

        $shopId = Shopware()->Shop()->getId();
        $term = $request->getParam('sSearch', '');

        if (!$this->checkElasticsearch->check()) {
            return;
        }

        $synGroups = $this->synonymService->getSynonymGroups($term, $shopId);

        if ($synGroups && $synGroups[0]['normalSearchRedirectUrl']) {
            $validFrom = strtotime($synGroups[0]['normalSearchValidFrom']);
            $validTo = strtotime($synGroups[0]['normalSearchValidTo']);

            if ($validFrom && $validTo) {
                if ($validFrom < time() && time() < $validTo) {
                    $this->redirectToSynonymUrl($synGroups[0]['normalSearchRedirectUrl'], $controller);
                }
            }
            if ($validFrom) {
                if ($validFrom < time()) {
                    $this->redirectToSynonymUrl($synGroups[0]['normalSearchRedirectUrl'], $controller);
                }
            }
            if ($validTo) {
                if ($validTo > time()) {
                    $this->redirectToSynonymUrl($synGroups[0]['normalSearchRedirectUrl'], $controller);
                }
            }
            if (!$validFrom && !$validTo) {
                $this->redirectToSynonymUrl($synGroups[0]['normalSearchRedirectUrl'], $controller);
            }
        }
    }

    public function addTemplateDir(\Enlight_Controller_ActionEventArgs $args) {
        $subject = $args->getSubject();
        $view = $subject->View();
        $view->addTemplateDir($this->pluginPath . '/Resources/views/');
    }

    private function redirectToSynonymUrl($url, $controller) {
        $controller->redirect($url, ['code' => 301]);

        return;
    }

}
