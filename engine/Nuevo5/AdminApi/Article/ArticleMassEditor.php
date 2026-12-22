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

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Filter\ConditionGroup;
use Nuevo5\AdminApi\Form\ArticleInput;
use Nuevo5\AdminApi\Form\ArticlePriceInput;
use Nuevo5\AdminApi\Form\ArticlePriceRows;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Variant as VariantResource;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article as Product;
use Shopware\Models\Category\Category;
use Throwable;

/**
 * Mass editing of articles (step C3c12, docs/BACKEND-ARCHITEKTUR.md): applies the changes of {@see MassEditOperations}
 * to one variant at a time and restores it from its backup.
 *
 * Unlike the Ext JS module, which changed the tables with one DQL UPDATE per entity (BatchProcess::applyOperations)
 * and so ran no Doctrine events, everything is saved through the REST resources, as on the article page: the article
 * and its main variant through the Article resource ("mainDetail", which also sets the time of change), other variants
 * through the Variant resource, prices as in C3c3 (ArticlePriceInput::merge, rows kept by customer group and quantity,
 * so that the price history of R7 sees changes only), categories as in C3c4 (removed through the collection of the
 * model, so that s_articles_categories_ro is kept by the core), free text fields through the DataPersister.
 *
 * Article fields (active, highlight, manufacturer, categories) are changed once per article: for the first row of the
 * article in a run ($articleFirst). "Active" of the article also sets its main variant, as on the article page; "sale"
 * (lastStock) of the main variant also sets the article.
 *
 * Backup: the values before the change, only of the fields that changed (article, variant, the price rows of the
 * changed customer groups, free text fields, added and removed categories with their SEO categories). Restoring
 * writes them back the same way.
 *
 * The row editing of the list (step C3c13, {@see ArticleRowEditor}) uses the same way for one row, with the fields
 * name, article number, EAN and manufacturer number in addition, which the mass editing does not offer
 * ({@see MassEditOperations::FIELDS}); it also sets the time of change of the article for other variants.
 *
 * The article import (docs/ROADMAP.md, "Import und Export von Artikeln"; {@see \Nuevo5\AdminApi\ImportExport\ArticleImporter})
 * uses it for existing variants as well, with the texts of the article (descriptions, keywords, meta title), some
 * fields of the variant (purchase, base price, dimensions) and whole price lists per customer group ($priceLists) in addition.
 */
final class ArticleMassEditor
{
    /**
     * Fields of the variant: name of the operation => [column of s_articles_details, kind, name in the resource].
     */
    private const VARIANT_FIELDS = [
        'number' => ['ordernumber', 'text', 'number'],
        'ean' => ['ean', 'text', 'ean'],
        'supplierNumber' => ['suppliernumber', 'text', 'supplierNumber'],
        'variantActive' => ['active', 'bool', 'active'],
        'inStock' => ['instock', 'int', 'inStock'],
        'stockMin' => ['stockmin', 'int', 'stockMin'],
        'lastStock' => ['laststock', 'bool', 'lastStock'],
        'shippingFree' => ['shippingfree', 'bool', 'shippingFree'],
        'shippingTime' => ['shippingtime', 'text', 'shippingTime'],
        'releaseDate' => ['releasedate', 'date', 'releaseDate'],
        'weight' => ['weight', 'float3', 'weight'],
        'additionalText' => ['additionaltext', 'text', 'additionalText'],
        'width' => ['width', 'float3', 'width'],
        'height' => ['height', 'float3', 'height'],
        'length' => ['length', 'float3', 'length'],
        'purchasePrice' => ['purchaseprice', 'float2', 'purchasePrice'],
        'unitId' => ['unit_id', 'int', 'unitId'],
        'purchaseUnit' => ['purchaseunit', 'float4', 'purchaseUnit'],
        'referenceUnit' => ['referenceunit', 'float3', 'referenceUnit'],
        'packUnit' => ['packunit', 'text', 'packUnit'],
        'minPurchase' => ['minpurchase', 'int', 'minPurchase'],
        'purchaseSteps' => ['purchasesteps', 'int', 'purchaseSteps'],
        'maxPurchase' => ['maxpurchase', 'int', 'maxPurchase'],
    ];

