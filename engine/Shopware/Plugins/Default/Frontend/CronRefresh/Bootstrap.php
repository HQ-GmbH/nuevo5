<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

use Nuevo5\AdminApi\ListExport\ListExportLog;
use Nuevo5\Components\Document\DocumentLog;

/**
 * Shopware Plugin Frontend CronRefresh
 *
 * Plugin to cleanup shopware statistic tables in intervals
 */
class Shopware_Plugins_Frontend_CronRefresh_Bootstrap extends Shopware_Components_Plugin_Bootstrap
{
    /**
     * Defining Cronjob-Events
     *
     * @return bool
     */
    public function install()
    {
        $this->subscribeEvent('Shopware_CronJob_Clearing', 'onCronJobClearing');
        $this->subscribeEvent('Shopware_CronJob_Search', 'onCronJobSearch');

        return true;
    }

    /**
     * Clear s_emarketing_lastarticles / s_statistics_search / s_core_log and further statistics
     *
     * @return array
     */
    public function onCronJobClearing(Shopware_Components_Cron_CronJob $job)
    {
        /** @var \Doctrine\DBAL\Connection $connection */
        $connection = $this->get(\Doctrine\DBAL\Connection::class);

        // Delete all entries from lastarticles older than 30 days
        $lastArticleTime = $this->get(\Shopware_Components_Config::class)->get('lastarticles_time', 30);

        $sql = "DELETE FROM s_emarketing_lastarticles WHERE `time` < date_add(current_date, INTERVAL -{$lastArticleTime} DAY)";

        $result = $connection->executeQuery($sql);
        $data['lastarticles']['rows'] = $result->rowCount();

        // Delete all entries from search statistic older than 30 days
        $sql = '
            DELETE FROM s_statistics_search WHERE datum < date_add(current_date, INTERVAL -30 DAY)
        ';
        $result = $connection->executeQuery($sql);
        $data['search']['rows'] = $result->rowCount();

        // Delete old entries from s_core_log (basic settings, 0 = never); those about exports of personal data have a period of their own
        $config = $this->get(\Shopware_Components_Config::class);
        $periods = [
            'log' => ['nuevo5BackendLogDays', 30, '`key` <> ?'],
            'export_log' => ['nuevo5ExportLogDays', 365, '`key` = ?'],
        ];
        foreach ($periods as $name => [$setting, $default, $condition]) {
            $days = (int) $config->get($setting, $default);
            $data[$name]['rows'] = $days > 0
                ? $connection->executeStatement(
                    'DELETE FROM s_core_log WHERE `date` < ? AND ' . $condition,
                    [(new DateTimeImmutable('today'))->modify('-' . $days . ' days')->format('Y-m-d H:i:s'), ListExportLog::KEY]
                )
                : 0;
        }

        // Log of the documents of orders, kept for years
        $data['document_log']['rows'] = $this->get(DocumentLog::class)->cleanUp((int) $config->get(DocumentLog::RETENTION_SETTING, DocumentLog::DEFAULT_YEARS));

        $data['referrer']['rows'] = $this->deleteOldReferrerData($this->get(\Shopware_Components_Config::class)->get('maximumReferrerAge'));
        $data['article_impression']['rows'] = $this->deleteOldArticleImpressionData($this->get(\Shopware_Components_Config::class)->get('maximumImpressionAge'));

        // Delete all entries from s_statistics_pool not from the current day
        $sql = 'DELETE FROM s_statistics_pool WHERE datum != CURDATE()';
        $result = $connection->executeQuery($sql);
        $data['statistics_pool']['rows'] = $result->rowCount();

        // Delete all entries from s_order_notes, which are older than a year and have no userID set
        $sql = 'DELETE FROM s_order_notes WHERE datum < DATE_SUB(NOW(), INTERVAL 1 YEAR) AND userID = 0';
        $noteResult = $connection->executeQuery($sql);
        $data['note']['rows'] = $noteResult->rowCount();

        return $data;
    }

    /**
     * Recreate shopware search index
     */
    public function onCronJobSearch(Shopware_Components_Cron_CronJob $job)
    {
        $indexer = $this->get(\Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchIndexer::class);
        $indexer->build();
    }

    /**
     * Delete old entries from s_statistics_referrer
     * by default older than 90 days
     *
     * @param int $maximumReferrerAge
     *
     * @return int
     */
    private function deleteOldReferrerData($maximumReferrerAge)
    {
        $maximumReferrerAge = (int) $maximumReferrerAge;
        if ($maximumReferrerAge === 0) {
            $maximumReferrerAge = 90;
        }
        // negate the value and quote it for the sql statement
        $maximumReferrerAge = (int) $maximumReferrerAge * -1;
        $sql = '
            DELETE FROM s_statistics_referer WHERE `datum` < date_add(current_date, INTERVAL ' . $maximumReferrerAge . ' DAY)
        ';
        $result = $this->get(\Doctrine\DBAL\Connection::class)->executeQuery($sql);

        return $result->rowCount();
    }

    /**
     * Delete old entries from s_statistics_article_impression
     * by default older than 90 days
     *
     * @param int $maximumAge
     *
     * @return int
     */
    private function deleteOldArticleImpressionData($maximumAge)
    {
        $maximumAge = (int) $maximumAge;
        if ($maximumAge === 0) {
            $maximumAge = 90;
        }
        // negate the value and quote it for the sql statement
        $maximumAge = (int) $maximumAge * -1;
        $sql = '
            DELETE FROM  s_statistics_article_impression WHERE `date` < date_add(current_date, INTERVAL ' . $maximumAge . ' DAY)
        ';
        $result = $this->get(\Doctrine\DBAL\Connection::class)->executeQuery($sql);

        return $result->rowCount();
    }
}
