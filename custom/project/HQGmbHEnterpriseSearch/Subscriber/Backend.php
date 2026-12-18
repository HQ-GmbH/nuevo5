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

/**
 * Description of Backend
 *
 * @author christopher
 */
class Backend implements SubscriberInterface {

    private $pluginPath;

    public function __construct($pluginPath) {
        $this->pluginPath = $pluginPath;
    }

    public static function getSubscribedEvents() {
        return [
            'Enlight_Controller_Dispatcher_ControllerPath_Backend_HQGmbHEnterpriseSearch' => 'getBackendController',
            'Enlight_Controller_Dispatcher_ControllerPath_Backend_HQGmbHEnterpriseSearchSettings' => 'getBackendSettingsController',
            'Enlight_Controller_Dispatcher_ControllerPath_Backend_HQGmbHEnterpriseSearchRelevance' => 'getBackendRelevanceController',
            'Enlight_Controller_Dispatcher_ControllerPath_Backend_HQGmbHEnterpriseSearchPreview' => 'getBackendPreviewController',
            'Enlight_Controller_Dispatcher_ControllerPath_Backend_HQGmbHEnterpriseSearchStatistics' => 'getBackendStatisticsController',
            'Enlight_Controller_Dispatcher_ControllerPath_Backend_HQGmbHEnterpriseSearchEmotions' => 'getBackendEmotionsController',
            'Enlight_Controller_Dispatcher_ControllerPath_Backend_HQGmbHEnterpriseSearchProductStreams' => 'getBackendProductStreamsController',
            'Enlight_Controller_Dispatcher_ControllerPath_Backend_HQGmbHEnterpriseSearchSynonyms' => 'getBackendSynonymsController',
            'Enlight_Controller_Action_PreDispatch_Backend' => 'onPredispatchBackend',
            'Enlight_Controller_Action_PostDispatchSecure_Backend_analytics' => 'extendAnalytics'
        ];
    }
    
    public function getBackendController(\Enlight_Event_EventArgs $args) {
        return \HQGmbHEnterpriseSearch\Controllers\Backend\HQGmbHEnterpriseSearch::class;
    }

    public function getBackendSettingsController(\Enlight_Event_EventArgs $args) {
        return \HQGmbHEnterpriseSearch\Controllers\Backend\HQGmbHEnterpriseSearchSettings::class;
    }

    public function getBackendRelevanceController(\Enlight_Event_EventArgs $args) {
        return \HQGmbHEnterpriseSearch\Controllers\Backend\HQGmbHEnterpriseSearchRelevance::class;
    }

    public function getBackendPreviewController(\Enlight_Event_EventArgs $args) {
        return \HQGmbHEnterpriseSearch\Controllers\Backend\HQGmbHEnterpriseSearchPreview::class;
    }

    public function getBackendStatisticsController(\Enlight_Event_EventArgs $args) {
        return \HQGmbHEnterpriseSearch\Controllers\Backend\HQGmbHEnterpriseSearchStatistics::class;
    }
    
    public function getBackendEmotionsController(\Enlight_Event_EventArgs $args) {
        return \HQGmbHEnterpriseSearch\Controllers\Backend\HQGmbHEnterpriseSearchEmotions::class;
    }
    
    public function getBackendProductStreamsController(\Enlight_Event_EventArgs $args) {
        return \HQGmbHEnterpriseSearch\Controllers\Backend\HQGmbHEnterpriseSearchProductStreams::class;
    }
    
    public function getBackendSynonymsController(\Enlight_Event_EventArgs $args) {
        return \HQGmbHEnterpriseSearch\Controllers\Backend\HQGmbHEnterpriseSearchSynonyms::class;
    }

    public function onPredispatchBackend(\Enlight_Controller_ActionEventArgs $args) {
        $subject = $args->getSubject();
        $view = $subject->View();
        $view->addTemplateDir($this->pluginPath . '/Resources/views/');
    }

    public function extendAnalytics(\Enlight_Controller_ActionEventArgs $args) {
        $request = $args->getRequest();
        $view = $args->getSubject()->View();

        if ($request->getActionName() === 'index') {
            $view->extendsTemplate('backend/analytics/hq_gmb_h_enterprise_search/app.js');
        }

        if ($request->getActionName() === 'load') {
            $view->extendsTemplate('backend/analytics/hq_gmb_h_enterprise_search/store/navigation.js');
        }
    }

}
