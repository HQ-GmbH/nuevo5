<?php

declare(strict_types=1);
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

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Order\IncompleteOrders;
use Nuevo5\Components\Security\PhpInfoPage;
use Nuevo5\Components\Webserver\WebserverProtectionCheck;
use Shopware\Bundle\MediaBundle\OptimizerService;
use Shopware\Components\CSRFWhitelistAware;

/**
 * This controller reads out all necessary configs.
 */
class Shopware_Controllers_Backend_Systeminfo extends Shopware_Controllers_Backend_ExtJs implements CSRFWhitelistAware
{
    public function initAcl()
    {
        $this->addAclPermission('getConfigList', 'read', "You're not allowed to open the module.");
        $this->addAclPermission('getPathList', 'read', "You're not allowed to open the module.");
        $this->addAclPermission('getFileList', 'read', "You're not allowed to open the module.");
        $this->addAclPermission('getVersionList', 'read', "You're not allowed to open the module.");
        $this->addAclPermission('getEnconder', 'read', "You're not allowed to open the module.");
        $this->addAclPermission('getOptimizers', 'read', "You're not allowed to open the module.");
        $this->addAclPermission('info', 'read', "You're not allowed to open the module.");
        $this->addAclPermissions('read', ['getTimezone', 'getIncompleteOrders']);
    }

    /**
     * Disable template engine for all actions
     */
    public function preDispatch()
    {
        if (!\in_array($this->Request()->getActionName(), ['index', 'load', 'info'])) {
            $this->Front()->Plugins()->Json()->setRenderer();
        }
    }

    /**
     * Function to get all system-configs and its requirements
     * The array also contains a status, whether the minimum requirements are met
     * The encoder-configs are excluded, because they are needed in another store
     * getEncoderAction loads those two encoder-configs
     *
     * @return void
     */
    public function getConfigListAction()
    {
        $result = $this->get('shopware.requirements')->toArray();

        foreach ($result['checks'] as $key => $config) {
            // Those configs mustn't be displayed in the grid
            if ($config['name'] === 'mod_rewrite') {
                unset($result['checks'][$key]);
            }
        }
        // nuevo5: self-test of the web server (paths that must never be delivered)
        $result['checks'] = array_merge($result['checks'], $this->webserverChecks());
        $this->View()->assign(['success' => true, 'data' => array_merge($result['checks'])]);
    }

    /**
     * Function to get all necessary paths and a status, whether the paths are available
     *
     * @return void
     */
    public function getPathListAction()
    {
        $list = new Shopware_Components_Check_Path();
        $this->View()->assign(['success' => true, 'data' => $list->toArray()]);
    }

    /**
     * Function to get all necessary files and the status, whether those files match with the original Shopware-Files
     *
     * @return void
     */
    public function getFileListAction()
    {
        $fileName = __DIR__ . '/../../Components/Check/Data/Files.md5sums';
        if (!is_file($fileName)) {
            $this->View()->assign(['success' => true, 'data' => []]);

            return;
        }

        // skip files from check
        $skipList = [
        ];

        $list = new Shopware_Components_Check_File(
            $fileName,
            $this->container->getParameter('shopware.app.rootDir'),
            $skipList
        );

        $this->View()->assign(['success' => true, 'data' => $list->toArray()]);
    }

    /**
     * Function to get all plugins and its version.
     *
     * @return void
     */
    public function getVersionListAction()
    {
        $rows = $this->get(Connection::class)->createQueryBuilder()
            ->select('version', 'name', 'namespace', 'source')
            ->from('s_core_plugins')
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($rows as $key => $row) {
            $rows[$key]['name'] = $row['namespace'] . '/' . $row['source'] . '/' . $row['name'];
        }

        // nuevo5: the version is the one of the Shopware release this project is based on
        array_unshift($rows, ['name' => 'Basis: Shopware', 'version' => $this->get('config')->get('Version')]);

        $this->View()->assign(['success' => true, 'data' => $rows]);
    }

