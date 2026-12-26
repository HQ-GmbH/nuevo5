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
 * since 2026-12-21; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Exception;
use Nuevo5\AdminApi\Plugin\PluginDirectories;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadException;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadResult;
use RuntimeException;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Components\Model\Exception\ModelNotFoundException;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Model\ModelRepository;
use Shopware\Components\Plugin\Context\InstallContext;
use Shopware\Models\Plugin\Plugin;
use Shopware_Controllers_Backend_ExtJs;
use Throwable;

class PluginInstaller extends Shopware_Controllers_Backend_ExtJs
{
    /**
     * @var InstallerService
     */
    private $pluginManager;

    public function preDispatch()
    {
        parent::preDispatch();

        $this->pluginManager = $this->get(\Shopware\Bundle\PluginInstallerBundle\Service\InstallerService::class);
    }

    public function installPluginAction()
    {
        @set_time_limit(300);

        $plugin = $this->getPluginModel($this->Request()->getParam('technicalName'));

        if (!$plugin instanceof Plugin) {
            $this->pluginManager->refreshPluginList();
            $plugin = $this->getPluginModel($this->Request()->getParam('technicalName'));
        }

        if (!$plugin instanceof Plugin) {
            $this->View()->assign([
                'success' => false,
                'message' => sprintf('Plugin not found %s', $this->Request()->getParam('technicalName')),
            ]);

            return;
        }

        try {
            $result = $this->pluginManager->installPlugin($plugin);
            $this->View()->assign(['success' => true, 'result' => $result]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function updateAction()
    {
        @set_time_limit(300);

        $technicalName = $this->Request()->getParam('technicalName');

        $plugin = $this->getPluginModel($technicalName);

        // disable plugin and save state
        $id = (int) $plugin->getId();
        $active = $plugin->getActive();
        $plugin->setActive(false);
        $this->get(ModelManager::class)->flush();
        $connection = $this->get(Connection::class);
        $level = $connection->getTransactionNestingLevel();

        try {
            if ($plugin->getInstalled()) {
                $result = $this->pluginManager->updatePlugin($plugin);
            } else {
                $result = $this->pluginManager->installPlugin($plugin);
            }
        } catch (Throwable $e) {
            $message = $e->getMessage();
            if ($active && $e instanceof PluginLoadException) {
                $message .= ' ' . $this->get('snippets')->getNamespace('backend/plugin_manager/translation')->get(
                    'update_switched_off',
                    'The plugin was switched on and is now switched off, so that the shop keeps running.'
                );
            } elseif ($active) {
                // The shop starts with the plugin: it is as active as before. Not with the entity manager, an error can have closed it
                while ($connection->getTransactionNestingLevel() > $level) {
                    $connection->rollBack();
                }
                $connection->executeStatement('UPDATE s_core_plugins SET active = 1 WHERE id = ?', [$id]);
            }
            if (!$e instanceof Exception) {
                // An error in the code of the plugin: its message can contain paths, the error handler decides what to show
                throw $e;
            }
            $this->View()->assign([
                'success' => false,
                'message' => $message,
            ]);

            return;
        }

        $plugin = $this->getPluginModel($technicalName);

        $plugin->setActive($active);
        $this->get(ModelManager::class)->flush();
        $this->hintAtSkippedLoadCheck($result);

        $this->View()->assign(['success' => true, 'result' => $result]);
    }

    public function uninstallPluginAction()
    {
        @set_time_limit(300);

        $plugin = $this->getPluginModel($this->Request()->getParam('technicalName'));

        try {
            $result = $this->pluginManager->uninstallPlugin($plugin);
            $this->View()->assign(['success' => true, 'result' => $result]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function secureUninstallPluginAction()
    {
        @set_time_limit(300);

        $plugin = $this->getPluginModel($this->Request()->getParam('technicalName'));

        try {
            $result = $this->pluginManager->uninstallPlugin(
                $plugin,
                !$plugin->hasCapabilitySecureUninstall()
            );
            $this->View()->assign(['success' => true, 'result' => $result]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function deletePluginAction()
    {
        $plugin = $this->getPluginModel($this->Request()->getParam('technicalName'));

        if ($plugin->getSource() === 'Default') {
            return $this->View()->assign(['success' => false, 'message' => 'Default plugins can not be deleted']);
        }
        if ($plugin->getInstalled()) {
            return $this->View()->assign(['success' => false, 'message' => 'Installed plugins can not be deleted']);
        }

        // nuevo5: the entry and the licence go last, so that they stay if the files cannot be deleted
        $name = $plugin->getName();
        $directories = $this->container->get(PluginDirectories::class);
        try {
            // Without a directory the shop knows there are no files; the entry can still be removed
            if ($directories->path($plugin->getNamespace(), $plugin->getSource(), $name) !== null) {
                $directories->remove($plugin->getNamespace(), $plugin->getSource(), $name);
            }
        } catch (RuntimeException $e) {
            return $this->View()->assign(['success' => false, 'message' => $e->getMessage()]);
        }
        $directories->forgetPrevious($name);
        $this->get(ModelManager::class)->remove($plugin);
        $this->get(ModelManager::class)->flush();
        $this->container->get(Connection::class)->delete('s_core_licenses', ['module' => $name]);

        return $this->View()->assign('success', true);
    }

    public function activatePluginAction()
    {
        $plugin = $this->getPluginModel($this->Request()->getParam('technicalName'));

        try {
            $result = $this->pluginManager->activatePlugin($plugin);
            $this->hintAtSkippedLoadCheck($result);
            $this->View()->assign(['success' => true, 'result' => $result]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function deactivatePluginAction()
    {
        $plugin = $this->getPluginModel($this->Request()->getParam('technicalName'));

        try {
            $result = $this->pluginManager->deactivatePlugin($plugin);
            $this->View()->assign(['success' => true, 'result' => $result]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * nuevo5: plugins are uploaded on the page of the new backend only, which checks the package and asks for the
     * password. The action stays for callers that still use it and answers where to go.
     */
    public function uploadAction()
    {
        $this->View()->assign([
            'success' => false,
            'message' => 'Plugins are uploaded in the new backend: ' . $this->container->get(AdminPaths::class)->getAdminPath() . '/plugin-upload',
        ]);
    }

    /**
     * @param string $technicalName
     *
     * @return Plugin
     */
    public function getPluginModel($technicalName)
    {
        $plugin = $this->getRepository()->findOneBy(['name' => $technicalName]);
        if ($plugin === null) {
            throw new ModelNotFoundException(Plugin::class, $technicalName, 'name');
        }

        return $plugin;
    }

    /**
     * {@inheritdoc}
     */
    protected function initAcl()
    {
        $this->setAclResourceName('pluginmanager');
        $this->addAclPermissions('install', [
            'installPlugin',
            'uninstallPlugin',
            'secureUninstallPlugin',
            'deletePlugin',
            'activatePlugin',
            'deactivatePlugin',
        ]);
        $this->addAclPermissions('update', ['update']);
        $this->addAclPermissions('upload', ['upload']);
    }

    /**
     * nuevo5: the shop could not be started with the plugin beforehand. A message of the plugin itself comes first.
     */
    private function hintAtSkippedLoadCheck(InstallContext $context): void
    {
        if ($context->getLoadCheck() === PluginLoadResult::SKIPPED && !\array_key_exists('message', $context->getScheduled())) {
            $context->scheduleMessage((string) $this->get('snippets')->getNamespace('backend/plugin_manager/translation')->get(
                'load_check_skipped',
                'The shop could not try this plugin beforehand. Please check now whether shop and backend still work.'
            ));
        }
    }

    /**
     * @return ModelRepository<Plugin>
     */
    private function getRepository()
    {
        return $this->get(ModelManager::class)->getRepository(Plugin::class);
    }
}