    /**
     * Fields of the article: name of the operation => [column of s_articles, kind].
     */
    private const ARTICLE_FIELDS = [
        'name' => ['name', 'text'],
        'active' => ['active', 'bool'],
        'highlight' => ['topseller', 'bool'],
        'supplierId' => ['supplierID', 'int'],
        'description' => ['description', 'text'],
        'descriptionLong' => ['description_long', 'text'],
        'keywords' => ['keywords', 'text'],
        'metaTitle' => ['metaTitle', 'text'],
    ];

    /**
     * Text fields of the article, checked like the article page (ArticleInput).
     */
    private const ARTICLE_TEXTS = ['name', 'description', 'descriptionLong', 'keywords', 'metaTitle'];

    /**
     * @param Closure(): ArticleResource $articles
     * @param Closure(): VariantResource $variants
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Closure $articles,
        private readonly Closure $variants,
        private readonly ArticleInput $input,
        private readonly AttributeForm $attributeForm,
        private readonly ArticleFilterFields $filterFields,
    ) {
    }

    /**
     * Free text fields that can be changed (descriptions, with labels in the language of $locale).
     *
     * @return list<array<string, mixed>>
     */
    public function attributeFields(mixed $locale = null): array
    {
        return $this->attributeForm->describe(ArticleFilterFields::ATTRIBUTE_TABLE, $locale)['fields'];
    }

