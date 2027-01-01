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

use Closure;
use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use RuntimeException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Category as CategoryResource;
use Shopware\Components\Api\Resource\Manufacturer as ManufacturerResource;
use Shopware\Components\Api\Resource\Media as MediaResource;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Installer as ThemeInstaller;
use Shopware\Models\Article\Article as ArticleModel;
use Shopware_Components_Translation;

/**
 * Installs and removes the nuevo5 demo data (catalogue in catalog.php, images in images/).
 *
 * Everything is created through the API resources of the core (manufacturers, categories, property group, media,
 * articles) or, where no resource exists, with plain SQL (shopping world, blog post, premiums). Existing data is never
 * changed, apart from the premiums of the old demo data described at UPSTREAM_DEMO_PREMIUMS. The theme of the default shop is set to nuevo5 (DemoTheme).
 *
 * Every record it creates is noted with a fingerprint (DemoDataRecords). remove() deletes only noted records that nobody
 * has changed and that nothing else uses (DemoDataRemoval); kept() tells what stays and why. What already existed under
 * the same number or name is used or left alone, and never noted.
 *
 * install() and remove() work in steps, so that a run in the background can continue after an abort. Every step can be
 * repeated without harm. Whoever calls them holds the lock MaintenanceKind::DEMO_DATA.
 *
 * @phpstan-import-type Article from DemoDataCatalog
 * @phpstan-import-type Blog from DemoDataCatalog
 * @phpstan-import-type Emotion from DemoDataCatalog
 * @phpstan-import-type Premium from DemoDataCatalog
 * @phpstan-import-type Texts from DemoDataCatalog
 * @phpstan-import-type Decision from DemoDataRemoval
 * @phpstan-import-type Reason from DemoDataRemoval
 *
 * @phpstan-type Kept array{type: string, name: string, action: string, reasons: list<Reason>}
 */
class DemoDataInstaller
{
    public const ALBUM_ARTICLES = -1;

    public const ALBUM_SHOPPING_WORLDS = -3;

    public const ALBUM_BLOG = -11;

    public const CONFIGURATOR_SET_PREFIX = 'nuevo5-demo-set-';

    private const CUSTOMER_GROUP = 'EK';

    /**
     * Articles per step of remove()
     */
    private const REMOVED_ARTICLES = 5;

    /**
     * Records per transaction of remove()
     */
    private const REMOVED_AT_ONCE = 5;

    /**
     * Table of a record => name in the statistics
     */
    private const STATS = [
        DemoDataStructure::ARTICLE => 'articles',
        DemoDataStructure::BLOG_POST => 'blog posts',
        DemoDataStructure::EMOTION => 'shopping worlds',
        DemoDataStructure::PREMIUM => 'premiums',
        DemoDataStructure::CATEGORY => 'categories',
        DemoDataStructure::MANUFACTURER => 'manufacturers',
        DemoDataStructure::PROPERTY_SET => 'property groups',
        DemoDataStructure::CONFIGURATOR_GROUP => 'configurator groups',
        DemoDataStructure::MEDIA => 'media',
        DemoDataStructure::THEME_VALUE => 'theme settings',
        DemoDataStructure::SNIPPET => 'text blocks',
    ];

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

    /**
     * @var array{shopId: int, mainCategoryId: int, englishShopId: int|null, manufacturers: array<string, int>, categories: array<string, int>, propertyGroupId: int}|null
     */
    private ?array $base = null;

    private DemoDataSchema $schema;

    private DemoDataStructure $structure;

    private DemoDataRecords $records;

    private DemoDataRemoval $removal;

    /**
     * @var list<Kept>
     */
    private array $kept = [];

    public function __construct(Container $container, DemoDataCatalog $catalog, ?callable $logger = null)
    {
        $this->container = $container;
        $this->catalog = $catalog;
        $this->connection = $container->get(Connection::class);
        $this->models = $container->get(ModelManager::class);
        $this->translation = $container->get(Shopware_Components_Translation::class);
        $this->schema = $container->get(DemoDataSchema::class);
        $this->structure = $container->get(DemoDataStructure::class);
        $this->records = $container->get(DemoDataRecords::class);
        $this->removal = $container->get(DemoDataRemoval::class);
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
        return $this->run($this->installSteps());
    }

    /**
     * Removes the data created by install(), except what the operator has changed or uses; see kept().
     *
     * @return array<string, int> number of removed records per type
     */
    public function remove(): array
    {
        return $this->run($this->removeSteps());
    }

