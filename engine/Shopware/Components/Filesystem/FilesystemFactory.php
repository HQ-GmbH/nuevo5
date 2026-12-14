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

namespace Shopware\Components\Filesystem;

use IteratorAggregate;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Visibility;
use Nuevo5\Components\Filesystem\CompatibleFilesystem;
use Shopware\Bundle\MediaBundle\Adapters\AdapterFactoryInterface;
use Shopware\Components\Filesystem\Exception\AdapterFactoryNotFoundException;
use Shopware\Components\Filesystem\Exception\DuplicateFilesystemFactoryException;
use Symfony\Component\OptionsResolver\OptionsResolver;
use UnexpectedValueException;

class FilesystemFactory implements FilesystemFactoryInterface
{
    /**
     * @var AdapterFactoryInterface[]
     */
    private $adapterFactories;

    public function __construct(IteratorAggregate $adapterFactories)
    {
        $adapterFactoryArray = iterator_to_array($adapterFactories, false);
        $this->checkDuplicates($adapterFactoryArray);
        $this->adapterFactories = $adapterFactoryArray;
    }

    /**
     * {@inheritdoc}
     */
    public function factory(array $config)
    {
        $config = $this->resolveFilesystemConfig($config);
        $factory = $this->findAdapterFactory($config['type']);
        $adapter = $factory->create($config['config']);
        if (!$adapter instanceof FilesystemAdapter) {
            throw new UnexpectedValueException(sprintf('The adapter factory for "%s" must return a League\Flysystem\FilesystemAdapter (Flysystem 3), %s given.', $config['type'], get_debug_type($adapter)));
        }

        // nuevo5: Flysystem 3; directories are created public as with Flysystem 1 (permissions "dir" => "public")
        return new CompatibleFilesystem(
            $adapter,
            ['visibility' => $config['visibility'], 'directory_visibility' => Visibility::PUBLIC]
        );
    }

    /**
     * @param string $type
     *
     * @throws AdapterFactoryNotFoundException
     *
     * @return AdapterFactoryInterface
     */
    private function findAdapterFactory($type)
    {
        foreach ($this->adapterFactories as $factory) {
            if ($factory->getType() === $type) {
                return $factory;
            }
        }

        throw AdapterFactoryNotFoundException::fromAdapterType($type);
    }

    /**
     * @param AdapterFactoryInterface[] $adapterFactories
     *
     * @throws DuplicateFilesystemFactoryException
     */
    private function checkDuplicates(array $adapterFactories)
    {
        $dupes = [];
        foreach ($adapterFactories as $adapter) {
            $type = strtolower($adapter->getType());
            if (\array_key_exists($type, $dupes)) {
                throw DuplicateFilesystemFactoryException::fromAdapterType($type);
            }

            $dupes[$type] = 1;
        }
    }

    /**
     * @return array
     */
    private function resolveFilesystemConfig(array $config)
    {
        $options = new OptionsResolver();

        $options->setRequired(['type']);
        $options->setDefined(['config', 'visibility', 'disable_asserts']);

        $options->setDefault('config', []);
        $options->setDefault('visibility', Visibility::PUBLIC);
        $options->setDefault('disable_asserts', false);

        $options->setAllowedTypes('type', 'string');
        $options->setAllowedTypes('config', 'array');
        $options->setAllowedTypes('disable_asserts', 'bool');

        $options->setAllowedValues('visibility', [Visibility::PUBLIC, Visibility::PRIVATE]);

        return $options->resolve($config);
    }
}
