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

namespace Nuevo5\AdminApi\ImportExport;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Article\ArticleFilterFields;
use Nuevo5\AdminApi\Article\ArticleMassEditor;
use Nuevo5\AdminApi\Article\MassEditOperation;
use Nuevo5\AdminApi\Article\MassEditOperations;
use Nuevo5\AdminApi\Form\ArticleInput;
use Nuevo5\AdminApi\Form\ArticleLegalInput;
use Nuevo5\AdminApi\Form\ArticlePriceInput;
use Nuevo5\AdminApi\Form\ArticlePriceRows;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\FieldValidator;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Model\ModelManager;
use Throwable;

/**
 * One row of the article import (docs/ROADMAP.md, "Import und Export von Artikeln"): checks it without saving
 * ({@see self::check()}, test run) or saves it ({@see self::apply()}).
 *
 * The row is matched by the article number of the variant ("number"). Only the fields of the assigned columns are
 * changed; empty cells are skipped, or empty the field with the option "emptyCells" = "clear" (fields that can be
 * empty only).
 *
 * - Existing variant: saved like the mass editing ({@see ArticleMassEditor}): the checks of the article page
 *   (ArticleInput, prices with ArticlePriceInput including required customer groups and warnings for graduated
 *   prices, free text fields with FieldValidator, legal information with ArticleLegalInput), saving through the
 *   article and variant resources of the REST API (events, cache, SEO, price history R7, plugins), the values before
 *   the change as backup. Fields of the article (name, texts, manufacturer, categories …) are taken from the first
 *   row of the article in the file. The tax rate is not changed (article page: prices depend on it).
 * - Unknown article number: a new article with this number as its main variant, through the article resource like
 *   "Anlegen" on the article page (name, tax rate, manufacturer and the prices of the customer groups of the shops
 *   are required; without the column "active" the article is created inactive; a manufacturer that does not exist
 *   is created). Variants of new articles and images follow in a second stage.
 *
 * Error and warning codes per field: those of the checks above and "formula", "boolean", "integer", "number",
 * "date", "prices", "ids" (cells), "required", "supplier_unknown", "tax_unknown", "tax_change", "option" (category),
 * "main_variant" (legal information only at the main variant), "article_first" (warning: article fields of a further
 * row of the same article are ignored).
 */
final class ArticleImporter
{
    public const PLAN_NEW = 1;
    public const PLAN_CHANGE = 2;
    public const PLAN_UNCHANGED = 3;
    public const PLAN_ERROR = 4;
    public const PLAN_SKIP = 5;

    /**
     * Fields of the article that are texts or yes/no, saved as they are.
     */
    private const ARTICLE_VALUES = ['name', 'active', 'highlight', 'description', 'descriptionLong', 'keywords', 'metaTitle'];

    /**
     * @param Closure(): ArticleResource $articles
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Closure $articles,
        private readonly ArticleMassEditor $editor,
        private readonly ArticleInput $input,
        private readonly AttributeForm $attributeForm,
    ) {
    }

    /**
     * Fields of the import and export ({@see ArticleTableFields::all()}), free text fields with labels in the
     * language of $locale.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fields(mixed $locale = null): array
    {
        $groups = array_map(
            static fn (array $row): array => ['key' => (string) $row['groupkey'], 'name' => (string) $row['description']],
            $this->connection->fetchAllAssociative('SELECT groupkey, description FROM s_core_customergroups ORDER BY id')
        );

        return ArticleTableFields::all($groups, $this->editor->attributeFields($locale));
    }

    /**
     * Test run of one row; nothing is saved.
     *
     * @param array<string, mixed>                                                   $cells        field => cell
     * @param array{decimal: string, emptyCells: string, create: bool, update: bool} $options
     * @param array<string, array<string, mixed>>                                    $fields
     * @param callable(int): bool                                                    $articleFirst whether a row is the first of its article
     *
     * @return array{plan: int, variantId: int, articleId: int, number: string, name: string|null, changes: list<array<string, mixed>>, errors: list<array{field: string, code: string}>, warnings: list<array<string, mixed>>}
     */
    public function check(array $cells, array $options, array $fields, callable $articleFirst): array
    {
        $row = $this->prepare($cells, $options, $fields);
        $result = ['plan' => self::PLAN_ERROR, 'variantId' => 0, 'articleId' => 0, 'number' => $row['number'], 'name' => null, 'changes' => [], 'errors' => $row['errors'], 'warnings' => []];
        if ($row['number'] === '') {
            return $result;
        }
        $variant = $this->variant($row['number']);

        if ($variant === null) {
            if (!$options['create']) {
                return ['plan' => self::PLAN_SKIP, 'errors' => []] + $result;
            }
            $create = $this->createPlan($row['number'], $row['values'], $fields);
            $errors = array_merge($row['errors'], $create['errors']);

            return ['plan' => $errors === [] ? self::PLAN_NEW : self::PLAN_ERROR, 'name' => $create['name'], 'errors' => $errors, 'warnings' => $create['warnings']] + $result;
        }

        $result['variantId'] = $variant['id'];
        $result['articleId'] = $variant['articleId'];
        $result['name'] = $variant['name'];
        if (!$options['update']) {
            return ['plan' => self::PLAN_SKIP, 'errors' => []] + $result;
        }
        $first = $articleFirst($variant['articleId']);
        $update = $this->updatePlan($variant, $row['values'], $fields, $first);
        $preview = $this->editor->preview($variant['id'], $first, $update['operations'], $update['priceLists']);
        $errors = array_merge($row['errors'], $update['errors'], $preview['errors'] ?? [['field' => '', 'code' => 'not_found']]);
        $changes = $preview['changes'] ?? [];

        return [
            'plan' => $errors !== [] ? self::PLAN_ERROR : ($changes !== [] ? self::PLAN_CHANGE : self::PLAN_UNCHANGED),
            'changes' => $changes,
            'errors' => $errors,
            'warnings' => $update['warnings'],
        ] + $result;
    }

