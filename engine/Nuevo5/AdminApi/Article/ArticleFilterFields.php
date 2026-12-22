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

namespace Nuevo5\AdminApi\Article;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Controller\ArticleController;
use Nuevo5\AdminApi\Filter\ConditionGroup;
use Nuevo5\AdminApi\Filter\ConditionTree;
use Nuevo5\AdminApi\Filter\FilterField;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Models\Shop\Locale;

/**
 * Fields of the filter builder of the article overview (step C3c12, docs/BACKEND-ARCHITEKTUR.md), in place of the
 * query language of the Ext JS module (ARTICLE.ACTIVE ISTRUE …, Shopware\Components\MultiEdit\Resource\Product\Grammar).
 * A row is a variant, as in the list (C3c1). The expressions use the aliases of {@see self::variantQuery()}:
 * d = s_articles_details, a = s_articles, t = s_core_tax.
 *
 * Fields: article (name, manufacturer, active, highlight, tax, category with subcategories, added, configurator,
 * with image, with category), variant (number, text, active, main variant, stock, minimum stock, sale, delivery
 * time, release date, EAN, manufacturer number, weight, purchase price, free shipping), prices of a customer group
 * (price and pseudo price from quantity 1, as the customer group enters them: gross with tax input; own prices;
 * graduated prices) and the free text fields of s_articles_attributes shown in the backend ("attr.<column>").
 */
final class ArticleFilterFields
{
    public const ATTRIBUTE_TABLE = 's_articles_attributes';

    public const ATTRIBUTE_PREFIX = 'attr.';

    public const HAS_IMAGE = '(EXISTS (SELECT 1 FROM s_articles_img fimg WHERE fimg.articleID = a.id))';

    public const HAS_CATEGORY = '(EXISTS (SELECT 1 FROM s_articles_categories fac WHERE fac.articleID = a.id))';

    public const HAS_BLOCK_PRICES = '(EXISTS (SELECT 1 FROM s_articles_prices fbp WHERE fbp.articledetailsID = d.id AND fbp.`from` > 1))';

    /**
     * Length of the JSON of the query parameter "conditions" of GET /articles.
     */
    public const MAX_QUERY_LENGTH = 8000;

    /**
     * Price from quantity 1 of the customer group {parameter}, as the group enters it (gross with tax input).
     */
    private const PRICE_EXISTS = 'FROM s_articles_prices fp INNER JOIN s_core_customergroups fcg ON fcg.groupkey = fp.pricegroup WHERE fp.articledetailsID = d.id AND fp.`from` = 1 AND fp.pricegroup = {parameter}';

    private const GROSS = 'IF(fcg.taxinput = 1, (100 + COALESCE(t.tax, 0)) / 100, 1)';

