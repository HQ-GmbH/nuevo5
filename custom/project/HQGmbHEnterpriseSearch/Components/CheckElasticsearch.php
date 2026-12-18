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

namespace HQGmbHEnterpriseSearch\Components;

use Shopware\Components\Logger;
use Symfony\Component\DependencyInjection\ContainerInterface;

use Monolog\Logger as MonoLogger;

class CheckElasticsearch {

    /**
     *
     * @var ContainerInterface
     */
    private $container;

    /**
     *
     * @var Logger
     */
    private $pluginLogger;

    public function __construct(ContainerInterface $container, Logger $pluginLogger) {
        $this->container = $container;
        $this->pluginLogger = $pluginLogger;
    }

    public function check() {
        $checkIndices = [
            "product",
            "category",
            "property",
            "supplier",
            "emotion",
            "content",
            "blog",
        ];
        if ($this->container->has('shopware_elastic_search.client.logger') || $this->container->has('shopware_elastic_search.client')) {
            if ($this->container->has('shopware_elastic_search.client.logger')) {
                $esClientLogger = $this->container->get('shopware_elastic_search.client.logger');
            } else{
                $esClientLogger = $this->container->get('shopware_elastic_search.client');
            }

            if (!$esClientLogger->ping()) {
                $this->pluginLogger->addRecord(MonoLogger::ERROR, "HQ Enterprise Search: Elasticsearch konnte während der Suche nicht erreicht werden.");
                return false;
            }
            if (!$this->container->getParameter('shopware.es.enabled')) {
                $this->pluginLogger->addRecord(MonoLogger::ERROR, "HQGmbH Enterprise Search: Elasticsearch muss in der Shopware-Konfigurationsdatei aktiviert sein, damit das Plugin funktioniert.");
                return false;
            }
            if (!$esClientLogger->cat()->indices()) {
                $this->pluginLogger->addRecord(MonoLogger::ERROR, "HQ Enterprise Search: Es wurden keine Elasticsearch-Indizes gefunden. Indexieren sie zuerst die Daten im Shop.");
                return false;
            }
            $res = $esClientLogger->cat()->plugins();
            $hasPlugin = false;

            if ($res) {
                if (preg_match('/analysis-phonetic/', $res)) {
                    $hasPlugin = true;
                }
            }
            if (!$hasPlugin) {
                $this->pluginLogger->addRecord(MonoLogger::ERROR, "HQ Enterprise Search: Für das Indexieren wird das Elasticsearch-Plugin 'Phonetic Analysis' benötigt.");
                return false;
            }
            if (version_compare($this->container->getParameter('shopware.release.version'), "5.5", ">=")) {
                foreach ($checkIndices as $index) {
                    if (strpos($esClientLogger->cat()->indices(), $index) === FALSE) {
                        $this->pluginLogger->addRecord(MonoLogger::ERROR, "HQ Enterprise Search: Index für $index wurde nicht gefunden. Idexieren sie die Daten für das Frontend neu.");
                        return false;
                    }
                }
            }
        }
        return true;
    }

}
