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

namespace Nuevo5\DemoData;

use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use RuntimeException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Category as CategoryResource;
use Shopware\Components\Api\Resource\Manufacturer as ManufacturerResource;
use Shopware\Components\Api\Resource\Media as MediaResource;
use Shopware\Components\Api\Resource\PropertyGroup as PropertyGroupResource;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Installer as ThemeInstaller;
use Shopware_Components_Translation;

/**
 * Installs and removes the nuevo5 demo data (catalogue in catalog.php, images in images/).
 *
 * Everything is created through the API resources of the core (manufacturers, categories, property group, media,
 * articles) or, where no resource exists, with plain SQL (shopping world, blog post, premiums). Existing data is never
 * changed, apart from translations and accessory assignments of the demo articles themselves and the premiums of the
 * old demo data described at UPSTREAM_DEMO_PREMIUMS. The theme of the default shop is set to nuevo5 (DemoTheme).
 *
 * The demo data is recognised by
 *  - the order numbers of the catalogue (prefix N5-), also for the entries in s_addon_premiums,
 *  - the category attribute "attribute1" = "nuevo5-demodata:<key>",
 *  - the media name prefix "nuevo5-demo-" in the albums used by the demo data,
 *  - the names of manufacturers, configurator groups, property group, shopping world and configurator sets from the
 *    catalogue (these are only removed if nothing else uses them).
 *
 * @phpstan-import-type Article from DemoDataCatalog
 * @phpstan-import-type Premium from DemoDataCatalog
 * @phpstan-import-type Texts from DemoDataCatalog
 */
class DemoDataInstaller
{
    public const ALBUM_ARTICLES = -1;

    public const ALBUM_SHOPPING_WORLDS = -3;

    public const ALBUM_BLOG = -11;

    private const CONFIGURATOR_SET_PREFIX = 'nuevo5-demo-set-';

    private const CUSTOMER_GROUP = 'EK';

    private const VIEWPORTS = ['xs', 's', 'm', 'l', 'xl'];

    /**
     * Premiums of the old demo data (_sql/demo/latest.sql): order number => basket value and name of the old demo
     * article. install() removes such an entry only if it matches these values exactly (order number, export number,
     * basket value, all shops) and its article is missing, or is inactive (article or main variant) and still has the
     * name of the old demo article, i.e. when the old demo articles were removed or deactivated. Such a premium would
     * show an old demo article (whose images may be gone) beside the new demo premiums. Entries with other values,
     * active articles and renamed articles belong to the shop operator and are never touched.
     */
    private const UPSTREAM_DEMO_PREMIUMS = [
        'SW10209' => ['startPrice' => 50.0, 'name' => 'Prämienartikel ab 50 Euro Warenkorb Wert'],
        'SW10238' => ['startPrice' => 100.0, 'name' => 'Prämienartikel ab 100 Euro Warenkorbwert'],
        'SW10221' => ['startPrice' => 250.0, 'name' => 'Prämienartikel ab 250 Euro Warenkorb Wert'],
    ];

    private Container $container;

    private DemoDataCatalog $catalog;

    private Connection $connection;

    private ModelManager $models;

    private Shopware_Components_Translation $translation;

    /**
     * @var callable(string): void
     */
    private $logger;

    /**
     * @var array<string, int>
     */
    private array $stats = [];

    public function __construct(Container $container, DemoDataCatalog $catalog, ?callable $logger = null)
    {
        $this->container = $container;
        $this->catalog = $catalog;
        $this->connection = $container->get(Connection::class);
        $this->models = $container->get(ModelManager::class);
        $this->translation = $container->get(Shopware_Components_Translation::class);
        $this->logger = $logger ?? static function (string $message): void {
        };
    }

    /**
     * Creates all missing demo data. Data that already exists is left as it is.
     *
     * @return array<string, int> number of created records per type
     */
    public function install(): array
    {
        $this->stats = [];
        $shop = $this->getDefaultShop();
        $mainCategoryId = $shop['categoryId'];
        $englishShopId = $this->getEnglishShopId($shop['id']);
        if ($englishShopId === null) {
            $this->log('No shop with locale en_GB found, English texts are skipped.');
        }

        $manufacturerIds = $this->installManufacturers($englishShopId);
        $categoryIds = $this->installCategories($mainCategoryId, $englishShopId);
        $propertyGroupId = $this->installPropertyGroup();

        $created = [];
        foreach ($this->catalog->getArticles() as $article) {
            if ($this->findArticleId($article['number']) !== null) {
                continue;
            }
            $created[] = $this->installArticle($article, $manufacturerIds, $categoryIds[$article['category']], $propertyGroupId, $englishShopId);
        }
        $this->installPremiums($manufacturerIds, $propertyGroupId, $englishShopId);
        $this->removeOutdatedUpstreamPremiums();
        $this->installAssignments();
        $this->translateConfigurator($englishShopId);
        $this->translateProperties($propertyGroupId, $englishShopId);
        $this->installEmotion($mainCategoryId, $englishShopId);
        $this->installBlog($mainCategoryId, $englishShopId);
        $this->addStats($this->getDemoTheme()->install($shop['id'], $englishShopId));
        $this->models->clear();

        if ($created === []) {
            $this->log('All demo articles already exist.');
        }

        return $this->stats;
    }

    /**
     * Removes exactly the data created by install().
     *
     * @return array<string, int> number of removed records per type
     */
    public function remove(): array
    {
        $this->stats = [];
        $this->removeBlog();
        $this->removeEmotion();
        $this->removePremiums();
        $this->removeArticles();
        $this->removeConfigurator();
        $this->removePropertyGroup();
        $this->removeCategories();
        $this->removeManufacturers();
        $this->removeMedia();
        $this->addStats($this->getDemoTheme()->remove());
        $this->models->clear();

        return $this->stats;
    }

