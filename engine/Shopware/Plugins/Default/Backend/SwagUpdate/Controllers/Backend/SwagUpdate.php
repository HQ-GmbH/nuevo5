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

use Doctrine\DBAL\Connection;
use Shopware\Components\CSRFWhitelistAware;
use ShopwarePlugins\SwagUpdate\Components\Checks\EmotionTemplateCheck;
use ShopwarePlugins\SwagUpdate\Components\Checks\LicenseCheck;
use ShopwarePlugins\SwagUpdate\Components\Checks\MySQLVersionCheck;
use ShopwarePlugins\SwagUpdate\Components\Checks\PHPExtensionCheck;
use ShopwarePlugins\SwagUpdate\Components\Checks\PHPVersionCheck;
use ShopwarePlugins\SwagUpdate\Components\Checks\RegexCheck;
use ShopwarePlugins\SwagUpdate\Components\Checks\WritableCheck;
use ShopwarePlugins\SwagUpdate\Components\Exception\ExtensionMissingException;
use ShopwarePlugins\SwagUpdate\Components\FileSystem as SwagUpdateFileSystem;
use ShopwarePlugins\SwagUpdate\Components\PluginCheck;
use ShopwarePlugins\SwagUpdate\Components\Struct\Version;
use ShopwarePlugins\SwagUpdate\Components\Validation;

class Shopware_Controllers_Backend_SwagUpdate extends Shopware_Controllers_Backend_ExtJs implements CSRFWhitelistAware
{
    /**
     * Cache key for update response
     */
    public const CACHE_KEY = 'swag_update_response';

    /**
     * @return void
     */
    public function changelogAction()
    {
        try {
            $data = $this->getCachedVersion();
        } catch (Exception $e) {
            $logger = $this->get('corelogger');
            $logger->error($e);

            $this->View()->assign([
                'success' => false,
                'data' => [],
                'message' => $e->getMessage(),
            ]);

            return;
        }

        if (!$data instanceof Version || !$data->isNewer) {
            $this->View()->assign([
                'success' => true,
                'data' => [],
            ]);

            return;
        }

        $assignedData = [
            'version' => $data->version,
            'changelog' => $data->changelog,
        ];

        $this->View()->assign([
            'success' => true,
            'data' => $assignedData,
        ]);
    }

    /**
     * @return void
     */
    public function requirementsAction()
    {
        $data = $this->getCachedVersion();

        if (!isset($data->checks)) {
            $this->View()->assign([
                'success' => true,
            ]);

            return;
        }

        $user = Shopware()->Container()->get('auth')->getIdentity();
        $userLang = $this->getUserLanguage($user);

        $namespace = $this->get('snippets')->getNamespace('backend/swag_update/main');

        $endpoint = $this->container->getParameter('shopware.store.apiEndpoint');

        $fileSystem = new SwagUpdateFileSystem();
        $conn = $this->get(Connection::class);
        $checks = [
            new RegexCheck($userLang),
            new MySQLVersionCheck($namespace),
            new PHPVersionCheck($namespace),
            new EmotionTemplateCheck($conn, $namespace),
            new PHPExtensionCheck($namespace),
            new WritableCheck($fileSystem, $namespace),
            new LicenseCheck($conn, $endpoint, $this->getShopwareVersion(), $namespace, (bool) $this->container->getParameter('shopware.store.enabled')),
        ];
        $validation = new Validation($checks);

        $this->View()->assign([
            'success' => true,
            'data' => $validation->checkRequirements($data->checks),
        ]);
    }