    /**
     * Checks operations sent by a client, also whether manufacturers and categories exist; errors become 422.
     *
     * @return list<MassEditOperation>
     */
    public function checkOperations(mixed $input): array
    {
        $groups = array_map('strval', $this->connection->fetchFirstColumn('SELECT groupkey FROM s_core_customergroups'));
        $result = MassEditOperations::check($input, $this->attributeFields(), $groups);
        $errors = $result['errors'];
        foreach ($result['operations'] as $index => $operation) {
            if ($operation->field === 'supplierId' && $this->connection->fetchOne('SELECT 1 FROM s_articles_supplier WHERE id = ?', [$operation->value]) === false) {
                $errors[] = ['field' => 'operations.' . $index . '.value', 'code' => 'option'];
            }
            if ($operation->field === 'categories' && \is_array($operation->value)) {
                $known = array_map('intval', $this->connection->fetchFirstColumn(
                    'SELECT id FROM s_categories WHERE id IN (?) AND parent IS NOT NULL',
                    [$operation->value],
                    [ArrayParameterType::INTEGER]
                ));
                if (array_diff($operation->value, $known) !== []) {
                    $errors[] = ['field' => 'operations.' . $index . '.value', 'code' => 'option'];
                }
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $result['operations'];
    }

    /**
     * Rows a run works on: the variants of the filter (with "mainVariantsOnly" only main variants) or the chosen
     * variants, ordered by article with the main variant first, at most $max + 1 (more means: too many).
     *
     * @param list<int>|null $variantIds
     *
     * @return list<array{variantId: int, articleId: int}>
     */
    public function targets(?ConditionGroup $conditions, bool $mainVariantsOnly, ?array $variantIds, int $max): array
    {
        $builder = $this->targetQuery($conditions, $mainVariantsOnly, $variantIds)
            ->select('d.id', 'd.articleID')
            ->orderBy('d.articleID')
            ->addOrderBy('CASE WHEN d.kind = 1 THEN 0 ELSE 1 END')
            ->addOrderBy('d.id')
            ->setMaxResults($max + 1);

        return array_map(
            static fn (array $row): array => ['variantId' => (int) $row['id'], 'articleId' => (int) $row['articleID']],
            $builder->executeQuery()->fetchAllAssociative()
        );
    }

    /**
     * Number of rows and articles of a filter or a choice.
     *
     * @param list<int>|null $variantIds
     *
     * @return array{variants: int, articles: int}
     */
    public function count(?ConditionGroup $conditions, bool $mainVariantsOnly, ?array $variantIds): array
    {
        $row = $this->targetQuery($conditions, $mainVariantsOnly, $variantIds)
            ->select('COUNT(*) AS variants', 'COUNT(DISTINCT d.articleID) AS articles')
            ->executeQuery()->fetchAssociative();

        return ['variants' => (int) ($row['variants'] ?? 0), 'articles' => (int) ($row['articles'] ?? 0)];
    }

    /**
     * What the operations would change for one row, without saving (preview).
     *
     * @param list<MassEditOperation>                             $operations
     * @param array<string, list<array{from: int, price: float}>> $priceLists whole price lists per customer group (import)
     *
     * @return array{number: string, name: string, additionalText: string|null, changes: list<array<string, mixed>>, errors: list<array{field: string, code: string}>}|null
     */
    public function preview(int $variantId, bool $articleFirst, array $operations, array $priceLists = []): ?array
    {
        $state = $this->state($variantId);
        if ($state === null) {
            return null;
        }
        $plan = $this->plan($state, $articleFirst, $operations, $priceLists);

        return [
            'number' => (string) $state['ordernumber'],
            'name' => (string) $state['name'],
            'additionalText' => \is_string($state['additionaltext']) && $state['additionaltext'] !== '' ? $state['additionaltext'] : null,
            'changes' => $plan['changes'],
            'errors' => $plan['errors'],
        ];
    }

    /**
     * Applies the operations to one row and saves it. "unchanged": nothing to do; "failed": errors of the checks or
     * of the resources, nothing saved. With $touchArticle the time of change of the article is also set when only
     * fields of another variant change (row editing, C3c13), so that "changed" of the other rows notices it.
     *
     * @param list<MassEditOperation>                             $operations
     * @param array<string, list<array{from: int, price: float}>> $priceLists whole price lists per customer group (import)
     *
     * @return array{state: string, backup: array<string, mixed>|null, errors: list<array{field: string, code: string}>, warnings: list<array{customerGroupKey: string, from: int, previousFrom: int, code: string}>}
     */
    public function apply(int $variantId, bool $articleFirst, array $operations, bool $touchArticle = false, array $priceLists = []): array
    {
        $state = $this->state($variantId);
        if ($state === null) {
            return ['state' => 'failed', 'backup' => null, 'errors' => [['field' => '', 'code' => 'not_found']], 'warnings' => []];
        }
        $plan = $this->plan($state, $articleFirst, $operations, $priceLists);
        if ($plan['errors'] !== []) {
            return ['state' => 'failed', 'backup' => null, 'errors' => $plan['errors'], 'warnings' => []];
        }
        if ($plan['changes'] === []) {
            return ['state' => 'unchanged', 'backup' => null, 'errors' => [], 'warnings' => []];
        }
        $errors = $this->write($state, $plan['set'], $touchArticle);
        if ($errors !== []) {
            return ['state' => 'failed', 'backup' => null, 'errors' => $errors, 'warnings' => []];
        }

        return ['state' => 'done', 'backup' => $plan['backup'], 'errors' => [], 'warnings' => $plan['warnings']];
    }

    /**
     * Writes the backup of a row back. Returns the errors; an empty list when restored.
     *
     * @param array<mixed> $backup
     *
     * @return list<array{field: string, code: string}>
     */
    public function restore(int $variantId, array $backup): array
    {
        $state = $this->state($variantId);
        if ($state === null) {
            return [['field' => '', 'code' => 'not_found']];
        }
        $categories = \is_array($backup['categories'] ?? null) ? $backup['categories'] : [];
        $set = [
            'article' => [],
            'mainActive' => \is_bool($backup['mainActive'] ?? null) ? $backup['mainActive'] : null,
            'variant' => [],
            'prices' => null,
            'attributes' => \is_array($backup['attributes'] ?? null) ? $backup['attributes'] : [],
            // What the run added is removed, what it removed is added again (if the category still exists)
            'removeCategories' => self::ids($categories['added'] ?? []),
            'addCategories' => $this->existingCategories(self::ids($categories['removed'] ?? [])),
            'seo' => null,
        ];
        foreach (array_keys(self::ARTICLE_FIELDS) as $name) {
            if (\is_array($backup['article'] ?? null) && \array_key_exists($name, $backup['article'])) {
                $set['article'][$name] = $backup['article'][$name];
            }
        }
        foreach (\is_array($backup['variant'] ?? null) ? $backup['variant'] : [] as $name => $value) {
            if (\in_array($name, array_column(self::VARIANT_FIELDS, 2), true)) {
                $set['variant'][$name] = $value;
            }
        }
        if (\is_array($backup['prices'] ?? null) && $backup['prices'] !== []) {
            $rows = $this->priceRows($variantId, (float) $state['tax']);
            foreach ($backup['prices'] as $group => $groupRows) {
                if (\is_array($groupRows) && $groupRows !== []) {
                    $rows[(string) $group] = self::priceList($groupRows);
                } else {
                    unset($rows[(string) $group]);
                }
            }
            $set['prices'] = $rows;
        }
        // SEO categories: those of categories removed again go with them, those removed by the run come back
        $seo = \is_array($categories['seo'] ?? null) ? $categories['seo'] : [];
        if ($seo !== [] || $set['removeCategories'] !== []) {
            $current = $this->seoCategories((int) $state['article_id']);
            $kept = array_values(array_filter($current, static fn (array $entry): bool => !\in_array($entry['categoryId'], $set['removeCategories'], true)));
            foreach ($seo as $entry) {
                if (\is_array($entry) && \is_int($entry['shopId'] ?? null) && \is_int($entry['categoryId'] ?? null)
                    && !\in_array($entry['shopId'], array_column($kept, 'shopId'), true) && \in_array($entry['categoryId'], $set['addCategories'], true)) {
                    $kept[] = ['shopId' => $entry['shopId'], 'categoryId' => $entry['categoryId']];
                }
            }
            if ($kept !== $current) {
                $set['seo'] = $kept;
            }
        }

        return $this->write($state, $set);
    }

    /**
     * Current values of a row.
     *
     * @return array<string, mixed>|null
     */
    private function state(int $variantId): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT d.id, d.articleID AS article_id, d.kind, d.ordernumber, d.additionaltext, d.active, d.instock, d.stockmin,
                    d.ean, d.suppliernumber, d.laststock, d.shippingfree, d.shippingtime, d.releasedate, d.weight, d.purchaseprice,
                    d.packunit, d.minpurchase, d.purchasesteps, d.maxpurchase, d.width, d.height, d.length, u.id AS unit_id,
                    d.purchaseunit, d.referenceunit,
                    a.name, a.active AS article_active, a.topseller, a.supplierID, a.main_detail_id, COALESCE(t.tax, 0) AS tax,
                    a.description, a.description_long, a.keywords, a.metaTitle,
                    m.active AS main_active
             FROM s_articles_details d
             INNER JOIN s_articles a ON a.id = d.articleID
             LEFT JOIN s_core_tax t ON t.id = a.taxID
             LEFT JOIN s_articles_details m ON m.id = a.main_detail_id
             LEFT JOIN s_core_units u ON u.id = d.unitID
             WHERE d.id = ?',
            [$variantId]
        );

        return $row === false ? null : $row;
    }