    /**
     * Saves one row. "created": new article; "done": changed (backup: values before the change, null without
     * $backup); "unchanged"; "skipped" (option create/update); "failed" with errors, nothing saved.
     *
     * @param array<string, mixed>                                                   $cells
     * @param array{decimal: string, emptyCells: string, create: bool, update: bool} $options
     * @param array<string, array<string, mixed>>                                    $fields
     * @param callable(int): bool                                                    $articleFirst
     *
     * @return array{state: string, variantId: int, articleId: int, backup: array<string, mixed>|null, errors: list<array{field: string, code: string}>, warnings: list<array<string, mixed>>}
     */
    public function apply(array $cells, array $options, array $fields, callable $articleFirst, bool $backup): array
    {
        $row = $this->prepare($cells, $options, $fields);
        $failed = ['state' => 'failed', 'variantId' => 0, 'articleId' => 0, 'backup' => null, 'errors' => $row['errors'], 'warnings' => []];
        if ($row['number'] === '') {
            return $failed;
        }
        $variant = $this->variant($row['number']);

        if ($variant === null) {
            if (!$options['create']) {
                return ['state' => 'skipped', 'errors' => []] + $failed;
            }
            $create = $this->createPlan($row['number'], $row['values'], $fields);
            if ($row['errors'] !== [] || $create['errors'] !== []) {
                return ['errors' => array_merge($row['errors'], $create['errors'])] + $failed;
            }
            $created = $this->create($create['params'], $create['attributes']);
            if ($created['errors'] !== []) {
                return ['errors' => $created['errors']] + $failed;
            }

            return ['state' => 'created', 'variantId' => $created['variantId'], 'articleId' => $created['articleId'], 'warnings' => $create['warnings']] + $failed;
        }

        $failed['variantId'] = $variant['id'];
        $failed['articleId'] = $variant['articleId'];
        if (!$options['update']) {
            return ['state' => 'skipped', 'errors' => []] + $failed;
        }
        $first = $articleFirst($variant['articleId']);
        $update = $this->updatePlan($variant, $row['values'], $fields, $first);
        if ($row['errors'] !== [] || $update['errors'] !== []) {
            return ['errors' => array_merge($row['errors'], $update['errors'])] + $failed;
        }
        $result = $this->editor->apply($variant['id'], $first, $update['operations'], false, $update['priceLists']);

        return [
            'state' => $result['state'],
            'backup' => $backup ? $result['backup'] : null,
            'errors' => $result['errors'],
            'warnings' => array_merge($update['warnings'], $result['warnings']),
        ] + $failed;
    }

