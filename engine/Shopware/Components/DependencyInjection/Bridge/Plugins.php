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
 * since 2026-12-26; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\DependencyInjection\Bridge;

use Enlight_Event_EventManager;
use Enlight_Loader;
use Enlight_Plugin_PluginManager;
use Nuevo5\Components\Plugin\NamespaceRows;
use Shopware;
use Shopware\Components\Plugin\Configuration\ReaderInterface;
use Shopware_Components_Plugin_Namespace;

class Plugins
{
    /**
     * @return Enlight_Plugin_PluginManager
     */
    public function factory(
        Enlight_Loader $loader,
        Enlight_Event_EventManager $eventManager,
        Shopware $application,
        array $pluginDirectories,
        ReaderInterface $configReader
    ) {
        $pluginManager = new Enlight_Plugin_PluginManager($application);

        $namespaces = ['Core', 'Frontend', 'Backend'];
        $rows = new NamespaceRows($namespaces);
        foreach ($namespaces as $namespace) {
            $namespace = new Shopware_Components_Plugin_Namespace(
                $namespace,
                null,
                $pluginDirectories,
                $configReader,
                $rows
            );

            $pluginManager->registerNamespace($namespace);
            $eventManager->registerSubscriber($namespace->Subscriber());
        }

        foreach ($pluginDirectories as $source => $path) {
            $loader->registerNamespace(
                'Shopware_Plugins',
                $path
            );
        }

        return $pluginManager;
    }
}
