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
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticleInput;
use Nuevo5\AdminApi\Form\ArticlePriceInput;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\PriceHistory\LowestPriceProvider;
use Nuevo5\Components\PriceHistory\PriceHistoryRecorder;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Models\Article\Price;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Throwable;

/**
 * Article detail (steps C3c2 and C3c3, docs/BACKEND-ARCHITEKTUR.md): master data of an article and its main variant,
 * free text fields of s_articles_attributes, prices per customer group with graduated prices, creating and
 * duplicating; the price history and the lowest price of the last 30 days (R7) are read only.
 *
 * Saving goes through the article resource of the REST API (Shopware\Components\Api\Resource\Article), so that the
 * Doctrine events of the models run as for the Ext JS backend and the REST API: cache invalidation, price history
 * (PriceHistorySubscriber), search and SEO data of the shop, and plugins that listen to the models. The Ext JS
 * controller (Shopware_Controllers_Backend_Article::saveAction) fires no events of its own besides the dispatch
 * events of the Ext JS module.
 *
 * As in the Ext JS backend, saving is refused if the article was changed in the meantime (field "changed", 409 unless
 * "force"); the Ext JS backend allowed one second of difference, here the value read must match. Every save sets the
 * time of the change, also when only the main variant, prices or free text fields changed.
 *
 * Privileges of the resource "article" as in the Ext JS module: "read" to read, "save" to create, change and
 * duplicate (Shopware_Controllers_Backend_Article::initAcl).
 */
final class ArticleDetailController
{
    public const ATTRIBUTE_TABLE = 's_articles_attributes';

