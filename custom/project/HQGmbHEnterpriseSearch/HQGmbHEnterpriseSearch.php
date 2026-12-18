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

namespace HQGmbHEnterpriseSearch;

use Shopware\Components\Plugin;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\DependencyInjection\Loader\XmlFileLoader;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use Monolog\Logger;

/**
 * Description of HQGmbHEnterpriseSearch
 *
 * @author christopher
 */
class HQGmbHEnterpriseSearch extends Plugin {

    public function install(Plugin\Context\InstallContext $context) {
        $this->createCustomModels();
        if (!$this->migrate()) { //nur wenn nicht vom alten plugin migriert (komplett neu)
            $this->createDefaultRelevance();
            $this->createDefaultSettings();
        }
        parent::install($context);
    }

    public function uninstall(Plugin\Context\UninstallContext $context) {
        $this->handleExtendedPluginCompatibility();

        if (!$context->keepUserData()) {
            $this->removeCustomModels();
        }
        if ($context->getPlugin()->getActive()) {
            $this->clearCache($context);
        }
    }

    public function build(ContainerBuilder $container) {
        parent::build($container);

        if (version_compare($container->getParameter('shopware.release.version'), "5.6", "<")) {
            $loader = new XmlFileLoader($container, new FileLocator(__DIR__ . '/Resources/servicesPre56/'));
            $loader->load('services.xml');
        } elseif(version_compare($container->getParameter('shopware.release.version'), "5.6", ">=") && version_compare($container->getParameter('shopware.release.version'), "5.7", "<")) {
            $loader = new XmlFileLoader($container, new FileLocator(__DIR__ . '/Resources/services56/'));
            $loader->load('services.xml');
        } else{
            $loader = new XmlFileLoader($container, new FileLocator(__DIR__ . '/Resources/services57/'));
            $loader->load('services.xml');
        }
    }

    public function update(Plugin\Context\UpdateContext $context) {
        if (version_compare($context->getCurrentVersion(), '1.3.5', '<')) {
            $this->createCustomModels();
        }
        $this->clearCache($context);
    }

    public function activate(Plugin\Context\ActivateContext $context) {
        $logger = $this->container->get('pluginlogger');

        $msgConfigError = "HQGmbH Enterprise Search: Elasticsearch muss in der Shopware-Konfigurationsdatei aktiviert sein, bevor das Plugin aktiviert werden kann.";
        $msgESError = "HQGmbH Enterprise Search: Elasticsearch kann nicht erreicht werden. Elasticsearch muss erreichbar sein, bevor das Plugin aktiviert werden kann.";

        if (!$this->container->getParameter('shopware.es.enabled')) {
            $logger->addRecord(Logger::ERROR, $msgConfigError);
            throw new \Exception($msgConfigError);
        }
        if ($this->container->has('shopware_elastic_search.client.logger') || $this->container->has('shopware_elastic_search.client')) {
            if ($this->container->has('shopware_elastic_search.client.logger')) {
                $esClientLogger = $this->container->get('shopware_elastic_search.client.logger');
            } else {
                $esClientLogger = $this->container->get('shopware_elastic_search.client');
            }

            if (!$esClientLogger->ping()) {
                $logger->addRecord(Logger::ERROR, $msgConfigError);
                throw new \Exception($msgESError);
            }
            $res = $esClientLogger->cat()->plugins();
            $hasPlugin = false;

            if ($res) {
                if (preg_match('/analysis-phonetic/', $res)) {
                    $hasPlugin = true;
                }
            }
            if (!$hasPlugin) {
                $logger->addRecord(Logger::ERROR, "HQGmbH Enterprise Search: Für das Indexieren wird das Elasticsearch-Plugin 'Phonetic Analysis' benötigt.");
                throw new \Exception("HQGmbH Enterprise Search: Für das Indexieren wird das Elasticsearch-Plugin 'Phonetic Analysis' benötigt.");
            }
        }

        $this->clearCache($context);
    }

    public function deactivate(Plugin\Context\DeactivateContext $context) {
        $this->handleExtendedPluginCompatibility();

        $this->clearCache($context);
    }
    
    private function clearCache($context){
        $context->scheduleClearCache([
            Plugin\Context\InstallContext::CACHE_TAG_PROXY,
            Plugin\Context\InstallContext::CACHE_TAG_CONFIG,
            Plugin\Context\InstallContext::CACHE_TAG_ROUTER,
            Plugin\Context\InstallContext::CACHE_TAG_TEMPLATE,
            Plugin\Context\InstallContext::CACHE_TAG_THEME,
        ]);
    }

    private function handleExtendedPluginCompatibility() {
        $con = $this->container->get('dbal_connection');
        $sql = 'Select active, installation_date from `s_core_plugins` WHERE name = "HQGmbHExtendEnterpriseSearch"';
        $res = $con->fetchAll($sql);

        foreach ($res as $row) {
            if ($row['active'] == 1 || $row['installation_date'] !== null) {
                throw new \Exception("HQGmbH Enterprise Search: Das Plugin HQGmbHExtendEnterpriseSearch muss vorher deinstalliert werden.");
            }
        }
    }

