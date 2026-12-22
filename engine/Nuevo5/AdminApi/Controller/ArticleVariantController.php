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
use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Article\ArticleConfigurator;
use Nuevo5\AdminApi\Article\VariantCombinations;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\ArticleInput;
use Nuevo5\AdminApi\Form\ArticlePriceInput;
use Nuevo5\AdminApi\Form\ArticlePriceRows;
use Nuevo5\AdminApi\Form\ArticleVariantInput;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\AttributeBundle\Service\DataLoaderInterface;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Variant as VariantResource;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article as Product;
use Shopware\Models\Article\Detail;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Throwable;

/**
 * Variants of an article (step C3c6, docs/BACKEND-ARCHITEKTUR.md), as the tab "Varianten" of the Ext JS article
 * module: list, editing one or several variants (number, active, stock, prices with graduated prices, EAN, weight,
 * delivery time and the other fields of a variant), main variant, deleting, generating the variants of the
 * configurator in steps, new numbers and taking over the data of the main variant ("Stammdaten übernehmen").
 *
 * Saving goes through the REST resources (Variant, for the main variant Article with "mainDetail" as on the article
 * page), deleting through the Variant resource, so that the Doctrine events run as for the Ext JS backend (cache,
 * price history R7, search, plugins). The prices of a variant use the logic of the article page (ArticlePriceInput,
 * ArticlePriceRows): stored rows are kept by customer group and quantity.
 *
 * Generating runs in steps like the indexing of the Customer Streams (decided 19.12.2026; the queue of the core
 * follows with C4). A step handles "limit" combinations from "offset"; the answer gives the next offset. Before the
 * first step, GET /articles/{id}/variants/generation tells the number of combinations; above CONFIRM_ABOVE the first
 * step needs "confirmed", above MAX_COMBINATIONS generating is refused.
 *
 * Plugins: the filter event of the Ext JS module (FILTER_EVENT) is fired for every generated variant (decided
 * 19.12.2026), with the data in the format of the Variant resource.
 *
 * Images per variant: the rules of the article images (step C3c5) are applied to the variants of each step through
 * Article::generateVariantImages, as after saving the images.
 *
 * Privileges of the resource "article": "read" to read, "save" to change and generate, "delete" to delete variants
 * (as the article overview, C3c1). The Ext JS controller checked no privilege for these actions.
 */
final class ArticleVariantController
{
    public const ATTRIBUTE_TABLE = 's_articles_attributes';

    /**
     * From this number of combinations the first step of the generation needs "confirmed".
     */
    public const CONFIRM_ABOVE = 250;

    /**
     * Upper limit for one configurator (the Ext JS module had none; a large cross product overloads the shop).
     */
    public const MAX_COMBINATIONS = 10000;

    /**
     * Fields of the variant list that can be changed for several variants at once (POST …/variants/batch).
     */
    /**
     * Filter event of the Ext JS module (Shopware_Controllers_Backend_Article::createConfiguratorVariantsAction), fired
     * for every variant generated, so that plugins can change its data.
     */
    public const FILTER_EVENT = 'Shopware_Controllers_Article_CreateConfiguratorVariants_FilterData';

    public const BATCH_FIELDS = ['number', 'additionalText', 'active', 'inStock', 'stockMin', 'ean', 'weight', 'shippingTime', 'supplierNumber', 'purchasePrice', 'lastStock', 'shippingFree'];