    public function countInstallSteps(): int
    {
        return \count($this->installSteps());
    }

    public function countRemoveSteps(): int
    {
        return \count($this->removeSteps());
    }

    /**
     * One step of install(), beginning with 0.
     */
    public function installStep(int $step): void
    {
        $this->run(\array_slice($this->installSteps(), $step, 1));
    }

    /**
     * One step of remove(), beginning with 0.
     */
    public function removeStep(int $step): void
    {
        $this->run(\array_slice($this->removeSteps(), $step, 1));
    }

    /**
     * What remove() or its last step has left and why.
     *
     * @return list<Kept>
     */
    public function kept(): array
    {
        return $this->kept;
    }

    /**
     * What remove() would leave.
     *
     * @return list<Kept>
     */
    public function willKeep(): array
    {
        $this->schema->refresh();

        return DemoDataRemoval::kept($this->removal->decisions());
    }

    /**
     * Whether there are records that remove() knows. Afterwards there are none: what has stayed belongs to the operator.
     */
    public function hasData(): bool
    {
        return $this->records->exist();
    }

    /**
     * Whether there are demo articles without a note, from before the notes or left by remove().
     */
    public function hasUnknownData(): bool
    {
        return array_diff($this->demoArticles(), array_keys($this->records->notes()[DemoDataStructure::ARTICLE] ?? [])) !== [];
    }

    /**
     * Whether install() would create something, also after an aborted installation.
     */
    public function isIncomplete(): bool
    {
        foreach ([...$this->catalog->getArticles(), ...$this->catalog->getPremiums()] as $article) {
            if ($this->findArticleId($article['number']) === null) {
                return true;
            }
        }
        foreach ($this->catalog->getPremiums() as $premium) {
            if ($this->needsPremium($premium['number'])) {
                return true;
            }
        }
        $shop = $this->getDefaultShop();

        return $this->needsEmotion($shop['categoryId'])
            || !$this->hasBlogPost()
            || !$this->getDemoTheme()->isInstalled($shop['id']);
    }

    /**
     * Number of articles that do not belong to the demo data.
     */
    public function countOtherArticles(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles') - \count($this->demoArticles());
    }

    /**
     * Number of demo articles (without premium articles) found in the database.
     */
    public function countInstalledArticles(): int
    {
        return \count(array_intersect_key($this->demoArticles(), array_flip(array_column($this->catalog->getArticles(), 'number'))));
    }

    /**
     * @param list<Closure(): void> $steps
     *
     * @return array<string, int>
     */
    private function run(array $steps): array
    {
        $this->stats = [];
        $this->kept = [];
        $this->base = null;
        $this->schema->refresh();
        foreach ($steps as $step) {
            $step();
        }
        $this->models->clear();

        return $this->stats;
    }

    /**
     * @return list<Closure(): void>
     */
    private function installSteps(): array
    {
        $steps = [function (): void {
            $this->base();
        }];
        foreach ($this->catalog->getArticles() as $article) {
            $steps[] = function () use ($article): void {
                if ($this->findArticleId($article['number']) === null) {
                    $base = $this->base();
                    $this->installArticle($article, $base['manufacturers'], $base['categories'][$article['category']], $base['propertyGroupId'], $base['englishShopId']);
                }
            };
        }

        return [
            ...$steps,
            function (): void {
                $base = $this->base();
                $this->installPremiums($base['manufacturers'], $base['propertyGroupId'], $base['englishShopId']);
                $this->removeOutdatedUpstreamPremiums();
            },
            $this->installAssignments(...),
            function (): void {
                $base = $this->base();
                $this->installEmotion($base['mainCategoryId'], $base['englishShopId']);
            },
            function (): void {
                $base = $this->base();
                $this->installBlog($base['mainCategoryId'], $base['englishShopId']);
            },
            function (): void {
                $base = $this->base();
                $this->addStats($this->getDemoTheme()->install($base['shopId'], $base['englishShopId']));
            },
        ];
    }

