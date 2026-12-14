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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\MediaBundle;

use Doctrine\Common\Collections\ArrayCollection;
use Enlight_Event_Exception;
use Exception;
use IteratorAggregate;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Visibility;
use Nuevo5\Components\Filesystem\CompatibleFilesystem;
use Shopware\Bundle\MediaBundle\Adapters\AdapterFactoryInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class MediaServiceFactory
{
    /**
     * @var array
     */
    private $cdnConfig;

    /**
     * @var ContainerInterface
     */
    private $container;

    /**
     * @var AdapterFactoryInterface[]
     */
    private $adapterFactories;

    public function __construct(ContainerInterface $container, IteratorAggregate $adapterFactories, array $cdnConfig)
    {
        $this->container = $container;
        $this->adapterFactories = iterator_to_array($adapterFactories, false);
        $this->cdnConfig = $cdnConfig;
    }

    /**
     * Return a new MediaService instance based on the configured storage type
     *
     * @param string $backendName
     *
     * @throws Exception
     *
     * @return MediaServiceInterface
     */
    public function factory($backendName)
    {
        if (!isset($this->cdnConfig['adapters'][$backendName])) {
            throw new Exception(sprintf('Configuration "%s" not found', $backendName));
        }

        // Filesystem
        $config = $this->cdnConfig['adapters'][$backendName];
        $adapter = $this->getAdapter($config);
        // nuevo5: Flysystem 3 with the methods of Flysystem 1 as bridge for plugins (CompatibleFilesystem)
        $filesystem = new CompatibleFilesystem($adapter, ['visibility' => Visibility::PUBLIC, 'directory_visibility' => Visibility::PUBLIC]);

        // Strategy
        $strategyFactory = $this->container->get(\Shopware\Bundle\MediaBundle\Strategy\StrategyFactory::class);
        $strategyName = isset($config['strategy']) ? $config['strategy'] : $this->cdnConfig['strategy'];
        $strategy = $strategyFactory->factory($strategyName);

        return new MediaService($filesystem, $strategy, $this->container, $config);
    }

    /**
     * Collects third party adapters
     *
     * @param array $config
     *
     * @throws Enlight_Event_Exception
     * @throws Exception
     *
     * @return FilesystemAdapter
     */
    private function getAdapterByCollectEvent($config)
    {
        $adapters = new ArrayCollection();
        $adapters = $this->container->get('events')->collect('Shopware_Collect_MediaAdapter_' . $config['type'], $adapters, ['config' => $config]);

        $adapter = $adapters->first();

        if (!$adapter) {
            throw new Exception(sprintf('CDN Adapter "%s" not found.', $config['type']));
        }
        if (!$adapter instanceof FilesystemAdapter) {
            throw new Exception(sprintf('CDN Adapter "%s" must be a League\Flysystem\FilesystemAdapter (Flysystem 3), %s given.', $config['type'], get_debug_type($adapter)));
        }

        return $adapter;
    }

    /**
     * @return FilesystemAdapter
     */
    private function getAdapter(array $config)
    {
        foreach ($this->adapterFactories as $factory) {
            if ($factory->getType() === $config['type']) {
                $adapter = $factory->create($config);
                if (!$adapter instanceof FilesystemAdapter) {
                    throw new Exception(sprintf('The adapter factory for "%s" must return a League\Flysystem\FilesystemAdapter (Flysystem 3), %s given.', $config['type'], get_debug_type($adapter)));
                }

                return $adapter;
            }
        }

        return $this->getAdapterByCollectEvent($config);
    }
}
