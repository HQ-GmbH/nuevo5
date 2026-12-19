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
use Nuevo5\AdminApi\Article\ArticleTabWriter;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticleTranslationInput;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;

/**
 * Translations of an article per shop (step C3c10, docs/BACKEND-ARCHITEKTUR.md), as the translation window of the
 * Ext JS article module (form "article", variant detail "variant"/"variantMain", links and downloads): name,
 * descriptions, keywords, meta title, texts of the main variant, free text fields marked as translatable, names of
 * links and downloads, and the texts of the other variants.
 *
 * Read and written through the translation component of the core (Shopware_Components_Translation, as the Ext JS
 * module and the Translation resource of the REST API); it also keeps the search table s_articles_translations up to
 * date. Unlike the Ext JS window, fields this page does not show (e.g. from plugins) stay in the stored translation.
 * Saving checks "changed" like the other parts of the article page and sets the time of the change through the
 * article resource, so that the cache of the article is cleared as after every save.
 *
 * Shops: every shop except the default shop, whose texts are the original. Privileges: "article" / "read" to read,
 * "save" to change.
 */
final class ArticleTranslationController
{
    public const ATTRIBUTE_TABLE = 's_articles_attributes';

    private const ID = ['id' => '[1-9][0-9]{0,9}', 'shopId' => '[1-9][0-9]{0,9}'];

    private const TEXT_TYPES = [ConfigFieldMapper::TYPE_TEXT, ConfigFieldMapper::TYPE_TEXTAREA, ConfigFieldMapper::TYPE_HTML];

    public function __construct(
        private readonly Connection $connection,
        private readonly ArticleTabWriter $writer,
        private readonly AttributeForm $attributeForm,
        private readonly Shopware_Components_Translation $translation,
    ) {
    }