    private const IDS = ['id' => '[1-9][0-9]{0,9}', 'variantId' => '[1-9][0-9]{0,9}'];

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Fields of "Stammdaten übernehmen" (Shopware_Controllers_Backend_Article::getMappingData): s_articles_details
     * column => field of the resource.
     */
    private const SETTINGS = [
        'suppliernumber' => 'supplierNumber', 'weight' => 'weight', 'stockmin' => 'stockMin', 'ean' => 'ean',
        'minpurchase' => 'minPurchase', 'purchasesteps' => 'purchaseSteps', 'maxpurchase' => 'maxPurchase',
        'releasedate' => 'releaseDate', 'shippingtime' => 'shippingTime', 'shippingfree' => 'shippingFree',
        'width' => 'width', 'height' => 'height', 'length' => 'len', 'laststock' => 'lastStock',
    ];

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
        private readonly ArticleConfigurator $configurator,
        private readonly DataLoaderInterface $attributeLoader,
        private readonly DataPersisterInterface $attributePersister,
        private readonly Shopware_Components_Translation $translation,
        private readonly Enlight_Event_EventManager $events,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'd.id', ListColumn::TYPE_INTEGER),
            new ListColumn('number', 'd.ordernumber', searchable: true),
            new ListColumn('additionalText', 'd.additionaltext', searchable: true),
            new ListColumn('active', 'd.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('mainVariant', '(d.kind = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('inStock', 'd.instock', ListColumn::TYPE_INTEGER),
            new ListColumn('price', 'p.price', filterable: false),
            new ListColumn('ean', 'd.ean', searchable: true, operators: ['eq', 'contains']),
            new ListColumn('weight', 'd.weight', filterable: false),
            new ListColumn('shippingTime', 'd.shippingtime', operators: ['eq']),
            // Variants with a configurator option (as the option filter of the Ext JS list)
            new ListColumn('optionId', 'fr.option_id', ListColumn::TYPE_INTEGER, sortable: false, exists: 'FROM s_article_configurator_option_relations fr WHERE fr.article_id = d.id', operators: ['eq', 'in']),
        ], '-mainVariant,id', 'd.id');
    }

    /**
     * Variants of an article, as the list of the tab "Varianten" (list schema: limit, page, sort, filter, q).
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null, priceGroup: string, taxInput: bool}}
     */
    #[AdminRoute(path: '/articles/{id}/variants', methods: ['GET'], name: 'articles.variants', acl: 'article:read', requirements: self::ID, query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('varianten', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $definition = self::definition();
        $query = $definition->parse($request);
        $group = $this->defaultGroup();
        $builder = $this->connection->createQueryBuilder()
            ->select('d.id', 'd.ordernumber', 'd.additionaltext', 'd.active', 'd.kind', 'd.instock', 'd.ean', 'd.weight', 'd.shippingtime', 'p.price', 'p.pseudoprice')
            ->from('s_articles_details', 'd')
            ->leftJoin('d', 's_articles_prices', 'p', 'p.articledetailsID = d.id AND p.`from` = 1 AND p.pricegroup = ' . $this->connection->quote($group['key']))
            ->where('d.articleID = ' . (int) $article['id']);
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $options = $this->options($ids);
        $priceRows = [];
        if ($ids !== []) {
            foreach ($this->connection->fetchAllAssociative('SELECT articledetailsID, COUNT(*) AS c FROM s_articles_prices WHERE articledetailsID IN (?) GROUP BY articledetailsID', [$ids], [ArrayParameterType::INTEGER]) as $count) {
                $priceRows[(int) $count['articledetailsID']] = (int) $count['c'];
            }
        }
        $taxRate = $article['taxRate'];
        $data = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $data[] = [
                'id' => $id,
                'number' => (string) $row['ordernumber'],
                'additionalText' => self::text($row['additionaltext']),
                'optionText' => implode(' ', array_column($options[$id] ?? [], 'option')),
                'options' => $options[$id] ?? [],
                'mainVariant' => (int) $row['kind'] === 1,
                'active' => (int) $row['active'] === 1,
                'inStock' => (int) $row['instock'],
                'price' => $row['price'] !== null ? round(ArticlePriceInput::shown((float) $row['price'], $group['taxInput'], $taxRate), 6) : null,
                'pseudoPrice' => $row['pseudoprice'] !== null && (float) $row['pseudoprice'] > 0 ? round(ArticlePriceInput::shown((float) $row['pseudoprice'], $group['taxInput'], $taxRate), 6) : null,
                'priceRows' => $priceRows[$id] ?? 0,
                'ean' => self::text($row['ean']),
                'weight' => $row['weight'] !== null ? (float) $row['weight'] : null,
                'shippingTime' => self::text($row['shippingtime']),
            ];
        }

        $result = ListDefinition::result($data, $total, $query, $rows);
        $result['meta'] += ['priceGroup' => $group['key'], 'taxInput' => $group['taxInput']];

        return $result;
    }

    /**
     * What generating would do with the stored configurator: number of combinations, of combinations excluded by
     * dependencies, of variants that exist already, and the limits.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/variants/generation', methods: ['GET'], name: 'articles.variants.generation', acl: 'article:read', requirements: self::ID)]
    public function generation(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $plan = $this->plan($article);
        $result = [
            'combinations' => $plan['total'],
            'excluded' => null,
            'existing' => null,
            'otherVariants' => $plan['otherVariants'],
            'outdatedVariants' => $plan['outdated'],
            'mainVariantOutdated' => $plan['mainOutdated'],
            'confirmAbove' => self::CONFIRM_ABOVE,
            'maxCombinations' => self::MAX_COMBINATIONS,
            'tooMany' => $plan['total'] > self::MAX_COMBINATIONS,
        ];
        if ($plan['total'] > 0 && $plan['total'] <= self::MAX_COMBINATIONS) {
            $excluded = 0;
            $existing = 0;
            for ($index = 0; $index < $plan['total']; ++$index) {
                $combination = VariantCombinations::at($plan['groups'], $index);
                if (VariantCombinations::excluded($combination, $plan['dependencies'])) {
                    ++$excluded;
                } elseif (isset($plan['existing'][VariantCombinations::key($combination)])) {
                    ++$existing;
                }
            }
            $result['excluded'] = $excluded;
            $result['existing'] = $existing;
        }

        return $result;
    }

    /**
     * One step of generating the variants of the stored configurator (Ext JS: "Varianten generieren").
     *
     * "replace" (Ext JS: "Überschreiben") needs an article without variants besides the main variant (409, code
     * "variants_exist"; delete them first with POST …/variants/delete, scope "all"); the first combination becomes the
     * main variant, which keeps its number and prices. "merge" (Ext JS: "Zusammenführen") creates only missing
     * combinations and needs that no variant has options outside the configurator (409, code "outdated_variants",
     * delete with scope "outdated"; "main_variant_outdated" if the main variant has such options).
     *
     * New variants get the prices of the main variant plus the price variations of their options, "active", the
     * order number "{mainDetail.number}.{n}" (or "numberPattern"), and the data of the main variant named in "copy".
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/variants/generate', methods: ['POST'], name: 'articles.variants.generate', acl: 'article:save', requirements: self::ID)]
    public function generate(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $checked = ArticleVariantInput::generation(JsonBody::decode($request));
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }
        $values = $checked['values'];
        $plan = $this->plan($article);
        $total = $plan['total'];
        if ($plan['setId'] === null) {
            throw self::conflict('The article has no configurator.', 'no_configurator');
        }
        if ($total === 0) {
            throw self::conflict('The configurator has no options.', 'no_options');
        }
        if ($total > self::MAX_COMBINATIONS) {
            throw self::conflict(sprintf('More than %d combinations.', self::MAX_COMBINATIONS), 'too_many', ['combinations' => $total]);
        }
        $replace = $values['mode'] === 'replace';
        if ($values['offset'] === 0) {
            if ($total > self::CONFIRM_ABOVE && !$values['confirmed']) {
                throw self::conflict('Confirm the number of combinations.', 'confirm', ['combinations' => $total]);
            }
            if ($replace && $plan['otherVariants'] > 0) {
                throw self::conflict('Delete the variants before generating all of them again.', 'variants_exist');
            }
            if (!$replace && $plan['mainOutdated']) {
                throw self::conflict('The main variant has options outside the configurator.', 'main_variant_outdated');
            }
            if (!$replace && $plan['outdated'] > 0) {
                throw self::conflict('Delete the variants with options outside the configurator first.', 'outdated_variants');
            }
        }

        $main = $this->mainVariant($article);
        $existing = $replace && $values['offset'] === 0 ? [] : $plan['existing'];
        $taken = array_flip(array_map('strval', $this->connection->fetchFirstColumn('SELECT ordernumber FROM s_articles_details WHERE articleID = ?', [$article['id']])));
        $end = min($total, $values['offset'] + $values['limit']);
        $counter = max(1, $values['offset']);
        $result = ['offset' => $end, 'total' => $total, 'finished' => $end >= $total, 'created' => [], 'mainVariant' => null, 'skipped' => 0, 'errors' => []];

        // As the Ext JS module: with "replace" the first combination goes to the main variant; also with "merge" if
        // the main variant has no options yet (first generation)
        $assignMain = ($replace && $values['offset'] === 0) || !$plan['mainHasOptions'];
        $this->transaction(function () use (&$result, &$existing, &$taken, &$counter, &$assignMain, $article, $plan, $values, $main): void {
            for ($index = $values['offset']; $index < $result['offset']; ++$index) {
                $combination = VariantCombinations::at($plan['groups'], $index);
                $key = VariantCombinations::key($combination);
                if (VariantCombinations::excluded($combination, $plan['dependencies']) || isset($existing[$key])) {
                    ++$result['skipped'];
                    continue;
                }
                $optionData = array_map(fn (int $optionId): array => $plan['options'][$optionId], $combination);
                $existing[$key] = true;
                if ($assignMain) {
                    $data = $this->filterData(['configuratorOptions' => $optionData], true);
                    $this->saveVariant(fn () => ($this->variants)()->update($main['id'], $data));
                    $result['mainVariant'] = $main['id'];
                    $assignMain = false;
                    continue;
                }
                $number = $this->freeNumber($values['commands'], $main['number'], array_column($optionData, 'option'), $counter, $taken);
                if ($number['code'] !== null) {
                    $result['errors'][] = ['index' => $index, 'code' => $number['code'], 'number' => $number['number']];
                    continue;
                }
                $params = $this->newVariant($article, $main, $combination, $plan['priceVariations'], $values['copy']);
                $params['number'] = $number['number'];
                $params['configuratorOptions'] = $optionData;
                $params = $this->filterData($params, false);
                $variant = $this->saveVariant(fn () => ($this->variants)()->create($params));
                $id = (int) $variant->getId();
                if ($values['copy']['attributes']) {
                    $this->attributePersister->cloneAttribute(self::ATTRIBUTE_TABLE, $main['id'], $id);
                }
                $result['created'][] = $id;
            }
        });
        $this->models->clear();
        if ($result['created'] !== [] || $result['mainVariant'] !== null) {
            // Images per variant (C3c5): the rules of the article images apply to the new variants, as after saving
            // the images (Article::generateVariantImages skips variants that have the image already)
            $product = $this->models->find(Product::class, $article['id']);
            if ($product instanceof Product) {
                ($this->articles)()->generateVariantImages($product);
            }
            $this->models->clear();
        }

        return $result;
    }

    /**
     * Deletes variants through the Variant resource: "variantIds" (up to 100) or, in steps of "limit", all variants
     * besides the main variant (scope "all") or those with options outside the configurator (scope "outdated"). The
     * main variant is never deleted (listed in "refused"). Unlike the Ext JS module, the options of a deleted variant
     * stay in the configurator.
     *
     * @return array{deleted: list<int>, notFound: list<int>, refused: list<int>, remaining: int}
     */
    #[AdminRoute(path: '/articles/{id}/variants/delete', methods: ['POST'], name: 'articles.variants.delete', acl: 'article:delete', requirements: self::ID)]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['variantIds', 'scope', 'limit'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $scope = $body['scope'] ?? null;
        $ids = [];
        if (\array_key_exists('variantIds', $body)) {
            $ids = ArticleVariantInput::ids($body['variantIds'], 'variantIds', $errors);
        } elseif (!\in_array($scope, ['all', 'outdated'], true)) {
            $errors[] = ['field' => 'scope', 'code' => $scope === null ? 'required' : 'option'];
        }
        $limit = $body['limit'] ?? ArticleVariantInput::DEFAULT_STEP;
        if (!\is_int($limit) || $limit < 1 || $limit > ArticleVariantInput::MAX_STEP) {
            $errors[] = ['field' => 'limit', 'code' => 'type'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $plan = $this->plan($article);
        if ($ids === []) {
            $ids = \array_slice($scope === 'all' ? $plan['otherIds'] : $plan['outdatedIds'], 0, (int) $limit);
        }

        $result = ['deleted' => [], 'notFound' => [], 'refused' => []];
        $belongs = array_flip($plan['allIds']);
        foreach ($ids as $variantId) {
            if (!isset($belongs[$variantId])) {
                $result['notFound'][] = $variantId;
            } elseif ($variantId === $article['mainVariantId']) {
                $result['refused'][] = $variantId;
            } else {
                $this->transaction(fn () => ($this->variants)()->delete($variantId));
                $result['deleted'][] = $variantId;
            }
        }
        $this->models->clear();
        $after = $this->plan($article);

        return $result + ['remaining' => $scope === 'outdated' ? $after['outdated'] : $after['otherVariants']];
    }

    /**
     * Deletes one variant through the Variant resource; the main variant answers 409 (code "main_variant").
     */
    #[AdminRoute(path: '/articles/{id}/variants/{variantId}', methods: ['DELETE'], name: 'articles.variants.delete_one', acl: 'article:delete', requirements: self::IDS)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $variantId = $this->variantId($request, $article);
        if ($variantId === $article['mainVariantId']) {
            throw self::conflict('The main variant is deleted with its article.', 'main_variant');
        }
        $this->transaction(fn () => ($this->variants)()->delete($variantId));
        $this->models->clear();

        return new Response(null, 204);
    }

    /**
     * One variant with all fields, prices of all customer groups and free text fields (s_articles_attributes).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/variants/{variantId}', methods: ['GET'], name: 'articles.variants.detail', acl: 'article:read', requirements: self::IDS)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));

        return $this->loadVariant($article, $this->variantId($request, $article), $context);
    }

    /**
     * Changes one variant (Ext JS: variant window). Only the fields sent are changed: the fields of the main variant
     * of the article page, "active", "prices" (all price rows of all customer groups, as on the article page) and
     * "attributes". Changing the main variant also sets the time of change of the article ("articleChanged"), so that
     * an open article page does not overwrite it unnoticed.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/variants/{variantId}', methods: ['PUT'], name: 'articles.variants.update', acl: 'article:save', requirements: self::IDS)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $variantId = $this->variantId($request, $article);
        $body = JsonBody::decode($request);

        $errors = [];
        $fields = $body;
        unset($fields['active'], $fields['prices'], $fields['attributes']);
        $checked = $this->input->check(['mainVariant' => $fields], $variantId);
        foreach ($checked['errors'] as $error) {
            $errors[] = ['field' => str_starts_with($error['field'], 'mainVariant.') ? substr($error['field'], 12) : $error['field'], 'code' => $error['code']];
        }
        $variant = $checked['variant'];
        if (\array_key_exists('active', $body)) {
            if (!\is_bool($body['active'])) {
                $errors[] = ['field' => 'active', 'code' => 'type'];
            } else {
                $variant['active'] = $body['active'];
            }
        }
        $prices = null;
        if (\array_key_exists('prices', $body)) {
            $result = ArticlePriceInput::check($body['prices'], ArticlePriceRows::taxInputs($this->connection), ArticlePriceRows::requiredGroups($this->connection));
            $prices = $result['rows'];
            array_push($errors, ...$result['errors']);
        }
        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $result = $this->attributeForm->validate(
                $this->attributeForm->describe(self::ATTRIBUTE_TABLE, null)['fields'],
                $body['attributes'],
                table: self::ATTRIBUTE_TABLE,
                foreignKey: $variantId,
                context: $context
            );
            $attributes = $result['values'];
            array_push($errors, ...$result['errors']);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $remove = [];
        if ($prices !== null) {
            $merged = ArticlePriceInput::merge($prices, ArticlePriceRows::stored($this->connection, $variantId), ArticlePriceRows::taxInputs($this->connection), $article['taxRate']);
            $variant['prices'] = $merged['prices'];
            $variant['__options_prices'] = ['replace' => false];
            $remove = $merged['remove'];
        }
        $this->transaction(function () use ($article, $variantId, $variant, $remove, $attributes): void {
            $this->saveFields($article, $variantId, $variant);
            ArticlePriceRows::remove($this->models, $remove);
            if ($attributes !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $variantId, $attributes);
            }
        });
        $this->models->clear();

        return $this->loadVariant($article, $variantId, $context);
    }

    /**
     * Changes several variants at once (Ext JS: cell editing of the list and "Änderungen speichern"): "variants" is a
     * list of up to 100 rows {id, …fields}; fields as BATCH_FIELDS. All rows are checked first; with an error nothing
     * is saved (422, fields "variants.<index>.<name>").
     *
     * @return array{variants: list<int>, articleChanged: string|null}
     */
    #[AdminRoute(path: '/articles/{id}/variants/batch', methods: ['POST'], name: 'articles.variants.batch', acl: 'article:save', requirements: self::ID)]
    public function batch(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $body = JsonBody::decode($request);
        $rows = $body['variants'] ?? null;
        if (!\is_array($rows) || !array_is_list($rows) || $rows === [] || \count($rows) > ArticleVariantInput::MAX_STEP) {
            throw ProblemException::invalidFields([['field' => 'variants', 'code' => 'type']]);
        }
        $belongs = array_flip($this->plan($article)['allIds']);
        $errors = [];
        $changes = [];
        $numbers = [];
        foreach ($rows as $index => $row) {
            $prefix = 'variants.' . $index . '.';
            if (!\is_array($row) || ($row !== [] && array_is_list($row))) {
                $errors[] = ['field' => 'variants.' . $index, 'code' => 'type'];
                continue;
            }
            $id = $row['id'] ?? null;
            if (!\is_int($id) || !isset($belongs[$id])) {
                $errors[] = ['field' => $prefix . 'id', 'code' => 'option'];
                continue;
            }
            unset($row['id']);
            foreach (array_keys($row) as $name) {
                if (!\in_array($name, self::BATCH_FIELDS, true)) {
                    $errors[] = ['field' => $prefix . $name, 'code' => 'unknown'];
                }
            }
            $active = $row['active'] ?? null;
            unset($row['active']);
            $checked = $this->input->check(['mainVariant' => array_intersect_key($row, array_flip(self::BATCH_FIELDS))], $id);
            foreach ($checked['errors'] as $error) {
                $errors[] = ['field' => $prefix . (str_starts_with($error['field'], 'mainVariant.') ? substr($error['field'], 12) : $error['field']), 'code' => $error['code']];
            }
            $variant = $checked['variant'];
            if ($active !== null) {
                if (!\is_bool($active)) {
                    $errors[] = ['field' => $prefix . 'active', 'code' => 'type'];
                } else {
                    $variant['active'] = $active;
                }
            }
            if (isset($variant['number'])) {
                if (isset($numbers[$variant['number']])) {
                    $errors[] = ['field' => $prefix . 'number', 'code' => 'taken'];
                }
                $numbers[$variant['number']] = true;
            }
            $changes[$id] = array_merge($changes[$id] ?? [], $variant);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $this->transaction(function () use ($article, $changes): void {
            foreach ($changes as $variantId => $variant) {
                if ($variant !== []) {
                    $this->saveFields($article, $variantId, $variant);
                }
            }
        });
        $this->models->clear();

        return ['variants' => array_keys($changes), 'articleChanged' => isset($changes[$article['mainVariantId']]) ? $this->articleChanged($article['id']) : null];
    }

    /**
     * Makes a variant the main variant (Ext JS: "Vorauswahl" / "standard" in the variant window): the variants
     * change their kind, the article points to the new main variant and the translations of the article and the two
     * variants are swapped, as Shopware_Controllers_Backend_Article::saveDetail does. Sets the time of change of the
     * article.
     *
     * @return array{mainVariantId: int, articleChanged: string|null}
     */
    #[AdminRoute(path: '/articles/{id}/variants/{variantId}/main', methods: ['POST'], name: 'articles.variants.main', acl: 'article:save', requirements: self::IDS)]
    public function main(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $variantId = $this->variantId($request, $article);
        if ($variantId !== $article['mainVariantId']) {
            $this->transaction(function () use ($article, $variantId): void {
                $product = $this->models->find(Product::class, $article['id']);
                $variant = $this->models->find(Detail::class, $variantId);
                if (!$product instanceof Product || !$variant instanceof Detail) {
                    throw ProblemException::notFound('Unknown variant.');
                }
                $previous = $article['mainVariantId'] !== null ? $this->models->find(Detail::class, $article['mainVariantId']) : null;
                if ($previous instanceof Detail) {
                    $previous->setKind(2);
                }
                $product->setMainDetail($variant);
                $product->setChanged();
                $this->models->flush();
                if ($previous instanceof Detail) {
                    $this->swapTranslations($article['id'], $variantId, (int) $previous->getId());
                }
            });
            $this->models->clear();
        }

        return ['mainVariantId' => $variantId, 'articleChanged' => $this->articleChanged($article['id'])];
    }

    /**
     * One step of "Bestellnummern neu generieren": the variants besides the main variant, ordered by id, get the
     * number of "pattern" ({mainDetail.number}, {n} counting from 1, {options.name}). Numbers that are taken or not
     * allowed by the pattern of the core are listed in "errors"; the variant keeps its number.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/variants/numbers', methods: ['POST'], name: 'articles.variants.numbers', acl: 'article:save', requirements: self::ID)]
    public function numbers(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $checked = ArticleVariantInput::numbers(JsonBody::decode($request));
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }
        $values = $checked['values'];
        $plan = $this->plan($article);
        $main = $this->mainVariant($article);
        $ids = \array_slice($plan['otherIds'], $values['offset'], $values['limit']);
        $names = $this->options($ids);
        $current = $ids === [] ? [] : $this->connection->fetchAllKeyValue('SELECT id, ordernumber FROM s_articles_details WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]);
        $result = ['offset' => $values['offset'] + \count($ids), 'total' => \count($plan['otherIds']), 'finished' => false, 'changed' => 0, 'errors' => []];
        $result['finished'] = $result['offset'] >= $result['total'];

        $this->transaction(function () use (&$result, $ids, $names, $current, $values, $main): void {
            foreach ($ids as $position => $variantId) {
                $number = VariantCombinations::number($values['commands'], $main['number'], array_column($names[$variantId] ?? [], 'option'), $values['offset'] + $position + 1);
                if ($number === (string) ($current[$variantId] ?? '')) {
                    continue;
                }
                $code = $this->input->numberError($number, $variantId);
                if ($code !== null) {
                    $result['errors'][] = ['variantId' => $variantId, 'number' => $number, 'code' => $code];
                    continue;
                }
                $this->saveVariant(fn () => ($this->variants)()->update($variantId, ['number' => $number]));
                ++$result['changed'];
            }
        });
        $this->models->clear();

        return $result;
    }

    /**
     * One step of "Stammdaten übernehmen": the variants (all besides the main variant in steps, or "variantIds") get
     * the data of the main variant named in "fields" (settings, stock, prices, basePrice, purchasePrice, attributes),
     * with "translations" also the translations of the article, as Shopware_Controllers_Backend_Article::
     * acceptMainDataAction. Prices are matched by customer group and quantity, so that the price history (R7) sees
     * changes only.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/variants/apply-main-data', methods: ['POST'], name: 'articles.variants.apply_main_data', acl: 'article:save', requirements: self::ID)]
    public function applyMainData(Request $request, AdminApiContext $context): array
    {
        $article = $this->article((int) $request->attributes->get('id'));
        $checked = ArticleVariantInput::mapping(JsonBody::decode($request));
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }
        $values = $checked['values'];
        $plan = $this->plan($article);
        if ($values['variantIds'] !== null) {
            $unknown = array_values(array_diff($values['variantIds'], $plan['otherIds']));
            if ($unknown !== []) {
                throw ProblemException::invalidFields([['field' => 'variantIds', 'code' => 'option']]);
            }
            $ids = $values['variantIds'];
            $result = ['offset' => \count($ids), 'total' => \count($ids)];
        } else {
            $ids = \array_slice($plan['otherIds'], $values['offset'], $values['limit']);
            $result = ['offset' => $values['offset'] + \count($ids), 'total' => \count($plan['otherIds'])];
        }
        $main = $this->mainVariant($article);
        $data = $this->mappingData($main, $values['fields']);
        $mainPrices = \in_array('prices', $values['fields'], true) ? $this->priceRowsOf($main['id'], $article['taxRate']) : null;
        $attributes = \in_array('attributes', $values['fields'], true) ? $this->attributeLoader->load(self::ATTRIBUTE_TABLE, $main['id']) : null;
        $translations = $values['translations'] ? $this->articleTranslations($article['id']) : null;

        $this->transaction(function () use ($ids, $data, $mainPrices, $attributes, $translations, $article): void {
            $taxInputs = ArticlePriceRows::taxInputs($this->connection);
            foreach ($ids as $variantId) {
                $params = $data;
                $remove = [];
                if ($mainPrices !== null) {
                    $merged = ArticlePriceInput::merge($mainPrices, ArticlePriceRows::stored($this->connection, $variantId), $taxInputs, $article['taxRate']);
                    $params['prices'] = $merged['prices'];
                    $params['__options_prices'] = ['replace' => false];
                    $remove = $merged['remove'];
                }
                if ($params !== []) {
                    $this->saveVariant(fn () => ($this->variants)()->update($variantId, $params));
                }
                ArticlePriceRows::remove($this->models, $remove);
                if (\is_array($attributes) && $attributes !== []) {
                    $this->attributePersister->persist($attributes, self::ATTRIBUTE_TABLE, $variantId);
                }
                if ($translations !== null) {
                    $this->translation->delete(null, 'variant', $variantId);
                    foreach ($translations as $language => $translation) {
                        if ($translation !== []) {
                            $this->translation->write($language, 'variant', $variantId, $translation);
                        }
                    }
                }
            }
        });
        $this->models->clear();

        return $result + ['processed' => \count($ids), 'finished' => $result['offset'] >= $result['total']];
    }

    /**
     * @param array{id: int, mainVariantId: int|null, taxRate: float, setId: int|null} $article
     *
     * @return array<string, mixed>
     */
    private function loadVariant(array $article, int $variantId, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_articles_details WHERE id = ?', [$variantId]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown variant.');
        }
        $number = static fn (mixed $value): ?float => $value !== null ? (float) $value : null;
        $integer = static fn (mixed $value): ?int => $value !== null ? (int) $value : null;
        $prices = ArticlePriceRows::shown($this->connection, $variantId, $article['taxRate']);
        $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];

        return [
            'id' => $variantId,
            'articleId' => $article['id'],
            'mainVariant' => $variantId === $article['mainVariantId'],
            'active' => (int) $row['active'] === 1,
            'options' => $this->options([$variantId])[$variantId] ?? [],
            'number' => (string) $row['ordernumber'],
            'additionalText' => self::text($row['additionaltext']),
            'inStock' => (int) $row['instock'],
            'stockMin' => $integer($row['stockmin']),
            'lastStock' => (int) $row['laststock'] === 1,
            'shippingTime' => self::text($row['shippingtime']),
            'releaseDate' => self::date($row['releasedate']),
            'weight' => $number($row['weight']),
            'width' => $number($row['width']),
            'height' => $number($row['height']),
            'length' => $number($row['length']),
            'ean' => self::text($row['ean']),
            'supplierNumber' => self::text($row['suppliernumber']),
            'purchasePrice' => (float) $row['purchaseprice'],
            'unitId' => (int) $row['unitID'] > 0 ? (int) $row['unitID'] : null,
            'purchaseUnit' => $number($row['purchaseunit']),
            'referenceUnit' => $number($row['referenceunit']),
            'packUnit' => self::text($row['packunit']),
            'minPurchase' => max(1, (int) $row['minpurchase']),
            'purchaseSteps' => $integer($row['purchasesteps']),
            'maxPurchase' => $integer($row['maxpurchase']),
            'shippingFree' => (int) $row['shippingfree'] === 1,
            'taxRate' => $article['taxRate'],
            'prices' => $prices,
            'priceWarnings' => ArticlePriceRows::warnings($prices),
            'attributes' => $this->attributeForm->values(self::ATTRIBUTE_TABLE, $variantId, $fields),
            'articleChanged' => $this->articleChanged($article['id']),
            'canSave' => $context->isAllowed('article', 'save'),
        ];
    }

    /**
     * Saves the fields of a variant: the main variant through the Article resource ("mainDetail", which also sets the
     * time of change of the article, as on the article page), any other variant through the Variant resource.
     *
     * @param array{id: int, mainVariantId: int|null, taxRate: float, setId: int|null} $article
     * @param array<string, mixed>                                                     $variant
     */
    private function saveFields(array $article, int $variantId, array $variant): void
    {
        if ($variantId === $article['mainVariantId']) {
            $this->saveVariant(fn () => ($this->articles)()->update($article['id'], ['mainDetail' => $variant, 'changed' => new DateTime()]));
        } else {
            $this->saveVariant(fn () => ($this->variants)()->update($variantId, $variant));
        }
    }

    /**
     * Runs a REST resource and turns its checks into 422 answers.
     *
     * @template T
     *
     * @param Closure(): T $action
     *
     * @return T
     */
    private function saveVariant(Closure $action): mixed
    {
        try {
            return $action();
        } catch (NotFoundException) {
            throw ProblemException::notFound('Unknown variant.');
        } catch (ValidationException $exception) {
            $this->models->clear();
            $errors = [];
            foreach ($exception->getViolations() ?? [] as $violation) {
                $errors[] = self::violation($violation);
            }
            throw ProblemException::invalidFields($errors !== [] ? $errors : [['field' => '', 'code' => 'invalid']]);
        } catch (CustomValidationException $exception) {
            $this->models->clear();
            throw new ProblemException(422, 'Unprocessable Content', 'The variant cannot be saved: ' . $exception->getMessage());
        }
    }

    /**
     * Fires FILTER_EVENT as the Ext JS module: the data of the variant to save, "subject" and "existentDetailModel"
     * (true if the combination goes to the main variant); the returned array is saved. Unlike there, the data is in the
     * format of the Variant resource of the REST API (e.g. "number", "prices" with "customerGroupKey",
     * "configuratorOptions" with "group" and "option"), not that of the Doctrine model, and the subject is this
     * controller; for the main variant only "configuratorOptions" is sent, as it keeps its other data.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function filterData(array $data, bool $existentDetailModel): array
    {
        $filtered = $this->events->filter(self::FILTER_EVENT, $data, [
            'subject' => $this,
            'existentDetailModel' => $existentDetailModel,
        ]);

        return \is_array($filtered) ? $filtered : $data;
    }

    /**
     * Configurator and variants of an article, for generating and deleting.
     *
     * @param array{id: int, mainVariantId: int|null, taxRate: float, setId: int|null} $article
     *
     * @return array{setId: int|null, groups: list<list<int>>, options: array<int, array{groupId: int, group: string, optionId: int, option: string}>, total: int, dependencies: list<array{parentId: int, childId: int}>, priceVariations: list<array{options: list<int>, variation: float, isGross: bool}>, existing: array<string, true>, allIds: list<int>, otherIds: list<int>, otherVariants: int, outdatedIds: list<int>, outdated: int, mainOutdated: bool, mainHasOptions: bool}
     */
    private function plan(array $article): array
    {
        $set = $this->configurator->set($article['id']);
        $groups = [];
        $options = [];
        if ($set !== null) {
            foreach ($this->configurator->selection($set['id']) as $group) {
                $ids = [];
                foreach ($group['options'] as $option) {
                    $ids[] = $option['id'];
                    $options[$option['id']] = ['groupId' => $group['id'], 'group' => $group['name'], 'optionId' => $option['id'], 'option' => $option['name']];
                }
                $groups[] = $ids;
            }
        }
        $existing = [];
        $otherIds = [];
        $outdatedIds = [];
        $mainOutdated = false;
        $mainHasOptions = false;
        $variantOptions = $this->configurator->variantOptions($article['id']);
        ksort($variantOptions);
        foreach ($variantOptions as $variantId => $optionIds) {
            $outdated = $optionIds === [] || array_diff($optionIds, array_keys($options)) !== [];
            if ($optionIds !== []) {
                $existing[VariantCombinations::key($optionIds)] = true;
            }
            if ($variantId === $article['mainVariantId']) {
                $mainOutdated = $optionIds !== [] && $outdated;
                $mainHasOptions = $optionIds !== [];
                continue;
            }
            $otherIds[] = $variantId;
            if ($outdated) {
                $outdatedIds[] = $variantId;
            }
        }

        return [
            'setId' => $set['id'] ?? null,
            'groups' => $groups,
            'options' => $options,
            'total' => VariantCombinations::count($groups),
            'dependencies' => $set !== null ? $this->configurator->dependencies($set['id']) : [],
            'priceVariations' => $set !== null ? $this->configurator->priceVariations($set['id']) : [],
            'existing' => $existing,
            'allIds' => array_keys($variantOptions),
            'otherIds' => $otherIds,
            'otherVariants' => \count($otherIds),
            'outdatedIds' => $outdatedIds,
            'outdated' => \count($outdatedIds),
            'mainOutdated' => $mainOutdated,
            'mainHasOptions' => $mainHasOptions,
        ];
    }

    /**
     * Parameters of the Variant resource for a new variant from the main variant.
     *
     * @param array{id: int, mainVariantId: int|null, taxRate: float, setId: int|null} $article
     * @param array<string, mixed>                                                     $main
     * @param list<int>                                                                $combination
     * @param list<array{options: list<int>, variation: float, isGross: bool}>         $variations
     * @param array<string, bool>                                                      $copy
     *
     * @return array<string, mixed>
     */
    private function newVariant(array $article, array $main, array $combination, array $variations, array $copy): array
    {
        $surcharge = VariantCombinations::surcharge($combination, $variations, $article['taxRate']);
        $taxInputs = ArticlePriceRows::taxInputs($this->connection);
        $prices = [];
        foreach (ArticlePriceRows::stored($this->connection, $main['id']) as $price) {
            if (!isset($taxInputs[$price['customerGroupKey']])) {
                continue;
            }
            $gross = $taxInputs[$price['customerGroupKey']];
            // The resource expects amounts as the customer group enters them
            $prices[] = array_filter([
                'customerGroupKey' => $price['customerGroupKey'],
                'from' => $price['from'],
                'to' => ctype_digit($price['to']) ? (int) $price['to'] : 0,
                'price' => ArticlePriceInput::shown(VariantCombinations::price($price['price'], $surcharge), $gross, $article['taxRate']),
                'pseudoPrice' => $price['pseudoPrice'] !== null ? ArticlePriceInput::shown($price['pseudoPrice'], $gross, $article['taxRate']) : null,
                'percent' => $price['percent'],
                'regulationPrice' => $price['regulationPrice'] !== null ? ArticlePriceInput::shown($price['regulationPrice'], $gross, $article['taxRate']) : null,
            ], static fn (mixed $value): bool => $value !== null);
        }
        $fields = [];
        foreach ($copy as $name => $enabled) {
            if ($enabled && $name !== 'attributes') {
                $fields[] = $name;
            }
        }
        $params = $this->mappingData($main, $fields);
        // As prepareVariantData of the Ext JS module: active, lastStock and the purchase price of the main variant
        $params['active'] = true;
        $params['lastStock'] = (int) $main['laststock'] === 1;
        $params['inStock'] ??= 0;
        $params['articleId'] = $article['id'];
        $params['prices'] = $prices;

        return $params;
    }

    /**
     * Data of the main variant for the Variant resource, as getMappingData of the Ext JS module.
     *
     * @param array<string, mixed> $main  row of s_articles_details
     * @param list<string>         $parts settings, stock, basePrice, purchasePrice (prices and attributes separately)
     *
     * @return array<string, mixed>
     */
    private function mappingData(array $main, array $parts): array
    {
        $data = [];
        if (\in_array('settings', $parts, true)) {
            foreach (self::SETTINGS as $column => $field) {
                $value = $main[$column];
                $data[$field] = match ($field) {
                    'shippingFree', 'lastStock' => (int) $value === 1,
                    'weight', 'width', 'height', 'len' => $value !== null ? (float) $value : null,
                    'stockMin', 'purchaseSteps', 'maxPurchase' => $value !== null ? (int) $value : null,
                    'minPurchase' => max(1, (int) $value),
                    'releaseDate' => self::date($value),
                    default => self::text($value),
                };
            }
        }
        if (\in_array('stock', $parts, true)) {
            $data['inStock'] = (int) $main['instock'];
        }
        if (\in_array('basePrice', $parts, true)) {
            if ((int) $main['unitID'] > 0) {
                $data['unitId'] = (int) $main['unitID'];
            } else {
                $data['unit'] = null;
            }
            $data['purchaseUnit'] = $main['purchaseunit'] !== null ? (float) $main['purchaseunit'] : null;
            $data['referenceUnit'] = $main['referenceunit'] !== null ? (float) $main['referenceunit'] : null;
            $data['packUnit'] = self::text($main['packunit']);
        }
        if (\in_array('purchasePrice', $parts, true)) {
            $data['purchasePrice'] = (float) $main['purchaseprice'];
        }

        return $data;
    }

    /**
     * Price rows of a variant as ArticlePriceInput::check returns them (amounts as the groups enter them).
     *
     * @return array<string, list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>>
     */
    private function priceRowsOf(int $variantId, float $taxRate): array
    {
        $rows = [];
        foreach (ArticlePriceRows::shown($this->connection, $variantId, $taxRate) as $price) {
            $rows[$price['customerGroupKey']][] = [
                'from' => $price['from'],
                'price' => $price['price'],
                'pseudoPrice' => $price['pseudoPrice'],
                'percent' => $price['percent'],
                'regulationPrice' => $price['regulationPrice'],
            ];
        }

        return $rows;
    }

    /**
     * Translations of the article without the fields a variant does not have, by language, as
     * overrideVariantTranslations of the Ext JS module.
     *
     * @return array<int, array<string, mixed>>
     */
    private function articleTranslations(int $articleId): array
    {
        $result = [];
        foreach ($this->connection->fetchFirstColumn("SELECT objectlanguage FROM s_core_translations WHERE objecttype = 'article' AND objectkey = ?", [$articleId]) as $language) {
            $data = $this->translation->read((int) $language, 'article', $articleId);
            unset($data['metaTitle'], $data['name'], $data['description'], $data['descriptionLong'], $data['keywords']);
            $result[(int) $language] = $data;
        }

        return $result;
    }

    /**
     * Swaps the translations when the main variant changes, as swapDetailTranslations of the Ext JS module: the
     * translations of the article become those of the previous main variant (only the fields a variant has), the
     * translations of the new main variant go into those of the article.
     */
    private function swapTranslations(int $articleId, int $newMainId, int $previousMainId): void
    {
        $languages = fn (string $type, int $key): array => array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT objectlanguage FROM s_core_translations WHERE objecttype = ? AND objectkey = ?',
            [$type, $key]
        ));
        $articleData = [];
        foreach ($languages('article', $articleId) as $language) {
            $articleData[$language] = $this->translation->read($language, 'article', $articleId);
        }
        $variantData = [];
        $fields = [];
        foreach ($languages('variant', $newMainId) as $language) {
            $variantData[$language] = $this->translation->read($language, 'variant', $newMainId);
            $fields += array_fill_keys(array_keys($variantData[$language]), true);
        }
        foreach ($articleData as $language => $data) {
            $this->translation->write($language, 'variant', $previousMainId, array_intersect_key($data, $fields));
        }
        foreach ($variantData as $language => $data) {
            $this->translation->write($language, 'article', $articleId, array_merge($articleData[$language] ?? [], array_intersect_key($data, $fields)));
        }
    }

    /**
     * A free number for a new variant; the counter advances past numbers that are taken.
     *
     * @param list<string>       $commands
     * @param list<string>       $optionNames
     * @param array<string, int> $taken       numbers of the article, extended with the new ones
     *
     * @return array{number: string, code: string|null}
     */
    private function freeNumber(array $commands, string $mainNumber, array $optionNames, int &$counter, array &$taken): array
    {
        for ($attempt = 0; $attempt < 1000; ++$attempt) {
            $number = VariantCombinations::number($commands, $mainNumber, $optionNames, $counter);
            ++$counter;
            if (isset($taken[$number])) {
                continue;
            }
            $code = $this->input->numberError($number, null);
            if ($code === 'taken') {
                $taken[$number] = 1;
                continue;
            }
            $taken[$number] = 1;

            return ['number' => $number, 'code' => $code];
        }

        return ['number' => '', 'code' => 'taken'];
    }

    /**
     * Groups and options of variants, in the order of the groups.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, list<array{groupId: int, group: string, optionId: int, option: string}>>
     */
    private function options(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT r.article_id, g.id AS group_id, g.name AS group_name, o.id AS option_id, o.name AS option_name
             FROM s_article_configurator_option_relations r
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
             WHERE r.article_id IN (?)
             ORDER BY r.article_id, g.position, g.id',
            [$variantIds],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $result[(int) $row['article_id']][] = [
                'groupId' => (int) $row['group_id'],
                'group' => (string) $row['group_name'],
                'optionId' => (int) $row['option_id'],
                'option' => (string) $row['option_name'],
            ];
        }

        return $result;
    }

    /**
     * @return array{id: int, mainVariantId: int|null, taxRate: float, setId: int|null}
     */
    private function article(int $id): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT a.id, a.main_detail_id, a.configurator_set_id, t.tax FROM s_articles a LEFT JOIN s_core_tax t ON t.id = a.taxID WHERE a.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown article.');
        }

        return [
            'id' => (int) $row['id'],
            'mainVariantId' => (int) $row['main_detail_id'] > 0 ? (int) $row['main_detail_id'] : null,
            'taxRate' => (float) $row['tax'],
            'setId' => (int) $row['configurator_set_id'] > 0 ? (int) $row['configurator_set_id'] : null,
        ];
    }

    /**
     * @param array{id: int, mainVariantId: int|null, taxRate: float, setId: int|null} $article
     *
     * @return array<string, mixed> row of s_articles_details with "id" and "number"
     */
    private function mainVariant(array $article): array
    {
        $row = $article['mainVariantId'] !== null ? $this->connection->fetchAssociative('SELECT * FROM s_articles_details WHERE id = ?', [$article['mainVariantId']]) : false;
        if ($row === false) {
            throw self::conflict('The article has no main variant.', 'main_variant_missing');
        }
        $row['id'] = (int) $row['id'];
        $row['number'] = (string) $row['ordernumber'];

        return $row;
    }

    /**
     * @param array{id: int, mainVariantId: int|null, taxRate: float, setId: int|null} $article
     */
    private function variantId(Request $request, array $article): int
    {
        $variantId = (int) $request->attributes->get('variantId');
        if ($this->connection->fetchOne('SELECT 1 FROM s_articles_details WHERE id = ? AND articleID = ?', [$variantId, $article['id']]) === false) {
            throw ProblemException::notFound('Unknown variant.');
        }

        return $variantId;
    }

    /**
     * The customer group whose price the list shows: the standard group "EK", as the Ext JS list.
     *
     * @return array{key: string, taxInput: bool}
     */
    private function defaultGroup(): array
    {
        $row = $this->connection->fetchAssociative("SELECT groupkey, taxinput FROM s_core_customergroups WHERE groupkey = 'EK'")
            ?: $this->connection->fetchAssociative('SELECT groupkey, taxinput FROM s_core_customergroups ORDER BY id LIMIT 1');

        return $row === false ? ['key' => 'EK', 'taxInput' => true] : ['key' => (string) $row['groupkey'], 'taxInput' => (int) $row['taxinput'] === 1];
    }

    private function articleChanged(int $articleId): ?string
    {
        $value = $this->connection->fetchOne('SELECT changetime FROM s_articles WHERE id = ?', [$articleId]);

        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 19) : null;
    }

    /**
     * @param callable(): mixed $action
     */
    private function transaction(callable $action): void
    {
        $this->connection->beginTransaction();
        try {
            $action();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $extra
     */
    private static function conflict(string $detail, string $code, array $extra = []): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code] + $extra);
    }

    /**
     * @return array{field: string, code: string}
     */
    private static function violation(ConstraintViolationInterface $violation): array
    {
        return ['field' => $violation->getPropertyPath(), 'code' => 'invalid'];
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function date(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 10) : null;
    }
}
