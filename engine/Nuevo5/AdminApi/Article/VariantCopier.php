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

namespace Nuevo5\AdminApi\Article;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ArticleInput;
use Nuevo5\AdminApi\Form\ArticlePriceInput;
use Nuevo5\AdminApi\Form\ArticlePriceRows;
use RuntimeException;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Variant as VariantResource;
use Shopware\Models\Article\Article as Product;
use Shopware\Models\Article\Configurator\Option;
use Shopware\Models\Article\Image;
use Shopware_Components_Translation;

/**
 * Copies the variants of an article to its copy (decided 19.12.2026, step C3c6): the Ext JS module copied only the
 * main variant and the variants had to be generated again, which lost their numbers, stock, prices and free text
 * fields.
 *
 * Expects the copy with its main variant and a copy of the configurator set (ArticleConfigurator::duplicate; same
 * groups and options). Then:
 * - the main variant of the copy gets the options of the main variant of the source,
 * - every other variant is created through the Variant resource of the REST API with its fields, prices (per customer
 *   group with graduated prices), options and the order of the source; free text fields and translations are copied,
 * - the rules of the article images (variant images, s_article_img_mappings) are copied to the images of the copy,
 *   which are in the same order, and the core creates the variant images from them (Article::generateVariantImages).
 *
 * Numbers: a variant number that starts with the number of the source main variant and a separator gets the number of
 * the new main variant instead of that part ("SW10.1" becomes "SW20.1"); other numbers and numbers that are taken get
 * "{new main number}.{n}" with the next free n.
 *
 * Not copied, as in the Ext JS module: ESD files and serial numbers of the variants.
 */
final class VariantCopier
{
    public const ATTRIBUTE_TABLE = 's_articles_attributes';

    /**
     * The entity manager is cleared after this number of variants, so that memory stays bounded.
     */
    private const CLEAR_EVERY = 50;

