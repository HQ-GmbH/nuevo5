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

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Article\ArticleFilterFields;
use Nuevo5\AdminApi\Article\MassEditOperations;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Legacy\EmbeddedModuleResolver;
use Nuevo5\AdminApi\Listing\ExtraColumns;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Variant as VariantResource;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Articles (step C3c1, docs/BACKEND-ARCHITEKTUR.md): list of the article overview of the Ext JS backend
 * (Shopware_Controllers_Backend_ArticleList, multi edit resource "product"), and deleting.
 *
 * As there, a row is a variant (s_articles_details); "only main variants" is a filter (mainVariant). Price and
 * pseudo price are the gross prices of the customer group "EK" from quantity 1, as in DqlHelper::getProductsForListing.
 * The query language and the saved filters of the Ext JS module are replaced by the fixed filters of the list schema
 * and, since C3c12, by the filter builder (query parameter "conditions", {@see ArticleFilterFields}). Since C3c13 the
 * free text fields of s_articles_attributes are optional columns ("attr.<column>", query parameter "attributes"),
 * sortable and, where the type allows, filterable; editing a row is {@see ArticleRowController}.
 *
 * Privileges as in the Ext JS backend: the list is the module "articlelist" (menu entry "Übersicht", privilege
 * "read"); deleting needs "article" / "delete", which the Ext JS list asks for before it shows the delete buttons
 * (the server action there checked no privilege). Deleting goes through the REST resources: a main variant deletes
 * the whole article (Article resource, as ArticleList::deleteProductAction), any other variant only itself
 * (Variant resource, the same Doctrine removal as there).
 */
final class ArticleController
{
    public const MAX_DELETE = 100;

    /**
     * Rule of the stock mail (plugin CronStock) and of the start page (LowStockTask).
     */
    public const BELOW_STOCK_MIN = 'd.stockmin > d.instock';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Gross price of the customer group "EK" from quantity 1, as the Ext JS list (Price_price, Price_pseudoPrice).
     */
    private const PRICE = 'ROUND(p.price * (100 + t.tax) / 100, 2)';
    private const PSEUDO_PRICE = 'ROUND(p.pseudoprice * (100 + t.tax) / 100, 2)';

    /**
     * Any image of the article (token HASIMAGE / HASNOIMAGE of the Ext JS module), any category assignment
     * ("Ohne Kategorie": CATEGORY.ID ISNULL), any block price (HASBLOCKPRICE: price.from > 1).
     */
    private const HAS_IMAGE = '(EXISTS (SELECT 1 FROM s_articles_img img WHERE img.articleID = a.id))';
    private const HAS_CATEGORY = '(EXISTS (SELECT 1 FROM s_articles_categories ac WHERE ac.articleID = a.id))';

    private const HAS_BLOCK_PRICES = '(EXISTS (SELECT 1 FROM s_articles_prices bp WHERE bp.articledetailsID = d.id AND bp.`from` > 1))';

    /**
     * Free text fields a list request may ask for (query parameter "attributes").
     */
    private const MAX_ATTRIBUTE_COLUMNS = 30;

    /**
     * Types of free text fields that can be columns of the list: type of the list schema, filterable, operators.
     */
    private const ATTRIBUTE_TYPES = [
        ConfigFieldMapper::TYPE_TEXT => [ListColumn::TYPE_STRING, true, ['eq', 'contains']],
        ConfigFieldMapper::TYPE_TEXTAREA => [ListColumn::TYPE_STRING, true, ['contains']],
        ConfigFieldMapper::TYPE_HTML => [ListColumn::TYPE_STRING, true, ['contains']],
        ConfigFieldMapper::TYPE_SELECT => [ListColumn::TYPE_STRING, true, ['eq', 'in']],
        ConfigFieldMapper::TYPE_INTEGER => [ListColumn::TYPE_INTEGER, true, null],
        ConfigFieldMapper::TYPE_FLOAT => [ListColumn::TYPE_STRING, false, null],
        ConfigFieldMapper::TYPE_BOOLEAN => [ListColumn::TYPE_BOOLEAN, true, null],
        ConfigFieldMapper::TYPE_DATE => [ListColumn::TYPE_DATETIME, true, null],
        ConfigFieldMapper::TYPE_DATETIME => [ListColumn::TYPE_DATETIME, true, null],
    ];

