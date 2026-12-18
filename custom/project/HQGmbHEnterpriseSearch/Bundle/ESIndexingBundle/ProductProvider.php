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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Struct\IndexProduct;
use Shopware\Bundle\ESIndexingBundle\ProviderInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\Product;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;

/**
 * Adds the names of the product categories (field "hq_es_categories") to the indexed products.
 *
 * @author HQ GmbH
 */
class ProductProvider implements ProviderInterface {

    const CHAR_LIMIT_STOP = 30000;
    const CHAR_LIMIT_BREAK = 32000;

    /**
     *
     * @var ProviderInterface
     */
    private $coreProductProvider;

    /**
     *
     * @var Connection
     */
    private $connection;

    function __construct(ProviderInterface $coreProductProvider, Connection $connection) {
        $this->coreProductProvider = $coreProductProvider;
        $this->connection = $connection;
    }

    public function get(Shop $shop, $numbers) {
        $products = $this->coreProductProvider->get($shop, $numbers);

        foreach ($products as $number => $product) {
            if (!$product instanceof Product) {
                continue;
            }
            // A subclass with a declared property instead of a dynamic property (deprecated since PHP 8.2).
            $products[$number] = IndexProduct::fromProduct($product, $this->getCategories($product->getId()));
        }

        return $products;
    }

    private function getCategories($productId) {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT c.description, c.path, c.id FROM `s_articles_categories` ac INNER JOIN `s_categories` c ON ac.categoryID = c.id WHERE ac.`articleID` = :id',
            ['id' => $productId]
        );

        $categorieNames = '';
        $fieldIsFull = false;
        $patharr = [];
        $patharrInt = [];

        foreach ($rows as $i => $row) {
            if ($i === 0) {
                $patharr = explode('|', (string) $row['path']);
            }
            if (strlen($categorieNames) < self::CHAR_LIMIT_STOP) {
                $categorieNames = $categorieNames . $row['description'] . ' ';
            } else {
                $fieldIsFull = true;
                break;
            }
        }
        if ($patharr) {
            $patharr = array_filter($patharr);
            if (($key = array_search(2, $patharr)) !== false) {
                unset($patharr[$key]);
            }

            $patharrInt = array_map('intval', $patharr);
        }
        if ($patharrInt && !$fieldIsFull) {
            $parents = $this->connection->fetchFirstColumn(
                'SELECT c.description FROM `s_categories` c WHERE c.`id` IN (:ids)',
                ['ids' => array_values($patharrInt)],
                ['ids' => ArrayParameterType::INTEGER]
            );
            foreach ($parents as $description) {
                if (strlen($categorieNames) < self::CHAR_LIMIT_STOP) {
                    $categorieNames = $categorieNames . $description . ' ';
                } else {
                    break;
                }
            }
        }
        $categorieNames = trim($categorieNames);
        if (strlen($categorieNames) > self::CHAR_LIMIT_BREAK) {
            return '';
        }

        return $categorieNames;
    }

}