    /**
     * Rows of the price history in one answer; the cron job keeps about two months.
     */
    public const MAX_HISTORY_ROWS = 1000;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * @param Closure(): ArticleResource $articles
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $articles,
        private readonly ArticleInput $input,
        private readonly AttributeForm $attributeForm,
        private readonly LowestPriceProvider $lowestPrices,
        private readonly DataPersisterInterface $attributePersister,
        private readonly Shopware_Components_Translation $translation,
    ) {
    }

    /**
     * Choices and settings for the article form.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/form-options', methods: ['GET'], name: 'articles.form_options', acl: 'article:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $required = $this->requiredPriceGroups();
        $suggestion = $this->input->numberSuggestion()['number'];

        return [
            'suppliers' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
                $this->connection->fetchAllAssociative('SELECT id, name FROM s_articles_supplier ORDER BY name, id')
            ),
            'taxes' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['description'], 'rate' => (float) $row['tax']],
                $this->connection->fetchAllAssociative('SELECT id, description, tax FROM s_core_tax ORDER BY tax, id')
            ),
            // Order as the price tabs of the Ext JS module: by id, so the standard group "EK" comes first
            'customerGroups' => array_map(
                static fn (array $row): array => [
                    'key' => (string) $row['groupkey'],
                    'name' => (string) $row['description'],
                    'taxInput' => (int) $row['taxinput'] === 1,
                    'requiresPrices' => \in_array((string) $row['groupkey'], $required, true),
                ],
                $this->connection->fetchAllAssociative('SELECT groupkey, description, taxinput FROM s_core_customergroups ORDER BY id')
            ),
            'priceGroups' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative('SELECT id, description FROM s_core_pricegroups ORDER BY description, id')
            ),
            'units' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'unit' => (string) $row['unit'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative('SELECT id, unit, description FROM s_core_units ORDER BY description, id')
            ),
            'templates' => $this->input->templates(),
            'numberSuggestion' => $suggestion !== '' ? $suggestion : null,
            'attributes' => $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null),
            'classicModuleId' => ArticleController::classicModuleId($this->connection, $context),
        ];
    }

    /**
     * Checks an article number as the Ext JS form does while typing (Article::validateNumberAction): unique over all
     * variants and allowed by the pattern of the core. "variantId" is the variant that may keep its own number.
     *
     * @return array{valid: bool, code: string|null}
     */
    #[AdminRoute(path: '/articles/number-check', methods: ['GET'], name: 'articles.number_check', acl: 'article:read')]
    public function numberCheck(Request $request, AdminApiContext $context): array
    {
        $number = $request->query->get('number');
        $variantId = $request->query->get('variantId');
        if ($variantId !== null && (!\is_string($variantId) || preg_match('/^[1-9]\d{0,9}$/', $variantId) !== 1)) {
            throw ProblemException::badRequest('"variantId" must be a positive whole number.');
        }
        $code = $this->input->numberError($number, $variantId !== null ? (int) $variantId : null);

        return ['valid' => $code === null, 'code' => $code];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}', methods: ['GET'], name: 'articles.detail', acl: 'article:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Changes an article. Only the fields sent are changed; "prices" replaces the prices of all customer groups.
     * "changed" must be the value of the last read; if the article was saved in the meantime, the answer is 409 unless
     * "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}', methods: ['PUT'], name: 'articles.update', acl: 'article:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $current = $this->connection->fetchAssociative(
            'SELECT a.changetime, a.main_detail_id, a.template, a.taxID, t.tax FROM s_articles a LEFT JOIN s_core_tax t ON t.id = a.taxID WHERE a.id = ?',
            [$id]
        );
        if ($current === false) {
            throw ProblemException::notFound('Unknown article.');
        }

        if (!\array_key_exists('changed', $body) || ($body['changed'] !== null && !\is_string($body['changed']))) {
            throw ProblemException::badRequest('"changed" is required: the value of the last read, or null.');
        }
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $stored = self::dateTime($current['changetime']);
        if (!$force && $stored !== null && $stored !== $body['changed']) {
            throw new ProblemException(409, 'Conflict', 'The article was changed in the meantime.', 'about:blank', [], null, ['code' => 'changed', 'changed' => $stored]);
        }
        unset($body['changed'], $body['force']);
        $variantId = (int) $current['main_detail_id'];
        if ($variantId === 0) {
            throw new ProblemException(409, 'Conflict', 'The article has no main variant.', 'about:blank', [], null, ['code' => 'main_variant_missing']);
        }

        $checked = $this->check($body, $variantId, (string) $current['template'], (float) $current['tax']);
        $params = $checked['article'];
        $variant = $checked['variant'];
        $remove = [];
        if ($checked['prices'] !== null) {
            $merged = ArticlePriceInput::merge($checked['prices'], $this->storedPrices($variantId), $this->taxInputs(), $checked['taxRate']);
            $variant['prices'] = $merged['prices'];
            // Keep the stored rows (matched by customer group and "from") instead of replacing all of them
            $variant['__options_prices'] = ['replace' => false];
            $remove = $merged['remove'];
        }
        $params['mainDetail'] = $variant;
        // Every save is a change of the article, also if only the main variant, prices or free text fields changed
        $params['changed'] = new DateTime();

        $this->connection->beginTransaction();
        try {
            $this->save(static fn (ArticleResource $resource) => $resource->update($id, $params));
            if ($remove !== []) {
                $this->removePrices($remove);
            }
            if ($checked['attributes'] !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $variantId, $checked['attributes']);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return $this->load($id, $context);
    }

    /**
     * Creates an article with its main variant and prices, as "Artikel > Anlegen" in the Ext JS backend. Answers 201
     * with the article as GET /articles/{id}. If the article number is the suggestion of the form options, the number
     * range advances, as in the Ext JS backend.
     */
    #[AdminRoute(path: '/articles', methods: ['POST'], name: 'articles.create', acl: 'article:save')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $suggestion = $this->input->numberSuggestion();
        $checked = $this->check($body, null, null, null);

        $params = $checked['article'];
        $params['added'] ??= date('Y-m-d');
        $variant = $checked['variant'];
        $variant['prices'] = ArticlePriceInput::merge($checked['prices'] ?? [], [], $this->taxInputs(), $checked['taxRate'])['prices'];
        $params['mainDetail'] = $variant;

        $this->connection->beginTransaction();
        try {
            $article = $this->save(static fn (ArticleResource $resource) => $resource->create($params));
            $id = (int) $article->getId();
            $variantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);
            if ($checked['attributes'] !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $variantId, $checked['attributes']);
            }
            if (($variant['number'] ?? null) === $suggestion['number']) {
                $this->input->advanceNumberRange($suggestion['number']);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * Copies an article, as "Duplizieren" in the Ext JS backend: master data with "-Copy" added to the name, main
     * variant with prices and free text fields, categories, hidden customer groups, accessories, similar articles,
     * properties, images (the same media), links, downloads and the translations of the article. The copy gets
     * "number" from the body or the next suggested number. Articles with variants are refused (409, code
     * "configurator"): copying a configurator follows with the variants (step C3c6).
     */
    #[AdminRoute(path: '/articles/{id}/duplicate', methods: ['POST'], name: 'articles.duplicate', acl: 'article:save', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $body = $request->getContent() === '' ? [] : JsonBody::decode($request);
        $source = $this->connection->fetchAssociative('SELECT * FROM s_articles WHERE id = ?', [$id]);
        if ($source === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        if ((int) $source['configurator_set_id'] > 0) {
            throw new ProblemException(409, 'Conflict', 'Articles with variants are copied in the classic article module.', 'about:blank', [], null, ['code' => 'configurator']);
        }
        $sourceVariant = $this->connection->fetchAssociative('SELECT * FROM s_articles_details WHERE id = ?', [(int) $source['main_detail_id']]);
        if ($sourceVariant === false) {
            throw new ProblemException(409, 'Conflict', 'The article has no main variant.', 'about:blank', [], null, ['code' => 'main_variant_missing']);
        }
        foreach (array_keys($body) as $name) {
            if ($name !== 'number') {
                throw ProblemException::invalidFields([['field' => (string) $name, 'code' => 'unknown']]);
            }
        }
        $suggestion = $this->input->numberSuggestion();
        $number = $body['number'] ?? $suggestion['number'];
        $code = $this->input->numberError($number, null);
        if ($code !== null) {
            throw ProblemException::invalidFields([['field' => 'number', 'code' => $code]]);
        }

        $params = $this->copyParameters($id, $source, $sourceVariant);
        $params['mainDetail']['number'] = $number;

        $this->connection->beginTransaction();
        try {
            $article = $this->save(static fn (ArticleResource $resource) => $resource->create($params));
            $newId = (int) $article->getId();
            $newVariantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$newId]);
            $this->attributePersister->cloneAttribute(self::ATTRIBUTE_TABLE, (int) $sourceVariant['id'], $newVariantId);
            $this->attributePersister->cloneAttributeTranslations(self::ATTRIBUTE_TABLE, (int) $sourceVariant['id'], $newVariantId);
            $this->copyTranslations($id, $newId);
            if ($number === $suggestion['number']) {
                $this->input->advanceNumberRange($number);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return ResponseFactory::json($this->load($newId, $context), 201);
    }

    /**
     * Price history of the main variant and the lowest price of the last 30 days per customer group and price step
     * (R7, § 11 PAngV), read only. Amounts as the customer group enters them (gross with tax input); "lowest" is null
     * as long as the history is shorter than 30 days or unknown, then the shop shows no value.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/price-history', methods: ['GET'], name: 'articles.price_history', acl: 'article:read', requirements: self::ID)]
    public function priceHistory(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $article = $this->connection->fetchAssociative(
            'SELECT a.main_detail_id, t.tax FROM s_articles a LEFT JOIN s_core_tax t ON t.id = a.taxID WHERE a.id = ?',
            [$id]
        );
        if ($article === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $variantId = (int) $article['main_detail_id'];
        $taxRate = (float) $article['tax'];
        $groups = $this->connection->fetchAllAssociativeIndexed('SELECT groupkey, description, taxinput FROM s_core_customergroups ORDER BY id');
        $shown = static function (mixed $net, string $group) use ($groups, $taxRate): ?float {
            if ($net === null) {
                return null;
            }

            return round(ArticlePriceInput::shown((float) $net, (int) ($groups[$group]['taxinput'] ?? 0) === 1, $taxRate), 6);
        };

        $rows = $this->connection->fetchAllAssociative(
            'SELECT customer_group_key, price_from, price, pseudoprice, valid_from, valid_until, is_reduction, is_seed
             FROM ' . PriceHistoryRecorder::TABLE . '
             WHERE article_detail_id = ?
             ORDER BY customer_group_key, price_from, valid_from DESC, id DESC
             LIMIT ' . self::MAX_HISTORY_ROWS,
            [$variantId]
        );
        // The provider caches per request; read the current state
        $this->lowestPrices->reset();
        $result = [];
        foreach ($rows as $row) {
            $group = (string) $row['customer_group_key'];
            $result[$group] ??= ['steps' => [], 'history' => []];
            $from = (int) $row['price_from'];
            if ($row['valid_until'] === null && $row['price'] !== null) {
                $entry = $this->lowestPrices->get($variantId, $group, $from);
                $result[$group]['steps'][] = [
                    'from' => $from,
                    'current' => $shown($entry['current'] ?? $row['price'], $group),
                    'lowest' => $shown($entry['lowest'] ?? null, $group),
                ];
            }
            $result[$group]['history'][] = [
                'from' => $from,
                'price' => $shown($row['price'], $group),
                'pseudoPrice' => $row['pseudoprice'] !== null && (float) $row['pseudoprice'] > 0 ? $shown($row['pseudoprice'], $group) : null,
                'validFrom' => self::iso(self::dateTime($row['valid_from'])),
                'validUntil' => self::iso(self::dateTime($row['valid_until'])),
                'reduction' => (int) $row['is_reduction'] === 1,
                'seed' => (int) $row['is_seed'] === 1,
            ];
        }

        $data = [];
        foreach ($result as $group => $entry) {
            usort($entry['steps'], static fn (array $a, array $b): int => $a['from'] <=> $b['from']);
            $data[] = [
                'customerGroupKey' => $group,
                'name' => isset($groups[$group]) ? (string) $groups[$group]['description'] : $group,
                'taxInput' => (int) ($groups[$group]['taxinput'] ?? 0) === 1,
            ] + $entry;
        }

        return ['taxRate' => $taxRate, 'periodDays' => LowestPriceProvider::PERIOD_DAYS, 'groups' => $data];
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT a.id, a.name, a.supplierID, s.name AS supplier_name, a.taxID, t.tax, a.active, a.topseller, a.description,
                    a.description_long, a.keywords, a.metaTitle, a.datum, a.pseudosales, a.notification, a.template,
                    a.pricegroupID, a.pricegroupActive, a.changetime, a.configurator_set_id, a.main_detail_id,
                    d.id AS variant_id, d.ordernumber, d.additionaltext, d.instock, d.stockmin, d.laststock, d.shippingtime,
                    d.releasedate, d.weight, d.width, d.height, d.length, d.ean, d.suppliernumber, d.purchaseprice, d.unitID,
                    d.purchaseunit, d.referenceunit, d.packunit, d.minpurchase, d.purchasesteps, d.maxpurchase, d.shippingfree
             FROM s_articles a
             LEFT JOIN s_articles_supplier s ON s.id = a.supplierID
             LEFT JOIN s_core_tax t ON t.id = a.taxID
             LEFT JOIN s_articles_details d ON d.id = a.main_detail_id
             WHERE a.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown article.');
        }

        $variantId = $row['variant_id'] !== null ? (int) $row['variant_id'] : null;
        $taxRate = (float) $row['tax'];
        $taxInputs = $this->taxInputs();
        $attributes = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
        $number = static fn (mixed $value): ?float => $value !== null ? (float) $value : null;
        $integer = static fn (mixed $value): ?int => $value !== null ? (int) $value : null;
        $text = static fn (mixed $value): ?string => \is_string($value) && $value !== '' ? $value : null;

        $prices = [];
        foreach ($variantId !== null ? $this->storedPrices($variantId) : [] as $price) {
            $gross = $taxInputs[$price['customerGroupKey']] ?? false;
            $amount = static fn (?float $net): ?float => $net === null || $net <= 0 ? null : round(ArticlePriceInput::shown($net, $gross, $taxRate), 6);
            $prices[] = [
                'customerGroupKey' => $price['customerGroupKey'],
                'from' => $price['from'],
                'to' => ctype_digit($price['to']) ? (int) $price['to'] : null,
                'price' => round(ArticlePriceInput::shown($price['price'], $gross, $taxRate), 6),
                'pseudoPrice' => $amount($price['pseudoPrice']),
                'percent' => $price['percent'] !== null && $price['percent'] > 0 ? $price['percent'] : null,
                'regulationPrice' => $amount($price['regulationPrice']),
            ];
        }

        return [
            'id' => (int) $row['id'],
            'changed' => self::dateTime($row['changetime']),
            'name' => (string) $row['name'],
            'supplierId' => $integer($row['supplierID']),
            'supplierName' => $text($row['supplier_name']),
            'taxId' => $integer($row['taxID']),
            'taxRate' => $taxRate,
            'active' => (int) $row['active'] === 1,
            'highlight' => (int) $row['topseller'] === 1,
            'description' => $text($row['description']),
            'descriptionLong' => (string) $row['description_long'],
            'keywords' => $text($row['keywords']),
            'metaTitle' => $text($row['metaTitle']),
            'added' => self::date($row['datum']),
            'pseudoSales' => (int) $row['pseudosales'],
            'notification' => (int) $row['notification'] === 1,
            'template' => (string) $row['template'],
            'priceGroupId' => (int) $row['pricegroupID'] > 0 ? (int) $row['pricegroupID'] : null,
            'priceGroupActive' => (int) $row['pricegroupActive'] === 1,
            'hiddenForCustomerGroups' => array_map('strval', $this->connection->fetchFirstColumn(
                'SELECT cg.groupkey FROM s_articles_avoid_customergroups ac INNER JOIN s_core_customergroups cg ON cg.id = ac.customergroupID WHERE ac.articleID = ? ORDER BY cg.id',
                [$id]
            )),
            'configurator' => (int) $row['configurator_set_id'] > 0,
            'variantCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ?', [$id]),
            'mainVariant' => $variantId === null ? null : [
                'id' => $variantId,
                'number' => (string) $row['ordernumber'],
                'additionalText' => $text($row['additionaltext']),
                'inStock' => (int) $row['instock'],
                'stockMin' => $integer($row['stockmin']),
                'lastStock' => (int) $row['laststock'] === 1,
                'shippingTime' => $text($row['shippingtime']),
                'releaseDate' => self::date($row['releasedate']),
                'weight' => $number($row['weight']),
                'width' => $number($row['width']),
                'height' => $number($row['height']),
                'length' => $number($row['length']),
                'ean' => $text($row['ean']),
                'supplierNumber' => $text($row['suppliernumber']),
                'purchasePrice' => (float) $row['purchaseprice'],
                'unitId' => (int) $row['unitID'] > 0 ? (int) $row['unitID'] : null,
                'purchaseUnit' => $number($row['purchaseunit']),
                'referenceUnit' => $number($row['referenceunit']),
                'packUnit' => $text($row['packunit']),
                'minPurchase' => max(1, (int) $row['minpurchase']),
                'purchaseSteps' => $integer($row['purchasesteps']),
                'maxPurchase' => $integer($row['maxpurchase']),
                'shippingFree' => (int) $row['shippingfree'] === 1,
            ],
            'prices' => $prices,
            // Graduated prices not lower than the step before: a hint, not an error (decided 19.12.2026)
            'priceWarnings' => ArticlePriceInput::warnings(array_map(
                static fn (array $price): array => ['customerGroupKey' => $price['customerGroupKey'], 'from' => $price['from'], 'price' => $price['price']],
                $prices
            )),
            'attributes' => $variantId !== null ? $this->attributeForm->values(self::ATTRIBUTE_TABLE, $variantId, $attributes) : [],
            'canSave' => $context->isAllowed('article', 'save'),
        ];
    }

    /**
     * Checks a request body for creating ($variantId null) or changing an article.
     *
     * @param array<string, mixed> $body
     *
     * @return array{article: array<string, mixed>, variant: array<string, mixed>, attributes: array<string, mixed>, prices: array<string, list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>>|null, taxRate: float}
     */
    private function check(array $body, ?int $variantId, ?string $template, ?float $currentTaxRate): array
    {
        $checked = $this->input->check($body, $variantId, $template);
        $errors = $checked['errors'];
        $article = $checked['article'];
        $variant = $checked['variant'];

        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, null)['fields'];
            $result = $this->attributeForm->validate($fields, $body['attributes']);
            $attributes = $result['values'];
            array_push($errors, ...$result['errors']);
        }

        $taxRate = isset($article['taxId'])
            ? (float) $this->connection->fetchOne('SELECT tax FROM s_core_tax WHERE id = ?', [$article['taxId']])
            : (float) $currentTaxRate;
        $prices = null;
        if (\array_key_exists('prices', $body)) {
            $result = ArticlePriceInput::check($body['prices'], $this->taxInputs(), $this->requiredPriceGroups());
            $prices = $result['rows'];
            array_push($errors, ...$result['errors']);
        } elseif ($variantId === null) {
            $errors[] = ['field' => 'prices', 'code' => 'required'];
        }

        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        // As in the Ext JS backend: the main variant follows "active" and "lastStock" of the article form
        if (\array_key_exists('active', $article)) {
            $variant['active'] = $article['active'];
        }
        if (\array_key_exists('lastStock', $variant)) {
            $article['lastStock'] = $variant['lastStock'];
        }

        return ['article' => $article, 'variant' => $variant, 'attributes' => $attributes, 'prices' => $prices, 'taxRate' => $taxRate];
    }

    /**
     * Runs the article resource and turns its checks into 422 answers.
     *
     * @template T
     *
     * @param Closure(ArticleResource): T $action
     *
     * @return T
     */
    private function save(Closure $action): mixed
    {
        $resource = ($this->articles)();
        try {
            return $action($resource);
        } catch (NotFoundException) {
            throw ProblemException::notFound('Unknown article.');
        } catch (ValidationException $exception) {
            $resource->getManager()->clear();
            $errors = [];
            foreach ($exception->getViolations() ?? [] as $violation) {
                $errors[] = self::violation($violation);
            }
            throw ProblemException::invalidFields($errors !== [] ? $errors : [['field' => '', 'code' => 'invalid']]);
        } catch (CustomValidationException $exception) {
            $resource->getManager()->clear();
            throw new ProblemException(422, 'Unprocessable Content', 'The article cannot be saved: ' . $exception->getMessage());
        }
    }

    /**
     * Removes price rows through the model, so that the price history records the end of their interval.
     *
     * @param list<int> $ids
     */
    private function removePrices(array $ids): void
    {
        $manager = ($this->articles)()->getManager();
        foreach ($ids as $priceId) {
            $price = $manager->find(Price::class, $priceId);
            if ($price instanceof Price) {
                $price->getDetail()->getPrices()->removeElement($price);
                $manager->remove($price);
            }
        }
        $manager->flush();
        $manager->clear();
    }

    /**
     * Parameters of the article resource for a copy of the article (without number).
     *
     * @param array<string, mixed> $source  row of s_articles
     * @param array<string, mixed> $variant row of s_articles_details (main variant)
     *
     * @return array<string, mixed>
     */
    private function copyParameters(int $id, array $source, array $variant): array
    {
        $taxRate = (float) $this->connection->fetchOne('SELECT tax FROM s_core_tax WHERE id = ?', [(int) $source['taxID']]);
        $taxInputs = $this->taxInputs();
        $prices = [];
        foreach ($this->storedPrices((int) $variant['id']) as $price) {
            if (!isset($taxInputs[$price['customerGroupKey']])) {
                continue;
            }
            $gross = $taxInputs[$price['customerGroupKey']];
            // The resource expects amounts as the customer group enters them
            $prices[] = array_filter([
                'customerGroupKey' => $price['customerGroupKey'],
                'from' => $price['from'],
                'to' => ctype_digit($price['to']) ? (int) $price['to'] : 0,
                'price' => ArticlePriceInput::shown($price['price'], $gross, $taxRate),
                'pseudoPrice' => $price['pseudoPrice'] !== null ? ArticlePriceInput::shown($price['pseudoPrice'], $gross, $taxRate) : null,
                'percent' => $price['percent'],
                'regulationPrice' => $price['regulationPrice'] !== null ? ArticlePriceInput::shown($price['regulationPrice'], $gross, $taxRate) : null,
            ], static fn (mixed $value): bool => $value !== null);
        }
        $ids = fn (string $sql): array => array_map(
            static fn (mixed $value): array => ['id' => (int) $value],
            $this->connection->fetchFirstColumn($sql, [$id])
        );
        $references = fn (string $sql): array => array_map(
            static fn (mixed $value): array => ['id' => (int) $value, 'number' => null, 'cross' => false],
            $this->connection->fetchFirstColumn($sql, [$id])
        );

        $params = [
            // As the Ext JS backend: the name gets "-Copy"; s_articles.name has 100 characters
            'name' => mb_substr((string) $source['name'] . '-Copy', 0, 100),
            'description' => $source['description'],
            'descriptionLong' => $source['description_long'],
            'keywords' => $source['keywords'],
            'metaTitle' => $source['metaTitle'],
            'active' => (int) $source['active'] === 1,
            'highlight' => (int) $source['topseller'] === 1,
            'pseudoSales' => (int) $source['pseudosales'],
            'notification' => (int) $source['notification'] === 1,
            'template' => (string) $source['template'],
            'lastStock' => (int) $source['laststock'] === 1,
            'priceGroupActive' => (int) $source['pricegroupActive'] === 1,
            'added' => self::date($source['datum']) ?? date('Y-m-d'),
            'taxId' => (int) $source['taxID'],
            'categories' => $ids('SELECT categoryID FROM s_articles_categories WHERE articleID = ?'),
            'customerGroups' => $ids('SELECT customergroupID FROM s_articles_avoid_customergroups WHERE articleID = ?'),
            'related' => $references('SELECT relatedarticle FROM s_articles_relationships WHERE articleID = ?'),
            'similar' => $references('SELECT relatedarticle FROM s_articles_similar WHERE articleID = ?'),
            'images' => array_map(static fn (array $image): array => [
                'mediaId' => (int) $image['media_id'],
                'main' => (int) $image['main'],
                'description' => (string) $image['description'],
            ], $this->connection->fetchAllAssociative(
                'SELECT media_id, main, description FROM s_articles_img WHERE articleID = ? AND parent_id IS NULL AND media_id IS NOT NULL ORDER BY position, id',
                [$id]
            )),
            'links' => array_map(static fn (array $link): array => [
                'name' => (string) $link['description'],
                'link' => (string) $link['link'],
                'target' => (string) $link['target'],
            ], $this->connection->fetchAllAssociative('SELECT description, link, target FROM s_articles_information WHERE articleID = ? ORDER BY id', [$id])),
            'downloads' => array_map(static fn (array $download): array => [
                'name' => (string) $download['description'],
                'file' => (string) $download['filename'],
            ], $this->connection->fetchAllAssociative('SELECT description, filename FROM s_articles_downloads WHERE articleID = ? ORDER BY id', [$id])),
            'mainDetail' => [
                'additionalText' => $variant['additionaltext'],
                'active' => (int) $variant['active'] === 1,
                'inStock' => (int) $variant['instock'],
                'stockMin' => $variant['stockmin'] !== null ? (int) $variant['stockmin'] : null,
                'lastStock' => (int) $variant['laststock'] === 1,
                'shippingTime' => $variant['shippingtime'],
                'releaseDate' => self::date($variant['releasedate']),
                'weight' => $variant['weight'] !== null ? (float) $variant['weight'] : null,
                'width' => $variant['width'] !== null ? (float) $variant['width'] : null,
                'height' => $variant['height'] !== null ? (float) $variant['height'] : null,
                'len' => $variant['length'] !== null ? (float) $variant['length'] : null,
                'ean' => $variant['ean'],
                'supplierNumber' => $variant['suppliernumber'],
                'purchasePrice' => (float) $variant['purchaseprice'],
                'purchaseUnit' => $variant['purchaseunit'] !== null ? (float) $variant['purchaseunit'] : null,
                'referenceUnit' => $variant['referenceunit'] !== null ? (float) $variant['referenceunit'] : null,
                'packUnit' => $variant['packunit'],
                'minPurchase' => max(1, (int) $variant['minpurchase']),
                'purchaseSteps' => $variant['purchasesteps'] !== null ? (int) $variant['purchasesteps'] : null,
                'maxPurchase' => $variant['maxpurchase'] !== null ? (int) $variant['maxpurchase'] : null,
                'shippingFree' => (int) $variant['shippingfree'] === 1,
                'prices' => $prices,
            ],
        ];
        if ((int) $source['supplierID'] > 0) {
            $params['supplierId'] = (int) $source['supplierID'];
        }
        if ((int) $source['pricegroupID'] > 0) {
            $params['priceGroupId'] = (int) $source['pricegroupID'];
        }
        if ((int) $variant['unitID'] > 0) {
            $params['mainDetail']['unitId'] = (int) $variant['unitID'];
        }
        if ((int) $source['filtergroupID'] > 0) {
            $params['filterGroupId'] = (int) $source['filtergroupID'];
            $params['propertyValues'] = $ids('SELECT valueID FROM s_filter_articles WHERE articleID = ?');
        }

        return $params;
    }

    /**
     * Copies the translations of the article (Übersetzungen of name, descriptions, keywords and the main variant's
     * texts) through the translation component, which also fills s_articles_translations.
     */
    private function copyTranslations(int $sourceId, int $targetId): void
    {
        $languages = $this->connection->fetchFirstColumn(
            "SELECT objectlanguage FROM s_core_translations WHERE objecttype = 'article' AND objectkey = ?",
            [$sourceId]
        );
        foreach ($languages as $language) {
            $data = $this->translation->read((int) $language, 'article', $sourceId);
            if ($data !== []) {
                $this->translation->write((int) $language, 'article', $targetId, $data);
            }
        }
    }

    /**
     * Price rows of a variant, net as stored.
     *
     * @return list<array{id: int, customerGroupKey: string, from: int, to: string, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>
     */
    private function storedPrices(int $variantId): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'customerGroupKey' => (string) $row['pricegroup'],
            'from' => (int) $row['from'],
            'to' => (string) $row['to'],
            'price' => (float) $row['price'],
            'pseudoPrice' => $row['pseudoprice'] !== null ? (float) $row['pseudoprice'] : null,
            'percent' => $row['percent'] !== null ? (float) $row['percent'] : null,
            'regulationPrice' => $row['regulation_price'] !== null ? (float) $row['regulation_price'] : null,
        ], $this->connection->fetchAllAssociative(
            'SELECT id, pricegroup, `from`, `to`, price, pseudoprice, percent, regulation_price FROM s_articles_prices WHERE articledetailsID = ? ORDER BY pricegroup, `from`, id',
            [$variantId]
        ));
    }

    /**
     * @return array<string, bool> customer group key => tax input (prices entered gross)
     */
    private function taxInputs(): array
    {
        $inputs = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT groupkey, taxinput FROM s_core_customergroups') as $key => $value) {
            $inputs[(string) $key] = (int) $value === 1;
        }

        return $inputs;
    }

    /**
     * Customer groups that must have prices: the customer groups of the shops. The shop shows customers of other
     * groups the prices of the shop's group when their own group has none (fallback customer group).
     *
     * @return list<string>
     */
    private function requiredPriceGroups(): array
    {
        $keys = array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT DISTINCT cg.groupkey FROM s_core_shops s INNER JOIN s_core_customergroups cg ON cg.id = s.customer_group_id ORDER BY cg.groupkey'
        ));

        return $keys !== [] ? $keys : ['EK'];
    }

    /**
     * @return array{field: string, code: string}
     */
    private static function violation(ConstraintViolationInterface $violation): array
    {
        $path = $violation->getPropertyPath();
        $field = str_starts_with($path, 'mainDetail.') ? 'mainVariant.' . substr($path, 11) : $path;
        $constraint = $violation instanceof ConstraintViolation ? $violation->getConstraint() : null;
        if ($field === 'mainVariant.number' && !$constraint instanceof NotBlank) {
            // OrderNumber constraint of the model: the pattern of the core
            return ['field' => $field, 'code' => 'format'];
        }

        return ['field' => $field, 'code' => $constraint instanceof NotBlank ? 'required' : 'invalid'];
    }

    private static function date(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 10) : null;
    }

    /**
     * Date with time as stored ("YYYY-MM-DD HH:MM:SS"), null for empty and "zero" dates.
     */
    private static function dateTime(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 19) : null;
    }

    private static function iso(?string $value): ?string
    {
        $date = $value !== null ? date_create_immutable($value) : false;

        return $date !== false ? $date->format(DATE_ATOM) : null;
    }
}