    /**
     * Reads the cells of a row: article number and the values of the other fields (null: empty the field).
     *
     * @param array<string, mixed>                                                   $cells
     * @param array{decimal: string, emptyCells: string, create: bool, update: bool} $options
     * @param array<string, array<string, mixed>>                                    $fields
     *
     * @return array{number: string, values: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    private function prepare(array $cells, array $options, array $fields): array
    {
        $errors = [];
        $number = '';
        $key = TableValues::parse('text', $cells[ArticleTableFields::KEY] ?? null, $options['decimal']);
        if (isset($key['value']) && \is_string($key['value']) && trim($key['value']) !== '') {
            $number = trim($key['value']);
        } else {
            $errors[] = ['field' => ArticleTableFields::KEY, 'code' => isset($key['error']) ? $key['error'] : 'required'];
        }

        $values = [];
        foreach ($cells as $name => $cell) {
            $name = (string) $name;
            $field = $fields[$name] ?? null;
            if ($field === null || $name === ArticleTableFields::KEY) {
                continue;
            }
            $parsed = TableValues::parse((string) $field['type'], $cell, $options['decimal']);
            if (isset($parsed['error'])) {
                $errors[] = ['field' => $name, 'code' => $parsed['error']];
            } elseif (isset($parsed['empty'])) {
                if ($options['emptyCells'] === 'clear' && $field['clear'] === true) {
                    $values[$name] = null;
                }
            } else {
                $values[$name] = $parsed['value'];
            }
        }

        return ['number' => $number, 'values' => $values, 'errors' => $errors];
    }

    /**
     * @return array{id: int, articleId: int, main: bool, tax: float, name: string}|null
     */
    private function variant(string $number): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT d.id, d.articleID, a.main_detail_id, a.name, COALESCE(t.tax, 0) AS tax
             FROM s_articles_details d
             INNER JOIN s_articles a ON a.id = d.articleID
             LEFT JOIN s_core_tax t ON t.id = a.taxID
             WHERE d.ordernumber = ?',
            [$number]
        );
        if ($row === false) {
            return null;
        }

        return ['id' => (int) $row['id'], 'articleId' => (int) $row['articleID'], 'main' => (int) $row['id'] === (int) $row['main_detail_id'], 'tax' => (float) $row['tax'], 'name' => (string) $row['name']];
    }

    /**
     * Operations of the mass editing for an existing variant.
     *
     * @param array{id: int, articleId: int, main: bool, tax: float, name: string} $variant
     * @param array<string, mixed>                                                 $values
     * @param array<string, array<string, mixed>>                                  $fields
     *
     * @return array{operations: list<MassEditOperation>, priceLists: array<string, list<array{from: int, price: float}>>, errors: list<array{field: string, code: string}>, warnings: list<array<string, mixed>>}
     */
    private function updatePlan(array $variant, array $values, array $fields, bool $first): array
    {
        $operations = [];
        $priceLists = [];
        $errors = [];
        $warnings = [];
        $legal = [];
        $articleValues = false;

        foreach ($values as $name => $value) {
            $field = $fields[$name];
            $operator = $value === null ? 'clear' : 'set';
            switch ($field['group']) {
                case ArticleTableFields::GROUP_ARTICLE:
                    $articleValues = $articleValues || $name !== 'tax';
                    if ($name === 'tax') {
                        if (\is_float($value) && abs($value - $variant['tax']) > 0.001) {
                            $errors[] = ['field' => $name, 'code' => 'tax_change'];
                        }
                    } elseif ($name === 'supplier') {
                        $supplierId = $this->supplierId((string) $value);
                        if ($supplierId === null) {
                            $errors[] = ['field' => $name, 'code' => 'supplier_unknown'];
                        } else {
                            $operations[] = new MassEditOperation('supplierId', 'set', $supplierId, null, MassEditOperations::SCOPE_ARTICLE, 'id');
                        }
                    } elseif ($name === 'categories') {
                        $ids = \is_array($value) ? array_values(array_filter($value, 'is_int')) : [];
                        if (!$this->categoriesExist($ids)) {
                            $errors[] = ['field' => $name, 'code' => 'option'];
                            break;
                        }
                        $assigned = array_map('intval', $this->connection->fetchFirstColumn('SELECT categoryID FROM s_articles_categories WHERE articleID = ?', [$variant['articleId']]));
                        if ($ids !== []) {
                            $operations[] = new MassEditOperation('categories', 'add', $ids, null, MassEditOperations::SCOPE_ARTICLE, 'ids');
                        }
                        $remove = array_values(array_diff($assigned, $ids));
                        if ($remove !== []) {
                            $operations[] = new MassEditOperation('categories', 'remove', $remove, null, MassEditOperations::SCOPE_ARTICLE, 'ids');
                        }
                    } elseif (\in_array($name, self::ARTICLE_VALUES, true) && (\is_string($value) || \is_bool($value) || $value === null)) {
                        $operations[] = new MassEditOperation($name, $operator, $value, null, MassEditOperations::SCOPE_ARTICLE, (string) $field['type']);
                    }
                    break;
                case ArticleTableFields::GROUP_VARIANT:
                    if (\is_string($value) || \is_bool($value) || \is_int($value) || \is_float($value) || $value === null) {
                        $operations[] = new MassEditOperation($name, $operator, $field['type'] === 'number' && \is_int($value) ? (float) $value : $value, null, MassEditOperations::SCOPE_VARIANT, (string) $field['type']);
                    }
                    break;
                case ArticleTableFields::GROUP_PRICE:
                    $group = (string) $field['customerGroup'];
                    if (str_starts_with($name, ArticleTableFields::PRICE_PREFIX)) {
                        $priceLists[$group] = self::priceList($value);
                    } else {
                        $operations[] = new MassEditOperation('pseudoPrice', $operator, \is_int($value) || \is_float($value) ? round((float) $value, 2) : null, $group, MassEditOperations::SCOPE_PRICE, 'number');
                    }
                    break;
                case ArticleTableFields::GROUP_LEGAL:
                    $legal[(string) $field['legal']] = \is_scalar($value) ? (string) $value : null;
                    break;
                default:
                    $operation = $this->attributeOperation($name, $field, $value, $errors);
                    if ($operation !== null) {
                        $operations[] = $operation;
                    }
            }
        }

        if ($legal !== []) {
            if (!$variant['main']) {
                foreach (array_keys($legal) as $name) {
                    $errors[] = ['field' => ArticleTableFields::LEGAL_PREFIX . $name, 'code' => 'main_variant'];
                }
            } else {
                $checked = ArticleLegalInput::check($legal);
                foreach ($checked['errors'] as $error) {
                    $errors[] = ['field' => ArticleTableFields::LEGAL_PREFIX . $error['field'], 'code' => $error['code']];
                }
                foreach ($checked['values'] as $name => $value) {
                    $attribute = $fields[ArticleTableFields::LEGAL_PREFIX . $name]['attribute'];
                    $operations[] = new MassEditOperation(ArticleFilterFields::ATTRIBUTE_PREFIX . $attribute['name'], $value === null ? 'clear' : 'set', $value, null, MassEditOperations::SCOPE_ATTRIBUTE, (string) $attribute['type'], $attribute);
                }
                foreach (ArticleLegalInput::warnings($checked['values']) as $warning) {
                    $warnings[] = ['field' => ArticleTableFields::LEGAL_PREFIX . $warning['field'], 'code' => $warning['code']];
                }
            }
        }
        if ($articleValues && !$first) {
            $warnings[] = ['field' => '', 'code' => 'article_first'];
        }

        return ['operations' => $operations, 'priceLists' => $priceLists, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Parameters of the article resource for a new article, with the free text fields to save afterwards.
     *
     * @param array<string, mixed>                $values
     * @param array<string, array<string, mixed>> $fields
     *
     * @return array{params: array<string, mixed>, attributes: array<string, mixed>, name: string|null, errors: list<array{field: string, code: string}>, warnings: list<array<string, mixed>>}
     */
    private function createPlan(string $number, array $values, array $fields): array
    {
        $errors = [];
        $warnings = [];
        $body = ['active' => false, 'mainVariant' => ['number' => $number]];
        $prices = [];
        $pseudo = [];
        $attributes = [];
        $legal = [];
        $categories = null;
        $taxRate = 0.0;

        foreach ($values as $name => $value) {
            if ($value === null) {
                // Nothing to empty in a new article
                continue;
            }
            $field = $fields[$name];
            switch ($field['group']) {
                case ArticleTableFields::GROUP_ARTICLE:
                    if ($name === 'tax') {
                        $taxId = \is_float($value) ? $this->taxId($value) : null;
                        if ($taxId === null) {
                            $errors[] = ['field' => $name, 'code' => 'tax_unknown'];
                        } else {
                            $body['taxId'] = $taxId;
                            $taxRate = (float) $value;
                        }
                    } elseif ($name === 'supplier') {
                        $supplierId = $this->supplierId((string) $value);
                        if ($supplierId !== null) {
                            $body['supplierId'] = $supplierId;
                        } else {
                            $body['supplierName'] = $value;
                        }
                    } elseif ($name === 'categories') {
                        $categories = \is_array($value) ? array_values(array_filter($value, 'is_int')) : [];
                        if (!$this->categoriesExist($categories)) {
                            $errors[] = ['field' => $name, 'code' => 'option'];
                        }
                    } else {
                        $body[$name] = $value;
                    }
                    break;
                case ArticleTableFields::GROUP_VARIANT:
                    // The main variant of a new article follows "active" of the article, as on the article page
                    if ($name !== 'variantActive') {
                        $body['mainVariant'][$name] = $field['type'] === 'number' && \is_int($value) ? (float) $value : $value;
                    }
                    break;
                case ArticleTableFields::GROUP_PRICE:
                    $group = (string) $field['customerGroup'];
                    if (str_starts_with($name, ArticleTableFields::PRICE_PREFIX)) {
                        $prices[$group] = self::priceList($value);
                    } elseif (\is_int($value) || \is_float($value)) {
                        $pseudo[$group] = round((float) $value, 2);
                    }
                    break;
                case ArticleTableFields::GROUP_LEGAL:
                    $legal[(string) $field['legal']] = \is_scalar($value) ? (string) $value : null;
                    break;
                default:
                    $operation = $this->attributeOperation($name, $field, $value, $errors);
                    if ($operation !== null) {
                        $attributes[(string) $operation->column()] = $operation->value;
                    }
            }
        }
        foreach (['name', 'tax', 'supplier'] as $required) {
            if (!\array_key_exists($required, $values) && !\in_array($required, array_column($errors, 'field'), true)) {
                $errors[] = ['field' => $required, 'code' => 'required'];
            }
        }

        $checked = $this->input->check($body, null);
        foreach ($checked['errors'] as $error) {
            $field = str_starts_with($error['field'], 'mainVariant.') ? substr($error['field'], 12) : $error['field'];
            $field = match ($field) {
                'taxId' => 'tax',
                'supplierId', 'supplierName' => 'supplier',
                default => $field,
            };
            // Required fields are reported above with the names of the columns
            if (!($error['code'] === 'required' && \in_array($field, ['name', 'tax', 'supplier'], true))) {
                $errors[] = ['field' => $field, 'code' => $error['code']];
            }
        }

        $list = [];
        foreach ($prices as $group => $rows) {
            foreach ($rows as $index => $row) {
                $list[] = ['customerGroupKey' => $group, 'from' => $row['from'], 'price' => round($row['price'], 2), 'pseudoPrice' => $index === 0 ? ($pseudo[$group] ?? null) : null];
            }
        }
        $taxInputs = ArticlePriceRows::taxInputs($this->connection);
        $priceCheck = ArticlePriceInput::check($list, $taxInputs, ArticlePriceRows::requiredGroups($this->connection));
        foreach ($priceCheck['errors'] as $error) {
            $group = preg_match('/^prices\.(\d+)/', $error['field'], $match) === 1 ? ($list[(int) $match[1]]['customerGroupKey'] ?? '') : substr($error['field'], 7);
            $errors[] = ['field' => ArticleTableFields::PRICE_PREFIX . $group, 'code' => $error['code']];
        }
        foreach (ArticlePriceInput::warnings(array_map(static fn (array $row): array => ['customerGroupKey' => $row['customerGroupKey'], 'from' => $row['from'], 'price' => $row['price']], $list)) as $warning) {
            $warnings[] = $warning;
        }

        if ($legal !== []) {
            $legalChecked = ArticleLegalInput::check($legal);
            foreach ($legalChecked['errors'] as $error) {
                $errors[] = ['field' => ArticleTableFields::LEGAL_PREFIX . $error['field'], 'code' => $error['code']];
            }
            foreach ($legalChecked['values'] as $name => $value) {
                if ($value !== null) {
                    $attributes[ArticleLegalInput::COLUMNS[$name]] = $value;
                }
            }
            foreach (ArticleLegalInput::warnings($legalChecked['values']) as $warning) {
                $warnings[] = ['field' => ArticleTableFields::LEGAL_PREFIX . $warning['field'], 'code' => $warning['code']];
            }
        }

        $params = $checked['article'];
        $params['added'] = date('Y-m-d');
        $variant = $checked['variant'];
        // As the article page: the main variant follows "active", the article follows "lastStock"
        $variant['active'] = (bool) ($params['active'] ?? false);
        if (\array_key_exists('lastStock', $variant)) {
            $params['lastStock'] = $variant['lastStock'];
        }
        $variant['prices'] = $priceCheck['errors'] === [] ? ArticlePriceInput::merge($priceCheck['rows'], [], $taxInputs, $taxRate)['prices'] : [];
        $params['mainDetail'] = $variant;
        if ($categories !== null && $categories !== []) {
            $params['categories'] = array_map(static fn (int $id): array => ['id' => $id], $categories);
        }

        return ['params' => $params, 'attributes' => $attributes, 'name' => \is_string($body['name'] ?? null) ? $body['name'] : null, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Creates an article through the resource with its free text fields, in one transaction.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $attributes
     *
     * @return array{articleId: int, variantId: int, errors: list<array{field: string, code: string}>}
     */
    private function create(array $params, array $attributes): array
    {
        $this->connection->beginTransaction();
        try {
            $article = ($this->articles)()->create($params);
            $articleId = (int) $article->getId();
            $variantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$articleId]);
            if ($attributes !== []) {
                $this->attributeForm->persist(ArticleFilterFields::ATTRIBUTE_TABLE, $variantId, $attributes);
            }
            $this->connection->commit();
        } catch (ValidationException $exception) {
            $this->rollBack();
            $errors = [];
            foreach ($exception->getViolations() ?? [] as $violation) {
                $errors[] = ['field' => (string) $violation->getPropertyPath(), 'code' => 'invalid'];
            }

            return ['articleId' => 0, 'variantId' => 0, 'errors' => $errors !== [] ? $errors : [['field' => '', 'code' => 'invalid']]];
        } catch (CustomValidationException) {
            $this->rollBack();

            return ['articleId' => 0, 'variantId' => 0, 'errors' => [['field' => '', 'code' => 'invalid']]];
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
        $this->models->clear();

        return ['articleId' => $articleId, 'variantId' => $variantId, 'errors' => []];
    }

    private function rollBack(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->models->clear();
    }

    /**
     * Operation for a free text field, checked like the attribute form.
     *
     * @param array<string, mixed>                     $field
     * @param list<array{field: string, code: string}> $errors
     */
    private function attributeOperation(string $name, array $field, mixed $value, array &$errors): ?MassEditOperation
    {
        $attribute = $field['attribute'];
        if (!\is_array($attribute)) {
            return null;
        }
        if ($value === null) {
            return new MassEditOperation($name, 'clear', null, null, MassEditOperations::SCOPE_ATTRIBUTE, (string) $attribute['type'], $attribute);
        }
        $checked = FieldValidator::validate($attribute, $value, false);
        if (isset($checked['error'])) {
            $errors[] = ['field' => $name, 'code' => (string) $checked['error']];

            return null;
        }
        $value = $checked['value'];
        if (!\is_bool($value) && !\is_int($value) && !\is_float($value) && !\is_string($value)) {
            $errors[] = ['field' => $name, 'code' => 'type'];

            return null;
        }

        return new MassEditOperation($name, 'set', $value, null, MassEditOperations::SCOPE_ATTRIBUTE, (string) $attribute['type'], $attribute);
    }

    /**
     * @return list<array{from: int, price: float}>
     */
    private static function priceList(mixed $value): array
    {
        $rows = [];
        foreach (\is_array($value) ? $value : [] as $row) {
            if (\is_array($row) && \is_int($row['from'] ?? null) && \is_float($row['price'] ?? null)) {
                $rows[] = ['from' => $row['from'], 'price' => $row['price']];
            }
        }

        return $rows;
    }

    /**
     * Manufacturer by name (case does not matter), or null.
     */
    private function supplierId(string $name): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_articles_supplier WHERE name = ? ORDER BY id LIMIT 1', [trim($name)]);

        return $id === false ? null : (int) $id;
    }

    private function taxId(float $rate): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_core_tax WHERE ABS(tax - ?) < 0.001 ORDER BY id LIMIT 1', [$rate]);

        return $id === false ? null : (int) $id;
    }

    /**
     * @param list<int> $ids
     */
    private function categoriesExist(array $ids): bool
    {
        if ($ids === []) {
            return true;
        }
        $known = $this->connection->fetchFirstColumn('SELECT id FROM s_categories WHERE id IN (?) AND parent IS NOT NULL', [$ids], [ArrayParameterType::INTEGER]);

        return \count($known) === \count($ids);
    }
}