    /**
     * Changes, backup and the values to save for one row. Whole price lists ($priceLists, import) replace the rows of
     * their customer group before the operations run; pseudo price, percent and regulation price of a row with the
     * same quantity are kept.
     *
     * @param array<string, mixed>                                $state
     * @param list<MassEditOperation>                             $operations
     * @param array<string, list<array{from: int, price: float}>> $priceLists
     *
     * @return array{changes: list<array<string, mixed>>, errors: list<array{field: string, code: string}>, warnings: list<array{customerGroupKey: string, from: int, previousFrom: int, code: string}>, backup: array<string, mixed>, set: array<string, mixed>}
     */
    private function plan(array $state, bool $articleFirst, array $operations, array $priceLists = []): array
    {
        $variantId = (int) $state['id'];
        $changes = [];
        $backup = [];
        $set = ['article' => [], 'mainActive' => null, 'variant' => [], 'prices' => null, 'attributes' => [], 'addCategories' => [], 'removeCategories' => [], 'seo' => null];
        $prices = null;
        $changedGroups = [];
        $attributes = null;

        foreach ($priceLists as $group => $list) {
            $prices ??= $this->priceRows($variantId, (float) $state['tax']);
            $before = $prices[$group] ?? [];
            $kept = [];
            foreach ($before as $row) {
                $kept[$row['from']] = $row;
            }
            $after = [];
            foreach ($list as $row) {
                $old = $kept[$row['from']] ?? null;
                $after[] = [
                    'from' => $row['from'],
                    'price' => round($row['price'], 2),
                    'pseudoPrice' => $old['pseudoPrice'] ?? null,
                    'percent' => $old['percent'] ?? null,
                    'regulationPrice' => $old['regulationPrice'] ?? null,
                ];
            }
            if ($before === $after) {
                continue;
            }
            $prices[$group] = $after;
            $changedGroups[$group] = true;
            $backup['prices'][$group] = $before;
            $changes[] = ['field' => 'price', 'customerGroup' => $group, 'before' => $before[0]['price'] ?? null, 'after' => $after[0]['price'] ?? null, 'rows' => \count($after)];
        }

        foreach ($operations as $operation) {
            switch ($operation->scope) {
                case MassEditOperations::SCOPE_ARTICLE:
                    if (!$articleFirst) {
                        break;
                    }
                    if ($operation->field === 'categories') {
                        $this->planCategories($state, $operation, $set, $backup, $changes);
                        break;
                    }
                    [$column, $kind] = self::ARTICLE_FIELDS[$operation->field];
                    $before = self::typed($state[$column], $kind);
                    $after = $operation->value;
                    if ($before === $after) {
                        break;
                    }
                    $set['article'][$operation->field] = $after;
                    $backup['article'][$operation->field] = $before;
                    $changes[] = ['field' => $operation->field, 'before' => $before, 'after' => $after];
                    // As the article page: the main variant follows "active" of the article
                    if ($operation->field === 'active' && $state['main_active'] !== null && self::typed($state['main_active'], 'bool') !== $after) {
                        $set['mainActive'] = $after;
                        $backup['mainActive'] = self::typed($state['main_active'], 'bool');
                    }
                    break;
                case MassEditOperations::SCOPE_VARIANT:
                    [$column, $kind, $param] = self::VARIANT_FIELDS[$operation->field];
                    $before = self::typed($state[$column], $kind);
                    $after = self::newValue($operation, $before, $kind);
                    if ($before === $after) {
                        break;
                    }
                    $set['variant'][$param] = $after;
                    $backup['variant'][$param] = $before;
                    $changes[] = ['field' => $operation->field, 'before' => $before, 'after' => $after];
                    break;
                case MassEditOperations::SCOPE_PRICE:
                    $prices ??= $this->priceRows($variantId, (float) $state['tax']);
                    $group = (string) $operation->customerGroup;
                    $before = $prices[$group] ?? [];
                    $after = MassEditOperations::prices($before, $operation);
                    if ($before === $after) {
                        break;
                    }
                    $prices[$group] = $after;
                    if (!isset($changedGroups[$group])) {
                        $changedGroups[$group] = true;
                        $backup['prices'][$group] = $before;
                    }
                    $field = $operation->field === 'price' ? 'price' : 'pseudoPrice';
                    $changes[] = ['field' => $operation->field, 'customerGroup' => $group, 'before' => $before[0][$field] ?? null, 'after' => $after[0][$field] ?? null, 'rows' => \count($after)];
                    break;
                default:
                    $column = (string) $operation->column();
                    $attributes ??= $this->attributeForm->values(ArticleFilterFields::ATTRIBUTE_TABLE, $variantId, array_values(array_filter(array_map(
                        static fn (MassEditOperation $item): ?array => $item->attribute,
                        $operations
                    ))));
                    $before = $attributes[$column] ?? null;
                    $after = self::attributeValue($operation, $before);
                    if ($before === $after) {
                        break;
                    }
                    $set['attributes'][$column] = $after;
                    $backup['attributes'][$column] = $before;
                    $changes[] = ['field' => $operation->field, 'before' => $before, 'after' => $after];
            }
        }

        $errors = [];
        $warnings = [];
        // The checks of the article page for the name (row editing) and the texts (import)
        $texts = array_intersect_key($set['article'], array_flip(self::ARTICLE_TEXTS));
        if ($texts !== []) {
            $checked = $this->input->check($texts, $variantId);
            foreach ($checked['errors'] as $error) {
                $errors[] = ['field' => $error['field'], 'code' => $error['code']];
            }
            $set['article'] = array_merge($set['article'], $checked['article']);
        }
        // The checks of the article page for the changed fields of the variant
        $checkable = array_diff_key($set['variant'], ['active' => true]);
        if ($checkable !== []) {
            $checked = $this->input->check(['mainVariant' => $checkable], $variantId);
            foreach ($checked['errors'] as $error) {
                $errors[] = ['field' => str_starts_with($error['field'], 'mainVariant.') ? substr($error['field'], 12) : $error['field'], 'code' => $error['code']];
            }
            $set['variant'] = array_merge($set['variant'], $checked['variant']);
        }
        if ($changedGroups !== [] && $prices !== null) {
            $list = [];
            foreach ($prices as $group => $groupRows) {
                foreach ($groupRows as $row) {
                    $list[] = ['customerGroupKey' => (string) $group] + $row;
                }
            }
            $checked = ArticlePriceInput::check($list, ArticlePriceRows::taxInputs($this->connection), ArticlePriceRows::requiredGroups($this->connection));
            foreach ($checked['errors'] as $error) {
                $errors[] = ['field' => 'price', 'code' => $error['code']];
            }
            $set['prices'] = $checked['rows'];
            // Graduated prices that are not lower than the step before: a warning, as on the article page
            $warnings = array_values(array_filter(
                ArticlePriceInput::warnings(array_map(static fn (array $row): array => ['customerGroupKey' => $row['customerGroupKey'], 'from' => $row['from'], 'price' => $row['price']], $list)),
                static fn (array $warning): bool => isset($changedGroups[$warning['customerGroupKey']])
            ));
        }

        return ['changes' => $changes, 'errors' => $errors, 'warnings' => $warnings, 'backup' => $backup, 'set' => $set];
    }