    /**
     * @return void
     */
    public function pluginsAction()
    {
        $data = $this->getCachedVersion();
        if (!$data instanceof Version) {
            $this->View()->assign([
                'success' => false,
                'data' => [],
            ]);

            return;
        }

        $version = $data->version;

        $pluginCheck = new PluginCheck($this->container);
        $result = $pluginCheck->checkInstalledPluginsAvailableForNewVersion($version);

        $this->View()->assign([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * @return void
     */
    public function isUpdateAllowedAction()
    {
        $fs = new SwagUpdateFileSystem();

        $result = $fs->checkDirectoryPermissions(Shopware()->DocPath(), true);

        if (!empty($result)) {
            $wrongPermissionCount = \count($result);

            $this->container->get('corelogger')->error(
                sprintf('SwagUpdate: There are %d files without write permission. FTP credentials are needed.', $wrongPermissionCount),
                $result
            );

            $this->View()->assign([
                'success' => true,
                'ftpRequired' => true,
                'wrongPermissionCount' => $wrongPermissionCount,
            ]);

            return;
        }

        $this->View()->assign([
            'success' => true,
            'ftpRequired' => false,
        ]);
    }

    /**
     * @return void
     */
    public function popupAction()
    {
        try {
            $data = $this->fetchUpdateVersion();
        } catch (Exception $e) {
            $opensslMissing = false;

            if ($e instanceof ExtensionMissingException) {
                $opensslMissing = $e->getMessage() === 'openssl';
            }

            $this->View()->assign([
                'success' => false,
                'data' => [],
                'message' => $e->getMessage(),
                'opensslMissing' => $opensslMissing,
            ]);

            return;
        }

        if ($data instanceof Version && $data->isNewer) {
            $this->View()->assign([
                'success' => true,
                'data' => [
                    'success' => true,
                    'name' => $data->version,
                    'security_update' => (bool) $data->security_update,
                    'security_plugin_active' => $this->checkSecurityPlugin(),
                ],
            ]);
        }
    }

    /**
     * nuevo5: packages of this module have no signature, so it does not install anything any more. The new backend
     * does (docs/backend/software-updates.md), and the updater can still be started by hand.
     *
     * @return void
     */
    public function startUpdateAction()
    {
        $this->refuse();
    }

    /**
     * @return void
     */
    public function downloadAction()
    {
        $this->refuse();
    }

    /**
     * @return void
     */
    public function unpackAction()
    {
        $this->refuse();
    }

    /**
     * Returns a list with actions which should not be validated for CSRF protection
     *
     * @return string[]
     */
    public function getWhitelistedCSRFActions()
    {
        return [
            'startUpdate',
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function initAcl()
    {
        $this->addAclPermissions('read', ['changelog', 'requirements', 'plugins', 'isUpdateAllowed']);
        $this->addAclPermissionAnyOf([['swagupdate', 'notification'], ['swagupdate', 'read']], ['popup']);
        $this->addAclPermissions('update', ['startUpdate', 'download', 'unpack']);
    }

    private function refuse(): void
    {
        $this->Response()->setStatusCode(403);
        $this->View()->assign([
            'success' => false,
            'message' => $this->get('snippets')->getNamespace('backend/swag_update/main')->get('nuevo5/signed_updates_only'),
        ]);
    }

    private function getShopwareVersion(): string
    {
        $shopwareVersion = $this->container->getParameter('shopware.release.version');
        $versionText = $this->container->getParameter('shopware.release.version_text');
        if (!empty($versionText) && $versionText !== '___VERSION_TEXT___') {
            $shopwareVersion .= '-' . $versionText;
        }

        return $shopwareVersion;
    }

    private function getCachedVersion(): ?Version
    {
        $cache = $this->get(Zend_Cache_Core::class);
        $version = $cache->load(self::CACHE_KEY);
        if ($version === false) {
            $version = $this->fetchUpdateVersion();
        }

        return $version;
    }

    private function fetchUpdateVersion(): ?Version
    {
        $shopwareVersion = $this->getShopwareVersion();

        $update = $this->get('swagupdateupdatecheck');
        $result = $update->checkUpdate($shopwareVersion);

        $cache = $this->get(Zend_Cache_Core::class);
        $cache->save($result, self::CACHE_KEY, [], 60);

        return $result;
    }

    private function getUserLanguage(stdClass $user): string
    {
        $locale = $user->locale;
        $locale = strtolower($locale->getLocale());

        return substr($locale, 0, 2);
    }

    private function checkSecurityPlugin(): bool
    {
        $activePlugins = $this->container->getParameter('active_plugins');

        return \array_key_exists('SwagSecurity', $activePlugins);
    }
}