    private function createCustomModels() {
        /* @var $mm   \Shopware\Components\Model\ModelManager */
        $mm = $this->container->get('models');
        $tool = new SchemaTool($mm);
        $tool->updateSchema($this->getClassMeta($mm), true);
    }

    private function removeCustomModels() {
        /* @var $mm   \Shopware\Components\Model\ModelManager */
        $mm = $this->container->get('models');
        $tool = new SchemaTool($mm);
        $tool->dropSchema($this->getClassMeta($mm));
    }

    private function getClassMeta($mm) {
        return [
            $mm->getClassMetadata(Models\Settings::class),
            $mm->getClassMetadata(Models\Relevance::class),
            $mm->getClassMetadata(Models\Statistics::class),
            $mm->getClassMetadata(Models\SynonymGroups::class),
            $mm->getClassMetadata(Models\Synonyms::class),
        ];
    }

    private function migrate() {
        $con = $this->container->get('dbal_connection');
        $migrateOldPlugin = true;

        $sql = 'Select id from `s_core_plugins` WHERE name = "HQGmbHEnhancedElastic"';
        $res = $con->fetchAll($sql);
        if (empty($res)) {
            $migrateOldPlugin = false;
        }
        $sqlselect = 'SELECT id FROM `s_plugin_hq_enterprise_search_settings`';
        $res = $con->fetchAll($sqlselect);
        
        if ($migrateOldPlugin && empty($res)) { //migrate von plugin, wenn leerer inhalt und alte plugin tabellen vorhanden
            $this->migrateOldConfigAndStatistics($con);
            return true;
        } else { //migrate nur stats von shopware
            $this->migrateSearchStatistics($con);
            return false;
        }
    }

    private function migrateSearchStatistics($con) {
        $sql = 'INSERT IGNORE INTO `s_plugin_hq_enterprise_search_statistics` (`shopId`, `searchTerm`, `firstSearchDate`, `lastSearchDate`, `searchesCount`, `resultsCount`, `minScore`, `avgScore`, `maxScore`, `suggestions`)
                (SELECT `shop_id`, `searchTerm`, MIN(`datum`), MAX(`datum`),COUNT(1), results,0,0,0,0 FROM s_statistics_search GROUP BY shop_id, searchterm )';
        $con->executeUpdate($sql);
    }

    private function migrateOldConfigAndStatistics($con) {
        $sqlarr = [];
        $sqlarr[] = 'INSERT IGNORE INTO `s_plugin_hq_enterprise_search_statistics`
                SELECT * 
                FROM s_plugin_hqgmbh_enhanced_elastic_statistics';

        $migrationColumns = ['categoryMaxItems', 'displayResultSuggest', 'hidePossibleResults'];
        $allColumns = ['shopId', 'fuzziness', 'fuzzyExpansions', 'fuzzyPrefixLength', 'prefixExpansions', 'replaceDefault', 'boostTopSeller', 'boostNew', 'suggestTermCount',
            'suggestWordLength', 'phoneticType', 'traceAjaxSearch', 'searchOperation', 'displaySupplier', 'displayContent',
            'displayCategories', 'displayBlogs', 'displayEmotions', 'displayArticleprices', 'displayFilter', 'displaySuggest'];

        foreach ($migrationColumns as $col) {
            $result = $con->fetchAll("SHOW COLUMNS FROM `s_plugin_hqgmbh_enhanced_elastic_settings` LIKE '$col'");
            $exists = (mysqli_num_rows($result)) ? TRUE : FALSE;
            if ($exists) {
                $allColumns[] = $col;
            }
        }
        
        $sqlMigrationColumns = "";
        foreach ($allColumns as $key => $val) {
            end($allColumns);
            if ($key === key($allColumns)){
                $sqlMigrationColumns = $sqlMigrationColumns . '`' . $val . "`";
            }else{
                $sqlMigrationColumns = $sqlMigrationColumns . '`' . $val . "`, ";
            }
        }

        $repo = Shopware()->Container()->get('models')->getRepository(\Shopware\Models\Shop\Shop::class);
        $shop = $repo->getActiveById(1);
        $sqlarr[] = "INSERT IGNORE INTO s_plugin_hq_enterprise_search_settings
        ($sqlMigrationColumns)
        (SELECT $sqlMigrationColumns FROM s_plugin_hqgmbh_enhanced_elastic_settings)";


        $sqlarr[] = 'INSERT IGNORE INTO s_plugin_hq_enterprise_search_relevance
                SELECT * 
                FROM s_plugin_hqgmbh_enhanced_elastic_relevance';
        $sqlarr[] = 'INSERT IGNORE INTO s_plugin_hq_enterprise_search_synonym_groups
            (`id`, `shopId`, `groupName`, `active`, `normalSearchEmotionId`, `normalSearchBanner`, `normalSearchLink`, `normalSearchHeader`, `normalSearchDescription`, `ajaxSearchBanner`, 
            `ajaxSearchLink`, `ajaxSearchHeader`, `ajaxSearchDescription`)
                (SELECT 
                `id`, `shopId`, `groupName`, `active`, `normalSearchEmotionId`, `normalSearchBanner`, `normalSearchLink`, `normalSearchHeader`, `normalSearchDescription`, `ajaxSearchBanner`, 
                `ajaxSearchLink`, `ajaxSearchHeader`, `ajaxSearchDescription`
                FROM s_plugin_hqgmbh_enhanced_elastic_synonym_groups)';
        $sqlarr[] = 'INSERT IGNORE INTO s_plugin_hq_enterprise_search_synonyms
                SELECT * 
                FROM s_plugin_hqgmbh_enhanced_elastic_synonyms';
        $sqlarr[] = "UPDATE s_plugin_hq_enterprise_search_settings 
            SET `categoryMaxItems` = 5, `manufacturerMaxItems` = 5, `contentMaxItems` = 5, `blogMaxItems` = 5, `emotionMaxItems` = 5, `searchOperation` = 'or' 
            WHERE `shopId` = " . $shop->getId();

        foreach ($sqlarr as $sql) {
            $con->executeUpdate($sql);
        }
    }