    /**
     * @return list<Closure(): void>
     */
    private function removeSteps(): array
    {
        $articles = (int) ceil((\count($this->catalog->getArticles()) + \count($this->catalog->getPremiums())) / self::REMOVED_ARTICLES);

        return [
            function (): void {
                $this->delete([DemoDataStructure::THEME_VALUE, DemoDataStructure::SNIPPET]);
                $this->delete([DemoDataStructure::BLOG_POST]);
                $this->delete([DemoDataStructure::EMOTION]);
                $this->delete([DemoDataStructure::PREMIUM]);
                $this->removeAssignments($this->removal->decisions());
            },
            ...array_fill(0, $articles, fn () => $this->delete([DemoDataStructure::ARTICLE], self::REMOVED_ARTICLES)),
            ...array_map(fn (array $tables): Closure => fn () => $this->delete($tables), [
                [DemoDataStructure::ARTICLE],
                [DemoDataStructure::CONFIGURATOR_SET],
                [DemoDataStructure::CONFIGURATOR_OPTION],
                [DemoDataStructure::CONFIGURATOR_GROUP],
                [DemoDataStructure::PROPERTY_VALUE, DemoDataStructure::PROPERTY, DemoDataStructure::PROPERTY_SET],
                [DemoDataStructure::CATEGORY],
                [DemoDataStructure::MANUFACTURER],
            ]),
            function (): void {
                $this->delete([DemoDataStructure::MEDIA]);
                $this->kept = DemoDataRemoval::kept($this->removal->decisions());
                foreach ($this->kept as $kept) {
                    $this->log(sprintf('Kept: %s "%s" (%s).', $kept['type'], $kept['name'], implode(', ', array_map(static fn (array $reason): string => $reason['label'] ?? $reason['type'], $kept['reasons']))));
                }
                $this->records->forgetAll();
            },
        ];
    }