    /**
     * @var array<string, ConditionTree>
     */
    private array $trees = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly AttributeForm $attributeForm,
    ) {
    }

    /**
     * The filter builder with all fields; $locale (of the backend user) only changes the labels of free text fields.
     */
    public function tree(mixed $locale = null): ConditionTree
    {
        $key = $locale instanceof Locale ? (string) $locale->getLocale() : '';

        return $this->trees[$key] ??= new ConditionTree($this->fields($locale));
    }

    /**
     * Free text fields of s_articles_attributes shown in the backend (descriptions of AttributeForm::describe(), labels
     * in the language of $locale); also the optional columns of the list (C3c13).
     *
     * @return list<array<string, mixed>>
     */
    public function attributeFields(mixed $locale = null): array
    {
        return $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $locale)['fields'];
    }

    /**
     * Base query of the filter: one row per variant with its article and tax rate.
     */
    public function variantQuery(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->from('s_articles_details', 'd')
            ->innerJoin('d', 's_articles', 'a', 'a.id = d.articleID')
            ->leftJoin('a', 's_core_tax', 't', 't.id = a.taxID');
    }

    /**
     * Checks a tree from a request body; errors become 422 with fields "<prefix>.…".
     */
    public function check(mixed $input, string $prefix = 'conditions'): ConditionGroup
    {
        $result = $this->tree()->parse($input, $prefix);
        if ($result['group'] === null) {
            throw ProblemException::invalidFields($result['errors'] !== [] ? $result['errors'] : [['field' => $prefix, 'code' => 'type']]);
        }

        return $result['group'];
    }

    /**
     * The query parameter "conditions" of GET /articles (JSON), or null without it.
     *
     * @param mixed $value the raw query parameter
     */
    public function fromQuery(mixed $value): ?ConditionGroup
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!\is_string($value) || \strlen($value) > self::MAX_QUERY_LENGTH) {
            throw ProblemException::badRequest(sprintf('"conditions" must be JSON of at most %d characters.', self::MAX_QUERY_LENGTH));
        }
        $data = json_decode($value, true);
        if (!\is_array($data)) {
            throw ProblemException::badRequest('"conditions" must be JSON: {"match": "all", "conditions": […]}.');
        }

        return $this->check($data);
    }

    /**
     * @return list<FilterField>
     */
    private function fields(mixed $locale): array
    {
        $customerGroups = array_map(
            static fn (array $row): array => ['value' => (string) $row['groupkey'], 'label' => (string) $row['description']],
            $this->connection->fetchAllAssociative('SELECT groupkey, description FROM s_core_customergroups ORDER BY id')
        );
        $text = FilterField::TYPE_TEXT;
        $integer = FilterField::TYPE_INTEGER;
        $number = FilterField::TYPE_NUMBER;
        $boolean = FilterField::TYPE_BOOLEAN;
        $date = FilterField::TYPE_DATE;
        $option = FilterField::TYPE_OPTION;

        $fields = [
            // Article (s_articles)
            new FilterField('name', $text, 'a.name', group: 'article'),
            new FilterField('active', $boolean, 'a.active', group: 'article'),
            new FilterField('highlight', $boolean, 'a.topseller', group: 'article'),
            new FilterField('supplier', $option, 'a.supplierID', group: 'article', optionSource: 'suppliers'),
            new FilterField('supplierName', $text, '(SELECT fs.name FROM s_articles_supplier fs WHERE fs.id = a.supplierID)', group: 'article'),
            new FilterField('tax', $option, 'a.taxID', group: 'article', optionSource: 'taxes'),
            // With subcategories, as the category tree of the Ext JS module (s_articles_categories_ro, kept by the core)
            new FilterField('category', $option, 'fcro.categoryID', 'FROM s_articles_categories_ro fcro WHERE fcro.articleID = a.id', 'article', optionSource: 'categories'),
            new FilterField('added', $date, 'a.datum', group: 'article'),
            new FilterField('configurator', $boolean, '(IFNULL(a.configurator_set_id, 0) > 0)', group: 'article'),
            new FilterField('hasImage', $boolean, self::HAS_IMAGE, group: 'article'),
            new FilterField('hasCategory', $boolean, self::HAS_CATEGORY, group: 'article'),
            // Variant (s_articles_details)
            new FilterField('number', $text, 'd.ordernumber', group: 'variant'),
            new FilterField('additionalText', $text, 'd.additionaltext', group: 'variant'),
            new FilterField('variantActive', $boolean, 'd.active', group: 'variant'),
            new FilterField('mainVariant', $boolean, '(d.kind = 1)', group: 'variant'),
            new FilterField('inStock', $integer, 'd.instock', group: 'variant'),
            new FilterField('stockMin', $integer, 'd.stockmin', group: 'variant'),
            new FilterField('belowStockMin', $boolean, '(' . ArticleController::BELOW_STOCK_MIN . ')', group: 'variant'),
            new FilterField('lastStock', $boolean, 'd.laststock', group: 'variant'),
            new FilterField('shippingTime', $text, 'd.shippingtime', group: 'variant'),
            new FilterField('releaseDate', $date, 'd.releasedate', group: 'variant'),
            new FilterField('ean', $text, 'd.ean', group: 'variant'),
            new FilterField('supplierNumber', $text, 'd.suppliernumber', group: 'variant'),
            new FilterField('weight', $number, 'd.weight', group: 'variant'),
            new FilterField('purchasePrice', $number, 'd.purchaseprice', group: 'variant'),
            new FilterField('shippingFree', $boolean, 'd.shippingfree', group: 'variant'),
            // Prices (s_articles_prices) of a customer group
            new FilterField('price', $number, 'ROUND(fp.price * ' . self::GROSS . ', 2)', self::PRICE_EXISTS, 'price', parameter: 'customerGroup', parameterOptions: $customerGroups, operators: ['eq', 'ne', 'lt', 'lte', 'gt', 'gte']),
            new FilterField('pseudoPrice', $number, 'ROUND(fp.pseudoprice * ' . self::GROSS . ', 2)', self::PRICE_EXISTS . ' AND fp.pseudoprice > 0', 'price', parameter: 'customerGroup', parameterOptions: $customerGroups, operators: ['eq', 'ne', 'lt', 'lte', 'gt', 'gte']),
            // "Artikel mit Händlerpreisen" of the Ext JS module: own prices of the customer groups
            new FilterField('priceGroup', $option, 'fpg.pricegroup', 'FROM s_articles_prices fpg WHERE fpg.articledetailsID = d.id', 'price', options: $customerGroups, optionType: FilterField::OPTION_KEY, operators: ['in', 'notIn']),
            new FilterField('hasBlockPrices', $boolean, self::HAS_BLOCK_PRICES, group: 'price'),
        ];

        foreach ($this->attributeForm->describe(self::ATTRIBUTE_TABLE, $locale)['fields'] as $attribute) {
            $field = self::attributeField($attribute);
            if ($field !== null) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * Filter field of a free text field (description of {@see AttributeForm::describe()}), or null for a type that
     * cannot be compared. The column name comes from the attribute configuration and is checked once more.
     *
     * @param array<string, mixed> $attribute
     */
    private static function attributeField(array $attribute): ?FilterField
    {
        $column = (string) ($attribute['name'] ?? '');
        if (preg_match('/^[a-z0-9_]{1,64}$/i', $column) !== 1) {
            return null;
        }
        $expression = 'fat.`' . $column . '`';
        $exists = 'FROM s_articles_attributes fat WHERE fat.articledetailsID = d.id';
        $label = \is_string($attribute['label'] ?? null) ? $attribute['label'] : $column;
        $name = self::ATTRIBUTE_PREFIX . $column;

        return match ($attribute['type'] ?? null) {
            ConfigFieldMapper::TYPE_TEXT, ConfigFieldMapper::TYPE_TEXTAREA, ConfigFieldMapper::TYPE_HTML => new FilterField($name, FilterField::TYPE_TEXT, $expression, $exists, 'attribute', $label),
            ConfigFieldMapper::TYPE_INTEGER => new FilterField($name, FilterField::TYPE_INTEGER, $expression, $exists, 'attribute', $label),
            ConfigFieldMapper::TYPE_FLOAT => new FilterField($name, FilterField::TYPE_NUMBER, $expression, $exists, 'attribute', $label),
            ConfigFieldMapper::TYPE_BOOLEAN => new FilterField($name, FilterField::TYPE_BOOLEAN, $expression, $exists, 'attribute', $label),
            ConfigFieldMapper::TYPE_DATE => new FilterField($name, FilterField::TYPE_DATE, $expression, $exists, 'attribute', $label),
            ConfigFieldMapper::TYPE_DATETIME => new FilterField($name, FilterField::TYPE_DATE, 'DATE(' . $expression . ')', $exists, 'attribute', $label),
            ConfigFieldMapper::TYPE_SELECT => new FilterField($name, FilterField::TYPE_OPTION, $expression, $exists, 'attribute', $label, self::attributeOptions($attribute['options'] ?? null), FilterField::OPTION_KEY),
            default => null,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function attributeOptions(mixed $options): array
    {
        $result = [];
        foreach (\is_array($options) ? $options : [] as $option) {
            if (\is_array($option) && isset($option['value']) && \is_scalar($option['value'])) {
                $result[] = ['value' => (string) $option['value'], 'label' => isset($option['label']) && \is_scalar($option['label']) ? (string) $option['label'] : (string) $option['value']];
            }
        }

        return $result;
    }
}
