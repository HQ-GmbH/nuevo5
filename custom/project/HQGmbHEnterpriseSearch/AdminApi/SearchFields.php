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

declare(strict_types=1);

namespace HQGmbHEnterpriseSearch\AdminApi;

use HQGmbHEnterpriseSearch\Components\MappingAnalyzer;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Locale;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop as ShopStruct;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Shop;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Text fields of the product index that a relevance entry can search, from the product mapping of shop 1
 * (Components/MappingAnalyzer, as getSearchFieldsAction of the Ext JS module).
 *
 * Building the mapping asks the Elasticsearch server for its version; without a server the fields are unknown (null).
 */
final class SearchFields
{
    /**
     * @var list<string>|false|null false: not loaded yet
     */
    private array|false|null $fields = false;

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<string>|null
     */
    public function names(): ?array
    {
        if ($this->fields !== false) {
            return $this->fields;
        }
        try {
            $analyzer = $this->container->get('h_q_gmb_h_enterprise_search.mapping_analyzer');
            $models = $this->container->get('models');
            if (!$analyzer instanceof MappingAnalyzer || !$models instanceof ModelManager) {
                return $this->fields = null;
            }
            $shop = $models->getRepository(Shop::class)->getActiveById(1);
            if (!$shop instanceof Shop) {
                return $this->fields = null;
            }
            $struct = ShopStruct::createFromShopEntity($shop);
            $struct->setLocale(new Locale());
            $names = [];
            foreach ($analyzer->getMappingData($struct) as $field) {
                if (\is_array($field) && \is_string($field['fieldName'] ?? null)) {
                    $names[] = $field['fieldName'];
                }
            }
            sort($names);

            return $this->fields = array_values(array_unique($names));
        } catch (Throwable $exception) {
            $this->logger->warning('HQ Enterprise Search: product mapping not available', ['exception' => $exception]);

            return $this->fields = null;
        }
    }
}
