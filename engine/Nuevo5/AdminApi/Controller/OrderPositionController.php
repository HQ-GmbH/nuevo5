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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Order\ShippingTaxStore;
use Nuevo5\Components\Voucher\VoucherType;
use Nuevo5\Math\Cents;
use Nuevo5\Math\Rounding;
use Shopware\Bundle\OrderBundle\Service\CalculationServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\Core\ShopContextFactoryInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Tax as TaxStruct;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Detail as ProductVariant;
use Shopware\Models\Article\Unit;
use Shopware\Models\Attribute\OrderDetail as OrderDetailAttribute;
use Shopware\Models\Country\State;
use Shopware\Models\Customer\Customer;
use Shopware\Models\Customer\Group;
use Shopware\Models\Order\Detail;
use Shopware\Models\Order\DetailStatus;
use Shopware\Models\Order\Order;
use Shopware\Models\Order\Shipping;
use Shopware\Models\Tax\Tax;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Positions of an order (step C3b5, docs/BACKEND-ARCHITEKTUR.md), as the tab "Positions" of the order window of the
 * Ext JS backend: list, add with product search, change, delete one or several, free text fields of
 * s_order_details_attributes.
 *
 * Saved through the Doctrine model of the position, so that the events of the core adjust the stock of the products
 * and recalculate the order totals as before; the totals are recalculated once more with the CalculationService
 * after saving, as the Ext JS backend did after deleting. Tax rate from the tax rule of the shop for the shipping
 * address, unit, pack unit and EAN from the product, in the language of the order.
 *
 * Privileges of the resource "order": "read" to read, "update" to search products and to change positions.
 */
final class OrderPositionController
{
    public const ATTRIBUTE_TABLE = 's_order_details_attributes';

    public const MAX_DELETE = 100;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const IDS = ['id' => '[1-9][0-9]{0,9}', 'positionId' => '[1-9][0-9]{0,9}'];

    private const FIELDS = ['articleNumber', 'articleName', 'quantity', 'price', 'taxId', 'statusId', 'attributes'];

    private const DEFAULT_CUSTOMER_GROUP = 'EK';

    private const MAX_QUANTITY = 1000000;