    /**
     * @param Closure(): ArticleResource $articles
     * @param Closure(): VariantResource $variants
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $articles,
        private readonly Closure $variants,
        private readonly ArticleInput $input,
        private readonly DataPersisterInterface $attributePersister,
        private readonly Shopware_Components_Translation $translation,
    ) {
    }

    /**
     * Number of variants besides the main variant.
     */
    public function count(int $articleId): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM s_articles_details d INNER JOIN s_articles a ON a.id = d.articleID WHERE d.articleID = ? AND d.id <> a.main_detail_id',
            [$articleId]
        );
    }

    /**
     * Copies the variants of $sourceId to $targetId; returns the number of variants created. Does nothing for an
     * article without configurator.
     */
    public function copy(int $sourceId, int $targetId): int
    {
        $source = $this->connection->fetchAssociative('SELECT main_detail_id, configurator_set_id, taxID FROM s_articles WHERE id = ?', [$sourceId]);
        $target = $this->connection->fetchAssociative('SELECT main_detail_id, configurator_set_id FROM s_articles WHERE id = ?', [$targetId]);
        if ($source === false || $target === false || (int) $source['configurator_set_id'] <= 0 || (int) $target['configurator_set_id'] <= 0) {
            return 0;
        }
        $sourceMainId = (int) $source['main_detail_id'];
        $targetMainId = (int) $target['main_detail_id'];
        $taxRate = (float) $this->connection->fetchOne('SELECT tax FROM s_core_tax WHERE id = ?', [(int) $source['taxID']]);
        $sourceMainNumber = (string) $this->connection->fetchOne('SELECT ordernumber FROM s_articles_details WHERE id = ?', [$sourceMainId]);
        $targetMainNumber = (string) $this->connection->fetchOne('SELECT ordernumber FROM s_articles_details WHERE id = ?', [$targetMainId]);
        $options = $this->options($sourceId);
        $variants = ($this->variants)();
        $manager = $variants->getManager();

        if (($options[$sourceMainId] ?? []) !== []) {
            $variants->update($targetMainId, ['configuratorOptions' => $options[$sourceMainId]]);
        }
        $this->copyImageRules($sourceId, $targetId);

        $created = 0;
        $counter = 1;
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM s_articles_details WHERE articleID = ? AND id <> ? ORDER BY position, id',
            [$sourceId, $sourceMainId]
        );
        foreach ($rows as $index => $row) {
            $sourceVariantId = (int) $row['id'];
            $params = $this->parameters($row, $taxRate);
            $params['articleId'] = $targetId;
            $params['number'] = $this->freeNumber(self::number($sourceMainNumber, $targetMainNumber, (string) $row['ordernumber'], $index + 1), $targetMainNumber, $counter);
            $params['configuratorOptions'] = $options[$sourceVariantId] ?? [];
            $variant = $variants->create($params);
            $newId = (int) $variant->getId();
            $this->attributePersister->cloneAttribute(self::ATTRIBUTE_TABLE, $sourceVariantId, $newId);
            $this->attributePersister->cloneAttributeTranslations(self::ATTRIBUTE_TABLE, $sourceVariantId, $newId);
            $this->copyTranslations($sourceVariantId, $newId);
            ++$created;
            if ($created % self::CLEAR_EVERY === 0) {
                $manager->clear();
            }
        }
        $manager->clear();

        // Variant images from the copied rules, as after saving the images (C3c5)
        $product = $manager->find(Product::class, $targetId);
        if ($product instanceof Product) {
            ($this->articles)()->generateVariantImages($product);
        }
        $manager->clear();

        return $created;
    }

    /**
     * Number for a copied variant: the part of the source main number is replaced by the new main number, otherwise
     * "{new main number}.{index}".
     */
    public static function number(string $sourceMain, string $targetMain, string $sourceNumber, int $index): string
    {
        // Only if a separator follows ("SW1" is no part of "SW10.1")
        if ($sourceMain !== '' && \strlen($sourceNumber) > \strlen($sourceMain) && str_starts_with($sourceNumber, $sourceMain)
            && !ctype_alnum($sourceNumber[\strlen($sourceMain)])) {
            return $targetMain . substr($sourceNumber, \strlen($sourceMain));
        }

        return $targetMain . '.' . $index;
    }

    /**
     * The proposed number if it may be used, else "{main}.{n}" with the next free n.
     */
    private function freeNumber(string $proposed, string $main, int &$counter): string
    {
        if ($this->input->numberError($proposed, null) === null) {
            return $proposed;
        }
        for ($attempt = 0; $attempt < 100000; ++$attempt) {
            $number = $main . '.' . $counter;
            ++$counter;
            if ($this->input->numberError($number, null) === null) {
                return $number;
            }
        }
        throw new RuntimeException('No free article number for a copied variant.');
    }

    /**
     * Parameters of the Variant resource from a row of s_articles_details (without number, options and article).
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function parameters(array $row, float $taxRate): array
    {
        $taxInputs = ArticlePriceRows::taxInputs($this->connection);
        $prices = [];
        foreach (ArticlePriceRows::stored($this->connection, (int) $row['id']) as $price) {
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
        $float = static fn (mixed $value): ?float => $value !== null ? (float) $value : null;
        $int = static fn (mixed $value): ?int => $value !== null ? (int) $value : null;
        $params = [
            'additionalText' => $row['additionaltext'],
            'active' => (int) $row['active'] === 1,
            'inStock' => (int) $row['instock'],
            'stockMin' => $int($row['stockmin']),
            'lastStock' => (int) $row['laststock'] === 1,
            'shippingTime' => $row['shippingtime'],
            'releaseDate' => \is_string($row['releasedate']) && $row['releasedate'] !== '' ? substr($row['releasedate'], 0, 10) : null,
            'weight' => $float($row['weight']),
            'width' => $float($row['width']),
            'height' => $float($row['height']),
            'len' => $float($row['length']),
            'ean' => $row['ean'],
            'supplierNumber' => $row['suppliernumber'],
            'purchasePrice' => (float) $row['purchaseprice'],
            'purchaseUnit' => $float($row['purchaseunit']),
            'referenceUnit' => $float($row['referenceunit']),
            'packUnit' => $row['packunit'],
            'minPurchase' => max(1, (int) $row['minpurchase']),
            'purchaseSteps' => $int($row['purchasesteps']),
            'maxPurchase' => $int($row['maxpurchase']),
            'shippingFree' => (int) $row['shippingfree'] === 1,
            'position' => (int) $row['position'],
            'prices' => $prices,
        ];
        if ((int) $row['unitID'] > 0) {
            $params['unitId'] = (int) $row['unitID'];
        }

        return $params;
    }

    /**
     * Options of the variants of an article in the format of the Variant resource.
     *
     * @return array<int, list<array{groupId: int, group: string, optionId: int, option: string}>> variant id => options
     */
    private function options(int $articleId): array
    {
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT r.article_id, o.id AS option_id, o.name AS option_name, g.id AS group_id, g.name AS group_name
             FROM s_article_configurator_option_relations r
             INNER JOIN s_articles_details d ON d.id = r.article_id
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
             WHERE d.articleID = ?
             ORDER BY r.article_id, g.position, g.id',
            [$articleId]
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
     * Copies the rules of the article images (variant images) to the images of the copy, which the article resource
     * created in the same order (position, id) from the same media.
     */
    private function copyImageRules(int $sourceId, int $targetId): void
    {
        $order = 'SELECT id FROM s_articles_img WHERE articleID = ? AND parent_id IS NULL AND media_id IS NOT NULL ORDER BY position, id';
        $sourceImages = array_map('intval', $this->connection->fetchFirstColumn($order, [$sourceId]));
        $targetImages = array_map('intval', $this->connection->fetchFirstColumn($order, [$targetId]));
        $rules = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT mp.image_id, mp.id AS mapping_id, r.option_id
             FROM s_article_img_mappings mp INNER JOIN s_article_img_mapping_rules r ON r.mapping_id = mp.id
             INNER JOIN s_articles_img i ON i.id = mp.image_id
             WHERE i.articleID = ? ORDER BY mp.id, r.id',
            [$sourceId]
        ) as $row) {
            $rules[(int) $row['image_id']][(int) $row['mapping_id']][] = (int) $row['option_id'];
        }
        if ($rules === []) {
            return;
        }
        $variants = ($this->variants)();
        $manager = $variants->getManager();
        foreach ($sourceImages as $position => $sourceImageId) {
            if (!isset($rules[$sourceImageId], $targetImages[$position])) {
                continue;
            }
            $image = $manager->find(Image::class, $targetImages[$position]);
            if (!$image instanceof Image) {
                continue;
            }
            foreach ($rules[$sourceImageId] as $optionIds) {
                $options = [];
                foreach ($optionIds as $optionId) {
                    $option = $manager->find(Option::class, $optionId);
                    if ($option instanceof Option) {
                        $options[] = $option;
                    }
                }
                if ($options !== []) {
                    $variants->createImageMappingForOptions($options, $image);
                }
            }
        }
        $manager->flush();
        $manager->clear();
    }

    /**
     * Copies the translations of a variant (additional text, packing unit, free text fields of the variant).
     */
    private function copyTranslations(int $sourceVariantId, int $targetVariantId): void
    {
        $languages = $this->connection->fetchFirstColumn(
            "SELECT objectlanguage FROM s_core_translations WHERE objecttype = 'variant' AND objectkey = ?",
            [$sourceVariantId]
        );
        foreach ($languages as $language) {
            $data = $this->translation->read((int) $language, 'variant', $sourceVariantId);
            if ($data !== []) {
                $this->translation->write((int) $language, 'variant', $targetVariantId, $data);
            }
        }
    }
}