    /**
     * @param array<string, mixed>       $state
     * @param array<string, mixed>       $set
     * @param array<string, mixed>       $backup
     * @param list<array<string, mixed>> $changes
     */
    private function planCategories(array $state, MassEditOperation $operation, array &$set, array &$backup, array &$changes): void
    {
        $articleId = (int) $state['article_id'];
        $assigned = array_map('intval', $this->connection->fetchFirstColumn('SELECT categoryID FROM s_articles_categories WHERE articleID = ?', [$articleId]));
        $ids = self::ids($operation->value);
        if ($operation->operator === 'add') {
            $added = array_values(array_diff($ids, $assigned));
            if ($added === []) {
                return;
            }
            $set['addCategories'] = $added;
            $backup['categories']['added'] = $added;
            $changes[] = ['field' => 'categories', 'operator' => 'add', 'before' => null, 'after' => $added];

            return;
        }
        $removed = array_values(array_intersect($ids, $assigned));
        if ($removed === []) {
            return;
        }
        $set['removeCategories'] = $removed;
        $backup['categories']['removed'] = $removed;
        // SEO categories of removed categories go with them, as on the article page (C3c4)
        $seo = $this->seoCategories($articleId);
        $kept = array_values(array_filter($seo, static fn (array $entry): bool => !\in_array($entry['categoryId'], $removed, true)));
        if (\count($kept) !== \count($seo)) {
            $set['seo'] = $kept;
            $backup['categories']['seo'] = array_values(array_filter($seo, static fn (array $entry): bool => \in_array($entry['categoryId'], $removed, true)));
        }
        $changes[] = ['field' => 'categories', 'operator' => 'remove', 'before' => null, 'after' => $removed];
    }