    // Standard Boost für Topseller und neue Artikel machen
    private function createDefaultRelevance() {
        /* @var $con \Doctrine\DBAL\Connection */
        $con = $this->container->get('dbal_connection');
        $sqlselect = 'SELECT id FROM `s_plugin_hq_enterprise_search_relevance`';
        $res = $con->fetchAll($sqlselect);

        if (!$res) {
            $sql = 'INSERT IGNORE INTO `s_plugin_hq_enterprise_search_relevance` (`name`, `boost`, `field`, `queryType`, `shopId`, `active`) VALUES
                ("Artikel-Name-Exakt",40,"name","match",1,1),
                ("Artikel-Name-Unscharf",20,"name","fuzzy",1,1),
                ("Artikel-Name-Präfix",10,"name","prefix",1,1),
                ("Artikel-Keywords-Exakt",20,"keywords","match",1,1),
                ("Artikel-Keywords-Unscharf",10,"keywords","fuzzy",1,1),
                ("Artikel-Keywords-Präfix",5,"keywords","prefix",1,1),
                ("Artikel-Kurze-Beschreibung-Exakt",0,"shortDescription","match",1,1),
                ("Artikel-Kurze-Beschreibung-Unscharf",0,"shortDescription","fuzzy",1,1),
                ("Artikel-Kurze-Beschreibung-Präfix",0,"shortDescription","prefix",1,1),
                ("Artikel-Lange-Beschreibung-Exakt",0,"longDescription","match",1,1),
                ("Artikel-Lange-Beschreibung-Unscharf",0,"longDescription","fuzzy",1,1),
                ("Artikel-Lange-Beschreibung-Präfix",0,"longDescription","prefix",1,1),
                ("Artikel-Bestellnummer-Exakt",30,"number","match",1,1),
                ("Artikel-Bestellnummer-Unscharf",15,"number","fuzzy",1,1),
                ("Artikel-Bestellnummer-Präfix",7,"number","prefix",1,1),
                ("Artikel-Name wie Kateogrie-Name",30,"hq_es_categories","fuzzy",1,1)';
            $con->executeUpdate($sql);
        }
    }

    private function createDefaultSettings() {
        /* @var $con \Doctrine\DBAL\Connection */
        $con = $this->container->get('dbal_connection');
        $sqlselect = 'SELECT id FROM `s_plugin_hq_enterprise_search_settings`';
        $res = $con->fetchAll($sqlselect);

        if (!$res) {
            $sql = 'INSERT IGNORE INTO `s_plugin_hq_enterprise_search_settings` 
                (`shopId`, `fuzziness`, `fuzzyExpansions`, `fuzzyPrefixLength`, `prefixExpansions`, `replaceDefault`, `categoryMaxItems`, `manufacturerMaxItems`,
                `contentMaxItems`, `blogMaxItems`, `emotionMaxItems`, `boostTopSeller`, `boostNew`, `suggestTermCount`,
                `suggestWordLength`, `phoneticType`, `traceAjaxSearch`, `searchOperation`, `hidePossibleResults`,
                `displaySupplier`, `displayContent`, `displayCategories`, `displayBlogs`, `displayEmotions`, `displayArticleprices`,
                `displayFilter`, `displaySuggest`, `displayResultSuggest`, `displayUnit`) VALUES
                (1, 0, 50, 0, 50, 0, 5, 5, 5, 5, 5, 0, 0, 5, 4, "koelnerphonetik", 1, "or", 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0)';
            $con->executeUpdate($sql);
        }
    }

}
