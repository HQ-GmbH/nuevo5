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

namespace HQGmbHEnterpriseSearch\BundlePre56\ESIndexingBundle;

use Doctrine\DBAL\Connection;
use Shopware\Bundle\ESIndexingBundle\Product\ProductProviderInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;

/**
 * Description of ProductProvider
 *
 * @author lukas
 */
class ProductProvider implements ProductProviderInterface {

    /**
     *
     * @var ProductProviderInterface
     */
    private $coreProductProvider;

    /**
     *
     * @var Connection
     */
    private $connection;

    function __construct(ProductProviderInterface $coreProductProvider, Connection $connection) {
        $this->coreProductProvider = $coreProductProvider;
        $this->connection = $connection;
    }

    public function get(Shop $shop, $numbers) {

        $productProvider = $this->coreProductProvider->get($shop, $numbers);

        foreach ($productProvider as $number => $product) {
//			$number = $product->getNumber();
            $id = $product->getId();
            $product->hq_es_categories = $this->getCategories($id);
        }
        return $productProvider;
    }

    private function getCategories($productId) {
        $sql = "SELECT c.description, c.path, c.id FROM `s_articles_categories` ac INNER JOIN `s_categories` c ON ac.categoryID=c.id WHERE ac.`articleID` = :id";
        $db = $this->connection;
        $stmt = $db->prepare($sql);
        $stmt->bindValue('id', $productId);
        $stmt->execute();

        $categorieNames = "";
        $i = 0;
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            if ($i == 0) {
                $patharr = explode('|', $row['path']);
            }
            $categorieNames = $categorieNames . $row['description'] . " ";
            $i++;
        }
        $patharr = array_filter($patharr);
        if (($key = array_search(2, $patharr)) !== false) {
            unset($patharr[$key]);
        }

        $patharrInt = array_map('intval', $patharr);
        if ($patharrInt) {
            $sql = "SELECT c.description FROM `s_categories` c WHERE c.`id` IN (?)";
            $stmt = $db->executeQuery($sql,
                    array($patharrInt),
                    array(\Doctrine\DBAL\ArrayParameterType::INTEGER)
            );

            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $categorieNames = $categorieNames . $row['description'] . " ";
            }
        }

        $categorieNames = trim($categorieNames);
        return $categorieNames;
    }

}
