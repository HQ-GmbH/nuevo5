<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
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

declare(strict_types=1);

namespace Nuevo5\AdminApi\ContentEntry;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\ContentType\TypeStore;
use Shopware\Bundle\ContentTypeBundle\Field\FieldInterface;
use Shopware\Bundle\ContentTypeBundle\Services\Repository;
use Shopware\Bundle\ContentTypeBundle\Services\RepositoryInterface;
use Shopware\Bundle\ContentTypeBundle\Services\TypeBuilder;
use Shopware\Bundle\ContentTypeBundle\Services\TypeFieldResolver;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware_Components_Translation;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Service of the core that stores the entries of a type, "shopware.bundle.content_type.<name>". Plugins decorate it, so
 * the new backend saves with it like the REST API and the classic backend.
 */
final class EntryRepositories
{
    /**
     * @param array<string, class-string<FieldInterface>> $fieldAlias
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly Shopware_Components_Translation $translation,
        private readonly TypeStore $store,
        private readonly array $fieldAlias,
    ) {
    }

    public function get(EntryType $type): RepositoryInterface
    {
        $id = 'shopware.bundle.content_type.' . $type->name;
        if ($this->container->has($id)) {
            $repository = $this->container->get($id);
            \assert($repository instanceof RepositoryInterface);

            return $repository;
        }

        // The type is newer than the container
        $context = $this->container->get('shopware_storefront.context_service');
        \assert($context instanceof ContextServiceInterface);
        $resolver = $this->container->get(TypeFieldResolver::class);
        \assert($resolver instanceof TypeFieldResolver);
        $builder = new TypeBuilder($this->fieldAlias, array_fill_keys($this->store->names(), []));

        return new Repository($this->connection, $builder->createType($type->name, $type->config), $this->translation, $context, $resolver);
    }
}