    /**
     * Number of demo articles (main articles of the catalogue) found in the database.
     */
    public function countInstalledArticles(): int
    {
        $count = 0;
        foreach ($this->catalog->getArticles() as $article) {
            if ($this->findArticleId($article['number']) !== null) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * @return array{id: int, categoryId: int}
     */
    private function getDefaultShop(): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, category_id FROM s_core_shops WHERE `default` = 1 LIMIT 1');
        if ($row === false || (int) $row['category_id'] <= 0) {
            throw new RuntimeException('No default shop with a main category found.');
        }

        return ['id' => (int) $row['id'], 'categoryId' => (int) $row['category_id']];
    }

    /**
     * Language shop of the default shop with locale en_GB, otherwise any other shop with this locale.
     */
    private function getEnglishShopId(int $defaultShopId): ?int
    {
        $id = $this->connection->fetchOne(
            'SELECT s.id FROM s_core_shops s
             INNER JOIN s_core_locales l ON l.id = s.locale_id
             WHERE l.locale = :locale AND s.id <> :defaultShop
             ORDER BY (s.main_id = :mainShop) DESC, s.id ASC
             LIMIT 1',
            ['locale' => 'en_GB', 'defaultShop' => $defaultShopId, 'mainShop' => $defaultShopId]
        );

        return $id === false || $id === null ? null : (int) $id;
    }

    /**
     * Premium articles and their entries in s_addon_premiums (for all shops). An entry is only created if none exists
     * for the order number yet, so a basket value changed by the operator is kept.
     *
     * As usual for premium articles, they are inactive and not assigned to a category: they cannot be bought on their
     * own and do not appear in listings, search or on a detail page. sMarketing::sGetPremiums() offers inactive
     * premium articles in the basket and sBasket::sInsertPremium() adds them for 0.
     *
     * @param array<string, int> $manufacturerIds
     */
    private function installPremiums(array $manufacturerIds, int $propertyGroupId, ?int $englishShopId): void
    {
        foreach ($this->catalog->getPremiums() as $premium) {
            if ($this->findArticleId($premium['number']) === null) {
                $this->installArticle($premium, $manufacturerIds, null, $propertyGroupId, $englishShopId);
            }
            $existing = $this->connection->fetchOne(
                'SELECT id FROM s_addon_premiums WHERE ordernumber = :number LIMIT 1',
                ['number' => $premium['number']]
            );
            if ($existing !== false && $existing !== null) {
                continue;
            }
            $this->connection->insert('s_addon_premiums', [
                'startprice' => $premium['startprice'],
                'ordernumber' => $premium['number'],
                'ordernumber_export' => $premium['number'],
                'subshopID' => 0,
            ]);
            $this->increment('premiums');
            $this->log(sprintf('Premium %s from a basket value of %.2f created.', $premium['number'], $premium['startprice']));
        }
    }

    /**
     * See UPSTREAM_DEMO_PREMIUMS.
     */
    private function removeOutdatedUpstreamPremiums(): void
    {
        foreach (self::UPSTREAM_DEMO_PREMIUMS as $number => $upstream) {
            $ids = $this->fetchIds(
                'SELECT id FROM s_addon_premiums
                 WHERE ordernumber = :number AND ordernumber_export = :export AND subshopID = 0 AND ABS(startprice - :startPrice) < 0.001',
                ['number' => $number, 'export' => $number, 'startPrice' => $upstream['startPrice']]
            );
            if ($ids === []) {
                continue;
            }
            $article = $this->connection->fetchAssociative(
                'SELECT a.name, a.active, main.active AS mainActive FROM s_articles_details d
                 INNER JOIN s_articles a ON a.id = d.articleID
                 LEFT JOIN s_articles_details main ON main.id = a.main_detail_id
                 WHERE d.ordernumber = :number
                 LIMIT 1',
                ['number' => $number]
            );
            if (\is_array($article)) {
                $inactive = (int) $article['active'] === 0 || (int) $article['mainActive'] === 0;
                if (!$inactive || $article['name'] !== $upstream['name']) {
                    continue;
                }
            }
            $this->connection->executeStatement(
                'DELETE FROM s_addon_premiums WHERE id IN (:ids)',
                ['ids' => $ids],
                ['ids' => ArrayParameterType::INTEGER]
            );
            $this->increment('old demo premiums removed');
            $this->log(sprintf('Premium %s of the old demo data removed, its article is missing or an inactive old demo article.', $number));
        }
    }

    /**
     * @param Article|Premium    $article
     * @param array<string, int> $manufacturerIds
     * @param int|null           $categoryId      null for premium articles, which are created inactive and without category
     */
    private function installArticle(array $article, array $manufacturerIds, ?int $categoryId, int $propertyGroupId, ?int $englishShopId): int
    {
        $property = $this->catalog->getPropertyGroup();
        $params = [
            'name' => $article['name']['de'],
            'description' => $article['description']['de'],
            'descriptionLong' => $article['descriptionLong']['de'],
            'active' => $categoryId !== null,
            'highlight' => $article['highlight'] ?? false,
            'taxId' => $this->getTaxId($article['taxRate']),
            'supplierId' => $manufacturerIds[$article['manufacturer']],
            'categories' => $categoryId === null ? [] : [['id' => $categoryId]],
            'filterGroupId' => $propertyGroupId,
            'propertyValues' => [[
                'option' => ['name' => $property['option']['de'], 'filterable' => true],
                'value' => $article['material']['de'],
            ]],
            'images' => [],
        ];

        $configurator = $article['configurator'] ?? null;
        foreach ($article['images'] as $position => $image) {
            $imageData = [
                'mediaId' => $this->createMedia($image, self::ALBUM_ARTICLES),
                'main' => $position === 0 ? 1 : 2,
                'position' => $position + 1,
                'description' => $article['name']['de'],
            ];
            if ($configurator !== null && isset($configurator['imageOptions'][$image])) {
                $imageData['options'] = [[['name' => $configurator['imageOptions'][$image]]]];
            }
            $params['images'][] = $imageData;
        }

        if ($configurator === null) {
            $params['mainDetail'] = $this->getVariantData($article['number'], $article['stock'], $article['weight'], $article['price'], $article['pseudoPrice'] ?? null);
        } else {
            $groups = [];
            foreach ($configurator['groups'] as $group) {
                $options = [];
                foreach ($group['options'] as $option) {
                    $options[] = ['name' => $option['de']];
                }
                $groups[] = ['name' => $group['name']['de'], 'options' => $options];
            }
            $params['configuratorSet'] = [
                'name' => self::CONFIGURATOR_SET_PREFIX . $article['number'],
                'type' => 0,
                'groups' => $groups,
            ];
            $params['variants'] = [];
            foreach ($configurator['variants'] as $index => $variant) {
                $variantData = $this->getVariantData($variant['number'], $variant['stock'], $article['weight'], $variant['price'], null);
                $variantData['configuratorOptions'] = [];
                foreach ($variant['options'] as $groupIndex => $optionName) {
                    $variantData['configuratorOptions'][] = [
                        'groupId' => null,
                        'group' => $groups[$groupIndex]['name'],
                        'optionId' => null,
                        'option' => $optionName,
                    ];
                }
                if ($index === 0) {
                    $params['mainDetail'] = $variantData;
                } else {
                    $params['variants'][] = $variantData;
                }
            }
        }

        if ($englishShopId !== null) {
            $params['translations'] = [[
                'shopId' => $englishShopId,
                'name' => $article['name']['en'],
                'description' => $article['description']['en'],
                'descriptionLong' => $article['descriptionLong']['en'],
            ]];
        }

        $resource = $this->getArticleResource();
        $product = $resource->create($params);
        if ($configurator !== null) {
            $resource->generateVariantImages($product);
        }
        $this->increment('articles');
        $this->log(sprintf('Article %s created.', $article['number']));

        return (int) $product->getId();
    }

    /**
     * @return array<string, mixed>
     */
    private function getVariantData(string $number, int $stock, float $weight, float $price, ?float $pseudoPrice): array
    {
        $priceData = ['customerGroupKey' => self::CUSTOMER_GROUP, 'from' => 1, 'to' => '-', 'price' => $price];
        if ($pseudoPrice !== null) {
            $priceData['pseudoPrice'] = $pseudoPrice;
        }

        return [
            'number' => $number,
            'isMain' => false,
            'standard' => false,
            'active' => true,
            'inStock' => $stock,
            'weight' => $weight,
            'shippingTime' => '2',
            'prices' => [$priceData],
        ];
    }

    /**
     * Accessories ("related") and similar articles. Runs after all articles exist and replaces the assignments
     * of the demo articles only. Written with SQL, because the article resource expects a complete main variant on
     * update.
     */
    private function installAssignments(): void
    {
        foreach ($this->catalog->getArticles() as $article) {
            $id = $this->findArticleId($article['number']);
            if ($id === null) {
                continue;
            }
            foreach (['s_articles_similar' => $article['similar'], 's_articles_relationships' => $article['related']] as $table => $numbers) {
                $this->connection->delete($table, ['articleID' => $id]);
                foreach ($numbers as $number) {
                    $relatedId = $this->findArticleId($number);
                    if ($relatedId !== null && $relatedId !== $id) {
                        $this->connection->insert($table, ['articleID' => $id, 'relatedarticle' => (string) $relatedId]);
                    }
                }
            }
        }
    }

    /**
     * @return array<string, int> manufacturer id per catalogue key
     */
    private function installManufacturers(?int $englishShopId): array
    {
        $ids = [];
        foreach ($this->catalog->getManufacturers() as $key => $manufacturer) {
            $id = $this->findManufacturerId($manufacturer['name']);
            if ($id === null) {
                $model = $this->getManufacturerResource()->create([
                    'name' => $manufacturer['name'],
                    'description' => $manufacturer['description']['de'],
                ]);
                $id = (int) $model->getId();
                if ($englishShopId !== null) {
                    $this->translation->write($englishShopId, 'supplier', $id, ['description' => $manufacturer['description']['en']]);
                }
                $this->increment('manufacturers');
            }
            $ids[$key] = $id;
        }

        return $ids;
    }

    /**
     * @return array<string, int> category id per catalogue key
     */
    private function installCategories(int $parentId, ?int $englishShopId): array
    {
        $ids = [];
        $position = 0;
        foreach ($this->catalog->getCategories() as $key => $category) {
            $ids[$key] = $this->findOrCreateCategory($key, $category['name'], $parentId, $position++, false, $englishShopId);
        }

        return $ids;
    }

    /**
     * @param Texts $name
     */
    private function findOrCreateCategory(string $key, array $name, int $parentId, int $position, bool $blog, ?int $englishShopId): int
    {
        $marker = DemoDataCatalog::CATEGORY_MARKER . ':' . $key;
        $id = $this->connection->fetchOne(
            'SELECT categoryID FROM s_categories_attributes WHERE attribute1 = :marker LIMIT 1',
            ['marker' => $marker]
        );
        if ($id !== false && $id !== null) {
            return (int) $id;
        }

        $params = [
            'name' => $name['de'],
            'parent' => $parentId,
            'active' => true,
            'blog' => $blog,
            'position' => 100 + $position,
            'attribute' => ['attribute1' => $marker],
        ];
        if ($englishShopId !== null) {
            $params['translations'] = [['shopId' => $englishShopId, 'description' => $name['en']]];
        }
        $category = $this->getCategoryResource()->create($params);
        $this->increment('categories');

        return (int) $category->getId();
    }

    private function installPropertyGroup(): int
    {
        $name = $this->catalog->getPropertyGroup()['name']['de'];
        $id = $this->connection->fetchOne('SELECT id FROM s_filter WHERE name = :name LIMIT 1', ['name' => $name]);
        if ($id !== false && $id !== null) {
            return (int) $id;
        }
        $group = $this->getPropertyGroupResource()->create(['name' => $name, 'position' => 99, 'comparable' => true]);
        $this->increment('property groups');

        return (int) $group->getId();
    }

    /**
     * English names for configurator groups and options, only where no translation exists yet.
     */
    private function translateConfigurator(?int $englishShopId): void
    {
        if ($englishShopId === null) {
            return;
        }
        foreach ($this->catalog->getArticles() as $article) {
            foreach ($article['configurator']['groups'] ?? [] as $group) {
                $groupId = $this->connection->fetchOne(
                    'SELECT id FROM s_article_configurator_groups WHERE name = :name LIMIT 1',
                    ['name' => $group['name']['de']]
                );
                if ($groupId === false || $groupId === null) {
                    continue;
                }
                $this->writeMissingTranslation($englishShopId, 'configuratorgroup', (int) $groupId, ['name' => $group['name']['en']]);
                foreach ($group['options'] as $option) {
                    $optionId = $this->connection->fetchOne(
                        'SELECT id FROM s_article_configurator_options WHERE group_id = :group AND name = :name LIMIT 1',
                        ['group' => (int) $groupId, 'name' => $option['de']]
                    );
                    if ($optionId !== false && $optionId !== null) {
                        $this->writeMissingTranslation($englishShopId, 'configuratoroption', (int) $optionId, ['name' => $option['en']]);
                    }
                }
            }
        }
    }

    /**
     * English names for the property group, its option and values.
     */
    private function translateProperties(int $propertyGroupId, ?int $englishShopId): void
    {
        if ($englishShopId === null) {
            return;
        }
        $property = $this->catalog->getPropertyGroup();
        $this->writeMissingTranslation($englishShopId, 'propertygroup', $propertyGroupId, ['groupName' => $property['name']['en']]);

        $optionId = $this->connection->fetchOne(
            'SELECT o.id FROM s_filter_options o
             INNER JOIN s_filter_relations r ON r.optionID = o.id
             WHERE r.groupID = :group AND o.name = :name LIMIT 1',
            ['group' => $propertyGroupId, 'name' => $property['option']['de']]
        );
        if ($optionId === false || $optionId === null) {
            return;
        }
        $this->writeMissingTranslation($englishShopId, 'propertyoption', (int) $optionId, ['optionName' => $property['option']['en']]);

        $values = [];
        foreach (array_merge($this->catalog->getArticles(), $this->catalog->getPremiums()) as $article) {
            $values[$article['material']['de']] = $article['material']['en'];
        }
        foreach ($values as $german => $english) {
            $valueId = $this->connection->fetchOne(
                'SELECT id FROM s_filter_values WHERE optionID = :option AND value = :value LIMIT 1',
                ['option' => (int) $optionId, 'value' => $german]
            );
            if ($valueId !== false && $valueId !== null) {
                $this->writeMissingTranslation($englishShopId, 'propertyvalue', (int) $valueId, ['optionValue' => $english]);
            }
        }
    }

    /**
     * Shopping world on the start page with a banner and an article slider. Skipped if the main category already has
     * an active shopping world (e.g. the one of the old demo data), so the start page is not cluttered.
     */
    private function installEmotion(int $mainCategoryId, ?int $englishShopId): void
    {
        $emotion = $this->catalog->getEmotion();
        if ($this->findEmotionId($emotion['name']) !== null) {
            return;
        }
        $existing = $this->connection->fetchOne(
            'SELECT e.id FROM s_emotion e
             INNER JOIN s_emotion_categories c ON c.emotion_id = e.id
             WHERE c.category_id = :category AND e.active = 1 AND e.is_landingpage = 0 LIMIT 1',
            ['category' => $mainCategoryId]
        );
        if ($existing !== false && $existing !== null) {
            $this->log('The start page already has a shopping world, the demo shopping world is skipped.');

            return;
        }

        $bannerComponent = $this->getComponentId('emotion-components-banner');
        $sliderComponent = $this->getComponentId('emotion-components-article-slider');
        if ($bannerComponent === null || $sliderComponent === null) {
            $this->log('Shopping world components not found, the demo shopping world is skipped.');

            return;
        }

        $mediaId = $this->createMedia($emotion['banner'], self::ALBUM_SHOPPING_WORLDS);
        $mediaPath = (string) $this->connection->fetchOne('SELECT path FROM s_media WHERE id = :id', ['id' => $mediaId]);
        $now = (new DateTime())->format('Y-m-d H:i:s');

        $this->connection->insert('s_emotion', [
            'active' => 1,
            'name' => $emotion['name'],
            'cols' => 4,
            'cell_spacing' => 10,
            'cell_height' => 185,
            'article_height' => 2,
            '`rows`' => 4,
            'show_listing' => 0,
            'is_landingpage' => 0,
            'seo_title' => '',
            'seo_keywords' => '',
            'seo_description' => '',
            'create_date' => $now,
            'modified' => $now,
            'template_id' => 1,
            'device' => '0,1,2,3,4',
            'fullscreen' => 0,
            'mode' => 'fluid',
            'position' => 1,
            'listing_visibility' => 'only_start',
        ]);
        $emotionId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $emotionId, 'category_id' => $mainCategoryId]);

