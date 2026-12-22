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

namespace Nuevo5\AdminApi\ProductStream;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\CustomerGroupCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductSearchInterface;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\Core\ContextService;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Shop;

/**
 * Articles that match conditions, as a visitor of a shop would find them: with the prices of a customer group in a
 * currency, only articles below the category of the shop. As the preview of the Ext JS backend; nothing is saved.
 */
final class ProductConditionPreview
{
    /**
     * @param Closure(): ProductSearchInterface $search
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $search,
        private readonly ContextServiceInterface $contextService,
        private readonly ModelManager $models,
    ) {
    }

    /**
     * Shop, currency and customer group of a request; without a currency that of the shop, without a customer group the
     * standard group.
     */
    public function context(mixed $shopId, mixed $currencyId, mixed $customerGroupKey): ShopContextInterface
    {
        $shop = \is_int($shopId) && $shopId > 0 ? $this->models->getRepository(Shop::class)->getActiveById($shopId) : null;
        $errors = [];
        if (!$shop instanceof Shop) {
            $errors[] = ['field' => 'shopId', 'code' => $shopId === null ? 'required' : 'option'];
        }
        if ($currencyId !== null && (!\is_int($currencyId) || $this->connection->fetchOne('SELECT 1 FROM s_core_currencies WHERE id = ?', [$currencyId]) === false)) {
            $errors[] = ['field' => 'currencyId', 'code' => 'option'];
        }
        if ($customerGroupKey !== null && (!\is_string($customerGroupKey) || $this->connection->fetchOne('SELECT 1 FROM s_core_customergroups WHERE groupkey = ?', [$customerGroupKey]) === false)) {
            $errors[] = ['field' => 'customerGroupKey', 'code' => 'option'];
        }
        if ($errors !== [] || $shop === null) {
            throw ProblemException::invalidFields($errors);
        }

        return $this->contextService->createShopContext(
            (int) $shop->getId(),
            $currencyId ?? (int) $shop->getCurrency()->getId(),
            $customerGroupKey ?? ContextService::FALLBACK_CUSTOMER_GROUP
        );
    }

    /**
     * @param list<ConditionInterface> $conditions
     * @param list<SortingInterface>   $sortings
     *
     * @return array{items: list<array{id: int, number: string, name: string, stock: int, price: float|null}>, total: int, currency: string}
     */
    public function find(array $conditions, array $sortings, ShopContextInterface $context, int $page, int $limit): array
    {
        $criteria = new Criteria();
        foreach ($sortings as $sorting) {
            $criteria->addSorting($sorting);
        }
        foreach ($conditions as $condition) {
            $criteria->addCondition($condition);
        }
        $criteria->offset(($page - 1) * $limit);
        $criteria->limit($limit);
        $criteria->addBaseCondition(new CustomerGroupCondition([(int) $context->getCurrentCustomerGroup()->getId()]));
        $criteria->addBaseCondition(new CategoryCondition([(int) $context->getShop()->getCategory()->getId()]));
        $result = ($this->search)()->search($criteria, $context);

        $items = [];
        foreach ($result->getProducts() as $product) {
            $price = $product->getCheapestPrice()?->getCalculatedPrice();
            $items[] = [
                'id' => (int) $product->getId(),
                'number' => (string) $product->getNumber(),
                'name' => (string) $product->getName(),
                'stock' => (int) $product->getStock(),
                'price' => $price !== null ? (float) $price : null,
            ];
        }

        return ['items' => $items, 'total' => (int) $result->getTotalCount(), 'currency' => (string) $context->getCurrency()->getCurrency()];
    }
}