    /**
     * Function to get timezone diff
     *
     * @return void
     */
    public function getTimezoneAction()
    {
        $connection = $this->get(Connection::class);
        $offset = 0;
        $timeZone = '';
        try {
            $timeZone = $connection->executeQuery('SELECT @@SESSION.time_zone')->fetchOne();

            if ($timeZone === 'SYSTEM') {
                $timeZone = $connection->executeQuery('SELECT @@system_time_zone')->fetchOne();
            }
        } catch (PDOException $e) {
        }

        if (!empty($timeZone)) {
            $databaseZone = null;
            if (\in_array($timeZone[0], ['-', '+'], true)) {
                $databaseZone = new DateTimeZone($timeZone);
            } else {
                $timeZoneFromAbbr = timezone_name_from_abbr($timeZone);
                if (\is_string($timeZoneFromAbbr)) {
                    $databaseZone = timezone_open($timeZoneFromAbbr);
                    if (!$databaseZone instanceof DateTimeZone) {
                        $databaseZone = null;
                    }
                }
            }

            $phpZone = timezone_open(date_default_timezone_get());
            if ($databaseZone instanceof DateTimeZone && $phpZone instanceof DateTimeZone) {
                $databaseTime = new DateTime('now', $databaseZone);
                $offset = abs($databaseZone->getOffset(new DateTime()) - $phpZone->getOffset($databaseTime));
            }
        }

        if (empty($offset)) {
            $sql = 'SELECT UNIX_TIMESTAMP()-' . time();
            $offset = (int) $connection->executeQuery($sql)->fetchOne();
        }

        $this->View()->assign(['success' => true, 'offset' => $offset < 60 ? 0 : round($offset / 60)]);
    }

    /**
     * Function to display the phpinfo
     *
     * @return void
     */
    public function infoAction()
    {
        $this->get('front')->Plugins()->ViewRenderer()->setNoRender();
        $_COOKIE = [];
        $_REQUEST = [];
        $_SERVER['HTTP_COOKIE'] = null;
        if (\function_exists('apache_setenv')) {
            apache_setenv('HTTP_COOKIE', '');
        }
        // Neither the environment of the server nor the request: only what belongs to PHP
        ob_start();
        phpinfo(INFO_ALL & ~INFO_ENVIRONMENT & ~INFO_VARIABLES);
        echo PhpInfoPage::withoutServerData((string) ob_get_clean());
    }

    /**
     * @return void
     */
    public function getOptimizersAction()
    {
        $optimizers = $this->get(OptimizerService::class)->getOptimizers();
        $optimizerResult = [];

        foreach ($optimizers as $optimizer) {
            $optimizerResult[] = [
                'name' => $optimizer->getName(),
                'mimeTypes' => $optimizer->getSupportedMimeTypes(),
                'runnable' => $optimizer->isRunnable(),
            ];
        }

        $this->View()->assign('success', true);
        $this->View()->assign('data', $optimizerResult);
        $this->View()->assign('total', \count($optimizerResult));
    }

    /**
     * nuevo5: orders without items or without a billing address, for users who may see orders
     */
    public function getIncompleteOrdersAction(): void
    {
        $orders = $this->_isAllowed('read', 'order') ? $this->get(IncompleteOrders::class)->find(50) : [];

        $this->View()->assign(['success' => true, 'data' => $orders, 'total' => \count($orders)]);
    }

    public function getWhitelistedCSRFActions()
    {
        return [
            'info',
        ];
    }

    /**
     * nuevo5: results of the web server self-test as rows of the configuration list (group "webserver").
     *
     * @return list<array{name: string, group: string, required: string, version: string, status: string, notice: string}>
     */
    private function webserverChecks(): array
    {
        $snippets = $this->get('snippets')->getNamespace('backend/systeminfo/view');
        $rows = [];
        foreach ($this->get(WebserverProtectionCheck::class)->run() as $result) {
            if ($result['status'] === WebserverProtectionCheck::STATUS_OK) {
                $state = $result['httpStatus'] !== null
                    ? sprintf($snippets->get('webserver/state/blocked_status', 'blocked (HTTP %s)'), $result['httpStatus'])
                    : $snippets->get('webserver/state/ok', 'OK');
            } elseif ($result['status'] === WebserverProtectionCheck::STATUS_EXPOSED) {
                $state = sprintf($snippets->get('webserver/state/exposed', 'REACHABLE (HTTP %s)'), $result['httpStatus']);
            } elseif ($result['status'] === WebserverProtectionCheck::STATUS_SKIPPED) {
                $state = sprintf($snippets->get('webserver/state/skipped', 'not checked (HTTP %s)'), $result['httpStatus']);
            } else {
                $state = $snippets->get('webserver/state/unknown', 'not checked');
            }
            $rows[] = [
                'name' => sprintf('%s (%s)', $snippets->get('webserver/' . $result['key'], $result['key']), $result['path']),
                'group' => WebserverProtectionCheck::GROUP,
                'required' => $result['key'] === 'source_map'
                    ? $snippets->get('webserver/required/off', 'off')
                    : $snippets->get('webserver/required/blocked', 'blocked'),
                'version' => $state,
                'status' => $result['status'],
                'notice' => $result['reason'] !== null ? $snippets->get('webserver/notice/' . $result['reason'], '') : '',
            ];
        }

        return $rows;
    }
}
