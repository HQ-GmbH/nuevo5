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

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Tools\SchemaTool;
use HQGmbHEnterpriseSearch\AdminApi\AclResource;
use HQGmbHEnterpriseSearch\Components\CheckElasticsearch;
use RuntimeException;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Plugin;
use Shopware\Components\Plugin\Context\ActivateContext;
use Shopware\Components\Plugin\Context\DeactivateContext;
use Shopware\Components\Plugin\Context\InstallContext;
use Shopware\Components\Plugin\Context\UninstallContext;
use Shopware\Components\Plugin\Context\UpdateContext;

/**
 * HQ Enterprise Search: Elasticsearch based search with synonyms, relevance settings, statistics and an ajax search.
 *
 * Bundled with nuevo5 in custom/project and inactive until the operator installs and activates it.
 * Services: Resources/services.xml (loaded by the plugin base class).
 *
 * @author HQ GmbH
 */
class HQGmbHEnterpriseSearch extends Plugin {

    public const MESSAGE_PREFIX = 'HQ Enterprise Suche: ';

    public function install(InstallContext $context) {
        $this->createCustomModels();
        if (!$this->migrate()) { // only for a new installation, not when migrating from the predecessor plugin
            $this->createDefaultRelevance();
            $this->createDefaultSettings();
        }
        $this->installAclResource($context);
        parent::install($context);
    }

    public function uninstall(UninstallContext $context) {
        $this->handleExtendedPluginCompatibility();

        if (!$context->keepUserData()) {
            $this->removeCustomModels();
        }
        AclResource::remove($this->container->get('acl'));
        if ($context->getPlugin()->getActive()) {
            $this->clearCache($context);
        }
    }

    public function update(UpdateContext $context) {
        // Adds missing tables and columns of newer versions.
        $this->createCustomModels();
        $this->installAclResource($context);
        $this->clearCache($context);
    }

    /**
     * Activation needs a reachable Elasticsearch server with the plugin "analysis-phonetic";
     * otherwise the plugin stays inactive and the plugin manager shows the reason.
     */
    public function activate(ActivateContext $context) {
        $problem = (new CheckElasticsearch($this->container, $this->container->get('pluginlogger')))->findProblem(false);
        if ($problem !== null) {
            $this->container->get('pluginlogger')->error(self::MESSAGE_PREFIX . $problem);
            throw new RuntimeException(self::MESSAGE_PREFIX . $problem);
        }

        $this->clearCache($context);
    }

    public function deactivate(DeactivateContext $context) {
        $this->handleExtendedPluginCompatibility();

        $this->clearCache($context);
    }

    private function clearCache(InstallContext $context): void {
        $context->scheduleClearCache([
            InstallContext::CACHE_TAG_PROXY,
            InstallContext::CACHE_TAG_CONFIG,
            InstallContext::CACHE_TAG_ROUTER,
            InstallContext::CACHE_TAG_TEMPLATE,
            InstallContext::CACHE_TAG_THEME,
        ]);
    }

    /**
     * ACL resource of the Admin API endpoints (new backend), see AdminApi/AclResource.php.
     */
    private function installAclResource(InstallContext $context): void {
        AclResource::ensure($this->container->get('acl'), $this->getConnection(), $context->getPlugin()->getId());
    }

    private function getConnection(): Connection {
        return $this->container->get(Connection::class);
    }

    private function handleExtendedPluginCompatibility(): void {
        $rows = $this->getConnection()->fetchAllAssociative(
            'SELECT active, installation_date FROM `s_core_plugins` WHERE name = :name',
            ['name' => 'HQGmbHExtendEnterpriseSearch']
        );

        foreach ($rows as $row) {
            if ((int) $row['active'] === 1 || $row['installation_date'] !== null) {
                throw new RuntimeException(self::MESSAGE_PREFIX . 'Bitte zuerst das Plugin HQGmbHExtendEnterpriseSearch deinstallieren.');
            }
        }
    }

    private function createCustomModels(): void {
        $mm = $this->container->get(ModelManager::class);
        $tool = new SchemaTool($mm);
        // Only touches the tables of these classes (Nuevo5\Components\Dbal\SchemaToolTableFilter)
        $tool->updateSchema($this->getClassMeta($mm));
    }

    private function removeCustomModels(): void {
        $mm = $this->container->get(ModelManager::class);
        $tool = new SchemaTool($mm);
        $tool->dropSchema($this->getClassMeta($mm));
    }

    /**
     * @return list<ClassMetadata<object>>
     */
    private function getClassMeta(ModelManager $mm): array {
        return [
            $mm->getClassMetadata(Models\Settings::class),
            $mm->getClassMetadata(Models\Relevance::class),
            $mm->getClassMetadata(Models\Statistics::class),
            $mm->getClassMetadata(Models\SynonymGroups::class),
            $mm->getClassMetadata(Models\Synonyms::class),
        ];
    }