    public static function variantDefinition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'd.id', ListColumn::TYPE_INTEGER),
            new ListColumn('number', 'd.ordernumber', searchable: true),
            new ListColumn('additionalText', 'd.additionaltext', searchable: true),
        ], 'id', 'd.id');
    }

    /**
     * Shops that can have a translation, the translatable free text fields and whether the article has variants.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/translations', methods: ['GET'], name: 'articles.translations', acl: 'article:read', requirements: self::ID)]
    public function overview(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $article = $this->article($id);
        $translated = array_map('intval', $this->connection->fetchFirstColumn(
            "SELECT objectlanguage FROM s_core_translations WHERE objecttype = 'article' AND objectkey = ?",
            [$id]
        ));

        $shops = [];
        foreach ($this->shops() as $shop) {
            $shops[] = $shop + ['translated' => \in_array($shop['id'], $translated, true)];
        }

        return [
            'changed' => ArticleTabWriter::dateTime($article['changetime']),
            'configurator' => (int) $article['configurator_set_id'] > 0,
            'variants' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ? AND id <> ?', [$id, (int) $article['main_detail_id']]),
            'shops' => $shops,
            'attributes' => $this->attributeFields($context),
            'canSave' => $context->isAllowed('article', 'save'),
        ];
    }

    /**
     * Translation of the article for one shop, each field with the original.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/translations/{shopId}', methods: ['GET'], name: 'articles.translations.shop', acl: 'article:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $shopId = $this->shopId($request);

        return $this->load($id, $shopId, $context);
    }

    /**
     * Changes the translation for one shop: "values" (article fields), "attributes" (free text fields),
     * "links" and "downloads" ([{id, value}]). Fields that are not sent stay; null or "" removes the translation of
     * a field. "changed" and "force" as for PUT /articles/{id}.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/translations/{shopId}', methods: ['PUT'], name: 'articles.translations.shop.update', acl: 'article:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $shopId = $this->shopId($request);
        $body = $this->writer->guard($id, JsonBody::decode($request))['body'];

        $errors = [];
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['values', 'attributes', 'links', 'downloads'], true)) {
                $errors[] = ['field' => (string) $key, 'code' => 'unknown'];
            }
        }
        $values = ArticleTranslationInput::texts($body['values'] ?? null, ArticleTranslationInput::ARTICLE_FIELDS, 'values.');
        $attributeLengths = [];
        foreach ($this->attributeFields($context) as $field) {
            $attributeLengths[(string) $field['name']] = (int) ($field['maxLength'] ?? ConfigFieldMapper::MAX_TEXT_LENGTH);
        }
        $attributes = ArticleTranslationInput::texts($body['attributes'] ?? null, $attributeLengths, 'attributes.');
        $links = ArticleTranslationInput::names($body['links'] ?? null, $this->ids('s_articles_information', $id), 'links');
        $downloads = ArticleTranslationInput::names($body['downloads'] ?? null, $this->ids('s_articles_downloads', $id), 'downloads');
        array_push($errors, ...$values['errors'], ...$attributes['errors'], ...$links['errors'], ...$downloads['errors']);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $changes = $values['values'];
        foreach ($attributes['values'] as $name => $value) {
            $changes[ArticleTranslationInput::ATTRIBUTE_PREFIX . $name] = $value;
        }

        $this->writer->transaction(function (ArticleResource $resource) use ($id, $shopId, $changes, $links, $downloads): void {
            // Sets the time of the change and clears the cache of the article, as every save of the article page
            ArticleTabWriter::update($resource, $id, []);
            if ($changes !== []) {
                $stored = $this->translation->read($shopId, 'article', $id);
                $this->translation->write($shopId, 'article', $id, ArticleTranslationInput::merge(\is_array($stored) ? $stored : [], $changes));
            }
            foreach (['link' => $links['values'], 'download' => $downloads['values']] as $type => $names) {
                foreach ($names as $key => $value) {
                    $stored = $this->translation->read($shopId, $type, $key);
                    $this->translation->write($shopId, $type, $key, ArticleTranslationInput::merge(\is_array($stored) ? $stored : [], ['description' => $value]));
                }
            }
        });

        return $this->load($id, $shopId, $context);
    }

    /**
     * Texts of the variants (without the main variant) for one shop, with the originals. List schema: limit, page,
     * sort (id, number, additionalText), q (number, additional text).
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int}}
     */
    #[AdminRoute(path: '/articles/{id}/translations/{shopId}/variants', methods: ['GET'], name: 'articles.translations.variants', acl: 'article:read', requirements: self::ID)]
    public function variants(Request $request): array
    {
        $id = (int) $request->attributes->get('id');
        $shopId = $this->shopId($request);
        $article = $this->article($id);
        $definition = self::variantDefinition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('d.id', 'd.ordernumber', 'd.additionaltext', 'd.packunit', 'd.shippingtime')
            ->from('s_articles_details', 'd')
            ->where('d.articleID = ' . $id)
            ->andWhere('d.id <> ' . (int) $article['main_detail_id']);
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $stored = $this->storedTranslations('variant', $ids, $shopId);
        $options = $this->optionTexts($ids);
        $data = [];
        foreach ($rows as $row) {
            $variantId = (int) $row['id'];
            $translation = $stored[$variantId] ?? [];
            $original = [
                'additionalText' => self::text($row['additionaltext']),
                'packUnit' => self::text($row['packunit']),
                'shippingTime' => self::text($row['shippingtime']),
            ];
            $fields = [];
            foreach (array_keys(ArticleTranslationInput::VARIANT_FIELDS) as $name) {
                $fields[$name] = ['original' => $original[$name], 'value' => ArticleTranslationInput::stored($translation, $name)];
            }
            $data[] = [
                'id' => $variantId,
                'number' => (string) $row['ordernumber'],
                'optionText' => $options[$variantId] ?? '',
                'fields' => $fields,
            ];
        }

        return ListDefinition::result($data, $total, $query);
    }

    /**
     * Changes the texts of variants for one shop: "variants" [{id, values: {additionalText, packUnit,
     * shippingTime}}], at most 100. Fields that are not sent stay; null or "" removes the translation.
     *
     * @return array{changed: string|null, saved: int}
     */
    #[AdminRoute(path: '/articles/{id}/translations/{shopId}/variants', methods: ['PUT'], name: 'articles.translations.variants.update', acl: 'article:save', requirements: self::ID)]
    public function updateVariants(Request $request): array
    {
        $id = (int) $request->attributes->get('id');
        $shopId = $this->shopId($request);
        $guarded = $this->writer->guard($id, JsonBody::decode($request));
        $body = $guarded['body'];
        $rows = $body['variants'] ?? null;
        if (!\is_array($rows) || !array_is_list($rows)) {
            throw ProblemException::invalidFields([['field' => 'variants', 'code' => 'type']]);
        }
        if (\count($rows) > ArticleTranslationInput::MAX_VARIANTS) {
            throw ProblemException::invalidFields([['field' => 'variants', 'code' => 'too_many']]);
        }
        $errors = [];
        foreach (array_keys($body) as $key) {
            if ($key !== 'variants') {
                $errors[] = ['field' => (string) $key, 'code' => 'unknown'];
            }
        }

        $known = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM s_articles_details WHERE articleID = ? AND id <> ?',
            [$id, $guarded['variantId']]
        ));
        $changes = [];
        foreach ($rows as $index => $row) {
            $field = 'variants.' . $index;
            if (!\is_array($row) || !\is_int($row['id'] ?? null)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            if (!\in_array($row['id'], $known, true)) {
                $errors[] = ['field' => $field . '.id', 'code' => 'not_found'];
                continue;
            }
            $checked = ArticleTranslationInput::texts($row['values'] ?? null, ArticleTranslationInput::VARIANT_FIELDS, $field . '.values.');
            array_push($errors, ...$checked['errors']);
            $changes[$row['id']] = $checked['values'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $this->writer->transaction(function (ArticleResource $resource) use ($id, $shopId, $changes): void {
            ArticleTabWriter::update($resource, $id, []);
            foreach ($changes as $variantId => $values) {
                if ($values === []) {
                    continue;
                }
                $stored = $this->translation->read($shopId, 'variant', $variantId);
                $this->translation->write($shopId, 'variant', $variantId, ArticleTranslationInput::merge(\is_array($stored) ? $stored : [], $values));
            }
        });

        return ['changed' => $this->writer->changed($id), 'saved' => \count($changes)];
    }

    /**
     * Shops that can have a translation (all except the default shop), main shops first, each followed by its
     * language shops.
     *
     * @return list<array{id: int, name: string, locale: string|null, mainId: int|null, fallbackId: int|null, fallbackName: string|null, active: bool}>
     */
    private function shops(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, s.main_id, s.fallback_id, s.active, l.locale, f.name AS fallback_name
             FROM s_core_shops s
             LEFT JOIN s_core_locales l ON l.id = s.locale_id
             LEFT JOIN s_core_shops f ON f.id = s.fallback_id
             WHERE s.`default` = 0
             ORDER BY COALESCE(s.main_id, s.id), s.main_id IS NOT NULL, s.position, s.id'
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'locale' => \is_string($row['locale']) ? $row['locale'] : null,
            'mainId' => $row['main_id'] !== null ? (int) $row['main_id'] : null,
            'fallbackId' => $row['fallback_id'] !== null ? (int) $row['fallback_id'] : null,
            'fallbackName' => \is_string($row['fallback_name']) ? $row['fallback_name'] : null,
            'active' => (int) $row['active'] === 1,
        ], $rows);
    }

    /**
     * Free text fields of the article that are marked as translatable and hold text, as the Ext JS module offers
     * them in the translation window.
     *
     * @return list<array<string, mixed>>
     */
    private function attributeFields(AdminApiContext $context): array
    {
        $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];

        return array_values(array_filter(
            $fields,
            static fn (array $field): bool => ($field['translatable'] ?? false) === true && \in_array($field['type'] ?? null, self::TEXT_TYPES, true)
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, int $shopId, AdminApiContext $context): array
    {
        $article = $this->article($id);
        $original = $this->connection->fetchAssociative(
            'SELECT a.name, a.description, a.description_long, a.keywords, a.metaTitle, d.additionaltext, d.packunit, d.shippingtime
             FROM s_articles a LEFT JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.id = ?',
            [$id]
        ) ?: [];
        $originals = [
            'name' => self::text($original['name'] ?? null),
            'description' => self::text($original['description'] ?? null),
            'descriptionLong' => self::text($original['description_long'] ?? null),
            'keywords' => self::text($original['keywords'] ?? null),
            'metaTitle' => self::text($original['metaTitle'] ?? null),
            'additionalText' => self::text($original['additionaltext'] ?? null),
            'packUnit' => self::text($original['packunit'] ?? null),
            'shippingTime' => self::text($original['shippingtime'] ?? null),
        ];
        $stored = $this->translation->read($shopId, 'article', $id);
        $stored = \is_array($stored) ? $stored : [];

        $values = [];
        foreach (array_keys(ArticleTranslationInput::ARTICLE_FIELDS) as $name) {
            $values[$name] = ['original' => $originals[$name], 'value' => ArticleTranslationInput::stored($stored, $name)];
        }

        $attributeFields = $this->attributeFields($context);
        $attributeOriginals = (int) $article['main_detail_id'] > 0
            ? $this->attributeForm->values(self::ATTRIBUTE_TABLE, (int) $article['main_detail_id'], $attributeFields)
            : [];
        $attributes = [];
        foreach ($attributeFields as $field) {
            $name = (string) $field['name'];
            $attributes[$name] = [
                'original' => self::text($attributeOriginals[$name] ?? null),
                'value' => ArticleTranslationInput::stored($stored, ArticleTranslationInput::ATTRIBUTE_PREFIX . $name),
            ];
        }

        return [
            'changed' => ArticleTabWriter::dateTime($article['changetime']),
            'shopId' => $shopId,
            'values' => $values,
            'attributes' => $attributes,
            'links' => $this->names('s_articles_information', 'link', $id, $shopId),
            'downloads' => $this->names('s_articles_downloads', 'download', $id, $shopId),
            'canSave' => $context->isAllowed('article', 'save'),
        ];
    }

    /**
     * Links or downloads of the article with their names and translations.
     *
     * @return list<array{id: int, original: string, value: string|null}>
     */
    private function names(string $table, string $type, int $id, int $shopId): array
    {
        $rows = $this->connection->fetchAllKeyValue('SELECT id, description FROM ' . $table . ' WHERE articleID = ? ORDER BY id', [$id]);
        $stored = $this->storedTranslations($type, array_map('intval', array_keys($rows)), $shopId);
        $names = [];
        foreach ($rows as $key => $name) {
            $key = (int) $key;
            $names[] = ['id' => $key, 'original' => (string) $name, 'value' => ArticleTranslationInput::stored($stored[$key] ?? [], 'description')];
        }

        return $names;
    }

    /**
     * Stored translations of several objects of a type for one shop, by key.
     *
     * @param list<int> $keys
     *
     * @return array<int, array<mixed>>
     */
    private function storedTranslations(string $type, array $keys, int $shopId): array
    {
        if ($keys === []) {
            return [];
        }
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT objectkey, objectdata FROM s_core_translations WHERE objecttype = ? AND objectlanguage = ? AND objectkey IN (?)',
            [$type, $shopId, $keys],
            [ParameterType::STRING, ParameterType::INTEGER, ArrayParameterType::INTEGER]
        );
        $result = [];
        foreach ($rows as $key => $data) {
            $unfiltered = $this->translation->unFilterData($type, (string) $data);
            $result[(int) $key] = \is_array($unfiltered) ? $unfiltered : [];
        }

        return $result;
    }

    /**
     * Configurator options of variants as text ("rot XL"), in the order of the groups.
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    private function optionTexts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.article_id, o.name
             FROM s_article_configurator_option_relations r
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
             WHERE r.article_id IN (?)
             ORDER BY g.position, g.id',
            [$ids],
            [ArrayParameterType::INTEGER]
        );
        $texts = [];
        foreach ($rows as $row) {
            $key = (int) $row['article_id'];
            $texts[$key] = trim(($texts[$key] ?? '') . ' ' . (string) $row['name']);
        }

        return $texts;
    }

    /**
     * @return list<int>
     */
    private function ids(string $table, int $id): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM ' . $table . ' WHERE articleID = ?', [$id]));
    }

    /**
     * @return array<string, mixed>
     */
    private function article(int $id): array
    {
        $article = $this->connection->fetchAssociative('SELECT changetime, main_detail_id, configurator_set_id FROM s_articles WHERE id = ?', [$id]);
        if ($article === false) {
            throw ProblemException::notFound('Unknown article.');
        }

        return $article;
    }

    /**
     * Shop of the request; only shops that can have a translation (not the default shop).
     */
    private function shopId(Request $request): int
    {
        $shopId = (int) $request->attributes->get('shopId');
        if (!\in_array($shopId, array_column($this->shops(), 'id'), true)) {
            throw ProblemException::notFound('Unknown shop, or the default shop (its texts are the original).');
        }

        return $shopId;
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? $value : null;
    }
}
