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
use Shopware\Components\Api\Resource\Variant as VariantResource;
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
 *   is created). With "configurator" the article gets a configurator set with these groups and options (groups and
 *   options that do not exist are created), and the main variant these options.
 * - Unknown article number with "mainNumber" of another variant: a further variant of that article (second stage,
 *   decided 20.12.2026), through the Variant resource like the variants on the article page. The main variant may be
 *   created by an earlier row of the same file. The article needs a configurator of its own (not used by other
 *   articles); "configurator" must name one option for every group of it, a combination that no other variant has.
 *   New options are created and added to the configurator. Fields of the article in such a row are ignored
 *   (warning "variant_article"); without prices the variant gets the prices of the main variant; without
 *   "variantActive" it is created inactive, like new articles.
 * - Existing variants keep their options; "configurator" that differs from them is an error ("configurator_change"),
 *   as is "mainNumber" of another article ("main_number").
 * - Properties ("propertyGroup", "properties", {@see ImportProperties}): fields of the article, taken from its first
 *   row, saved through the article resource like the card "Eigenschaften"; the values before are part of the backup
 *   ("properties"), so that restoring brings them back.
 * - Images ("images", {@see ImportImages}): field of the article as well, saved like the tab "Bilder"; addresses are
 *   downloaded while saving (background run); the images before are part of the backup ("images").
 *
 * - Unit of measure ("unit", {@see ImportUnits}): by short form or name, never created. A base price that would stay
 *   incomplete is a warning ("base_price"), not an error: the article page saves it as well.
 *
 * Error and warning codes per field: those of the checks above and "formula", "boolean", "integer", "number",
 * "date", "prices", "ids" (cells), "required", "supplier_unknown", "tax_unknown", "tax_change", "option" (category),
 * "main_variant" (legal information only at the main variant), "article_first" (warning: article fields of a further
 * row of the same article are ignored), "configurator" and "length" (cell of the options), "main_unknown",
 * "configurator_none", "configurator_shared", "configurator_groups", "configurator_taken", "configurator_change",
 * "main_number", "variant_article" (warning), "unit_unknown", "unit_ambiguous", "base_price" (warning: missing for the
 * base price).
 *
 * @phpstan-type ImportRow array{number: string, mainNumber: string|null, configurator: list<array{group: string, option: string}>|null, propertyGroup: string|null, properties: list<array{option: string, value: string}>|null, images: list<string>|null, values: array<string, mixed>, errors: list<array{field: string, code: string}>}
 * @phpstan-type ImportVariant array{id: int, articleId: int, main: bool, tax: float, name: string}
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

    private readonly ImportConfigurator $configurator;

    private readonly ImportProperties $properties;

    private readonly ImportUnits $units;

    /**
     * Lookups of the current step ({@see self::beginStep()}): variants by article number (lower case, null: not
     * found), the main variant number by article, manufacturers by name, tax rates and categories that exist.
     *
     * @var array<string, ImportVariant|null>
     */
    private array $variantCache = [];

    /**
     * @var array<int, string|null>
     */
    private array $mainNumberCache = [];

    /**
     * @var array<string, int>
     */
    private array $supplierCache = [];

    /**
     * By the tax rate with three decimals ("19.000"; PHP may store such keys as numbers)
     *
     * @var array<int|string, int|null>
     */
    private array $taxCache = [];

    /**
     * @var array<int, true>
     */
    private array $categoryCache = [];

    /**
     * @param Closure(): ArticleResource $articles
     * @param Closure(): VariantResource $variants
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Closure $articles,
        private readonly Closure $variants,
        private readonly ArticleMassEditor $editor,
        private readonly ArticleInput $input,
        private readonly AttributeForm $attributeForm,
        private readonly ImportImages $images,
    ) {
        $this->configurator = new ImportConfigurator($connection);
        $this->properties = new ImportProperties($connection, $articles);
        $this->units = new ImportUnits($connection);
    }

    /**
     * Starts a step of a run: forgets the lookups of earlier steps and loads the variants of $numbers with one query,
     * instead of one query per row. Manufacturers, tax rates and categories are then looked up once per step.
     *
     * @param list<string> $numbers article numbers of the rows of the step
     */
    public function beginStep(array $numbers): void
    {
        $this->variantCache = [];
        $this->mainNumberCache = [];
        $this->supplierCache = [];
        $this->taxCache = [];
        $this->categoryCache = [];
        $this->units->reset();
        $keys = [];
        foreach ($numbers as $number) {
            $number = trim($number);
            // Only numbers whose comparison in the database is plain (no accents, no padding): the others are looked
            // up one by one, with the comparison of the database
            if ($number !== '' && preg_match('/^[A-Za-z0-9._-]+$/', $number) === 1) {
                $keys[strtolower($number)] = $number;
            }
        }
        foreach (array_chunk(array_values($keys), 1000) as $chunk) {
            $exact = [];
            $other = false;
            foreach ($this->connection->fetchAllAssociative(
                'SELECT d.ordernumber, d.id, d.articleID, a.main_detail_id, a.name, COALESCE(t.tax, 0) AS tax
                 FROM s_articles_details d
                 INNER JOIN s_articles a ON a.id = d.articleID
                 LEFT JOIN s_core_tax t ON t.id = a.taxID
                 WHERE d.ordernumber IN (?)',
                [$chunk],
                [ArrayParameterType::STRING]
            ) as $row) {
                $key = strtolower((string) $row['ordernumber']);
                if (isset($keys[$key])) {
                    $exact[$key] = self::variantRow($row);
                } else {
                    $other = true;
                }
            }
            $this->variantCache += $exact;
            if (!$other) {
                // Numbers without a variant are known to be new; otherwise (a variant matched only by the
                // comparison of the database, e.g. trailing spaces) they are looked up one by one
                foreach ($chunk as $number) {
                    if (!\array_key_exists(strtolower($number), $this->variantCache)) {
                        $this->variantCache[strtolower($number)] = null;
                    }
                }
            }
        }
    }

    /**
     * Writes the backup of a changed row back (values of the mass editing and properties). Returns the errors.
     *
     * @param array<mixed> $backup
     *
     * @return list<array{field: string, code: string}>
     */
    public function restore(int $variantId, array $backup): array
    {
        $properties = \is_array($backup['properties'] ?? null) ? $backup['properties'] : null;
        $images = \is_array($backup['images'] ?? null) ? $backup['images'] : null;
        unset($backup['properties'], $backup['images']);
        $errors = $backup !== [] ? $this->editor->restore($variantId, $backup) : [];
        if ($errors !== [] || ($properties === null && $images === null)) {
            return $errors;
        }
        $articleId = $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE id = ?', [$variantId]);
        if ($articleId === false) {
            return [['field' => '', 'code' => 'not_found']];
        }
        if ($properties !== null) {
            $errors = $this->inTransaction('properties', fn () => $this->properties->restore((int) $articleId, $properties));
        }
        if ($errors === [] && $images !== null) {
            $errors = $this->inTransaction('images', fn () => $this->images->restore((int) $articleId, $images));
        }

        return $errors;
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
     * @param array<string, mixed>                                                                         $cells        field => cell
     * @param array{decimal: string, emptyCells: string, create: bool, update: bool}                       $options
     * @param array<string, array<string, mixed>>                                                          $fields
     * @param callable(int): bool                                                                          $articleFirst whether a row is the first of its article
     * @param (callable(string): array{main: bool, groups: list<string>, combinations: list<string>})|null $planned      earlier rows of the file that create
     *                                                                                                                   the main variant of that number or further variants of it
     *
     * @return array{plan: int, variantId: int, articleId: int, number: string, name: string|null, changes: list<array<string, mixed>>, errors: list<array{field: string, code: string}>, warnings: list<array<string, mixed>>, mainNumber: string|null, groups: list<string>|null, combination: string|null, newVariant: bool}
     */
    public function check(array $cells, array $options, array $fields, callable $articleFirst, ?callable $planned = null): array
    {
        $row = $this->prepare($cells, $options, $fields);
        $result = ['plan' => self::PLAN_ERROR, 'variantId' => 0, 'articleId' => 0, 'number' => $row['number'], 'name' => null, 'changes' => [], 'errors' => $row['errors'], 'warnings' => [], 'mainNumber' => null, 'groups' => null, 'combination' => null, 'newVariant' => false];
        if ($row['number'] === '') {
            return $result;
        }
        $variant = $this->variant($row['number']);

        if ($variant === null) {
            if (!$options['create']) {
                return ['plan' => self::PLAN_SKIP, 'errors' => []] + $result;
            }
            $combination = $row['configurator'] !== null ? ImportConfigurator::key($row['configurator']) : null;
            if (self::isNewVariant($row)) {
                $plan = $this->variantPlan($row, $fields, $planned);
                $errors = array_merge($row['errors'], $plan['errors']);

                return [
                    'plan' => $errors === [] ? self::PLAN_NEW : self::PLAN_ERROR,
                    'articleId' => $plan['articleId'],
                    'name' => $plan['name'],
                    'errors' => $errors,
                    'warnings' => self::withoutErrors($plan['warnings'], $errors),
                    'mainNumber' => $row['mainNumber'],
                    'combination' => $combination,
                    'newVariant' => true,
                ] + $result;
            }
            $create = $this->createPlan($row['number'], $row['values'], $fields, $row['configurator'], $row['propertyGroup'], $row['properties'] !== [] ? $row['properties'] : null, $row['images']);
            $errors = array_merge($row['errors'], $create['errors']);

            return [
                'plan' => $errors === [] ? self::PLAN_NEW : self::PLAN_ERROR,
                'name' => $create['name'],
                'errors' => $errors,
                'warnings' => self::withoutErrors($create['warnings'], $errors),
                'mainNumber' => $row['number'],
                'groups' => $row['configurator'] !== null ? ImportConfigurator::groupKeys($row['configurator']) : [],
                'combination' => $combination,
            ] + $result;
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
        $properties = $this->propertyPlan($variant['articleId'], $row, $first, $update['warnings']);
        $images = $this->imagePlan($variant['articleId'], $row, $first, $update['warnings']);
        $errors = array_merge($row['errors'], $this->keepErrors($variant, $row), $update['errors'], $properties['errors'], $images['errors'], isset($preview['errors']) ? self::unitErrors($preview['errors']) : [['field' => '', 'code' => 'not_found']]);
        $changes = $this->unitChanges($preview['changes'] ?? []);
        foreach ([$properties['change'], $images['change']] as $change) {
            if ($change !== null) {
                $changes[] = $change;
            }
        }

        return [
            'plan' => $errors !== [] ? self::PLAN_ERROR : ($changes !== [] ? self::PLAN_CHANGE : self::PLAN_UNCHANGED),
            'changes' => $changes,
            'errors' => $errors,
            'warnings' => self::withoutErrors($update['warnings'], $errors),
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
        try {
            return $this->save($row, $options, $fields, $articleFirst, $backup);
        } finally {
            // Saving may create the variant, its article or a manufacturer, or change the name or tax rate of the
            // article: the next rows look them up again
            $this->forget($row);
        }
    }

    /**
     * @param ImportRow                                                              $row
     * @param array{decimal: string, emptyCells: string, create: bool, update: bool} $options
     * @param array<string, array<string, mixed>>                                    $fields
     * @param callable(int): bool                                                    $articleFirst
     *
     * @return array{state: string, variantId: int, articleId: int, backup: array<string, mixed>|null, errors: list<array{field: string, code: string}>, warnings: list<array<string, mixed>>}
     */
    private function save(array $row, array $options, array $fields, callable $articleFirst, bool $backup): array
    {
        $failed = ['state' => 'failed', 'variantId' => 0, 'articleId' => 0, 'backup' => null, 'errors' => $row['errors'], 'warnings' => []];
        if ($row['number'] === '') {
            return $failed;
        }
        $variant = $this->variant($row['number']);

        if ($variant === null) {
            if (!$options['create']) {
                return ['state' => 'skipped', 'errors' => []] + $failed;
            }
            if (self::isNewVariant($row)) {
                $plan = $this->variantPlan($row, $fields, null);
                if ($row['errors'] !== [] || $plan['errors'] !== []) {
                    return ['errors' => array_merge($row['errors'], $plan['errors'])] + $failed;
                }
                $created = $this->createVariant($plan['params'], $plan['attributes']);
                if ($created['errors'] !== []) {
                    return ['errors' => $created['errors']] + $failed;
                }

                // The article of a new variant is not stored with the row: its article fields are not taken from it
                return ['state' => 'created', 'variantId' => $created['variantId'], 'articleId' => 0, 'warnings' => $plan['warnings']] + $failed;
            }
            $create = $this->createPlan($row['number'], $row['values'], $fields, $row['configurator'], $row['propertyGroup'], $row['properties'] !== [] ? $row['properties'] : null, $row['images']);
            if ($row['errors'] !== [] || $create['errors'] !== []) {
                return ['errors' => array_merge($row['errors'], $create['errors'])] + $failed;
            }
            if ($create['images'] !== []) {
                // Downloads before the article is created; a failed download creates nothing
                $media = $this->images->media($create['images']);
                if ($media['errors'] !== []) {
                    return ['errors' => $media['errors']] + $failed;
                }
                $create['params']['images'] = ImportImages::createParams($media['mediaIds']);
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
        $keep = $this->keepErrors($variant, $row);
        $properties = $this->propertyPlan($variant['articleId'], $row, $first, $update['warnings']);
        $images = $this->imagePlan($variant['articleId'], $row, $first, $update['warnings']);
        if ($row['errors'] !== [] || $keep !== [] || $update['errors'] !== [] || $properties['errors'] !== [] || $images['errors'] !== []) {
            return ['errors' => array_merge($row['errors'], $keep, $update['errors'], $properties['errors'], $images['errors'])] + $failed;
        }
        // Downloads before anything is saved: a failed download leaves the row unchanged
        $mediaIds = null;
        if ($images['changed']) {
            $media = $this->images->media($images['items']);
            if ($media['errors'] !== []) {
                return ['errors' => $media['errors']] + $failed;
            }
            $mediaIds = $media['mediaIds'];
        }
        // Properties and images first: if the other fields cannot be saved, they are written back
        $extra = [];
        if ($properties['params'] !== null) {
            $saved = $this->inTransaction('properties', fn () => $this->properties->save($variant['articleId'], (array) $properties['params']));
            if ($saved !== []) {
                return ['errors' => $saved] + $failed;
            }
            $extra['properties'] = $properties['backup'];
        }
        if ($mediaIds !== null) {
            $saved = $this->inTransaction('images', fn () => $this->images->save($variant['articleId'], $mediaIds));
            if ($saved !== []) {
                if ($extra !== []) {
                    $this->restore($variant['id'], $extra);
                }

                return ['errors' => $saved] + $failed;
            }
            $extra['images'] = $images['backup'];
        }
        $extra = array_filter($extra, static fn (mixed $value): bool => $value !== null);
        $result = $this->editor->apply($variant['id'], $first, $update['operations'], false, $update['priceLists']);
        if ($extra !== []) {
            if ($result['state'] === 'failed') {
                $this->restore($variant['id'], $extra);
            } else {
                $result['state'] = 'done';
                $result['backup'] = ($result['backup'] ?? []) + $extra;
            }
        }

        return [
            'state' => $result['state'],
            'backup' => $backup ? $result['backup'] : null,
            'errors' => self::unitErrors($result['errors']),
            'warnings' => array_merge($update['warnings'], $result['warnings']),
        ] + $failed;
    }

    /**
     * Forgets the lookups that saving $row may have changed.
     *
     * @param ImportRow $row
     */
    private function forget(array $row): void
    {
        $articleIds = [];
        foreach ([$row['number'], (string) $row['mainNumber']] as $number) {
            $key = strtolower(trim($number));
            if (isset($this->variantCache[$key])) {
                $articleIds[] = $this->variantCache[$key]['articleId'];
            }
            unset($this->variantCache[$key]);
        }
        foreach ($articleIds as $articleId) {
            unset($this->mainNumberCache[$articleId]);
            foreach ($this->variantCache as $key => $variant) {
                if ($variant !== null && $variant['articleId'] === $articleId) {
                    unset($this->variantCache[$key]);
                }
            }
        }
    }

    /**
     * Reads the cells of a row: article number, number of the main variant, configurator options and the values of
     * the other fields (null: empty the field).
     *
     * @param array<string, mixed>                                                   $cells
     * @param array{decimal: string, emptyCells: string, create: bool, update: bool} $options
     * @param array<string, array<string, mixed>>                                    $fields
     *
     * @return ImportRow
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
        $mainNumber = null;
        $configurator = null;
        $propertyGroup = null;
        $properties = null;
        $images = null;
        foreach ($cells as $name => $cell) {
            $name = (string) $name;
            $field = $fields[$name] ?? null;
            if ($field === null || $name === ArticleTableFields::KEY) {
                continue;
            }
            $parsed = TableValues::parse((string) $field['type'], $cell, $options['decimal']);
            if ($name === 'images') {
                if (isset($parsed['error'])) {
                    $errors[] = ['field' => $name, 'code' => $parsed['error']];
                } elseif (isset($parsed['empty'])) {
                    if ($options['emptyCells'] === 'clear') {
                        $images = [];
                    }
                } elseif (\is_string($parsed['value'])) {
                    $refs = ImportImages::parse($parsed['value']);
                    if (isset($refs['error'])) {
                        $errors[] = ['field' => $name, 'code' => $refs['error']];
                    } else {
                        $images = $refs['refs'];
                    }
                }
                continue;
            }
            if ($name === 'propertyGroup' || $name === 'properties') {
                if (isset($parsed['error'])) {
                    $errors[] = ['field' => $name, 'code' => $parsed['error']];
                } elseif (isset($parsed['empty'])) {
                    if ($name === 'properties' && $options['emptyCells'] === 'clear') {
                        $properties = [];
                    }
                } elseif (\is_string($parsed['value'])) {
                    if ($name === 'propertyGroup') {
                        $propertyGroup = trim($parsed['value']);
                    } else {
                        $propertyValues = ImportProperties::parse($parsed['value']);
                        if (isset($propertyValues['error'])) {
                            $errors[] = ['field' => $name, 'code' => $propertyValues['error']];
                        } else {
                            $properties = $propertyValues['values'];
                        }
                    }
                }
                continue;
            }
            if ($name === 'mainNumber' || $name === 'configurator') {
                // Not saved as fields: they say which variant a row creates
                if (isset($parsed['error'])) {
                    $errors[] = ['field' => $name, 'code' => $parsed['error']];
                } elseif (isset($parsed['value']) && \is_string($parsed['value']) && trim($parsed['value']) !== '') {
                    if ($name === 'mainNumber') {
                        $mainNumber = trim($parsed['value']);
                    } else {
                        $combination = ImportConfigurator::parse($parsed['value']);
                        if (isset($combination['error'])) {
                            $errors[] = ['field' => $name, 'code' => $combination['error']];
                        } else {
                            $configurator = $combination['options'];
                        }
                    }
                }
                continue;
            }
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

        return ['number' => $number, 'mainNumber' => $mainNumber, 'configurator' => $configurator, 'propertyGroup' => $propertyGroup, 'properties' => $properties, 'images' => $images, 'values' => $values, 'errors' => $errors];
    }

    /**
     * Whether a row with an unknown number creates a further variant (the number of another main variant is given).
     *
     * @param ImportRow $row
     */
    private static function isNewVariant(array $row): bool
    {
        return $row['mainNumber'] !== null && mb_strtolower($row['mainNumber']) !== mb_strtolower($row['number']);
    }

    /**
     * Properties of an existing article: planned from the first row of the article, a warning ("article_first") for
     * the cells of further rows.
     *
     * @param ImportRow                  $row
     * @param list<array<string, mixed>> $warnings
     *
     * @return array{params: array<string, mixed>|null, backup: array{groupId: int|null, valueIds: list<int>}|null, change: array<string, mixed>|null, errors: list<array{field: string, code: string}>}
     */
    private function propertyPlan(int $articleId, array $row, bool $first, array &$warnings): array
    {
        if ($row['propertyGroup'] === null && $row['properties'] === null) {
            return ['params' => null, 'backup' => null, 'change' => null, 'errors' => []];
        }
        if (!$first) {
            foreach (['propertyGroup', 'properties'] as $name) {
                if ($row[$name] !== null) {
                    $warnings[] = ['field' => $name, 'code' => 'article_first'];
                }
            }

            return ['params' => null, 'backup' => null, 'change' => null, 'errors' => []];
        }

        return $this->properties->plan($articleId, $row['propertyGroup'], $row['properties']);
    }

    /**
     * Images of an existing article: planned from the first row of the article, a warning ("article_first") for the
     * cell of further rows.
     *
     * @param ImportRow                  $row
     * @param list<array<string, mixed>> $warnings
     *
     * @return array{items: list<array{ref: string, mediaId: int|null}>, changed: bool, backup: list<array{mediaId: int, description: string}>|null, change: array<string, mixed>|null, errors: list<array{field: string, code: string}>}
     */
    private function imagePlan(int $articleId, array $row, bool $first, array &$warnings): array
    {
        if ($row['images'] !== null && !$first) {
            $warnings[] = ['field' => 'images', 'code' => 'article_first'];
        }

        return $this->images->plan($articleId, $first ? $row['images'] : null);
    }

    /**
     * Saves properties or images of an existing article in one transaction. Returns the errors (code "invalid" with
     * $field when the resource refuses).
     *
     * @param callable(): void $save
     *
     * @return list<array{field: string, code: string}>
     */
    private function inTransaction(string $field, callable $save): array
    {
        $this->connection->beginTransaction();
        try {
            $save();
            $this->connection->commit();
        } catch (ValidationException|CustomValidationException) {
            $this->rollBack();

            return [['field' => $field, 'code' => 'invalid']];
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
        $this->models->clear();

        return [];
    }

    /**
     * Errors of an existing variant whose row names other options or another article: the import does not change
     * them (the article page does).
     *
     * @param ImportVariant $variant
     * @param ImportRow     $row
     *
     * @return list<array{field: string, code: string}>
     */
    private function keepErrors(array $variant, array $row): array
    {
        $errors = [];
        if ($row['configurator'] !== null) {
            $current = $this->configurator->variantOptions([$variant['id']])[$variant['id']] ?? [];
            if (ImportConfigurator::key($current) !== ImportConfigurator::key($row['configurator'])) {
                $errors[] = ['field' => 'configurator', 'code' => 'configurator_change'];
            }
        }
        if ($row['mainNumber'] !== null) {
            if (!\array_key_exists($variant['articleId'], $this->mainNumberCache)) {
                $main = $this->connection->fetchOne(
                    'SELECT m.ordernumber FROM s_articles a INNER JOIN s_articles_details m ON m.id = a.main_detail_id WHERE a.id = ?',
                    [$variant['articleId']]
                );
                $this->mainNumberCache[$variant['articleId']] = \is_string($main) ? $main : null;
            }
            $main = $this->mainNumberCache[$variant['articleId']];
            if (!\is_string($main) || mb_strtolower($main) !== mb_strtolower($row['mainNumber'])) {
                $errors[] = ['field' => 'mainNumber', 'code' => 'main_number'];
            }
        }

        return $errors;
    }

    /**
     * @return ImportVariant|null
     */
    private function variant(string $number): ?array
    {
        $key = strtolower(trim($number));
        if (\array_key_exists($key, $this->variantCache)) {
            return $this->variantCache[$key];
        }
        $row = $this->connection->fetchAssociative(
            'SELECT d.id, d.articleID, a.main_detail_id, a.name, COALESCE(t.tax, 0) AS tax
             FROM s_articles_details d
             INNER JOIN s_articles a ON a.id = d.articleID
             LEFT JOIN s_core_tax t ON t.id = a.taxID
             WHERE d.ordernumber = ?',
            [$number]
        );

        return $row === false ? null : self::variantRow($row);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return ImportVariant
     */
    private static function variantRow(array $row): array
    {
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
        $unitError = false;
        // Unit, content and reference unit belong together: those without a column are read
        $basePrice = array_intersect(ImportUnits::BASE_PRICE_FIELDS, array_keys($values)) !== [] ? $this->storedBasePrice($variant['id']) : null;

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
                    if ($name === 'unit') {
                        $unit = \is_string($value) ? $this->units->find($value, $basePrice['unit'] ?? null) : ['id' => null];
                        if (isset($unit['error'])) {
                            $errors[] = ['field' => $name, 'code' => $unit['error']];
                            $unitError = true;
                        } else {
                            $operations[] = new MassEditOperation('unitId', $operator, $unit['id'], null, MassEditOperations::SCOPE_VARIANT, 'id');
                            $basePrice['unit'] = $unit['id'];
                        }
                        break;
                    }
                    if ($name === 'purchaseUnit' || $name === 'referenceUnit') {
                        $basePrice[$name] = \is_int($value) || \is_float($value) ? (float) $value : null;
                    }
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
        if ($basePrice !== null) {
            array_push($warnings, ...self::basePriceWarnings($unitError || ($basePrice['unit'] ?? null) !== null, $basePrice));
        }
        if ($articleValues && !$first) {
            $warnings[] = ['field' => '', 'code' => 'article_first'];
        }

        return ['operations' => $operations, 'priceLists' => $priceLists, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Unit (null without one or if it no longer exists), content and reference unit of a variant.
     *
     * @return array{unit: int|null, purchaseUnit: float|null, referenceUnit: float|null}
     */
    private function storedBasePrice(int $variantId): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT u.id AS unit_id, d.purchaseunit, d.referenceunit FROM s_articles_details d LEFT JOIN s_core_units u ON u.id = d.unitID WHERE d.id = ?',
            [$variantId]
        );

        return [
            'unit' => isset($row['unit_id']) ? (int) $row['unit_id'] : null,
            'purchaseUnit' => isset($row['purchaseunit']) ? (float) $row['purchaseunit'] : null,
            'referenceUnit' => isset($row['referenceunit']) ? (float) $row['referenceunit'] : null,
        ];
    }

    /**
     * Warnings for the fields missing for a base price. A unit that was not found counts as given: it is an error of
     * its own.
     *
     * @param array<string, mixed> $values
     *
     * @return list<array{field: string, code: string}>
     */
    private static function basePriceWarnings(bool $unit, array $values): array
    {
        $number = static fn (mixed $value): ?float => \is_int($value) || \is_float($value) ? (float) $value : null;

        return array_map(
            static fn (string $field): array => ['field' => $field, 'code' => 'base_price'],
            ImportUnits::missing($unit, $number($values['purchaseUnit'] ?? null), $number($values['referenceUnit'] ?? null))
        );
    }

    /**
     * Without the base price warnings of fields that have an error: the value is not missing, but wrong.
     *
     * @param list<array<string, mixed>>               $warnings
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<array<string, mixed>>
     */
    private static function withoutErrors(array $warnings, array $errors): array
    {
        $fields = array_column($errors, 'field');

        return array_values(array_filter($warnings, static fn (array $warning): bool => $warning['code'] !== 'base_price' || !\in_array($warning['field'], $fields, true)));
    }

    /**
     * Unit of a new variant as "unitId" of the fields of the article page, or an error.
     *
     * @param array<string, mixed>                     $body
     * @param list<array{field: string, code: string}> $errors
     */
    private function newUnit(mixed $value, array &$body, array &$errors): void
    {
        $unit = $this->units->find(\is_scalar($value) ? (string) $value : '');
        if (isset($unit['error'])) {
            $errors[] = ['field' => 'unit', 'code' => $unit['error']];
        } else {
            $body['unitId'] = $unit['id'];
        }
    }

    /**
     * Changes with the unit as the file names it instead of its id.
     *
     * @param list<array<string, mixed>> $changes
     *
     * @return list<array<string, mixed>>
     */
    private function unitChanges(array $changes): array
    {
        return array_map(fn (array $change): array => $change['field'] === 'unitId' ? [
            'field' => 'unit',
            'before' => $this->units->text(\is_int($change['before']) ? $change['before'] : null),
            'after' => $this->units->text(\is_int($change['after']) ? $change['after'] : null),
        ] : $change, $changes);
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<array{field: string, code: string}>
     */
    private static function unitErrors(array $errors): array
    {
        return array_map(static fn (array $error): array => $error['field'] === 'unitId' ? ['field' => 'unit', 'code' => $error['code']] : $error, $errors);
    }

    /**
     * Parameters of the article resource for a new article, with the free text fields to save afterwards.
     *
     * @param array<string, mixed>                            $values
     * @param array<string, array<string, mixed>>             $fields
     * @param list<array{group: string, option: string}>|null $configurator   options of the main variant
     * @param list<array{option: string, value: string}>|null $propertyValues
     * @param list<string>|null                               $images
     *
     * @return array{params: array<string, mixed>, attributes: array<string, mixed>, images: list<array{ref: string, mediaId: int|null}>, name: string|null, errors: list<array{field: string, code: string}>, warnings: list<array<string, mixed>>}
     */
    private function createPlan(string $number, array $values, array $fields, ?array $configurator = null, ?string $propertyGroup = null, ?array $propertyValues = null, ?array $images = null): array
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
                    if ($name === 'unit') {
                        $this->newUnit($value, $body['mainVariant'], $errors);
                    } elseif ($name !== 'variantActive') {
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
                'unitId' => 'unit',
                default => $field,
            };
            // Required fields are reported above with the names of the columns
            if (!($error['code'] === 'required' && \in_array($field, ['name', 'tax', 'supplier'], true))) {
                $errors[] = ['field' => $field, 'code' => $error['code']];
            }
        }

        array_push($warnings, ...self::basePriceWarnings(isset($values['unit']), $values));

        $priceCheck = $this->priceCheck(self::priceRows($prices, $pseudo), $taxRate);
        array_push($errors, ...$priceCheck['errors']);
        array_push($warnings, ...$priceCheck['warnings']);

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
        $variant['prices'] = $priceCheck['prices'];
        if ($configurator !== null) {
            // Groups and options by their ids where they exist, so that the resource does not rename them
            $resolved = $this->configurator->resolve($configurator);
            $groups = [];
            foreach ($resolved as $option) {
                $groups[] = $option['groupId'] !== null
                    ? ['id' => $option['groupId'], 'options' => [$option['optionId'] !== null ? ['id' => $option['optionId']] : ['name' => $option['option']]]]
                    : ['name' => $option['group'], 'options' => [['name' => $option['option']]]];
            }
            $params['configuratorSet'] = ['groups' => $groups];
            $variant['configuratorOptions'] = $resolved;
        }
        $params['mainDetail'] = $variant;
        $properties = $this->properties->plan(null, $propertyGroup, $propertyValues);
        array_push($errors, ...$properties['errors']);
        $imagePlan = $this->images->plan(null, $images !== [] ? $images : null);
        array_push($errors, ...$imagePlan['errors']);
        if ($properties['params'] !== null) {
            $params += $properties['params'];
        }
        if ($categories !== null && $categories !== []) {
            $params['categories'] = array_map(static fn (int $id): array => ['id' => $id], $categories);
        }

        return ['params' => $params, 'attributes' => $attributes, 'images' => $imagePlan['items'], 'name' => \is_string($body['name'] ?? null) ? $body['name'] : null, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Parameters of the Variant resource for a further variant of an article, with the free text fields to save
     * afterwards. $planned: in the test run, earlier rows of the file that create the main variant or other variants
     * of it (null when saving: they exist then).
     *
     * @param ImportRow                                                                                    $row
     * @param array<string, array<string, mixed>>                                                          $fields
     * @param (callable(string): array{main: bool, groups: list<string>, combinations: list<string>})|null $planned
     *
     * @return array{params: array<string, mixed>, attributes: array<string, mixed>, articleId: int, name: string|null, errors: list<array{field: string, code: string}>, warnings: list<array<string, mixed>>}
     */
    private function variantPlan(array $row, array $fields, ?callable $planned): array
    {
        $errors = [];
        $warnings = [];
        $mainNumber = (string) $row['mainNumber'];
        $earlier = $planned !== null ? $planned($mainNumber) : ['main' => false, 'groups' => [], 'combinations' => []];
        $main = $this->variant($mainNumber);
        $plan = ['params' => [], 'attributes' => [], 'articleId' => 0, 'name' => null, 'errors' => [], 'warnings' => []];

        $setGroups = null;
        $combinations = array_fill_keys($earlier['combinations'], true);
        $configurator = null;
        if ($main !== null) {
            $plan['articleId'] = $main['articleId'];
            $plan['name'] = $main['name'];
            $configurator = $this->configurator->article($main['articleId']);
            if ($configurator['setId'] <= 0) {
                $errors[] = ['field' => 'mainNumber', 'code' => 'configurator_none'];
            } elseif ($configurator['shared']) {
                $errors[] = ['field' => 'mainNumber', 'code' => 'configurator_shared'];
            } else {
                $setGroups = array_keys($configurator['groups']);
                $combinations += $configurator['combinations'];
            }
        } elseif ($earlier['main']) {
            // Created by an earlier row: its configurator is known from the test run of that row
            $setGroups = $earlier['groups'];
            if ($setGroups === []) {
                $errors[] = ['field' => 'mainNumber', 'code' => 'configurator_none'];
                $setGroups = null;
            }
        } else {
            $errors[] = ['field' => 'mainNumber', 'code' => 'main_unknown'];
        }

        $options = [];
        if ($row['configurator'] === null) {
            $errors[] = ['field' => 'configurator', 'code' => 'required'];
        } elseif ($setGroups !== null) {
            $given = ImportConfigurator::groupKeys($row['configurator']);
            $expected = $setGroups;
            sort($expected);
            if ($given !== $expected) {
                $errors[] = ['field' => 'configurator', 'code' => 'configurator_groups'];
            } elseif (isset($combinations[ImportConfigurator::key($row['configurator'])])) {
                $errors[] = ['field' => 'configurator', 'code' => 'configurator_taken'];
            } elseif ($configurator !== null) {
                foreach ($row['configurator'] as $option) {
                    $group = $configurator['groups'][mb_strtolower($option['group'])];
                    $known = $group['options'][mb_strtolower($option['option'])] ?? null;
                    $options[] = ['groupId' => $group['id'], 'group' => $group['name'], 'optionId' => $known['id'] ?? null, 'option' => $known['name'] ?? $option['option']];
                }
            }
        }

        foreach (['propertyGroup', 'properties', 'images'] as $name) {
            if ($row[$name] !== null) {
                $warnings[] = ['field' => $name, 'code' => 'variant_article'];
            }
        }
        $variantBody = ['number' => $row['number']];
        $prices = [];
        $pseudo = [];
        $attributes = [];
        $active = false;
        foreach ($row['values'] as $name => $value) {
            if ($value === null) {
                continue;
            }
            $field = $fields[$name];
            switch ($field['group']) {
                case ArticleTableFields::GROUP_ARTICLE:
                    $warnings[] = ['field' => $name, 'code' => 'variant_article'];
                    break;
                case ArticleTableFields::GROUP_VARIANT:
                    if ($name === 'variantActive') {
                        $active = $value === true;
                    } elseif ($name === 'unit') {
                        $this->newUnit($value, $variantBody, $errors);
                    } else {
                        $variantBody[$name] = $field['type'] === 'number' && \is_int($value) ? (float) $value : $value;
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
                    $errors[] = ['field' => $name, 'code' => 'main_variant'];
                    break;
                default:
                    $operation = $this->attributeOperation($name, $field, $value, $errors);
                    if ($operation !== null) {
                        $attributes[(string) $operation->column()] = $operation->value;
                    }
            }
        }

        // The checks of the main variant on the article page; the fields of the article are not part of this row
        $checked = $this->input->check(['mainVariant' => $variantBody], null);
        foreach ($checked['errors'] as $error) {
            if (str_starts_with($error['field'], 'mainVariant.')) {
                $errors[] = ['field' => $error['field'] === 'mainVariant.unitId' ? 'unit' : substr($error['field'], 12), 'code' => $error['code']];
            }
        }
        array_push($warnings, ...self::basePriceWarnings(isset($row['values']['unit']), $row['values']));

        $priceRows = self::priceRows($prices, $pseudo);
        if ($priceRows === [] && $main !== null) {
            // As the variants generated on the article page: the prices of the main variant
            $priceRows = array_map(static fn (array $price): array => [
                'customerGroupKey' => $price['customerGroupKey'],
                'from' => $price['from'],
                'price' => round($price['price'], 2),
                'pseudoPrice' => $price['pseudoPrice'] !== null ? round($price['pseudoPrice'], 2) : null,
            ], ArticlePriceRows::shown($this->connection, $main['id'], $main['tax']));
        }
        $priceCheck = ['prices' => [], 'errors' => [], 'warnings' => []];
        if ($priceRows !== [] || $main !== null) {
            $priceCheck = $this->priceCheck($priceRows, $main['tax'] ?? 0.0);
        }
        array_push($errors, ...$priceCheck['errors']);
        array_push($warnings, ...$priceCheck['warnings']);

        $params = $checked['variant'];
        $params['articleId'] = $plan['articleId'];
        $params['number'] = $row['number'];
        $params['active'] = $active;
        $params['prices'] = $priceCheck['prices'];
        $params['configuratorOptions'] = $options;

        return ['params' => $params, 'attributes' => $attributes, 'errors' => $errors, 'warnings' => $warnings] + $plan;
    }

    /**
     * Price rows for {@see ArticlePriceInput::check()} from the price lists and pseudo prices of a row.
     *
     * @param array<string, list<array{from: int, price: float}>> $prices
     * @param array<string, float>                                $pseudo
     *
     * @return list<array{customerGroupKey: string, from: int, price: float, pseudoPrice: float|null}>
     */
    private static function priceRows(array $prices, array $pseudo): array
    {
        $list = [];
        foreach ($prices as $group => $rows) {
            foreach ($rows as $index => $row) {
                $list[] = ['customerGroupKey' => $group, 'from' => $row['from'], 'price' => round($row['price'], 2), 'pseudoPrice' => $index === 0 ? ($pseudo[$group] ?? null) : null];
            }
        }

        return $list;
    }

    /**
     * Checks the prices of a new variant like the article page (customer groups of the shops required) and returns
     * them for the resource.
     *
     * @param list<array{customerGroupKey: string, from: int, price: float, pseudoPrice: float|null}> $list
     *
     * @return array{prices: list<array<string, mixed>>, errors: list<array{field: string, code: string}>, warnings: list<array<string, mixed>>}
     */
    private function priceCheck(array $list, float $taxRate): array
    {
        $errors = [];
        $taxInputs = ArticlePriceRows::taxInputs($this->connection);
        $checked = ArticlePriceInput::check($list, $taxInputs, ArticlePriceRows::requiredGroups($this->connection));
        foreach ($checked['errors'] as $error) {
            $group = preg_match('/^prices\.(\d+)/', $error['field'], $match) === 1 ? ($list[(int) $match[1]]['customerGroupKey'] ?? '') : substr($error['field'], 7);
            $errors[] = ['field' => ArticleTableFields::PRICE_PREFIX . $group, 'code' => $error['code']];
        }
        $warnings = ArticlePriceInput::warnings(array_map(static fn (array $row): array => ['customerGroupKey' => $row['customerGroupKey'], 'from' => $row['from'], 'price' => $row['price']], $list));

        return [
            'prices' => $checked['errors'] === [] ? ArticlePriceInput::merge($checked['rows'], [], $taxInputs, $taxRate)['prices'] : [],
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    /**
     * Creates a further variant through the Variant resource with its free text fields, in one transaction; new
     * options are added to the configurator of the article.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $attributes
     *
     * @return array{variantId: int, errors: list<array{field: string, code: string}>}
     */
    private function createVariant(array $params, array $attributes): array
    {
        $this->connection->beginTransaction();
        try {
            $variant = ($this->variants)()->create($params);
            $variantId = (int) $variant->getId();
            $this->configurator->addToSet((int) $params['articleId'], $variantId);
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

            return ['variantId' => 0, 'errors' => $errors !== [] ? $errors : [['field' => '', 'code' => 'invalid']]];
        } catch (CustomValidationException) {
            $this->rollBack();

            return ['variantId' => 0, 'errors' => [['field' => '', 'code' => 'invalid']]];
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
        $this->models->clear();

        return ['variantId' => $variantId, 'errors' => []];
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
        $name = trim($name);
        $key = mb_strtolower($name);
        if (isset($this->supplierCache[$key])) {
            return $this->supplierCache[$key];
        }
        $id = $this->connection->fetchOne('SELECT id FROM s_articles_supplier WHERE name = ? ORDER BY id LIMIT 1', [$name]);
        if ($id === false) {
            // Not kept: saving an earlier row of the step may create it
            return null;
        }

        return $this->supplierCache[$key] = (int) $id;
    }

    private function taxId(float $rate): ?int
    {
        $key = number_format($rate, 3, '.', '');
        if (!\array_key_exists($key, $this->taxCache)) {
            $id = $this->connection->fetchOne('SELECT id FROM s_core_tax WHERE ABS(tax - ?) < 0.001 ORDER BY id LIMIT 1', [$rate]);
            $this->taxCache[$key] = $id === false ? null : (int) $id;
        }

        return $this->taxCache[$key];
    }

    /**
     * @param list<int> $ids
     */
    private function categoriesExist(array $ids): bool
    {
        $missing = array_values(array_unique(array_filter($ids, fn (int $id): bool => !isset($this->categoryCache[$id]))));
        if ($missing === []) {
            return true;
        }
        $known = $this->connection->fetchFirstColumn('SELECT id FROM s_categories WHERE id IN (?) AND parent IS NOT NULL', [$missing], [ArrayParameterType::INTEGER]);
        foreach ($known as $id) {
            $this->categoryCache[(int) $id] = true;
        }

        return \count($known) === \count($missing);
    }
}