    /**
     * @param Closure(): ArticleResource $articles
     * @param Closure(): VariantResource $variants
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $articles,
        private readonly Closure $variants,
        private readonly ExtraColumns $extraColumns,
        private readonly ?ArticleFilterFields $filterFields = null,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $attributeFields free text fields (AttributeForm::describe()) as further columns
     */
    public static function definition(array $attributeFields = []): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'd.id', ListColumn::TYPE_INTEGER),
            new ListColumn('articleId', 'a.id', ListColumn::TYPE_INTEGER),
            new ListColumn('number', 'd.ordernumber', searchable: true, unique: true),
            new ListColumn('name', 'a.name', searchable: true),
            new ListColumn('additionalText', 'd.additionaltext', sortable: false),
            new ListColumn('supplierId', 'a.supplierID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('supplier', 's.name', searchable: true),
            new ListColumn('active', 'a.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('variantActive', 'd.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('mainVariant', '(d.kind = 1)', ListColumn::TYPE_BOOLEAN, sortable: false),
            new ListColumn('price', self::PRICE, filterable: false),
            new ListColumn('pseudoPrice', self::PSEUDO_PRICE, filterable: false),
            new ListColumn('taxId', 'a.taxID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('tax', 't.tax', filterable: false),
            new ListColumn('inStock', 'd.instock', ListColumn::TYPE_INTEGER),
            new ListColumn('stockMin', 'd.stockmin', ListColumn::TYPE_INTEGER),
            new ListColumn('belowStockMin', '(' . self::BELOW_STOCK_MIN . ')', ListColumn::TYPE_BOOLEAN, sortable: false),
            new ListColumn('lastStock', 'd.laststock', ListColumn::TYPE_BOOLEAN),
            new ListColumn('highlight', 'a.topseller', ListColumn::TYPE_BOOLEAN),
            new ListColumn('ean', 'd.ean', operators: ['eq', 'contains']),
            new ListColumn('supplierNumber', 'd.suppliernumber', operators: ['eq', 'contains']),
            new ListColumn('added', 'a.datum', ListColumn::TYPE_DATETIME),
            new ListColumn('changed', 'a.changetime', ListColumn::TYPE_DATETIME),
            new ListColumn('releaseDate', 'd.releasedate', ListColumn::TYPE_DATETIME),
            new ListColumn('configurator', '(IFNULL(a.configurator_set_id, 0) > 0)', ListColumn::TYPE_BOOLEAN, sortable: false),
            new ListColumn('hasImage', self::HAS_IMAGE, ListColumn::TYPE_BOOLEAN, sortable: false),
            new ListColumn('hasCategory', self::HAS_CATEGORY, ListColumn::TYPE_BOOLEAN, sortable: false),
            new ListColumn('hasBlockPrices', self::HAS_BLOCK_PRICES, ListColumn::TYPE_BOOLEAN, sortable: false),
            // Category with its subcategories, as the category tree of the Ext JS module (CATEGORY.PATH / CATEGORY.ID)
            new ListColumn('categoryId', 'cro.categoryID', ListColumn::TYPE_INTEGER, sortable: false, exists: 'FROM s_articles_categories_ro cro WHERE cro.articleID = a.id', operators: ['eq', 'in']),
            // Prices of a customer group ("Artikel mit Händlerpreisen": PRICE.CUSTOMERGROUPKEY IN (…))
            new ListColumn('priceGroup', 'pg.pricegroup', sortable: false, exists: 'FROM s_articles_prices pg WHERE pg.articledetailsID = d.id', operators: ['eq', 'in']),
            ...array_values(array_map(static fn (array $field): ListColumn => self::attributeColumn($field), self::attributeColumns($attributeFields))),
        ], 'number', 'd.id');
    }

    /**
     * Free text fields that can be columns of the list (C3c13), by name ("attr.<column>"), with a checked column name.
     *
     * @param list<array<string, mixed>> $attributeFields
     *
     * @return array<string, array<string, mixed>>
     */
    public static function attributeColumns(array $attributeFields): array
    {
        $columns = [];
        foreach ($attributeFields as $field) {
            $column = (string) ($field['name'] ?? '');
            if (preg_match('/^[a-z0-9_]{1,64}$/i', $column) === 1 && isset(self::ATTRIBUTE_TYPES[(string) ($field['type'] ?? '')])) {
                $columns[ArticleFilterFields::ATTRIBUTE_PREFIX . $column] = $field;
            }
        }

        return $columns;
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int, extensionColumns: list<array{key: string, label: string, type: string, plugin: string, visible: bool}>}
     */
    #[AdminRoute(path: '/articles/schema', methods: ['GET'], name: 'articles.schema', acl: 'articlelist:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition($this->attributeFields())->describe() + ['extensionColumns' => $this->extraColumns->describe('articles', $context)];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null, missingColumns?: list<string>, extensionErrors?: list<string>}}
     */
    #[AdminRoute(path: '/articles', methods: ['GET'], name: 'articles.list', acl: 'articlelist:read', query: ['after', 'attributes', 'conditions', 'filter', 'limit', 'page', 'q', 'sort', 'with'])]
    #[ListExport('artikel', personalData: false, acl: 'articlelist:export')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return $this->extraColumns->add('articles', $this->rows($request), $request, $context);
    }

    /**
     * One row of the list with all free text fields that can be columns, as after saving it (C3c13); null if the
     * variant does not exist.
     *
     * @return array<string, mixed>|null
     */
    public function row(int $variantId): ?array
    {
        $attributes = implode(',', array_keys(self::attributeColumns($this->attributeFields())));
        $request = new Request(['filter' => ['id' => (string) $variantId]] + ($attributes !== '' ? ['attributes' => $attributes] : []));

        return $this->rows($request)['data'][0] ?? null;
    }

    /**
     * Choices for the filters of the list: manufacturers, tax rates and customer groups (for prices).
     *
     * Since C3c13 also the free text fields that can be columns of the list ("editable": also in the row editing) and
     * whether the user may edit rows (articlelist / editSingleArticle and article / save). "canMassEdit": whether the
     * user may run a mass edit (articlelist / doMultiEdit and article / save, as POST /articles/mass-edit/runs); "canManageRuns": whether the
     * user may restore and delete runs (articlelist / doBackup).
     *
     * @return array{suppliers: list<array{id: int, name: string}>, taxes: list<array{id: int, name: string, rate: float}>, customerGroups: list<array{key: string, name: string}>, editModuleId: int|null, attributeColumns: list<array<string, mixed>>, canEditRows: bool, canMassEdit: bool, canManageRuns: bool}
     */
    #[AdminRoute(path: '/articles/filter-options', methods: ['GET'], name: 'articles.filter_options', acl: 'articlelist:read')]
    public function filterOptions(Request $request, AdminApiContext $context): array
    {
        $attributeFields = $this->attributeFields($context->getIdentity()->locale ?? null);
        $editable = MassEditOperations::attributeFields($attributeFields);
        $attributeColumns = [];
        foreach (self::attributeColumns($attributeFields) as $name => $field) {
            $column = ['name' => $name, 'column' => (string) $field['name'], 'label' => (string) ($field['label'] ?? $field['name']), 'type' => (string) $field['type'], 'editable' => isset($editable[$name])];
            foreach (['options', 'maxLength'] as $key) {
                if (isset($field[$key])) {
                    $column[$key] = $field[$key];
                }
            }
            $attributeColumns[] = $column;
        }

        return [
            'suppliers' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
                $this->connection->fetchAllAssociative('SELECT id, name FROM s_articles_supplier ORDER BY name, id')
            ),
            'taxes' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['description'], 'rate' => (float) $row['tax']],
                $this->connection->fetchAllAssociative('SELECT id, description, tax FROM s_core_tax ORDER BY tax, id')
            ),
            'customerGroups' => array_map(
                static fn (array $row): array => ['key' => (string) $row['groupkey'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative('SELECT groupkey, description FROM s_core_customergroups ORDER BY description, id')
            ),
            'editModuleId' => self::classicModuleId($this->connection, $context),
            'attributeColumns' => $attributeColumns,
            'canEditRows' => $context->isAllowed('articlelist', 'editSingleArticle') && $context->isAllowed('article', 'save'),
            'canMassEdit' => $context->isAllowed('articlelist', 'doMultiEdit') && $context->isAllowed('article', 'save'),
            'canManageRuns' => $context->isAllowed('articlelist', 'doBackup'),
        ];
    }

    /**
     * Categories for the category filter, found by name (at most 50), with the names of their parents.
     * Replaces the category tree of the Ext JS module, which could not be searched.
     *
     * @return array{items: list<array{id: int, name: string, path: list<string>, active: bool}>}
     */
    #[AdminRoute(path: '/articles/category-options', methods: ['GET'], name: 'articles.category_options', acl: 'articlelist:read', query: ['q'])]
    public function categoryOptions(Request $request, AdminApiContext $context): array
    {
        $search = $request->query->get('q');
        if (!\is_string($search) || trim($search) === '' || mb_strlen($search) > 100) {
            throw ProblemException::badRequest('"q" must be text of 1 to 100 characters.');
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, description, path, active FROM s_categories
             WHERE parent IS NOT NULL AND description LIKE ?
             ORDER BY description, id
             LIMIT 50',
            ['%' . addcslashes(trim($search), '%_\\') . '%']
        );

        // Names of all parents in one query; the path is "|parent|grandparent|…|1|", nearest parent first
        $paths = [];
        foreach ($rows as $row) {
            $paths[(int) $row['id']] = array_reverse(array_map('intval', array_filter(explode('|', (string) $row['path']), static fn (string $id): bool => ctype_digit($id))));
        }
        $parentIds = array_values(array_unique(array_merge([], ...array_values($paths))));
        $names = $parentIds === [] ? [] : $this->connection->fetchAllKeyValue(
            'SELECT id, description FROM s_categories WHERE id IN (?) AND parent IS NOT NULL',
            [$parentIds],
            [ArrayParameterType::INTEGER]
        );

        return ['items' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['description'],
            // without the root category, which has no parent
            'path' => array_values(array_map('strval', array_filter(array_map(static fn (int $id) => $names[$id] ?? null, $paths[(int) $row['id']]), static fn ($name): bool => $name !== null))),
            'active' => (int) $row['active'] === 1,
        ], $rows)];
    }

    /**
     * Deletes an article with all its variants, as deleting a main variant in the Ext JS list.
     */
    #[AdminRoute(path: '/articles/{id}', methods: ['DELETE'], name: 'articles.delete', acl: 'article:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        if (!$this->deleteArticle($id)) {
            throw ProblemException::notFound('Unknown article.');
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Deletes the selected rows of the list (variant ids), as "Delete selected" in the Ext JS list: a main variant
     * deletes its article with all variants, any other variant only itself. Variants whose article is deleted in
     * the same request are reported with the article; unknown ids are reported, not an error.
     *
     * @return array{deletedArticles: list<int>, deletedVariants: list<int>, notFound: list<int>}
     */
    #[AdminRoute(path: '/articles/delete', methods: ['POST'], name: 'articles.delete_many', acl: 'article:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $ids = JsonBody::decode($request)['variantIds'] ?? null;
        if (!\is_array($ids) || $ids === [] || \count($ids) > self::MAX_DELETE || !array_is_list($ids)) {
            throw ProblemException::badRequest(sprintf('"variantIds" must be a list of 1 to %d variant ids.', self::MAX_DELETE));
        }
        $ids = array_values(array_unique(array_map(self::id(...), $ids)));

        /** @var array<int, array{articleID: int|string, kind: int|string}> $variants */
        $variants = $this->connection->fetchAllAssociativeIndexed(
            'SELECT id, articleID, kind FROM s_articles_details WHERE id IN (?)',
            [$ids],
            [ArrayParameterType::INTEGER]
        );
        $articles = [];
        foreach ($variants as $variant) {
            if ((int) $variant['kind'] === 1) {
                $articles[(int) $variant['articleID']] = true;
            }
        }

        $result = ['deletedArticles' => [], 'deletedVariants' => [], 'notFound' => []];
        $deleted = [];
        foreach (array_keys($articles) as $articleId) {
            if ($this->deleteArticle($articleId)) {
                $deleted[$articleId] = true;
                $result['deletedArticles'][] = $articleId;
            }
        }
        foreach ($ids as $id) {
            $variant = $variants[$id] ?? null;
            $articleId = $variant !== null ? (int) $variant['articleID'] : 0;
            if (isset($deleted[$articleId])) {
                // deleted with its article
                continue;
            }
            if ($variant !== null && !isset($articles[$articleId]) && $this->deleteVariant($id)) {
                $result['deletedVariants'][] = $id;
            } else {
                // unknown, or deleted by someone else in the meantime
                $result['notFound'][] = $id;
            }
        }

        return $result;
    }

    /**
     * Menu entry of the classic article module (Article/Detail) that opens one article for editing, for roles that
     * may read articles (decided 19.12.2026), or null. The embedding checks the same ({@see EmbeddedModuleResolver}).
     * Also used by the article page (C3c2) for what it does not have yet (variants, images, categories …).
     */
    public static function classicModuleId(Connection $connection, AdminApiContext $context): ?int
    {
        if (!$context->isVisible('article', 'read')) {
            return null;
        }
        $id = $connection->fetchOne(
            "SELECT m.id FROM s_core_menu m LEFT JOIN s_core_plugins p ON p.id = m.pluginID
             WHERE m.controller = 'Article' AND m.action = 'Detail' AND m.active = 1 AND (m.pluginID IS NULL OR p.active = 1)
             ORDER BY m.id LIMIT 1"
        );

        return $id === false ? null : (int) $id;
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    private function rows(Request $request): array
    {
        $attributeFields = self::attributeColumns($this->attributeFields());
        $definition = self::definition(array_values($attributeFields));
        $query = $definition->parse($request);
        $chosen = self::chosenAttributes($request->query->get('attributes'), $attributeFields);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'd.id',
                'a.id AS article_id',
                'd.ordernumber',
                'a.name',
                'd.additionaltext',
                'a.supplierID',
                's.name AS supplier_name',
                'a.active',
                'd.active AS variant_active',
                'd.kind',
                self::PRICE . ' AS price',
                self::PSEUDO_PRICE . ' AS pseudo_price',
                'a.taxID',
                't.tax',
                't.description AS tax_name',
                'd.instock',
                'd.stockmin',
                'd.laststock',
                'a.topseller',
                'd.ean',
                'd.suppliernumber',
                'a.datum',
                'a.changetime',
                'd.releasedate',
                'a.configurator_set_id',
                self::HAS_IMAGE . ' AS has_image',
                self::HAS_CATEGORY . ' AS has_category'
            )
            ->from('s_articles_details', 'd')
            ->innerJoin('d', 's_articles', 'a', 'a.id = d.articleID')
            ->leftJoin('a', 's_articles_supplier', 's', 's.id = a.supplierID')
            ->leftJoin('a', 's_core_tax', 't', 't.id = a.taxID')
            // Free text fields (C3c13); the Ext JS list joined them as well
            ->leftJoin('d', 's_articles_attributes', 'at', 'at.articledetailsID = d.id');
        foreach (array_keys($chosen) as $index => $name) {
            $builder->addSelect('at.`' . substr($name, \strlen(ArticleFilterFields::ATTRIBUTE_PREFIX)) . '` AS attr_' . $index);
        }
        // Conditions of the filter builder (C3c12), JSON in the query parameter "conditions"
        $conditions = null;
        if ($this->filterFields !== null) {
            $conditions = $this->filterFields->fromQuery($request->query->all()['conditions'] ?? null);
            if ($conditions !== null) {
                $this->filterFields->tree()->apply($builder, $conditions);
            }
        }
        // One price at most: only sorting by it needs the prices to count and to find the page
        $prices = static fn (): QueryBuilder => $builder->leftJoin('d', 's_articles_prices', 'p', "p.articledetailsID = d.id AND p.`from` = 1 AND p.pricegroup = 'EK'");
        $sortsByPrice = $query->reads('p');
        if ($sortsByPrice) {
            $prices();
        }
        $total = $definition->apply($builder, $query, $conditions === null);
        if (!$sortsByPrice) {
            $prices();
        }

        $rows = $builder->executeQuery()->fetchAllAssociative();
        $optionTexts = $this->optionTexts(array_values(array_map(
            static fn (array $row): int => (int) $row['id'],
            array_filter($rows, static fn (array $row): bool => (int) $row['configurator_set_id'] > 0 && (string) $row['additionaltext'] === '')
        )));

        $data = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $item = [
                'id' => $id,
                'articleId' => (int) $row['article_id'],
                'number' => (string) $row['ordernumber'],
                'name' => (string) $row['name'],
                'additionalText' => self::text($row['additionaltext']) ?? $optionTexts[$id] ?? null,
                'supplier' => $row['supplier_name'] !== null ? ['id' => (int) $row['supplierID'], 'name' => (string) $row['supplier_name']] : null,
                'active' => (int) $row['active'] === 1,
                'variantActive' => (int) $row['variant_active'] === 1,
                'mainVariant' => (int) $row['kind'] === 1,
                'price' => $row['price'] !== null ? (float) $row['price'] : null,
                'pseudoPrice' => $row['pseudo_price'] !== null && (float) $row['pseudo_price'] > 0 ? (float) $row['pseudo_price'] : null,
                'tax' => $row['tax'] !== null ? ['id' => (int) $row['taxID'], 'name' => (string) $row['tax_name'], 'rate' => (float) $row['tax']] : null,
                'inStock' => (int) $row['instock'],
                'stockMin' => (int) $row['stockmin'],
                'lastStock' => (int) $row['laststock'] === 1,
                'highlight' => (int) $row['topseller'] === 1,
                'ean' => self::text($row['ean']),
                'supplierNumber' => self::text($row['suppliernumber']),
                'added' => self::date($row['datum']),
                'changed' => self::dateTime($row['changetime']),
                'releaseDate' => self::date($row['releasedate']),
                // Info column of the Ext JS list
                'configurator' => (int) $row['configurator_set_id'] > 0,
                'hasImage' => (int) $row['has_image'] === 1,
                'hasCategory' => (int) $row['has_category'] === 1,
            ];
            if ($chosen !== []) {
                $item['attributes'] = [];
                foreach (array_values($chosen) as $index => $field) {
                    $item['attributes'][(string) $field['name']] = AttributeForm::fromDatabase((string) $field['type'], $row['attr_' . $index] ?? null);
                }
            }
            $data[] = $item;
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Free text fields of s_articles_attributes shown in the backend; none without the filter fields (tests).
     *
     * @return list<array<string, mixed>>
     */
    private function attributeFields(mixed $locale = null): array
    {
        return $this->filterFields?->attributeFields($locale) ?? [];
    }

    private function deleteArticle(int $id): bool
    {
        return $this->inTransaction(fn () => ($this->articles)()->delete($id));
    }

    /**
     * Only variants that are not the main variant: the main variant goes with its article.
     */
    private function deleteVariant(int $id): bool
    {
        $kind = $this->connection->fetchOne('SELECT kind FROM s_articles_details WHERE id = ?', [$id]);
        if ($kind === false || (int) $kind === 1) {
            return false;
        }

        return $this->inTransaction(fn () => ($this->variants)()->delete($id));
    }

    /**
     * Runs a deletion of a REST resource in a transaction; false if the record does not exist.
     *
     * @param Closure(): mixed $delete
     */
    private function inTransaction(Closure $delete): bool
    {
        $this->connection->beginTransaction();
        try {
            $delete();
            $this->connection->commit();

            return true;
        } catch (NotFoundException) {
            $this->connection->rollBack();

            return false;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }

    /**
     * Text of the configurator options of variants without own additional text, as the Ext JS list shows them
     * (AdditionalTextService: option names in the order of their groups, separated by spaces). Names as stored,
     * without translation.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, string>
     */
    private function optionTexts(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $texts = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.article_id, o.name
             FROM s_article_configurator_option_relations r
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
             WHERE r.article_id IN (?)
             ORDER BY r.article_id, g.position, g.id',
            [array_values($variantIds)],
            [ArrayParameterType::INTEGER]
        );
        foreach ($rows as $row) {
            $id = (int) $row['article_id'];
            $texts[$id] = isset($texts[$id]) ? $texts[$id] . ' ' . $row['name'] : (string) $row['name'];
        }

        return $texts;
    }

    /**
     * Free text fields of the query parameter "attributes" (comma-separated names "attr.<column>").
     *
     * @param array<string, array<string, mixed>> $columns
     *
     * @return array<string, array<string, mixed>>
     */
    private static function chosenAttributes(mixed $value, array $columns): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (!\is_string($value)) {
            throw ProblemException::badRequest('"attributes" must be a comma-separated list of free text fields (attr.<column>).');
        }
        $chosen = [];
        $names = array_unique(explode(',', $value));
        if (\count($names) > self::MAX_ATTRIBUTE_COLUMNS) {
            throw ProblemException::badRequest(sprintf('"attributes" takes at most %d free text fields.', self::MAX_ATTRIBUTE_COLUMNS));
        }
        foreach ($names as $name) {
            if (!isset($columns[$name])) {
                throw ProblemException::badRequest(sprintf('"%s" is not a free text field of the list.', mb_substr($name, 0, 80)));
            }
            $chosen[$name] = $columns[$name];
        }

        return $chosen;
    }

    /**
     * Column of the list schema of a free text field; yes/no without stored row counts as "no", as in the form.
     *
     * @param array<string, mixed> $field
     */
    private static function attributeColumn(array $field): ListColumn
    {
        $column = (string) $field['name'];
        [$type, $filterable, $operators] = self::ATTRIBUTE_TYPES[(string) $field['type']];
        $expression = $type === ListColumn::TYPE_BOOLEAN ? 'COALESCE(at.`' . $column . '`, 0)' : 'at.`' . $column . '`';

        // No index on the attr columns: sorting reads all matching rows (marked in the schema as slowSort)
        return new ListColumn(ArticleFilterFields::ATTRIBUTE_PREFIX . $column, $expression, $type, filterable: $filterable, operators: $operators, slowSort: true);
    }

    private static function id(mixed $value): int
    {
        if (\is_int($value) ? $value > 0 && $value < 10000000000 : (\is_string($value) && preg_match('/^[1-9]\d{0,9}$/', $value) === 1)) {
            return (int) $value;
        }
        throw ProblemException::badRequest('A variant id must be a positive whole number.');
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function date(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        return substr($value, 0, 10);
    }

    private static function dateTime(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        $date = date_create_immutable($value);

        return $date === false ? null : $date->format(DATE_ATOM);
    }
}