    private function migrate(): bool {
        $con = $this->getConnection();

        $migrateOldPlugin = $con->fetchOne('SELECT id FROM `s_core_plugins` WHERE name = :name', ['name' => 'HQGmbHEnhancedElastic']) !== false;
        $hasSettings = $con->fetchOne('SELECT id FROM `s_plugin_hq_enterprise_search_settings` LIMIT 1') !== false;

        if ($migrateOldPlugin && !$hasSettings) { // predecessor plugin found and no settings yet: take over its data
            $this->migrateOldConfigAndStatistics($con);

            return true;
        }
        // otherwise only take over the search statistics of the shop
        $this->migrateSearchStatistics($con);

        return false;
    }

    private function migrateSearchStatistics(Connection $con): void {
        $sql = 'INSERT IGNORE INTO `s_plugin_hq_enterprise_search_statistics` (`shopId`, `searchTerm`, `firstSearchDate`, `lastSearchDate`, `searchesCount`, `resultsCount`, `minScore`, `avgScore`, `maxScore`, `suggestions`)
                (SELECT `shop_id`, `searchterm`, MIN(`datum`), MAX(`datum`), COUNT(1), MAX(`results`), 0, 0, 0, 0 FROM s_statistics_search GROUP BY shop_id, searchterm)';
        $con->executeStatement($sql);
    }

    private function migrateOldConfigAndStatistics(Connection $con): void {
        $sqlarr = [];
        $sqlarr[] = 'INSERT IGNORE INTO `s_plugin_hq_enterprise_search_statistics`
                SELECT * 
                FROM s_plugin_hqgmbh_enhanced_elastic_statistics';

        $migrationColumns = ['categoryMaxItems', 'displayResultSuggest', 'hidePossibleResults'];
        $allColumns = ['shopId', 'fuzziness', 'fuzzyExpansions', 'fuzzyPrefixLength', 'prefixExpansions', 'replaceDefault', 'boostTopSeller', 'boostNew', 'suggestTermCount',
            'suggestWordLength', 'phoneticType', 'traceAjaxSearch', 'searchOperation', 'displaySupplier', 'displayContent',
            'displayCategories', 'displayBlogs', 'displayEmotions', 'displayArticleprices', 'displayFilter', 'displaySuggest'];

        foreach ($migrationColumns as $col) {
            $result = $con->fetchAllAssociative('SHOW COLUMNS FROM `s_plugin_hqgmbh_enhanced_elastic_settings` LIKE ' . $con->quote($col));
            if ($result !== []) {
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

        $shop = $this->container->get(ModelManager::class)->getRepository(\Shopware\Models\Shop\Shop::class)->getActiveById(1);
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
            WHERE `shopId` = " . (int) ($shop !== null ? $shop->getId() : 1);

        foreach ($sqlarr as $sql) {
            $con->executeStatement($sql);
        }
    }

    // Default relevance (boost) of the product fields
    private function createDefaultRelevance(): void {
        $con = $this->getConnection();
        $sqlselect = 'SELECT id FROM `s_plugin_hq_enterprise_search_relevance`';
        $res = $con->fetchAllAssociative($sqlselect);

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
                ("Artikel-Name wie Kategorie-Name",30,"hq_es_categories","fuzzy",1,1)';
            $con->executeStatement($sql);
        }
    }

    private function createDefaultSettings(): void {
        $con = $this->getConnection();
        $sqlselect = 'SELECT id FROM `s_plugin_hq_enterprise_search_settings`';
        $res = $con->fetchAllAssociative($sqlselect);

        if (!$res) {
            $sql = 'INSERT IGNORE INTO `s_plugin_hq_enterprise_search_settings` 
                (`shopId`, `fuzziness`, `fuzzyExpansions`, `fuzzyPrefixLength`, `prefixExpansions`, `replaceDefault`, `categoryMaxItems`, `manufacturerMaxItems`,
                `contentMaxItems`, `blogMaxItems`, `emotionMaxItems`, `boostTopSeller`, `boostNew`, `suggestTermCount`,
                `suggestWordLength`, `phoneticType`, `traceAjaxSearch`, `searchOperation`, `hidePossibleResults`,
                `displaySupplier`, `displayContent`, `displayCategories`, `displayBlogs`, `displayEmotions`, `displayArticleprices`,
                `displayFilter`, `displaySuggest`, `displayResultSuggest`, `displayUnit`) VALUES
                (1, 0, 50, 0, 50, 0, 5, 5, 5, 5, 5, 0, 0, 5, 4, "koelnerphonetik", 1, "or", 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0)';
            $con->executeStatement($sql);
        }
    }

}