    /**
     * What all articles need; created if it is missing.
     *
     * @return array{shopId: int, mainCategoryId: int, englishShopId: int|null, manufacturers: array<string, int>, categories: array<string, int>, propertyGroupId: int}
     */
    private function base(): array
    {
        if ($this->base === null) {
            $shop = $this->getDefaultShop();
            $englishShopId = $this->getEnglishShopId($shop['id']);
            if ($englishShopId === null) {
                $this->log('No shop with locale en_GB found, English texts are skipped.');
            }
            $this->installConfiguratorGroups($englishShopId);
            $this->base = [
                'shopId' => $shop['id'],
                'mainCategoryId' => $shop['categoryId'],
                'englishShopId' => $englishShopId,
                'manufacturers' => $this->installManufacturers($englishShopId),
                'categories' => $this->installCategories($shop['categoryId'], $englishShopId),
                'propertyGroupId' => $this->installPropertyGroup($englishShopId),
            ];
        }

        return $this->base;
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
     * for the order number yet, so a basket value changed by the operator is kept. An article of the operator with such
     * a number gets none: it would be given away.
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
            if (!$this->needsPremium($premium['number'])) {
                continue;
            }
            $this->records->create(DemoDataStructure::PREMIUM, fn (): int => $this->insert(DemoDataStructure::PREMIUM, [
                'startprice' => $premium['startprice'],
                'ordernumber' => $premium['number'],
                'ordernumber_export' => $premium['number'],
                'subshopID' => 0,
            ]));
            $this->increment('premiums');
            $this->log(sprintf('Premium %s from a basket value of %.2f created.', $premium['number'], $premium['startprice']));
        }
    }

    private function needsPremium(string $number): bool
    {
        return isset($this->demoArticles()[$number])
            && $this->connection->fetchOne('SELECT 1 FROM s_addon_premiums WHERE ordernumber = ? LIMIT 1', [$number]) === false;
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
    private function installArticle(array $article, array $manufacturerIds, ?int $categoryId, int $propertyGroupId, ?int $englishShopId): void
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

        $this->connection->transactional(function () use ($params, $configurator): void {
            $id = $this->records->create(DemoDataStructure::ARTICLE, function () use ($params, $configurator): int {
                $resource = $this->getArticleResource();
                $product = $resource->create($params);
                if ($configurator !== null) {
                    $resource->generateVariantImages($product);
                }

                return (int) $product->getId();
            });
            if ($configurator !== null) {
                $this->records->create(DemoDataStructure::CONFIGURATOR_SET, fn (): int => (int) $this->connection->fetchOne('SELECT configurator_set_id FROM s_articles WHERE id = ?', [$id]));
            }
        });
        $this->increment('articles');
        $this->log(sprintf('Article %s created.', $article['number']));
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
     * Accessories ("related") and similar articles. Runs after all articles exist. Written with SQL, because the article
     * resource expects a complete main variant on update.
     */
    private function installAssignments(): void
    {
        $noted = $this->records->notes()[DemoDataStructure::ARTICLE] ?? [];
        foreach ($this->catalog->getArticles() as $article) {
            $id = $this->findArticleId($article['number']);
            if ($id === null || !isset($noted[$id])) {
                continue;
            }
            $missing = [];
            foreach (['s_articles_similar' => $article['similar'], 's_articles_relationships' => $article['related']] as $table => $numbers) {
                $wanted = array_diff(array_filter(array_map($this->findArticleId(...), $numbers)), [$id]);
                foreach (array_diff($wanted, $this->fetchIds('SELECT relatedarticle FROM ' . $table . ' WHERE articleID = :id', ['id' => $id])) as $relatedId) {
                    $missing[] = [$table, ['articleID' => $id, 'relatedarticle' => (string) $relatedId]];
                }
            }
            if ($missing !== []) {
                $this->records->change(DemoDataStructure::ARTICLE, $id, function () use ($missing): void {
                    foreach ($missing as [$table, $row]) {
                        $this->connection->insert($table, $row);
                    }
                });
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
                $id = $this->records->create(DemoDataStructure::MANUFACTURER, function () use ($manufacturer, $englishShopId): int {
                    $model = $this->getManufacturerResource()->create([
                        'name' => $manufacturer['name'],
                        'description' => $manufacturer['description']['de'],
                    ]);
                    $this->translate($englishShopId, 'supplier', (int) $model->getId(), ['description' => $manufacturer['description']['en']]);

                    return (int) $model->getId();
                });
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
            // A renamed one belongs to the operator by now
            'SELECT a.categoryID FROM s_categories_attributes a INNER JOIN s_categories c ON c.id = a.categoryID WHERE a.attribute1 = ? AND c.description = ? ORDER BY c.id LIMIT 1',
            [$marker, $name['de']]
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
        $this->increment('categories');

        return $this->records->create(DemoDataStructure::CATEGORY, fn (): int => (int) $this->getCategoryResource()->create($params)->getId());
    }

    /**
     * The set with its property and all values, so that creating an article adds nothing to it.
     */
    private function installPropertyGroup(?int $englishShopId): int
    {
        $property = $this->catalog->getPropertyGroup();
        $id = $this->findId('SELECT id FROM s_filter WHERE name = ? ORDER BY id LIMIT 1', [$property['name']['de']]);
        $optionId = $id === null ? null : $this->findId(
            'SELECT o.id FROM s_filter_options o INNER JOIN s_filter_relations r ON r.optionID = o.id WHERE r.groupID = ? AND o.name = ? ORDER BY o.id LIMIT 1',
            [$id, $property['option']['de']]
        );
        if ($id === null || $optionId === null) {
            $this->connection->transactional(function () use (&$id, &$optionId, $property, $englishShopId): void {
                $isNew = $id === null;
                $id ??= $this->insert(DemoDataStructure::PROPERTY_SET, ['name' => $property['name']['de'], 'position' => 99, 'comparable' => 1, 'sortmode' => 0]);
                $optionId = $this->insert(DemoDataStructure::PROPERTY, ['name' => $property['option']['de'], 'filterable' => 1]);
                $this->connection->insert('s_filter_relations', ['groupID' => $id, 'optionID' => $optionId, 'position' => 0]);
                $this->records->create(DemoDataStructure::PROPERTY, function () use ($optionId, $property, $englishShopId): int {
                    $this->translate($englishShopId, 'propertyoption', $optionId, ['optionName' => $property['option']['en']]);

                    return $optionId;
                });
                if ($isNew) {
                    $this->records->create(DemoDataStructure::PROPERTY_SET, function () use ($id, $property, $englishShopId): int {
                        $this->translate($englishShopId, 'propertygroup', $id, ['groupName' => $property['name']['en']]);

                        return $id;
                    });
                    $this->increment('property groups');
                }
            });
        }
        foreach ([...$this->catalog->getArticles(), ...$this->catalog->getPremiums()] as $article) {
            if ($this->findId('SELECT id FROM s_filter_values WHERE optionID = ? AND value = ? LIMIT 1', [$optionId, $article['material']['de']]) === null) {
                $this->records->create(DemoDataStructure::PROPERTY_VALUE, function () use ($optionId, $article, $englishShopId): int {
                    $valueId = $this->insert(DemoDataStructure::PROPERTY_VALUE, ['optionID' => $optionId, 'value' => $article['material']['de'], 'position' => 0]);
                    $this->translate($englishShopId, 'propertyvalue', $valueId, ['optionValue' => $article['material']['en']]);

                    return $valueId;
                });
            }
        }

        return (int) $id;
    }

    /**
     * Groups and options of the variants, so that creating an article adds none.
     */
    private function installConfiguratorGroups(?int $englishShopId): void
    {
        foreach ($this->catalog->getArticles() as $article) {
            foreach ($article['configurator']['groups'] ?? [] as $group) {
                $groupId = $this->findId('SELECT id FROM s_article_configurator_groups WHERE name = ? ORDER BY id LIMIT 1', [$group['name']['de']]);
                if ($groupId === null) {
                    $groupId = $this->records->create(DemoDataStructure::CONFIGURATOR_GROUP, function () use ($group, $englishShopId): int {
                        $id = $this->insert(DemoDataStructure::CONFIGURATOR_GROUP, ['name' => $group['name']['de'], 'position' => 0]);
                        $this->translate($englishShopId, 'configuratorgroup', $id, ['name' => $group['name']['en']]);

                        return $id;
                    });
                    $this->increment('configurator groups');
                }
                foreach ($group['options'] as $position => $option) {
                    if ($this->findId('SELECT id FROM s_article_configurator_options WHERE group_id = ? AND name = ? LIMIT 1', [$groupId, $option['de']]) === null) {
                        $this->records->create(DemoDataStructure::CONFIGURATOR_OPTION, function () use ($groupId, $option, $position, $englishShopId): int {
                            $id = $this->insert(DemoDataStructure::CONFIGURATOR_OPTION, ['group_id' => $groupId, 'name' => $option['de'], 'position' => $position]);
                            $this->translate($englishShopId, 'configuratoroption', $id, ['name' => $option['en']]);

                            return $id;
                        });
                    }
                }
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
        if (!$this->needsEmotion($mainCategoryId)) {
            $this->log('The start page already has a shopping world, no other one is created.');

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
        $this->records->create(DemoDataStructure::EMOTION, fn (): int => $this->createEmotion($emotion, $mediaPath, $bannerComponent, $sliderComponent, $mainCategoryId, $englishShopId));
    }

    /**
     * Copies made for the preview do not count.
     */
    private function needsEmotion(int $mainCategoryId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_emotion WHERE name = ? AND preview_id IS NULL LIMIT 1', [$this->catalog->getEmotion()['name']]) === false
            && $this->connection->fetchOne(
                'SELECT 1 FROM s_emotion e
                 INNER JOIN s_emotion_categories c ON c.emotion_id = e.id
                 WHERE c.category_id = ? AND e.active = 1 AND e.is_landingpage = 0 AND e.preview_id IS NULL LIMIT 1',
                [$mainCategoryId]
            ) === false;
    }

    /**
     * @param Emotion $emotion
     */
    private function createEmotion(array $emotion, string $mediaPath, int $bannerComponent, int $sliderComponent, int $mainCategoryId, ?int $englishShopId): int
    {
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

        $this->insertEmotionElement($emotionId, $bannerComponent, 1, 1, 2, 4, [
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
        $this->translate($englishShopId, 'emotionElement', $sliderId, ['article_slider_title' => $emotion['sliderTitle']['en']]);
        $this->increment('shopping worlds');
        $this->log(sprintf('Shopping world "%s" created.', $emotion['name']));

        return $emotionId;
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
        if ($this->hasBlogPost()) {
            return;
        }
        $blog = $this->catalog->getBlog();
        $categoryId = $this->findOrCreateCategory('blog', $blog['category'], $mainCategoryId, 90, true, $englishShopId);
        $mediaId = $this->createMedia($blog['image'], self::ALBUM_BLOG);
        $this->records->create(DemoDataStructure::BLOG_POST, fn (): int => $this->createBlogPost($blog, $categoryId, $mediaId, $englishShopId));
    }

    /**
     * Also an edited one: with the title or the image of the catalogue in the blog category of the demo data.
     */
    private function hasBlogPost(): bool
    {
        $blog = $this->catalog->getBlog();

        return $this->connection->fetchOne(
            'SELECT 1 FROM s_blog b
             INNER JOIN s_categories_attributes c ON c.categoryID = b.category_id AND c.attribute1 = ?
             WHERE b.title = ? OR EXISTS (SELECT 1 FROM s_blog_media m INNER JOIN s_media f ON f.id = m.media_id WHERE m.blog_id = b.id AND f.name LIKE ?) LIMIT 1',
            [DemoDataCatalog::CATEGORY_MARKER . ':blog', $blog['title']['de'], pathinfo($blog['image'], \PATHINFO_FILENAME) . '%']
        ) !== false;
    }

    /**
     * @param Blog $blog
     */
    private function createBlogPost(array $blog, int $categoryId, int $mediaId, ?int $englishShopId): int
    {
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
            'media_id' => $mediaId,
            'preview' => 1,
        ]);
        foreach ($blog['articles'] as $number) {
            $articleId = $this->findArticleId($number);
            if ($articleId !== null) {
                $this->connection->insert('s_blog_assigned_articles', ['blog_id' => $blogId, 'article_id' => $articleId]);
            }
        }
        $this->translate($englishShopId, 'blog', $blogId, [
            'title' => $blog['title']['en'],
            'shortDescription' => $blog['shortDescription']['en'],
            'description' => $blog['description']['en'],
        ]);
        $this->increment('blog posts');

        return $blogId;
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
            $id = $this->records->create(DemoDataStructure::MEDIA, fn (): int => (int) $this->getMediaResource()->create([
                'album' => $albumId,
                'file' => $file,
                'name' => pathinfo($fileName, PATHINFO_FILENAME),
                'description' => pathinfo($fileName, PATHINFO_FILENAME),
            ])->getId());
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
            if (is_dir($tempDir)) {
                rmdir($tempDir);
            }
        }
        $this->increment('media');

        return $id;
    }

    /**
     * The decision is made again for a few records at a time, in the transaction that deletes them: removing takes a while,
     * and what somebody has changed or used in the meantime stays.
     *
     * @param non-empty-list<string> $tables of the records, in this order. Several ones share rows or stay and go together:
     *                                       all of their records at once, without the first the second would look changed
     * @param int|null               $limit  at most so many records
     */
    private function delete(array $tables, ?int $limit = null): void
    {
        $delete = array_fill_keys($tables, []);
        $deactivate = [];
        foreach ($this->removal->decisions() as $decision) {
            if (!\in_array($decision['table'], $tables, true)) {
                continue;
            }
            if ($decision['action'] === DemoDataRemoval::DELETE) {
                $delete[$decision['table']][] = $decision['id'];
            } elseif ($decision['action'] === DemoDataRemoval::DEACTIVATE) {
                $deactivate[] = $decision['id'];
            }
        }
        if (\count($tables) > 1) {
            $groups = [$delete];
        } else {
            // The last ones first: a category after those below it
            $ids = \array_slice(array_reverse($delete[$tables[0]]), 0, $limit);
            $groups = array_map(static fn (array $ids): array => [$tables[0] => $ids], array_chunk([...$deactivate, ...$ids], self::REMOVED_AT_ONCE));
        }
        foreach ($groups as $group) {
            $this->connection->transactional(fn () => $this->deleteUnused(array_filter($group)));
        }
        $this->models->clear();
    }

    /**
     * @param array<string, list<int>> $records table => ids
     */
    private function deleteUnused(array $records): void
    {
        foreach ($records as $table => $ids) {
            $this->structure->lock($table, $ids);
        }
        $decisions = [];
        foreach ($records === [] ? [] : $this->removal->decisions() as $decision) {
            $decisions[$decision['table']][$decision['id']] = $decision;
        }
        foreach ($records as $table => $ids) {
            foreach ($ids as $id) {
                $decision = $decisions[$table][$id] ?? null;
                if ($decision === null || $decision['action'] === DemoDataRemoval::KEEP) {
                    continue;
                }
                if ($decision['action'] === DemoDataRemoval::DEACTIVATE) {
                    $this->deactivateArticle($id);
                    continue;
                }
                $this->deleteRecord($decision);
                if (isset(self::STATS[$table])) {
                    $this->increment(self::STATS[$table]);
                }
            }
        }
    }

    /**
     * Before the articles themselves: deleting one takes the assignments to it along, and the others would look changed.
     *
     * @param list<Decision> $decisions
     */
    private function removeAssignments(array $decisions): void
    {
        $articles = array_filter($decisions, static fn (array $decision): bool => $decision['table'] === DemoDataStructure::ARTICLE);
        $deleted = array_column(array_filter($articles, static fn (array $decision): bool => $decision['action'] === DemoDataRemoval::DELETE), 'id');
        foreach ($deleted === [] ? [] : $articles as ['id' => $id]) {
            $this->records->change(DemoDataStructure::ARTICLE, $id, function () use ($id, $deleted): void {
                foreach (['s_articles_similar', 's_articles_relationships'] as $table) {
                    $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE articleID = ? AND relatedarticle IN (?)', [$id, array_map(strval(...), $deleted)], [1 => ArrayParameterType::STRING]);
                }
            });
        }
    }

    /**
     * Articles, categories, manufacturers and media are deleted by their resource, so that plugins hear of it and the
     * files go as well. It leaves some of the rows, e.g. the images of variants.
     *
     * @param Decision $decision
     */
    private function deleteRecord(array $decision): void
    {
        $this->models->clear();
        $resource = match ($decision['table']) {
            DemoDataStructure::ARTICLE => $this->getArticleResource(),
            DemoDataStructure::CATEGORY => $this->getCategoryResource(),
            DemoDataStructure::MANUFACTURER => $this->getManufacturerResource(),
            DemoDataStructure::MEDIA => $this->getMediaResource(),
            default => null,
        };
        if ($resource !== null) {
            $this->structure->delete(array_values(array_filter($decision['rows'], static fn (array $row): bool => !\in_array($row['table'], [$decision['table'], DemoDataStructure::VARIANT], true))));
            $resource->delete($decision['id']);
        }
        $this->structure->delete($decision['rows']);
        $this->records->forget($decision['table'], [$decision['id']]);
    }

    /**
     * An ordered article stays for the order, out of sight: inactive and without what install() has assigned to it.
     */
    private function deactivateArticle(int $id): void
    {
        $this->records->change(DemoDataStructure::ARTICLE, $id, function () use ($id): void {
            $params = ['id' => $id, 'categories' => array_keys($this->records->notes()[DemoDataStructure::CATEGORY] ?? []) ?: [0]];
            $types = ['categories' => ArrayParameterType::INTEGER];
            foreach (['s_articles_categories' => ['articleID', 'categoryID'], 's_articles_categories_ro' => ['articleID', 'parentCategoryID'], 's_articles_categories_seo' => ['article_id', 'category_id'], 's_categories_manual_sorting' => ['product_id', 'category_id']] as $table => [$article, $category]) {
                $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE %s = :id AND %s IN (:categories)', $table, $article, $category), $params, $types);
            }
            foreach (['s_articles_similar', 's_articles_relationships'] as $table) {
                $this->connection->delete($table, ['articleID' => $id]);
            }
            $this->models->clear();
            $article = $this->models->find(ArticleModel::class, $id);
            if ($article instanceof ArticleModel && $article->getActive()) {
                $article->setActive(false);
                $this->models->flush();
                $this->increment('articles deactivated');
            }
        });
    }

    /**
     * Ids of the demo articles by order number of the catalogue. One with another name belongs to the operator.
     *
     * @return array<string, int>
     */
    private function demoArticles(): array
    {
        $articles = [];
        foreach ([...$this->catalog->getArticles(), ...$this->catalog->getPremiums()] as $article) {
            $id = $this->findId('SELECT a.id FROM s_articles a INNER JOIN s_articles_details d ON d.articleID = a.id WHERE d.ordernumber = ? AND a.name = ? LIMIT 1', [$article['number'], $article['name']['de']]);
            if ($id !== null) {
                $articles[$article['number']] = $id;
            }
        }

        return $articles;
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
    private function translate(?int $shopId, string $type, int $key, array $data): void
    {
        if ($shopId !== null) {
            $this->translation->write($shopId, $type, $key, $data);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insert(string $table, array $row): int
    {
        $this->connection->executeStatement(
            sprintf('INSERT INTO %s (`%s`) VALUES (%s)', $table, implode('`, `', array_keys($row)), implode(', ', array_fill(0, \count($row), '?'))),
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param list<mixed> $params
     */
    private function findId(string $sql, array $params): ?int
    {
        $id = $this->connection->fetchOne($sql, $params);

        return $id === false || $id === null ? null : (int) $id;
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
        return new DemoTheme($this->connection, $this->container->get(ThemeInstaller::class), $this->records);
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
}