    /**
     * Saves the values of a plan (or a backup) through the REST resources in one transaction.
     *
     * @param array<string, mixed> $state
     * @param array<string, mixed> $set
     *
     * @return list<array{field: string, code: string}>
     */
    private function write(array $state, array $set, bool $touchArticle = false): array
    {
        $variantId = (int) $state['id'];
        $articleId = (int) $state['article_id'];
        $isMain = $variantId === (int) $state['main_detail_id'];

        $variant = self::resourceValues(\is_array($set['variant']) ? $set['variant'] : []);
        $remove = [];
        if (\is_array($set['prices'])) {
            /** @var array<string, list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>> $rows */
            $rows = $set['prices'];
            $merged = ArticlePriceInput::merge($rows, ArticlePriceRows::stored($this->connection, $variantId), ArticlePriceRows::taxInputs($this->connection), (float) $state['tax']);
            $variant['prices'] = $merged['prices'];
            $variant['__options_prices'] = ['replace' => false];
            $remove = $merged['remove'];
        }

        $article = \is_array($set['article']) ? $set['article'] : [];
        if (\is_bool($set['mainActive'])) {
            $article['mainDetail'] = ['active' => $set['mainActive']];
        }
        if ($isMain && $variant !== []) {
            $article['mainDetail'] = array_merge($article['mainDetail'] ?? [], $variant);
            // As the article page: "sale" of the main variant is also the setting of the article
            if (\array_key_exists('lastStock', $variant)) {
                $article['lastStock'] = $variant['lastStock'];
            }
            $variant = [];
        }
        $addCategories = self::ids($set['addCategories']);
        $removeCategories = self::ids($set['removeCategories']);
        if ($addCategories !== [] || $removeCategories !== [] || \is_array($set['seo'])) {
            $article['categories'] = array_map(static fn (int $id): array => ['id' => $id], $addCategories);
            $article['__options_categories'] = ['replace' => false];
        }
        if (\is_array($set['seo'])) {
            $article['seoCategories'] = $set['seo'];
        }

        $this->connection->beginTransaction();
        try {
            if ($article !== [] || $touchArticle) {
                if ($removeCategories !== []) {
                    $this->removeCategories($articleId, $removeCategories);
                }
                ArticleTabWriter::update(($this->articles)(), $articleId, $article);
            }
            if ($variant !== []) {
                ($this->variants)()->update($variantId, $variant);
            }
            ArticlePriceRows::remove($this->models, $remove);
            if (\is_array($set['attributes']) && $set['attributes'] !== []) {
                $this->attributeForm->persist(ArticleFilterFields::ATTRIBUTE_TABLE, $variantId, $set['attributes']);
            }
            $this->connection->commit();
        } catch (NotFoundException) {
            $this->rollBack();

            return [['field' => '', 'code' => 'not_found']];
        } catch (ValidationException $exception) {
            $this->rollBack();
            $errors = [];
            foreach ($exception->getViolations() ?? [] as $violation) {
                $errors[] = ['field' => (string) $violation->getPropertyPath(), 'code' => 'invalid'];
            }

            return $errors !== [] ? $errors : [['field' => '', 'code' => 'invalid']];
        } catch (CustomValidationException) {
            $this->rollBack();

            return [['field' => '', 'code' => 'invalid']];
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
        $this->models->clear();

        return [];
    }

    /**
     * Removes categories through the collection of the model, so that the CategorySubscriber of the core updates
     * s_articles_categories_ro (as ArticleCategoryController); the following update of the resource flushes.
     *
     * @param list<int> $ids
     */
    private function removeCategories(int $articleId, array $ids): void
    {
        $product = $this->models->find(Product::class, $articleId);
        if (!$product instanceof Product) {
            throw new NotFoundException('Unknown article.');
        }
        foreach ($product->getCategories()->toArray() as $category) {
            if ($category instanceof Category && \in_array((int) $category->getId(), $ids, true)) {
                $product->getCategories()->removeElement($category);
            }
        }
    }

    private function rollBack(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->models->clear();
    }

    /**
     * @param list<int>|null $variantIds
     */
    private function targetQuery(?ConditionGroup $conditions, bool $mainVariantsOnly, ?array $variantIds): QueryBuilder
    {
        $builder = $this->filterFields->variantQuery();
        if ($variantIds !== null) {
            $builder->andWhere('d.id IN (' . $builder->createNamedParameter($variantIds === [] ? [0] : $variantIds, ArrayParameterType::INTEGER) . ')');

            return $builder;
        }
        if ($mainVariantsOnly) {
            $builder->andWhere('d.kind = 1');
        }
        if ($conditions !== null) {
            $this->filterFields->tree()->apply($builder, $conditions);
        }

        return $builder;
    }

    /**
     * Price rows of a variant by customer group, amounts as the group enters them rounded to two decimals, like the
     * price table of the article page sends them; unchanged rows therefore stay unchanged in ArticlePriceInput::merge.
     *
     * @return array<string, list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>>
     */
    private function priceRows(int $variantId, float $taxRate): array
    {
        $taxInputs = ArticlePriceRows::taxInputs($this->connection);
        $rows = [];
        foreach (ArticlePriceRows::stored($this->connection, $variantId) as $price) {
            $gross = $taxInputs[$price['customerGroupKey']] ?? false;
            $amount = static fn (?float $net): ?float => $net === null || $net <= 0 ? null : round(ArticlePriceInput::shown($net, $gross, $taxRate), 2);
            $rows[$price['customerGroupKey']][] = [
                'from' => $price['from'],
                'price' => round(ArticlePriceInput::shown($price['price'], $gross, $taxRate), 2),
                'pseudoPrice' => $amount($price['pseudoPrice']),
                'percent' => $price['percent'] !== null && $price['percent'] > 0 ? $price['percent'] : null,
                'regulationPrice' => $amount($price['regulationPrice']),
            ];
        }

        return $rows;
    }

    /**
     * Price rows of a backup (JSON) in the form of ArticlePriceInput::check.
     *
     * @param array<mixed> $rows
     *
     * @return list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>
     */
    private static function priceList(array $rows): array
    {
        $amount = static fn (mixed $value): ?float => \is_int($value) || \is_float($value) ? (float) $value : null;
        $list = [];
        foreach ($rows as $row) {
            if (!\is_array($row) || !\is_int($row['from'] ?? null)) {
                continue;
            }
            $list[] = [
                'from' => $row['from'],
                'price' => $amount($row['price'] ?? null) ?? 0.0,
                'pseudoPrice' => $amount($row['pseudoPrice'] ?? null),
                'percent' => $amount($row['percent'] ?? null),
                'regulationPrice' => $amount($row['regulationPrice'] ?? null),
            ];
        }

        return $list;
    }

    /**
     * @return list<array{shopId: int, categoryId: int}>
     */
    private function seoCategories(int $articleId): array
    {
        return array_map(
            static fn (array $row): array => ['shopId' => (int) $row['shop_id'], 'categoryId' => (int) $row['category_id']],
            $this->connection->fetchAllAssociative('SELECT shop_id, category_id FROM s_articles_categories_seo WHERE article_id = ? ORDER BY shop_id', [$articleId])
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function existingCategories(array $ids): array
    {
        return $ids === [] ? [] : array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM s_categories WHERE id IN (?) AND parent IS NOT NULL',
            [$ids],
            [ArrayParameterType::INTEGER]
        ));
    }

    /**
     * Values of the variant with the names of the resource (as {@see ArticleInput::check()}): "len" for the length, and
     * "unit" to remove the unit. Needed for backups as well, which are written back without the checks.
     *
     * @param array<mixed> $values
     *
     * @return array<mixed>
     */
    private static function resourceValues(array $values): array
    {
        if (\array_key_exists('length', $values)) {
            $values['len'] ??= $values['length'];
            unset($values['length']);
        }
        if (\array_key_exists('unitId', $values) && $values['unitId'] === null) {
            $values['unit'] = null;
            unset($values['unitId']);
        }

        return $values;
    }

    /**
     * New value of a field of the variant.
     */
    private static function newValue(MassEditOperation $operation, bool|int|float|string|null $before, string $kind): bool|int|float|string|null
    {
        $value = $operation->value;
        if ($kind === 'int') {
            return MassEditOperations::integer($operation->operator, \is_int($before) ? $before : null, \is_int($value) ? $value : 0);
        }
        if ($kind === 'float2' || $kind === 'float3' || $kind === 'float4') {
            return MassEditOperations::number($operation->operator, \is_float($before) ? $before : null, \is_int($value) || \is_float($value) ? (float) $value : 0.0, (int) substr($kind, 5));
        }
        if ($operation->operator === 'clear') {
            return null;
        }

        return \is_array($value) ? null : $value;
    }

    /**
     * New value of a free text field.
     */
    private static function attributeValue(MassEditOperation $operation, mixed $before): mixed
    {
        $value = $operation->value;
        if ($operation->operator === 'clear') {
            // Booleans cannot be empty in the form; they are set only
            return null;
        }
        if ($operation->operator === 'set') {
            return $value;
        }
        $amount = \is_int($value) || \is_float($value) ? $value : 0;
        if ($operation->type === 'integer') {
            return MassEditOperations::integer($operation->operator, \is_int($before) ? $before : null, (int) $amount);
        }

        return MassEditOperations::number($operation->operator, \is_int($before) || \is_float($before) ? (float) $before : null, (float) $amount, 6);
    }

    /**
     * Value of a column in the type of the field ("YYYY-MM-DD" for dates, null for empty optional values).
     */
    private static function typed(mixed $value, string $kind): bool|int|float|string|null
    {
        if ($kind === 'bool') {
            return (int) $value === 1;
        }
        if ($value === null) {
            return null;
        }

        return match ($kind) {
            'int' => (int) $value,
            'float2' => round((float) $value, 2),
            'float3' => round((float) $value, 3),
            'float4' => round((float) $value, 4),
            'date' => \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 10) : null,
            default => \is_scalar($value) && (string) $value !== '' ? (string) $value : null,
        };
    }

    /**
     * @return list<int>
     */
    private static function ids(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, static fn (mixed $id): bool => \is_int($id) && $id > 0));
    }
}