    private const MAX_PRICE = 1000000.0;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly CalculationServiceInterface $calculation,
        private readonly AttributeForm $attributeForm,
        private readonly ShopContextFactoryInterface $contextFactory,
        private readonly Shopware_Components_Translation $translation,
        private readonly ShippingTaxStore $shippingTaxes,
    ) {
    }

    /**
     * Positions of an order with the current stock of the variant, as in the list and on the order page.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/orders/{id}/positions', methods: ['GET'], name: 'orders.positions', acl: 'order:read', requirements: self::ID)]
    public function positions(Request $request, AdminApiContext $context): array
    {
        return ['items' => $this->items($this->order($request), $context)];
    }

    /**
     * Choices for the position form: position states, tax rates and the free text fields of the positions.
     *
     * @return array{statuses: list<array{id: int, name: string}>, taxes: list<array{id: int, name: string, rate: float}>, attributes: array{fields: list<array<string, mixed>>, unsupported: list<array{name: string, label: string, reason: string}>}}
     */
    #[AdminRoute(path: '/orders/position-options', methods: ['GET'], name: 'orders.position_options', acl: 'order:read')]
    public function options(Request $request, AdminApiContext $context): array
    {
        return [
            'statuses' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative('SELECT id, description FROM s_core_detail_states ORDER BY position, id')
            ),
            'taxes' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['description'], 'rate' => (float) $row['tax']],
                $this->connection->fetchAllAssociative('SELECT id, description, tax FROM s_core_tax ORDER BY tax, id')
            ),
            'attributes' => $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null),
        ];
    }

    /**
     * Product search for adding a position, as the search field of the Ext JS backend: number, name or manufacturer
     * contain the search term. Price for the customer group of the order and the quantity (gross if the group shows
     * gross prices), tax rate from the tax rule of the shop for the shipping address.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/orders/{id}/product-search', methods: ['GET'], name: 'orders.product_search', acl: 'order:update', requirements: self::ID, query: ['limit', 'quantity', 'search'])]
    public function productSearch(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $search = trim((string) $request->query->get('search', ''));
        if (mb_strlen($search) < 2 || mb_strlen($search) > 100) {
            throw ProblemException::badRequest('"search" needs 2 to 100 characters.');
        }
        $quantity = filter_var($request->query->get('quantity', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_QUANTITY]]);
        $limit = filter_var($request->query->get('limit', '20'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
        if ($quantity === false || $limit === false) {
            throw ProblemException::badRequest('"quantity" must be 1 to 1000000, "limit" 1 to 50.');
        }

        $order = $this->models->find(Order::class, $id);
        if (!$order instanceof Order) {
            throw ProblemException::notFound('Unknown order.');
        }
        $group = $this->customerGroup($order);
        $shopContext = $this->shopContext($order, $group?->getKey() ?? self::DEFAULT_CUSTOMER_GROUP);
        $grossPrices = $group === null || $group->getTax();
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $rows = $this->connection->fetchAllAssociative(
            'SELECT d.id, d.ordernumber, d.additionaltext, d.instock, a.id AS article_id, a.name, a.active, a.taxID,
                    s.name AS supplier_name, COALESCE(gp.price, dp.price) AS price
             FROM s_articles_details d
             INNER JOIN s_articles a ON a.id = d.articleID
             LEFT JOIN s_articles_supplier s ON s.id = a.supplierID
             LEFT JOIN s_articles_prices dp ON dp.articledetailsID = d.id AND dp.pricegroup = :defaultGroup
                 AND :quantity >= dp.`from` AND (dp.`to` = :upTo OR :quantity <= dp.`to`)
             LEFT JOIN s_articles_prices gp ON gp.articledetailsID = d.id AND gp.pricegroup = :group
                 AND :quantity >= gp.`from` AND (gp.`to` = :upTo OR :quantity <= gp.`to`)
             WHERE d.ordernumber LIKE :like OR a.name LIKE :like OR s.name LIKE :like
             ORDER BY d.ordernumber = :search DESC, a.name, d.ordernumber, d.id
             LIMIT ' . $limit,
            [
                'defaultGroup' => self::DEFAULT_CUSTOMER_GROUP,
                'group' => $group?->getKey() ?? self::DEFAULT_CUSTOMER_GROUP,
                'quantity' => $quantity,
                // the prices table marks "no upper limit" with this word
                'upTo' => 'beliebig',
                'like' => $like,
                'search' => $search,
            ]
        );
        $options = $this->variantOptions(array_map(static fn (array $row): int => (int) $row['id'], $rows));

        $items = [];
        foreach ($rows as $row) {
            $taxId = (int) $row['taxID'];
            $rule = $shopContext->getTaxRule($taxId);
            $taxRate = $rule instanceof TaxStruct ? (float) $rule->getTax() : (float) $this->connection->fetchOne('SELECT tax FROM s_core_tax WHERE id = ?', [$taxId]);
            $price = $row['price'] !== null ? (float) $row['price'] : null;
            $additional = trim((string) $row['additionaltext']) !== '' ? trim((string) $row['additionaltext']) : implode(' / ', $options[(int) $row['id']] ?? []);
            $items[] = [
                'variantId' => (int) $row['id'],
                'articleId' => (int) $row['article_id'],
                'number' => (string) $row['ordernumber'],
                'name' => trim((string) $row['name'] . ' ' . $additional),
                'supplier' => $row['supplier_name'] !== null ? (string) $row['supplier_name'] : null,
                'active' => (int) $row['active'] === 1,
                'inStock' => (int) $row['instock'],
                'taxId' => $taxId,
                'taxRate' => $taxRate,
                'price' => $price === null ? null : Rounding::round($grossPrices ? $price / 100 * (100 + $taxRate) : $price, 2),
            ];
        }

        return ['items' => $items];
    }

    /**
     * Adds a position. "changed" as in PUT /orders/{id}.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/{id}/positions', methods: ['POST'], name: 'orders.positions.create', acl: 'order:update', requirements: self::ID)]
    public function create(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $body = $this->body($request, $id);
        $checked = $this->check($body, true, null, $context);
        $order = $this->loadOrder($id);

        $position = new Detail();
        $position->setAttribute(new OrderDetailAttribute());
        $position->setOrder($order);
        $position->setNumber((string) $order->getNumber());
        $position->setMode(0);
        $position->setShipped(0);
        $position->setShippedGroup(0);
        $position->setEsdArticle(0);
        $position->setConfig('');
        $position->setStatus($this->reference(DetailStatus::class, $checked['values']['statusId'] ?? 0));
        $this->apply($position, $order, $checked['values']);
        // the totals are calculated from the positions of the order
        $order->getDetails()->add($position);
        $this->models->persist($position);

        $positionId = $this->save($order, static fn (): int => (int) $position->getId(), $checked['attributes']);

        return $this->answer($id, $context) + ['id' => $positionId];
    }

    /**
     * Changes a position of the order; only the fields sent.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/{id}/positions/{positionId}', methods: ['PUT'], name: 'orders.positions.update', acl: 'order:update', requirements: self::IDS)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $positionId = (int) $request->attributes->get('positionId');
        $body = $this->body($request, $id);
        $checked = $this->check($body, false, $positionId, $context);
        $order = $this->loadOrder($id);
        $position = $this->models->find(Detail::class, $positionId);
        // only positions of this order
        if (!$position instanceof Detail || $position->getOrder()?->getId() !== $id) {
            throw ProblemException::notFound('Unknown position.');
        }
        if (isset($checked['values']['statusId'])) {
            $position->setStatus($this->reference(DetailStatus::class, $checked['values']['statusId']));
        }
        $calculated = static fn (): array => [$position->getArticleNumber(), $position->getQuantity(), $position->getPrice(), $position->getTaxRate()];
        $before = $calculated();
        $this->apply($position, $order, $checked['values']);

        $this->save($order, static fn (): int => $positionId, $checked['attributes'], $before !== $calculated());

        return $this->answer($id, $context);
    }

    /**
     * Deletes one or several positions of the order ("ids", at most 100). The stock of the products is booked back
     * by the events of the core, as in the Ext JS backend.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/{id}/positions/delete', methods: ['POST'], name: 'orders.positions.delete', acl: 'order:update', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $body = $this->body($request, $id);
        $ids = $body['ids'] ?? null;
        unset($body['ids']);
        if ($body !== []) {
            throw ProblemException::invalidFields(array_map(static fn (string|int $name): array => ['field' => (string) $name, 'code' => 'unknown'], array_keys($body)));
        }
        if (!\is_array($ids) || $ids === [] || \count($ids) > self::MAX_DELETE || !array_is_list($ids) || array_filter($ids, static fn (mixed $value): bool => !\is_int($value) || $value < 1) !== []) {
            throw ProblemException::invalidFields([['field' => 'ids', 'code' => 'type']]);
        }
        $ids = array_values(array_unique($ids));
        $found = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM s_order_details WHERE orderID = ? AND id IN (?)',
            [$id, $ids],
            [ParameterType::INTEGER, ArrayParameterType::INTEGER]
        ));
        // only positions of this order
        if (\count($found) !== \count($ids)) {
            throw ProblemException::invalidFields([['field' => 'ids', 'code' => 'option']]);
        }

        $order = $this->loadOrder($id);
        foreach ($order->getDetails()->toArray() as $position) {
            if (\in_array((int) $position->getId(), $ids, true)) {
                $order->getDetails()->removeElement($position);
                $this->models->remove($position);
            }
        }
        $this->save($order, static fn (): int => 0, []);

        return $this->answer($id, $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request, int $id): array
    {
        $body = JsonBody::decode($request);
        if (!\array_key_exists('changed', $body) || ($body['changed'] !== null && !\is_string($body['changed']))) {
            throw ProblemException::badRequest('"changed" is required: the value of the last read, or null.');
        }
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $stored = self::dateTime($this->connection->fetchOne('SELECT changed FROM s_order WHERE id = ?', [$id]));
        if (!$force && $stored !== null && $stored !== $body['changed']) {
            throw new ProblemException(409, 'Conflict', 'The order was changed in the meantime.', 'about:blank', [], null, ['code' => 'changed', 'changed' => $stored]);
        }
        unset($body['changed'], $body['force']);

        return $body;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{values: array<string, mixed>, attributes: array<string, mixed>}
     */
    private function check(array $body, bool $create, ?int $positionId, AdminApiContext $context): array
    {
        $errors = [];
        $values = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, self::FIELDS, true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        foreach (['articleNumber', 'articleName'] as $name) {
            if (!\array_key_exists($name, $body)) {
                if ($create) {
                    $errors[] = ['field' => $name, 'code' => 'required'];
                }
                continue;
            }
            $value = $body[$name];
            if (!\is_string($value)) {
                $errors[] = ['field' => $name, 'code' => 'type'];
            } elseif (trim($value) === '') {
                $errors[] = ['field' => $name, 'code' => 'required'];
            } elseif (mb_strlen(trim($value)) > 255) {
                $errors[] = ['field' => $name, 'code' => 'length'];
            } else {
                $values[$name] = trim($value);
            }
        }
        if (\array_key_exists('quantity', $body)) {
            $value = $body['quantity'];
            if (!\is_int($value)) {
                $errors[] = ['field' => 'quantity', 'code' => 'type'];
            } elseif ($value < 0 || $value > self::MAX_QUANTITY) {
                $errors[] = ['field' => 'quantity', 'code' => 'range'];
            } else {
                $values['quantity'] = $value;
            }
        } elseif ($create) {
            $errors[] = ['field' => 'quantity', 'code' => 'required'];
        }
        if (\array_key_exists('price', $body)) {
            $value = $body['price'];
            if ((!\is_int($value) && !\is_float($value)) || !is_finite((float) $value)) {
                $errors[] = ['field' => 'price', 'code' => 'type'];
            } elseif (abs((float) $value) > self::MAX_PRICE) {
                $errors[] = ['field' => 'price', 'code' => 'range'];
            } else {
                $values['price'] = round((float) $value, 2);
            }
        } elseif ($create) {
            $errors[] = ['field' => 'price', 'code' => 'required'];
        }
        foreach (['taxId' => 's_core_tax', 'statusId' => 's_core_detail_states'] as $name => $table) {
            if (!\array_key_exists($name, $body)) {
                if ($create && $name === 'taxId') {
                    $errors[] = ['field' => $name, 'code' => 'required'];
                }
                continue;
            }
            $value = $body[$name];
            // $table is one of the constants above, never input
            if (!\is_int($value) || $this->connection->fetchOne('SELECT 1 FROM ' . $table . ' WHERE id = ?', [$value]) === false) {
                $errors[] = ['field' => $name, 'code' => 'option'];
            } else {
                $values[$name] = $value;
            }
        }
        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, null)['fields'];
            $result = $this->attributeForm->validate($fields, $body['attributes'], table: self::ATTRIBUTE_TABLE, foreignKey: $positionId, context: $context);
            $attributes = $result['values'];
            array_push($errors, ...$result['errors']);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['values' => $values, 'attributes' => $attributes];
    }

    /**
     * Sets the checked values on the position: the product of a new number (stock, unit, pack unit, EAN) and the
     * tax rate of the tax rule, as the Ext JS backend does.
     *
     * @param array<string, mixed> $values
     */
    private function apply(Detail $position, Order $order, array $values): void
    {
        if (isset($values['articleName'])) {
            $position->setArticleName($values['articleName']);
        }
        if (isset($values['quantity'])) {
            $position->setQuantity($values['quantity']);
        }
        // the answer shows stored prices rounded: the same price sent again is no change
        if (isset($values['price']) && ($position->getId() === null || !Cents::same($position->getPrice(), $values['price']))) {
            $position->setPrice($values['price']);
        }
        // the rate stays as it was when the customer bought, unless another tax or product is chosen
        $sameProduct = !isset($values['articleNumber']) || $values['articleNumber'] === $position->getArticleNumber();
        $sameTax = $sameProduct && $position->getTaxRate() !== null && isset($values['taxId']) && $position->getTax()?->getId() === $values['taxId'];
        if (isset($values['taxId']) && !$sameTax) {
            $tax = $this->reference(Tax::class, $values['taxId']);
            $position->setTax($tax);
            $rule = $this->shopContext($order, $this->customerGroup($order)?->getKey() ?? self::DEFAULT_CUSTOMER_GROUP)->getTaxRule($values['taxId']);
            $position->setTaxRate($rule instanceof TaxStruct ? (float) $rule->getTax() : (float) $tax->getTax());
        }
        if (isset($values['articleNumber']) && $values['articleNumber'] !== $position->getArticleNumber()) {
            $position->setArticleNumber($values['articleNumber']);
            $variant = $this->models->getRepository(ProductVariant::class)->findOneBy(['number' => $values['articleNumber']]);
            if ($variant instanceof ProductVariant) {
                $position->setArticleId($variant->getArticle()->getId());
                $position->setArticleDetail($variant);
                $this->productData($position, $variant, $order);
            } else {
                // a free position without product, e.g. a fee
                $position->setArticleId(0);
                $position->setArticleDetail(null);
                $position->setEan(null);
                $position->setUnit(null);
                $position->setPackUnit(null);
            }
        }
    }

    /**
     * EAN, unit and pack unit of the product, translated into the language of the order (as the Ext JS backend).
     */
    private function productData(Detail $position, ProductVariant $variant, Order $order): void
    {
        $main = $variant->getArticle()->getMainDetail();
        $ean = $variant->getEan();
        if (!\is_string($ean) && $main instanceof ProductVariant) {
            $ean = $main->getEan();
        }
        $unit = $variant->getUnit();
        if (!$unit instanceof Unit && $main instanceof ProductVariant) {
            $unit = $main->getUnit();
        }
        $packUnit = $variant->getPackUnit();
        if (!\is_string($packUnit) && $main instanceof ProductVariant) {
            $packUnit = $main->getPackUnit();
        }
        $unitName = $unit instanceof Unit ? $unit->getName() : null;

        $language = $order->getLanguageSubShop();
        if (!$language->getDefault()) {
            $languageId = (int) $language->getId();
            if ($unit instanceof Unit) {
                $translated = $this->translation->read($languageId, 'config_units');
                if (!empty($translated[$unit->getId()]['description'])) {
                    $unitName = (string) $translated[$unit->getId()]['description'];
                }
            }
            $product = [];
            if ($main instanceof ProductVariant && $variant->getId() !== $main->getId()) {
                $product = $this->translation->read($languageId, 'variant', (int) $variant->getId());
            }
            if (empty($product['packUnit'])) {
                $product = $this->translation->read($languageId, 'article', (int) $variant->getArticle()->getId());
            }
            if (!empty($product['packUnit'])) {
                $packUnit = (string) $product['packUnit'];
            }
        }
        $position->setEan(\is_string($ean) ? $ean : null);
        $position->setUnit($unitName);
        $position->setPackUnit(\is_string($packUnit) ? $packUnit : null);
    }

    /**
     * Saves the changes: the events of the core adjust the stock and recalculate the totals while saving; the totals
     * are recalculated once more afterwards with the complete list of positions. Free text fields of the position in
     * the same transaction.
     *
     * @param callable(): int      $positionId  id of the position, known after the first flush
     * @param array<string, mixed> $attributes
     * @param bool                 $recalculate false if neither amount, quantity, tax rate nor product has changed: the
     *                                          stored totals stay
     */
    private function save(Order $order, callable $positionId, array $attributes, bool $recalculate = true): int
    {
        $this->connection->beginTransaction();
        try {
            $this->models->flush();
            if ($recalculate) {
                $this->calculation->recalculateOrderTotals($order);
                $this->models->flush();
            }
            $id = $positionId();
            if ($attributes !== [] && $id > 0) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $attributes);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        } finally {
            $this->models->clear();
        }

        return $id;
    }

    /**
     * New state after a change: positions, totals and "changed" of the order.
     *
     * @return array<string, mixed>
     */
    private function answer(int $id, AdminApiContext $context): array
    {
        $order = $this->connection->fetchAssociative(
            'SELECT changed, invoice_amount, invoice_amount_net, invoice_shipping, invoice_shipping_net, invoice_shipping_tax_rate, taxfree, is_proportional_calculation
             FROM s_order WHERE id = ?',
            [$id]
        );
        if ($order === false) {
            throw ProblemException::notFound('Unknown order.');
        }

        return [
            'items' => $this->items($id, $context),
            'order' => [
                'changed' => self::dateTime($order['changed']),
                'invoiceAmount' => round((float) $order['invoice_amount'], 2),
                'invoiceAmountNet' => round((float) $order['invoice_amount_net'], 2),
                'invoiceShipping' => round((float) $order['invoice_shipping'], 2),
                'invoiceShippingNet' => round((float) $order['invoice_shipping_net'], 2),
                'invoiceShippingTaxRate' => $order['invoice_shipping_tax_rate'] !== null ? (float) $order['invoice_shipping_tax_rate'] : null,
                'proportionalTaxCalculation' => (int) $order['is_proportional_calculation'] === 1,
                'shippingTaxes' => $this->shippingTaxes->load($id, $order)?->lines() ?? [],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(int $id, AdminApiContext $context): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT od.id, od.articleID, od.articleDetailID, od.articleordernumber, od.name, od.quantity, od.price,
                    od.tax_rate, od.taxID, od.modus, od.voucher_type, od.status, st.description AS status_name, ad.instock
             FROM s_order_details od
             LEFT JOIN s_core_detail_states st ON st.id = od.status
             LEFT JOIN s_articles_details ad ON ad.id = od.articleDetailID
             WHERE od.orderID = ?
             ORDER BY od.id',
            [$id]
        );
        $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
        $items = [];
        foreach ($rows as $row) {
            $price = round((float) $row['price'], 2);
            $quantity = (int) $row['quantity'];
            $items[] = [
                'id' => (int) $row['id'],
                'articleId' => (int) $row['articleID'] > 0 ? (int) $row['articleID'] : null,
                'variantId' => $row['articleDetailID'] !== null && (int) $row['articleDetailID'] > 0 ? (int) $row['articleDetailID'] : null,
                'number' => (string) $row['articleordernumber'],
                'name' => (string) $row['name'],
                'quantity' => $quantity,
                'price' => $price,
                'total' => round($price * $quantity, 2),
                'taxId' => (int) $row['taxID'] > 0 ? (int) $row['taxID'] : null,
                'taxRate' => (float) $row['tax_rate'],
                // 0 product, 1 premium, 2 gift voucher or discount code, 3 customer group discount, 4 payment surcharge or discount, …
                'mode' => (int) $row['modus'],
                // as stored with the order; null without a type, also with one this version does not know
                'voucherType' => VoucherType::ofStored($row['voucher_type'])?->value,
                'status' => ['id' => (int) $row['status'], 'name' => (string) ($row['status_name'] ?? $row['status'])],
                'inStock' => $row['instock'] !== null ? (int) $row['instock'] : null,
                'attributes' => $fields !== [] ? $this->attributeForm->values(self::ATTRIBUTE_TABLE, (int) $row['id'], $fields) : [],
            ];
        }

        return $items;
    }

    /**
     * Names of the configurator options of variants without additional text, as the product search of the Ext JS
     * backend shows them.
     *
     * @param list<int> $ids
     *
     * @return array<int, list<string>>
     */
    private function variantOptions(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $options = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.article_id, o.name
             FROM s_article_configurator_option_relations r
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
             WHERE r.article_id IN (?)
             ORDER BY g.position, g.id, o.position, o.id',
            [$ids],
            [ArrayParameterType::INTEGER]
        );
        foreach ($rows as $row) {
            $options[(int) $row['article_id']][] = (string) $row['name'];
        }

        return $options;
    }

    /**
     * Customer group of the customer of the order, as the Ext JS backend takes it ("EK" without customer).
     */
    private function customerGroup(Order $order): ?Group
    {
        $customer = $order->getCustomer();
        $key = $customer instanceof Customer ? $customer->getGroupKey() : self::DEFAULT_CUSTOMER_GROUP;

        return $this->models->getRepository(Group::class)->findOneBy(['key' => $key]);
    }

    /**
     * Shop context of the order for tax rules: shop, currency, customer group and the shipping address.
     */
    private function shopContext(Order $order, string $customerGroupKey): ShopContextInterface
    {
        $areaId = null;
        $countryId = null;
        $stateId = null;
        $shipping = $order->getShipping();
        if ($shipping instanceof Shipping) {
            $countryId = $shipping->getCountry()->getId();
            $areaId = $shipping->getCountry()->getArea()?->getId();
            $state = $shipping->getState();
            $stateId = $state instanceof State ? $state->getId() : null;
        }
        $currencyId = $this->connection->fetchOne('SELECT id FROM s_core_currencies WHERE currency = ?', [$order->getCurrency()]);
        $shop = $order->getShop();

        return $this->contextFactory->create(
            $shop->getBaseUrl() ?? '',
            $shop->getId(),
            $currencyId !== false ? (int) $currencyId : null,
            $customerGroupKey,
            $areaId,
            $countryId,
            $stateId
        );
    }

    private function loadOrder(int $id): Order
    {
        $order = $this->models->find(Order::class, $id);
        if (!$order instanceof Order) {
            throw ProblemException::notFound('Unknown order.');
        }

        return $order;
    }

    /**
     * Reference to a record whose id was checked before.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function reference(string $class, int $id): object
    {
        $entity = $this->models->getReference($class, $id);
        if ($entity === null) {
            throw ProblemException::notFound('Unknown record.');
        }

        return $entity;
    }

    /**
     * Id of an order of the list (with number, not cancelled), else 404, as in {@see OrderController}.
     */
    private function order(Request $request): int
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ? AND ordernumber IS NOT NULL AND status <> -1', [$id]) === false) {
            throw ProblemException::notFound('Unknown order.');
        }

        return $id;
    }

    private static function dateTime(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        return substr($value, 0, 19);
    }
}