        $bannerId = $this->insertEmotionElement($emotionId, $bannerComponent, 1, 1, 2, 4, [
            'file' => $mediaPath,
            'bannerMapping' => 'null',
            'link' => '',
            'bannerPosition' => 'center',
            'title' => '',
        ]);
        $sliderId = $this->insertEmotionElement($emotionId, $sliderComponent, 3, 1, 4, 4, [
            'article_slider_type' => 'selected_article',
            'selected_articles' => '|' . implode('|', $emotion['sliderArticles']) . '|',
            'article_slider_max_number' => (string) \count($emotion['sliderArticles']),
            'article_slider_title' => $emotion['sliderTitle']['de'],
            'article_slider_arrows' => '1',
            'article_slider_scrollspeed' => '500',
            'article_slider_rotation' => '',
            'article_slider_rotatespeed' => '5000',
        ]);
        if ($englishShopId !== null) {
            $this->translation->write($englishShopId, 'emotionElement', $sliderId, ['article_slider_title' => $emotion['sliderTitle']['en']]);
        }
        $this->increment('shopping worlds');
        $this->log(sprintf('Shopping world "%s" created (banner element %d).', $emotion['name'], $bannerId));
    }

    /**
     * @param array<string, string> $values field name => value
     */
    private function insertEmotionElement(int $emotionId, int $componentId, int $startRow, int $startCol, int $endRow, int $endCol, array $values): int
    {
        $this->connection->insert('s_emotion_element', [
            'emotionID' => $emotionId,
            'componentID' => $componentId,
            'start_row' => $startRow,
            'start_col' => $startCol,
            'end_row' => $endRow,
            'end_col' => $endCol,
        ]);
        $elementId = (int) $this->connection->lastInsertId();

        foreach (self::VIEWPORTS as $alias) {
            $this->connection->insert('s_emotion_element_viewports', [
                'elementID' => $elementId,
                'emotionID' => $emotionId,
                'alias' => $alias,
                'start_row' => $startRow,
                'start_col' => $startCol,
                'end_row' => $endRow,
                'end_col' => $endCol,
                'visible' => 1,
            ]);
        }

        foreach ($values as $name => $value) {
            $fieldId = $this->connection->fetchOne(
                'SELECT id FROM s_library_component_field WHERE componentID = :component AND name = :name LIMIT 1',
                ['component' => $componentId, 'name' => $name]
            );
            if ($fieldId === false || $fieldId === null) {
                continue;
            }
            $this->connection->insert('s_emotion_element_value', [
                'emotionID' => $emotionId,
                'elementID' => $elementId,
                'componentID' => $componentId,
                'fieldID' => (int) $fieldId,
                'value' => $value,
            ]);
        }

        return $elementId;
    }

    /**
     * Blog category "Ratgeber" below the main category with one post.
     */
    private function installBlog(int $mainCategoryId, ?int $englishShopId): void
    {
        $blog = $this->catalog->getBlog();
        $categoryId = $this->findOrCreateCategory('blog', $blog['category'], $mainCategoryId, 90, true, $englishShopId);
        $existing = $this->connection->fetchOne(
            'SELECT id FROM s_blog WHERE category_id = :category AND title = :title LIMIT 1',
            ['category' => $categoryId, 'title' => $blog['title']['de']]
        );
        if ($existing !== false && $existing !== null) {
            return;
        }

        $this->connection->insert('s_blog', [
            'title' => $blog['title']['de'],
            'author_id' => null,
            'active' => 1,
            'short_description' => $blog['shortDescription']['de'],
            'description' => $blog['description']['de'],
            'views' => 0,
            'display_date' => (new DateTime())->format('Y-m-d H:i:s'),
            'category_id' => $categoryId,
            'template' => '',
            'meta_keywords' => '',
            'meta_description' => '',
            'meta_title' => '',
        ]);
        $blogId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_blog_media', [
            'blog_id' => $blogId,
            'media_id' => $this->createMedia($blog['image'], self::ALBUM_BLOG),
            'preview' => 1,
        ]);
        foreach ($blog['articles'] as $number) {
            $articleId = $this->findArticleId($number);
            if ($articleId !== null) {
                $this->connection->insert('s_blog_assigned_articles', ['blog_id' => $blogId, 'article_id' => $articleId]);
            }
        }
        if ($englishShopId !== null) {
            $this->translation->write($englishShopId, 'blog', $blogId, [
                'title' => $blog['title']['en'],
                'shortDescription' => $blog['shortDescription']['en'],
                'description' => $blog['description']['en'],
            ]);
        }
        $this->increment('blog posts');
    }

    /**
     * Imports an image of the catalogue into the media manager. The file is copied first, so the checked-in
     * original is never moved or deleted.
     */
    private function createMedia(string $fileName, int $albumId): int
    {
        $source = $this->catalog->getImagePath($fileName);
        if (!is_file($source)) {
            throw new RuntimeException(sprintf('Demo image "%s" not found', $source));
        }
        if (!$this->albumExists($albumId)) {
            $albumId = self::ALBUM_ARTICLES;
        }

        $tempDir = sys_get_temp_dir() . '/nuevo5-demodata-' . bin2hex(random_bytes(6));
        if (!mkdir($tempDir, 0700) && !is_dir($tempDir)) {
            throw new RuntimeException(sprintf('Could not create temporary directory "%s"', $tempDir));
        }
        $file = $tempDir . '/' . $fileName;

        try {
            if (!copy($source, $file)) {
                throw new RuntimeException(sprintf('Could not copy "%s"', $source));
            }
            $media = $this->getMediaResource()->create([
                'album' => $albumId,
                'file' => $file,
                'name' => pathinfo($fileName, PATHINFO_FILENAME),
                'description' => pathinfo($fileName, PATHINFO_FILENAME),
            ]);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
            if (is_dir($tempDir)) {
                rmdir($tempDir);
            }
        }
        $this->increment('media');

        return (int) $media->getId();
    }

    private function removeBlog(): void
    {
        $blogCategoryId = $this->connection->fetchOne(
            'SELECT categoryID FROM s_categories_attributes WHERE attribute1 = :marker LIMIT 1',
            ['marker' => DemoDataCatalog::CATEGORY_MARKER . ':blog']
        );
        if ($blogCategoryId === false || $blogCategoryId === null) {
            return;
        }
        $blogIds = $this->fetchIds('SELECT id FROM s_blog WHERE category_id = :category', ['category' => (int) $blogCategoryId]);
        if ($blogIds === []) {
            return;
        }
        $params = ['ids' => $blogIds];
        $types = ['ids' => ArrayParameterType::INTEGER];
        foreach (['s_blog_media', 's_blog_assigned_articles', 's_blog_tags', 's_blog_comments', 's_blog_attributes'] as $table) {
            $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE blog_id IN (:ids)', $params, $types);
        }
        $this->deleteTranslations('blog', $blogIds);
        $this->stats['blog posts'] = (int) $this->connection->executeStatement('DELETE FROM s_blog WHERE id IN (:ids)', $params, $types);
    }

    private function removeEmotion(): void
    {
        $emotionId = $this->findEmotionId($this->catalog->getEmotion()['name']);
        if ($emotionId === null) {
            return;
        }
        $elementIds = $this->fetchIds('SELECT id FROM s_emotion_element WHERE emotionID = :id', ['id' => $emotionId]);
        $this->deleteTranslations('emotionElement', $elementIds);
        $this->connection->delete('s_emotion_element_value', ['emotionID' => $emotionId]);
        $this->connection->delete('s_emotion_element_viewports', ['emotionID' => $emotionId]);
        $this->connection->delete('s_emotion_element', ['emotionID' => $emotionId]);
        $this->connection->delete('s_emotion_categories', ['emotion_id' => $emotionId]);
        $this->connection->delete('s_emotion_shops', ['emotion_id' => $emotionId]);
        $this->connection->delete('s_emotion_attributes', ['emotionID' => $emotionId]);
        $this->connection->delete('s_emotion', ['id' => $emotionId]);
        $this->increment('shopping worlds');
    }

    /**
     * Entries in s_addon_premiums of the premium articles of the catalogue. Premiums of the old demo data removed by
     * install() are not restored.
     */
    private function removePremiums(): void
    {
        $numbers = array_map(static function (array $premium): string {
            return $premium['number'];
        }, $this->catalog->getPremiums());
        $removed = $this->connection->executeStatement(
            'DELETE FROM s_addon_premiums WHERE ordernumber IN (:numbers)',
            ['numbers' => $numbers],
            ['numbers' => ArrayParameterType::STRING]
        );
        if ($removed > 0) {
            $this->stats['premiums'] = (int) $removed;
        }
    }

    private function removeArticles(): void
    {
        $articleIds = $this->fetchIds(
            'SELECT DISTINCT articleID FROM s_articles_details WHERE ordernumber IN (:numbers)',
            ['numbers' => $this->catalog->getAllNumbers()],
            ['numbers' => ArrayParameterType::STRING]
        );
        if ($articleIds === []) {
            return;
        }
        $params = ['ids' => $articleIds];
        $types = ['ids' => ArrayParameterType::INTEGER];

        // Image mappings and variant images are not removed by the article resource for the main variant.
        $this->connection->executeStatement(
            'DELETE rule FROM s_article_img_mapping_rules rule
             INNER JOIN s_article_img_mappings mapping ON mapping.id = rule.mapping_id
             INNER JOIN s_articles_img image ON image.id = mapping.image_id
             WHERE image.articleID IN (:ids)',
            $params,
            $types
        );
        $this->connection->executeStatement(
            'DELETE mapping FROM s_article_img_mappings mapping
             INNER JOIN s_articles_img image ON image.id = mapping.image_id
             WHERE image.articleID IN (:ids)',
            $params,
            $types
        );
        $this->connection->executeStatement(
            'DELETE image FROM s_articles_img image
             INNER JOIN s_articles_details detail ON detail.id = image.article_detail_id
             WHERE detail.articleID IN (:ids)',
            $params,
            $types
        );
        // Assignments of other articles to the demo articles
        $this->connection->executeStatement('DELETE FROM s_articles_relationships WHERE relatedarticle IN (:ids)', $params, $types);
        $this->connection->executeStatement('DELETE FROM s_articles_similar WHERE relatedarticle IN (:ids)', $params, $types);
        $this->connection->executeStatement('DELETE FROM s_blog_assigned_articles WHERE article_id IN (:ids)', $params, $types);

        $resource = $this->getArticleResource();
        foreach ($articleIds as $id) {
            $resource->delete($id);
            $this->increment('articles');
        }
        $this->models->clear();
    }

    /**
     * Configurator sets of the demo articles, then groups and options from the catalogue that nothing uses anymore.
     */
    private function removeConfigurator(): void
    {
        $setIds = $this->fetchIds(
            'SELECT s.id FROM s_article_configurator_sets s
             LEFT JOIN s_articles a ON a.configurator_set_id = s.id
             WHERE s.name LIKE :prefix AND a.id IS NULL',
            ['prefix' => self::CONFIGURATOR_SET_PREFIX . '%']
        );
        if ($setIds !== []) {
            $params = ['ids' => $setIds];
            $types = ['ids' => ArrayParameterType::INTEGER];
            $this->connection->executeStatement('DELETE FROM s_article_configurator_set_option_relations WHERE set_id IN (:ids)', $params, $types);
            $this->connection->executeStatement('DELETE FROM s_article_configurator_set_group_relations WHERE set_id IN (:ids)', $params, $types);
            $this->connection->executeStatement('DELETE FROM s_article_configurator_sets WHERE id IN (:ids)', $params, $types);
        }

        foreach ($this->catalog->getArticles() as $article) {
            foreach ($article['configurator']['groups'] ?? [] as $group) {
                $groupId = $this->connection->fetchOne(
                    'SELECT id FROM s_article_configurator_groups WHERE name = :name LIMIT 1',
                    ['name' => $group['name']['de']]
                );
                if ($groupId === false || $groupId === null) {
                    continue;
                }
                $optionNames = array_map(static function (array $option): string {
                    return $option['de'];
                }, $group['options']);
                $unused = $this->fetchIds(
                    'SELECT o.id FROM s_article_configurator_options o
                     WHERE o.group_id = :group AND o.name IN (:names)
                       AND NOT EXISTS (SELECT 1 FROM s_article_configurator_option_relations r WHERE r.option_id = o.id)
                       AND NOT EXISTS (SELECT 1 FROM s_article_configurator_set_option_relations s WHERE s.option_id = o.id)',
                    ['group' => (int) $groupId, 'names' => $optionNames],
                    ['names' => ArrayParameterType::STRING]
                );
                if ($unused !== []) {
                    $this->deleteTranslations('configuratoroption', $unused);
                    $this->connection->executeStatement(
                        'DELETE FROM s_article_configurator_options WHERE id IN (:ids)',
                        ['ids' => $unused],
                        ['ids' => ArrayParameterType::INTEGER]
                    );
                }
                $inUse = $this->connection->fetchOne(
                    'SELECT (SELECT COUNT(*) FROM s_article_configurator_options WHERE group_id = :optionGroup)
                          + (SELECT COUNT(*) FROM s_article_configurator_set_group_relations WHERE group_id = :setGroup)',
                    ['optionGroup' => (int) $groupId, 'setGroup' => (int) $groupId]
                );
                if ((int) $inUse === 0) {
                    $this->deleteTranslations('configuratorgroup', [(int) $groupId]);
                    $this->connection->delete('s_article_configurator_groups', ['id' => (int) $groupId]);
                    $this->increment('configurator groups');
                }
            }
        }
    }

    private function removePropertyGroup(): void
    {
        $groupId = $this->connection->fetchOne(
            'SELECT id FROM s_filter WHERE name = :name LIMIT 1',
            ['name' => $this->catalog->getPropertyGroup()['name']['de']]
        );
        if ($groupId === false || $groupId === null) {
            return;
        }
        $groupId = (int) $groupId;
        // Options that belong to the demo group only
        $optionIds = $this->fetchIds(
            'SELECT r.optionID FROM s_filter_relations r
             WHERE r.groupID = :group
               AND NOT EXISTS (SELECT 1 FROM s_filter_relations other WHERE other.optionID = r.optionID AND other.groupID <> :otherGroup)',
            ['group' => $groupId, 'otherGroup' => $groupId]
        );
        if ($optionIds !== []) {
            $params = ['ids' => $optionIds];
            $types = ['ids' => ArrayParameterType::INTEGER];
            $valueIds = $this->fetchIds('SELECT id FROM s_filter_values WHERE optionID IN (:ids)', $params, $types);
            if ($valueIds !== []) {
                $this->deleteTranslations('propertyvalue', $valueIds);
                $this->connection->executeStatement(
                    'DELETE FROM s_filter_articles WHERE valueID IN (:ids)',
                    ['ids' => $valueIds],
                    ['ids' => ArrayParameterType::INTEGER]
                );
                $this->connection->executeStatement('DELETE FROM s_filter_values WHERE optionID IN (:ids)', $params, $types);
            }
            $this->deleteTranslations('propertyoption', $optionIds);
            $this->connection->executeStatement('DELETE FROM s_filter_options WHERE id IN (:ids)', $params, $types);
        }
        $this->connection->delete('s_filter_relations', ['groupID' => $groupId]);
        $this->connection->executeStatement('UPDATE s_articles SET filtergroupID = NULL WHERE filtergroupID = :group', ['group' => $groupId]);
        $this->deleteTranslations('propertygroup', [$groupId]);
        $this->connection->delete('s_filter', ['id' => $groupId]);
        $this->increment('property groups');
    }

    private function removeCategories(): void
    {
        $categoryIds = $this->fetchIds(
            'SELECT categoryID FROM s_categories_attributes WHERE attribute1 LIKE :marker',
            ['marker' => DemoDataCatalog::CATEGORY_MARKER . ':%']
        );
        $resource = $this->getCategoryResource();
        foreach ($categoryIds as $id) {
            // A parent removed before may already have taken this category with it.
            if ($this->connection->fetchOne('SELECT id FROM s_categories WHERE id = :id', ['id' => $id]) === false) {
                continue;
            }
            $resource->delete($id);
            $this->increment('categories');
        }
        $this->models->clear();
    }

    private function removeManufacturers(): void
    {
        $resource = $this->getManufacturerResource();
        foreach ($this->catalog->getManufacturers() as $manufacturer) {
            $id = $this->findManufacturerId($manufacturer['name']);
            if ($id === null) {
                continue;
            }
            $used = $this->connection->fetchOne('SELECT 1 FROM s_articles WHERE supplierID = :id LIMIT 1', ['id' => $id]);
            if ($used !== false) {
                $this->log(sprintf('Manufacturer "%s" is still used by other articles and is kept.', $manufacturer['name']));

                continue;
            }
            $resource->delete($id);
            $this->deleteTranslations('supplier', [$id]);
            $this->increment('manufacturers');
        }
        $this->models->clear();
    }

    /**
     * Media of the demo data, recognised by the name prefix in the albums used by install().
     */
    private function removeMedia(): void
    {
        $mediaIds = $this->fetchIds(
            'SELECT id FROM s_media WHERE name LIKE :name AND albumID IN (:albums)',
            ['name' => '%' . DemoDataCatalog::MEDIA_PREFIX . '%', 'albums' => [self::ALBUM_ARTICLES, self::ALBUM_SHOPPING_WORLDS, self::ALBUM_BLOG]],
            ['albums' => ArrayParameterType::INTEGER]
        );
        $resource = $this->getMediaResource();
        foreach ($mediaIds as $id) {
            $used = $this->connection->fetchOne('SELECT 1 FROM s_articles_img WHERE media_id = :id LIMIT 1', ['id' => $id]);
            if ($used !== false) {
                $this->log(sprintf('Media %d is still used by an article and is kept.', $id));

                continue;
            }
            $resource->delete($id);
            $this->increment('media');
        }
        $this->models->clear();
    }

    private function findArticleId(string $number): ?int
    {
        $id = $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE ordernumber = :number LIMIT 1', ['number' => $number]);

        return $id === false || $id === null ? null : (int) $id;
    }

    private function findManufacturerId(string $name): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_articles_supplier WHERE name = :name LIMIT 1', ['name' => $name]);

        return $id === false || $id === null ? null : (int) $id;
    }

    private function findEmotionId(string $name): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_emotion WHERE name = :name LIMIT 1', ['name' => $name]);

        return $id === false || $id === null ? null : (int) $id;
    }

    private function getComponentId(string $xType): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_library_component WHERE x_type = :xType LIMIT 1', ['xType' => $xType]);

        return $id === false || $id === null ? null : (int) $id;
    }

    private function albumExists(int $albumId): bool
    {
        return $this->connection->fetchOne('SELECT id FROM s_media_album WHERE id = :id', ['id' => $albumId]) !== false;
    }

    private function getTaxId(float $rate): int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_core_tax WHERE ABS(tax - :rate) < 0.001 ORDER BY id LIMIT 1', ['rate' => $rate]);
        if ($id === false || $id === null) {
            $id = $this->connection->fetchOne('SELECT id FROM s_core_tax ORDER BY id LIMIT 1');
        }
        if ($id === false || $id === null) {
            throw new RuntimeException('No tax rate found in s_core_tax.');
        }

        return (int) $id;
    }

    /**
     * @param array<string, string> $data
     */
    private function writeMissingTranslation(int $shopId, string $type, int $key, array $data): void
    {
        $existing = $this->translation->read($shopId, $type, $key);
        if (\is_array($existing) && $existing !== []) {
            return;
        }
        $this->translation->write($shopId, $type, $key, $data);
    }

    /**
     * @param list<int> $keys
     */
    private function deleteTranslations(string $type, array $keys): void
    {
        if ($keys === []) {
            return;
        }
        $this->connection->executeStatement(
            'DELETE FROM s_core_translations WHERE objecttype = :type AND objectkey IN (:keys)',
            ['type' => $type, 'keys' => $keys],
            ['keys' => ArrayParameterType::INTEGER]
        );
    }

    /**
     * @param array<string, mixed>                                   $params
     * @param array<string, ArrayParameterType|ParameterType|string> $types
     *
     * @return list<int>
     */
    private function fetchIds(string $sql, array $params, array $types = []): array
    {
        return array_values(array_map('intval', $this->connection->fetchFirstColumn($sql, $params, $types)));
    }

    /**
     * @param array<string, int> $stats
     */
    private function addStats(array $stats): void
    {
        foreach ($stats as $type => $count) {
            $this->stats[$type] = ($this->stats[$type] ?? 0) + $count;
        }
    }

    private function getDemoTheme(): DemoTheme
    {
        return new DemoTheme($this->connection, $this->container->get(ThemeInstaller::class));
    }

    private function increment(string $type): void
    {
        $this->stats[$type] = ($this->stats[$type] ?? 0) + 1;
    }

    private function log(string $message): void
    {
        ($this->logger)($message);
    }

    private function getArticleResource(): ArticleResource
    {
        return $this->container->get(ArticleResource::class);
    }

    private function getCategoryResource(): CategoryResource
    {
        return $this->container->get(CategoryResource::class);
    }

    private function getManufacturerResource(): ManufacturerResource
    {
        return $this->container->get(ManufacturerResource::class);
    }

    private function getMediaResource(): MediaResource
    {
        return $this->container->get(MediaResource::class);
    }

    private function getPropertyGroupResource(): PropertyGroupResource
    {
        return $this->container->get(PropertyGroupResource::class);
    }
}
