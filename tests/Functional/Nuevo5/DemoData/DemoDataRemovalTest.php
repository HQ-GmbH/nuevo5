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

namespace Shopware\Tests\Functional\Nuevo5\DemoData;

use Doctrine\DBAL\Connection;
use Enlight_Event_Handler_Default;
use Nuevo5\DemoData\DemoDataCatalog;
use Nuevo5\DemoData\DemoDataInstaller;
use Nuevo5\DemoData\DemoDataRecords;
use Nuevo5\DemoData\DemoDataRemoval;
use Nuevo5\DemoData\DemoDataStructure;
use Nuevo5\DemoData\DemoTheme;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Models\Article\Detail;
use Shopware\Models\Category\Category;
use Shopware\Models\Media\Media;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\OldDemoDataBehaviour;
use Shopware_Components_Translation;

/**
 * Removing the demo data deletes only what install() has created, nobody has changed and nothing else uses. Aborted
 * installations and removals can always be finished.
 *
 * The demo data are installed once for all tests, because of the thumbnails; every test is rolled back to that state.
 *
 * @phpstan-import-type Decision from DemoDataRemoval
 * @phpstan-import-type Row from DemoDataStructure
 * @phpstan-import-type Kept from DemoDataInstaller
 */
class DemoDataRemovalTest extends TestCase
{
    use ContainerTrait;
    use OldDemoDataBehaviour;

    private const OWN = 'n5 own';

    /**
     * @var array<string, int> rows before the installation
     */
    private static array $before = [];

    /**
     * @var array<string, string> path => content: what a test deletes is not rolled back
     */
    private static array $files = [];

    private Connection $connection;

    private DemoDataCatalog $catalog;

    public static function setUpBeforeClass(): void
    {
        // A controller of an earlier test may have set a limit for the whole process
        set_time_limit(0);
        $container = Shopware()->Container();
        $connection = $container->get(Connection::class);
        // As a plugin creates them, before the transaction: MySQL ends it with every new table
        self::dropPluginTables($connection);
        $connection->executeStatement('CREATE TABLE n5_test_keys (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, maker INT, place INT UNSIGNED,
            CONSTRAINT n5_test_maker FOREIGN KEY (maker) REFERENCES s_articles_supplier (id) ON DELETE CASCADE,
            CONSTRAINT n5_test_place FOREIGN KEY (place) REFERENCES s_articles_details (id) ON DELETE CASCADE) ENGINE = InnoDB');
        $connection->executeStatement('CREATE TABLE n5_test_names (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, brand_id INT, filterID INT, cat_id BIGINT, group_id INT, Artikel INT, produktgruppe SMALLINT UNSIGNED, xid INT, amount INT, brand_ids VARCHAR(99), data LONGTEXT
        ) ENGINE = InnoDB');
        $connection->executeStatement('CREATE TABLE s_user_n5_test (product_id INT UNSIGNED NOT NULL, slot INT NOT NULL, PRIMARY KEY (product_id, slot)) ENGINE = InnoDB');
        $connection->beginTransaction();
        // Otherwise the start page has a shopping world already and gets none
        $connection->executeStatement('UPDATE s_emotion SET active = 0');
        self::deleteSelectionOfMissingBlogPost($connection);
        self::$before = self::counts($connection, [...array_keys(DemoDataStructure::rowTypes()), 's_core_translations', 's_articles_categories_ro', DemoDataRecords::TABLE]);
        $container->get('models')->clear();
        (new DemoDataInstaller($container, new DemoDataCatalog()))->install();
        $media = $container->get(MediaServiceInterface::class);
        foreach ($connection->fetchFirstColumn('SELECT m.path FROM s_media m INNER JOIN ' . DemoDataRecords::TABLE . " r ON r.record_table = 's_media' AND r.record_id = m.id") as $path) {
            self::$files[(string) $path] = (string) $media->read((string) $path);
        }
    }

    public static function tearDownAfterClass(): void
    {
        $container = Shopware()->Container();
        self::deleteFiles();
        $container->get(Connection::class)->rollBack();
        self::dropPluginTables($container->get(Connection::class));
        $container->get('models')->clear();
        self::$before = self::$files = [];
    }

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->catalog = new DemoDataCatalog();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        // Images a test has installed in addition
        self::deleteFiles(array_keys(self::$files));
        $this->connection->rollBack();
        $media = $this->getContainer()->get(MediaServiceInterface::class);
        foreach (self::$files as $path => $content) {
            if (!$media->has($path)) {
                $media->write($path, $content);
            }
        }
        parent::tearDown();
    }

    public function testUnchangedDemoDataGoCompletely(): void
    {
        static::assertSame([], $this->installer()->willKeep());
        $installer = $this->installer();
        $installer->remove();
        static::assertSame([], $installer->kept());
        static::assertSame(self::$before, self::counts($this->connection, array_keys(self::$before)));
    }

    /**
     * Every value of every row of every noted record counts, apart from the keys and DemoDataRecords::IGNORED.
     */
    public function testEveryValueIsPartOfTheFingerprint(): void
    {
        $structure = $this->getContainer()->get(DemoDataStructure::class);
        $records = $this->records();
        $ignored = [];
        foreach (DemoDataRecords::IGNORED as $tables) {
            foreach ($tables as $table => $columns) {
                foreach ($columns as $column) {
                    $ignored[] = $table . '.' . $column;
                }
            }
        }
        $checked = [];
        $notFound = [];
        foreach ($records->notes() as $root => $notes) {
            $byRecord = [];
            foreach ($structure->rows($root, array_keys($notes)) as $row) {
                foreach ($row['owners'] as $id) {
                    $byRecord[$id][] = $row;
                }
            }
            static::assertSame(array_keys($notes), array_keys($byRecord));
            foreach ($byRecord as $id => $rows) {
                $rows = array_map(static fn (array $row): array => ['owners' => [$id]] + $row, $rows);
                static::assertSame($notes[$id], $records->fingerprints($root, $rows)[$id], $root . ' ' . $id);
                foreach ($rows as $index => $row) {
                    if (!$row['counted']) {
                        static::assertSame('s_articles_translations', $row['table']);
                        continue;
                    }
                    // With the record itself: without it there is no fingerprint
                    $before = $index === 0 ? [] : [$rows[0]];
                    $unchanged = $records->fingerprints($root, [...$before, $row])[$id];
                    foreach ($row['values'] as $column => $value) {
                        $changed = [...$before, ['values' => [$column => $value . '7'] + $row['values']] + $row];
                        $name = $row['table'] . '.' . $column;
                        $checked[$name] = true;
                        if ($records->fingerprints($root, $changed)[$id] === $unchanged) {
                            $notFound[$name] = true;
                        }
                    }
                }
            }
        }
        static::assertGreaterThan(250, \count($checked));
        foreach ($ignored as $name) {
            static::assertArrayHasKey($name, $notFound + array_diff_key(array_flip($ignored), $checked), $name);
        }
        $unexpected = array_filter(
            array_keys($notFound),
            static fn (string $name): bool => !str_ends_with($name, '.id') && !\in_array($name, $ignored, true)
                // The key in the row of free text fields, which has no other value
                && !(str_contains($name, '_attributes.') && \in_array($name, DemoDataStructure::keys(), true))
        );
        static::assertSame([], array_values($unexpected));

        // A free text field that is added later counts as soon as it has a value
        $root = DemoDataStructure::CONFIGURATOR_OPTION;
        $rows = $structure->rows($root, [$this->noted($root)[0]]);
        $attributes = ['table' => $root . '_attributes', 'alias' => $root . '_attributes', 'values' => ['id' => '1', 'optionID' => '1', 'own' => null]] + $rows[0];
        static::assertSame($records->fingerprints($root, $rows), $records->fingerprints($root, [...$rows, $attributes]));
        $attributes['values']['own'] = self::OWN;
        static::assertNotSame($records->fingerprints($root, $rows), $records->fingerprints($root, [...$rows, $attributes]));
    }

    /**
     * The same in the database: every column changed once, every kind of row added once.
     */
    public function testEveryChangeInTheDatabaseKeepsTheRecord(): void
    {
        $structure = $this->getContainer()->get(DemoDataStructure::class);
        $records = $this->records();
        $keys = DemoDataStructure::keys();
        $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0, UNIQUE_CHECKS = 0');
        try {
            $seen = [];
            foreach ($records->notes() as $root => $notes) {
                foreach (array_filter($structure->rows($root, array_keys($notes)), static fn (array $row): bool => $row['counted']) as $row) {
                    foreach ($row['values'] as $column => $value) {
                        $name = $root . ' ' . $row['alias'] . '.' . $column;
                        if (isset($seen[$name]) || $column === 'id' || \in_array($row['table'] . '.' . $column, $keys, true) || $this->isIgnored($row['table'], $column)) {
                            continue;
                        }
                        $seen[$name] = true;
                        $this->connection->beginTransaction();
                        try {
                            $this->change($row['table'], $column, $row['key'], $value);
                            static::assertFalse($records->isUnchanged($root, $row['owners'][0]), $name);
                        } finally {
                            $this->connection->rollBack();
                        }
                    }
                }
            }
            static::assertGreaterThan(200, \count($seen));

            $added = 0;
            foreach ($keys as $key) {
                [$table, $column] = explode('.', $key, 2);
                foreach (array_keys($records->notes()) as $root) {
                    $id = $this->noted($root)[0];
                    $rows = $structure->rows($root, [$id]);
                    foreach ($rows as $row) {
                        if (str_contains($row['alias'], '#') || !isset($row['values']['id']) || !$this->belongs($root, $row['table'], $table, $column)) {
                            continue;
                        }
                        $this->connection->beginTransaction();
                        try {
                            $this->connection->executeStatement('DELETE FROM `' . $table . '` WHERE `' . $column . '` = ?', [(int) $row['values']['id']]);
                            $this->connection->executeStatement('UPDATE ' . DemoDataRecords::TABLE . ' SET fingerprint = ? WHERE record_table = ? AND record_id = ?', [
                                $records->fingerprints($root, $structure->rows($root, [$id]))[$id], $root, $id,
                            ]);
                            $values = [$column => (int) $row['values']['id']];
                            $text = str_ends_with($table, '_attributes') ? $this->textColumn($table) : null;
                            if ($text !== null) {
                                $values[$text] = '7';
                            }
                            $this->insert($table, $values);
                            // A row of free text fields without one says nothing
                            $says = $table !== 's_articles_translations' && ($text !== null || !str_ends_with($table, '_attributes'));
                            static::assertSame(!$says, $records->isUnchanged($root, $id), $root . ' + ' . $key);
                        } finally {
                            $this->connection->rollBack();
                        }
                        ++$added;
                        break;
                    }
                }
            }
            static::assertGreaterThan(30, $added);
        } finally {
            $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1, UNIQUE_CHECKS = 1');
        }
    }

    public function testOwnContentOfTheBlogPostKeepsIt(): void
    {
        $id = $this->noted(DemoDataStructure::BLOG_POST)[0];
        $own = $this->ownArticle();
        $image = $this->insert('s_media', ['name' => self::OWN, 'path' => 'media/image/own.jpg', 'albumID' => -11, 'type' => 'IMAGE', 'extension' => 'jpg']);
        $this->assertChangesKeep(DemoDataStructure::BLOG_POST, $id, [
            'image' => fn () => $this->connection->executeStatement('UPDATE s_blog_media SET media_id = ? WHERE blog_id = ?', [$image, $id]),
            'meta description' => fn () => $this->update('s_blog', $id, 'meta_description'),
            'tag' => fn () => $this->insert('s_blog_tags', ['name' => self::OWN, 'blog_id' => $id]),
            'article' => fn () => $this->insert('s_blog_assigned_articles', ['blog_id' => $id, 'article_id' => $own]),
            'free text' => fn () => $this->setFreeText('s_blog_attributes', 'blog_id', $id),
            'translation' => fn () => $this->translate('blog', $id, ['title' => self::OWN]),
            'comment of a customer' => fn () => $this->insert('s_blog_comments', ['blog_id' => $id, 'comment' => self::OWN]),
        ]);

        // Edited, it is not created again, and everything it needs stays
        $this->update('s_blog', $id, 'title');
        static::assertFalse($this->installer()->isIncomplete());
        $installer = $this->installer();
        $installer->remove();
        static::assertContains(['blog-article', self::OWN, [DemoDataRemoval::CHANGED]], $this->described($installer->kept()));
        static::assertCount(1, $this->ids('SELECT b.id FROM s_blog b INNER JOIN s_categories c ON c.id = b.category_id INNER JOIN s_blog_media m ON m.blog_id = b.id INNER JOIN s_media f ON f.id = m.media_id WHERE b.id = ?', [$id]));
    }

    public function testTheHeaderOfTheThemeStaysAsAWhole(): void
    {
        $shop = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $values = $this->noted(DemoDataStructure::THEME_VALUE);
        static::assertNotSame([], $values);
        $active = (int) $this->connection->fetchOne("SELECT id FROM s_core_templates_config_elements WHERE name = 'n5UspActive'");
        $text = (int) $this->connection->fetchOne("SELECT v.id FROM s_core_templates_config_values v INNER JOIN s_core_templates_config_elements e ON e.id = v.element_id WHERE e.name = 'n5Usp1Text' AND v.shop_id = ?", [$shop]);
        $language = $this->insert('s_core_shops', ['name' => self::OWN, 'main_id' => $shop]);
        $subshop = $this->insert('s_core_shops', ['name' => self::OWN]);
        foreach ([
            'own text' => fn () => $this->update('s_core_templates_config_values', $text, 'value', serialize(self::OWN)),
            'deleted text' => fn () => $this->connection->delete('s_core_templates_config_values', ['id' => $text]),
            'own text block' => fn () => $this->textBlock($shop, 'UspText1', self::OWN, 1),
            'own text block of a language shop' => fn () => $this->textBlock($language, 'UspText2', self::OWN, 0),
            'emptied text block' => fn () => $this->textBlock($subshop, 'UspText3', '', 1),
            'own label' => fn () => $this->textBlock($shop, DemoTheme::SNIPPET_LABEL, self::OWN, 1),
            'own value of a language shop' => fn () => $this->insert('s_core_templates_config_values', ['element_id' => $active, 'shop_id' => $language, 'value' => serialize(true)]),
        ] as $name => $change) {
            $this->connection->beginTransaction();
            try {
                $change();
                $header = array_filter($this->decisions(), static fn (array $decision): bool => \in_array($decision['table'], [DemoDataStructure::THEME_VALUE, DemoDataStructure::SNIPPET], true));
                static::assertSame([DemoDataRemoval::KEEP], array_values(array_unique(array_column($header, 'action'))), $name);
                static::assertCount(1, $this->installer()->willKeep(), 'Named once');
            } finally {
                $this->connection->rollBack();
            }
        }

        // What the shop writes itself is no text of the operator
        $this->textBlock($language, 'UspText1', '', 0);
        $this->textBlock($language, DemoTheme::SNIPPET_LABEL, 'Benefits of this shop', 0);
        // A value of another shop has nothing to do with it and is not touched
        $own = $this->insert('s_core_templates_config_values', ['element_id' => $active, 'shop_id' => $subshop, 'value' => serialize(true)]);
        $this->installer()->remove();
        static::assertSame([], $this->ids('SELECT id FROM s_core_templates_config_values WHERE id IN (?' . str_repeat(',?', \count($values) - 1) . ')', $values));
        static::assertSame([$own], $this->ids('SELECT id FROM s_core_templates_config_values WHERE id = ?', [$own]));
    }

    public function testEveryUseOfAnArticleKeepsIt(): void
    {
        $number = 'N5-1002';
        $id = $this->articleId($number);
        $own = $this->ownArticle();
        $emotion = $this->insert('s_emotion', ['name' => self::OWN]);
        $this->connection->insert('s_core_rewrite_urls', ['org_path' => 'sViewport=detail&sArticle=' . $id, 'path' => 'n5-eigene/adresse-7', 'main' => 1, 'subshopID' => 1]);

        $this->assertUsesKeep(DemoDataStructure::ARTICLE, $id, [
            'accessory|article' => fn () => $this->insert('s_articles_relationships', ['articleID' => $own, 'relatedarticle' => $id]),
            'similar|article' => fn () => $this->insert('s_articles_similar', ['articleID' => $own, 'relatedarticle' => $id]),
            'free text|free-text-field' => fn () => $this->freeText('s_articles_attributes', Detail::class, 'articledetailsID', $this->detailId('n5-own-article'), '|' . $number . '|'),
            'blog post|blog-article' => fn () => $this->insert('s_blog_assigned_articles', ['blog_id' => $this->insert('s_blog', ['title' => self::OWN]), 'article_id' => $id]),
            'stream|product-stream' => fn () => $this->insert('s_product_streams_selection', ['stream_id' => $this->insert('s_product_streams', ['name' => self::OWN, 'type' => 2]), 'article_id' => $id]),
            'condition|product-stream' => fn () => $this->insert('s_product_streams', ['name' => self::OWN, 'type' => 1, 'conditions' => '{"condition":{"numbers":["' . $number . '"]}}']),
            'export|product-export' => fn () => $this->insert('s_export_articles', ['feedID' => 1, 'articleID' => $id]),
            'voucher|voucher' => fn () => $this->insert('s_emarketing_vouchers', ['description' => self::OWN, 'restrictarticles' => 'X1;' . $number . ';']),
            'newsletter|newsletter' => fn () => $this->insert('s_campaigns_articles', ['articleordernumber' => $number]),
            'link in a newsletter|newsletter' => fn () => $this->insert('s_campaigns_html', ['html' => '<a href="{url controller=detail sArticle=' . $id . '}">x</a>']),
            'premium|premium' => fn () => $this->insert('s_addon_premiums', ['startprice' => 77, 'ordernumber' => $number, 'ordernumber_export' => $number]),
            'link|shop-page' => fn () => $this->insert('s_cms_static', ['html' => '<a href="shopware.php?sViewport=detail&sArticle=' . $id . '">x</a>']),
            'SEO link|shop-page' => fn () => $this->insert('s_cms_static', ['html' => '<a href="https://example.com/n5-eigene/adresse-7?c=1">x</a>']),
            'link in an article|article' => fn () => $this->update('s_articles', $own, 'description_long', '<a href="/detail/index/sArticle/' . $id . '">x</a>'),
            'link in a category|category' => fn () => $this->insert('s_categories', ['parent' => 3, 'path' => '|3|', 'description' => self::OWN, 'active' => 1, 'external' => 'shopware.php?sViewport=detail,sArticle,' . $id]),
            'element|emotion' => fn () => $this->elementValue($emotion, '[{"ordernumber":"' . $number . '"}]'),
            'translated element|translation' => fn () => $this->translate('emotionElement', 999999, ['article' => $number]),
            'template of shopping worlds|emotion' => fn () => $this->insert('s_emotion_presets', ['name' => self::OWN, 'preset_data' => '{"elements":[{"data":[{"key":"article","value":"' . $number . '"}]}]}']),
        ]);

        // Neither a longer number nor what goes as well nor statistics
        $this->elementValue($emotion, 'N5-10021 und XN5-1002');
        $this->elementValue($emotion, (string) $id, 'text');
        $preview = $this->insert('s_emotion', ['name' => self::OWN, 'preview_id' => $this->noted(DemoDataStructure::EMOTION)[0]]);
        $this->elementValue($preview, $number);
        $this->insert('s_order_notes', ['articleID' => $id, 'ordernumber' => $number, 'articlename' => '', 'datum' => '2027-01-01 00:00:00']);
        static::assertSame(DemoDataRemoval::DELETE, $this->decision(DemoDataStructure::ARTICLE, $id)['action']);
    }

    public function testEveryUseOfACategoryAManufacturerOrAnImageKeepsIt(): void
    {
        $shop = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $category = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_categories WHERE blog = 0 AND id IN (' . implode(',', $this->noted(DemoDataStructure::CATEGORY)) . ')');
        $manufacturer = $this->noted(DemoDataStructure::MANUFACTURER)[0];
        $image = $this->noted(DemoDataStructure::MEDIA)[0];
        $path = (string) $this->connection->fetchOne('SELECT path FROM s_media WHERE id = ?', [$image]);
        $own = $this->ownArticle();
        $emotion = $this->insert('s_emotion', ['name' => self::OWN]);

        $this->assertUsesKeep(DemoDataStructure::CATEGORY, $category, [
            'article|article' => fn () => $this->insert('s_articles_categories', ['articleID' => $own, 'categoryID' => $category]),
            'SEO category|article' => fn () => $this->insert('s_articles_categories_seo', ['shop_id' => $shop, 'article_id' => $own, 'category_id' => $category]),
            'blog post|blog-article' => fn () => $this->insert('s_blog', ['title' => self::OWN, 'category_id' => $category]),
            'shopping world|emotion' => fn () => $this->insert('s_emotion_categories', ['emotion_id' => $emotion, 'category_id' => $category]),
            'element of a shopping world|emotion' => fn () => $this->elementValue($emotion, (string) $category, 'category'),
            'subcategory|category' => fn () => $this->insert('s_categories', ['parent' => $category, 'path' => '|' . $category . '|3|', 'description' => self::OWN, 'active' => 1]),
            'main category of a shop|shop' => fn () => $this->connection->executeStatement('UPDATE s_core_shops SET category_id = ? WHERE id = ?', [$category, $shop]),
            'banner|banner' => fn () => $this->insert('s_emarketing_banners', ['description' => self::OWN, 'categoryID' => $category]),
            'shipping method|shipping-method' => fn () => $this->insert('s_premium_dispatch_categories', ['dispatchID' => 9, 'categoryID' => $category]),
            'product export|product-export' => fn () => $this->insert('s_export_categories', ['feedID' => 1, 'categoryID' => $category]),
            'risk rule|risk-rule' => fn () => $this->insert('s_core_rulesets', ['paymentID' => 5, 'rule1' => 'ARTICLESFROM', 'value1' => (string) $category]),
            'stream condition|product-stream' => fn () => $this->insert('s_product_streams', ['name' => self::OWN, 'type' => 1, 'conditions' => '{"Shopware\\\\Bundle\\\\SearchBundle\\\\Condition\\\\CategoryCondition":{"categoryIds":[' . $category . ']}}']),
            'facet|facet' => fn () => $this->insert('s_search_custom_facet', ['name' => self::OWN, 'unique_key' => self::OWN, 'facet' => '{"CombinedConditionFacet":{"streamId":1,"categoryIds":"' . $category . '"}}']),
            'link|shop-page' => fn () => $this->insert('s_cms_static', ['html' => '<a href="shopware.php?sViewport=cat&sCategory=' . $category . '">x</a>']),
            'free text field|free-text-field' => fn () => $this->freeText('s_articles_attributes', Category::class, 'articledetailsID', $this->detailId('SW10001'), (string) $category),
            'translated free text field|translation' => function () use ($category): void {
                $this->freeText('s_articles_attributes', Category::class, 'articledetailsID', $this->detailId('SW10001'), '');
                $this->translate('s_articles_attributes', 999999, ['__attribute_attr20' => (string) $category]);
            },
        ]);
        $this->assertChangesKeep(DemoDataStructure::CATEGORY, $category, [
            'blocked customer group' => fn () => $this->insert('s_categories_avoid_customergroups', ['categoryID' => $category, 'customergroupID' => 1]),
            'stream' => fn () => $this->update('s_categories', $category, 'stream_id', $this->insert('s_product_streams', ['name' => self::OWN, 'type' => 1])),
            'translation' => fn () => $this->translate('category', $category, ['description' => self::OWN]),
            'hidden filters' => fn () => $this->update('s_categories', $category, 'hidefilter', 1),
            'not in the menu' => fn () => $this->update('s_categories', $category, 'hidetop', 1),
            'sortings' => fn () => $this->update('s_categories', $category, 'sorting_ids', '|1|'),
            'free text' => fn () => $this->setFreeText('s_categories_attributes', 'categoryID', $category),
        ]);

        $this->assertUsesKeep(DemoDataStructure::MANUFACTURER, $manufacturer, [
            'article|article' => fn () => $this->update('s_articles', $own, 'supplierID', $manufacturer),
            'voucher|voucher' => fn () => $this->insert('s_emarketing_vouchers', ['description' => self::OWN, 'bindtosupplier' => $manufacturer]),
            'product export|product-export' => fn () => $this->insert('s_export_suppliers', ['feedID' => 1, 'supplierID' => $manufacturer]),
            'own query of an export|product-export' => fn () => $this->insert('s_export', ['name' => self::OWN, 'own_filter' => 'a.supplierID IN (999999, ' . $manufacturer . ')']),
        ]);
        $this->assertChangesKeep(DemoDataStructure::MANUFACTURER, $manufacturer, [
            'logo' => fn () => $this->update('s_articles_supplier', $manufacturer, 'img', 'media/image/own.png'),
            'translation' => fn () => $this->translate('supplier', $manufacturer, ['description' => self::OWN]),
            'free text' => fn () => $this->setFreeText('s_articles_supplier_attributes', 'supplierID', $manufacturer),
        ]);

        $thumbnail = str_replace(['media/image/', '.'], ['media/image/thumbnail/', '_200x200.'], $path);
        $this->assertUsesKeep(DemoDataStructure::MEDIA, $image, [
            'article|article' => fn () => $this->insert('s_articles_img', ['articleID' => $own, 'img' => 'own', 'extension' => 'jpg', 'main' => 1, 'media_id' => $image]),
            'category|category' => fn () => $this->insert('s_categories', ['parent' => 3, 'path' => '|3|', 'description' => self::OWN, 'active' => 1, 'mediaID' => $image]),
            'blog post|blog-article' => fn () => $this->insert('s_blog_media', ['blog_id' => $this->insert('s_blog', ['title' => self::OWN]), 'media_id' => $image]),
            'newsletter|newsletter' => fn () => $this->insert('s_campaigns_html', ['image' => $path]),
            'thumbnail in a shop page|shop-page' => fn () => $this->insert('s_cms_static', ['html' => '<img src="https://example.com/' . $thumbnail . '">']),
            'template of shopping worlds|emotion' => fn () => $this->insert('s_emotion_presets', ['name' => self::OWN, 'preset_data' => (string) json_encode(['elements' => [['data' => [['key' => 'file', 'value' => $path]]]]])]),
            'preview of a template|emotion' => fn () => $this->insert('s_emotion_presets', ['name' => self::OWN, 'preview' => $path]),
            'setting of a theme|theme-setting' => fn () => $this->insert('s_core_templates_config_values', ['element_id' => 1, 'shop_id' => 999, 'value' => serialize($path)]),
        ]);
        $media = $this->getContainer()->get(MediaServiceInterface::class);
        $content = (string) $media->read($path);
        $media->write($path, $content . 'x');
        static::assertSame([DemoDataRemoval::CHANGED], $this->reasons(DemoDataStructure::MEDIA, $image), 'Replaced file');
        $media->write($path, $content);
    }

    public function testTablesOfPluginsKeepWhatTheyMayMean(): void
    {
        $manufacturer = $this->noted(DemoDataStructure::MANUFACTURER)[0];
        $article = $this->articleId('N5-1002');
        $category = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_categories WHERE blog = 0 AND id IN (' . implode(',', $this->noted(DemoDataStructure::CATEGORY)) . ')');
        $set = $this->noted(DemoDataStructure::PROPERTY_SET)[0];
        $group = $this->noted(DemoDataStructure::CONFIGURATOR_GROUP)[0];
        $value = $this->noted(DemoDataStructure::PROPERTY_VALUE)[0];

        $this->assertUsesKeep(DemoDataStructure::MANUFACTURER, $manufacturer, [
            'foreign key|n5_test_keys' => fn () => $this->insert('n5_test_keys', ['maker' => $manufacturer]),
            'brand|n5_test_names' => fn () => $this->insert('n5_test_names', ['brand_id' => $manufacturer]),
            'list|n5_test_names' => fn () => $this->insert('n5_test_names', ['brand_ids' => '999999, ' . $manufacturer]),
            'JSON|n5_test_names' => fn () => $this->insert('n5_test_names', ['data' => '{"brandIds":["' . $manufacturer . '"]}']),
        ]);
        $this->assertUsesKeep(DemoDataStructure::ARTICLE, $article, [
            'foreign key to the variant|n5_test_keys' => fn () => $this->insert('n5_test_keys', ['place' => $this->detailId('N5-1002')]),
            'article|n5_test_names' => fn () => $this->insert('n5_test_names', ['Artikel' => $article]),
            'some id|n5_test_names' => fn () => $this->insert('n5_test_names', ['xid' => $article]),
            // Named like the tables of the customers, whose contents are not searched
            'part of the key|s_user_n5_test' => fn () => $this->insert('s_user_n5_test', ['product_id' => $article, 'slot' => 1]),
        ]);
        $this->assertUsesKeep(DemoDataStructure::CATEGORY, $category, ['category|n5_test_names' => fn () => $this->insert('n5_test_names', ['cat_id' => $category])]);
        $this->assertUsesKeep(DemoDataStructure::PROPERTY_SET, $set, ['filter|n5_test_names' => fn () => $this->insert('n5_test_names', ['filterID' => $set])]);
        $this->assertUsesKeep(DemoDataStructure::PROPERTY_VALUE, $value, ['filter|n5_test_names' => fn () => $this->insert('n5_test_names', ['filterID' => $value])]);
        $this->assertUsesKeep(DemoDataStructure::CONFIGURATOR_GROUP, $group, [
            'group|n5_test_names' => fn () => $this->insert('n5_test_names', ['group_id' => $group]),
            'German name|n5_test_names' => fn () => $this->insert('n5_test_names', ['produktgruppe' => $group]),
        ]);

        // Neither the number of a row nor an amount refers to anything
        $this->insert('n5_test_names', ['id' => $article, 'amount' => $article]);
        static::assertSame(DemoDataRemoval::DELETE, $this->decision(DemoDataStructure::ARTICLE, $article)['action']);

        // The row of the plugin would go with the manufacturer
        $row = $this->insert('n5_test_keys', ['maker' => $manufacturer]);
        $this->installer()->remove();
        static::assertSame([$row], $this->ids('SELECT k.id FROM n5_test_keys k INNER JOIN s_articles_supplier s ON s.id = k.maker', []));
    }

    public function testLinksAreFoundInEveryNotation(): void
    {
        $article = $this->articleId('N5-1002');
        $category = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_categories WHERE blog = 0 AND id IN (' . implode(',', $this->noted(DemoDataStructure::CATEGORY)) . ')');
        foreach (['sViewport=detail&sArticle=' . $article => 'n5-eigene/adresse-7', 'sViewport=cat&sCategory=' . $category => 'n5garten/'] as $target => $path) {
            $this->connection->insert('s_core_rewrite_urls', ['org_path' => $target, 'path' => $path, 'main' => 1, 'subshopID' => 1]);
        }
        $page = fn (string $html): callable => fn () => $this->insert('s_cms_static', ['html' => $html]);
        $json = fn (mixed $data): callable => fn () => $this->insert('n5_test_names', ['data' => (string) json_encode($data)]);
        $link = '<p><a href="https://example.com/n5-eigene/adresse-7">x</a></p>';

        $this->assertUsesKeep(DemoDataStructure::ARTICLE, $article, [
            'HTML in the JSON of a template|emotion' => fn () => $this->insert('s_emotion_presets', ['name' => self::OWN, 'preset_data' => (string) json_encode(['elements' => [['data' => [['key' => 'text', 'value' => $link]]]]])]),
            'HTML in the JSON of a plugin|n5_test_names' => $json(['text' => $link]),
            'JSON in JSON|n5_test_names' => $json(['text' => json_encode(['html' => $link])]),
            'end of a sentence|shop-page' => $page('Siehe https://example.com/n5-eigene/adresse-7.'),
            'parentheses|shop-page' => $page('(https://example.com/n5-eigene/adresse-7)'),
            'escaped HTML|shop-page' => $page('&lt;a href=&quot;/n5-eigene/adresse-7&quot;&gt;'),
            'encoded|shop-page' => $page('https://example.com/?to=https%3A%2F%2Fexample.com%2Fn5-eigene%2Fadresse-7%3Fa'),
            'without a host|shop-page' => $page('n5-eigene/adresse-7'),
            'comma|shop-page' => $page('n5-eigene/adresse-7,n5-andere/adresse'),
            'number after an escape|n5_test_names' => fn () => $this->insert('n5_test_names', ['data' => '{"text":"\\u0022N5-1002\\nx"}']),
            'number between dots|shop-page' => $page('N5-1002...'),
            'attribute|shop-page' => $page('<div data-product-id="' . $article . '">'),
            'unknown attribute|shop-page' => $page('<div data-n5-thing-id="' . $article . '">'),
            'escaped attribute|n5_test_names' => $json(['text' => '<div data-article-id="' . $article . '">']),
            'attribute with entities|shop-page' => $page('&lt;div data-product-id=&quot;' . $article . '&quot;&gt;'),
        ]);
        $this->assertUsesKeep(DemoDataStructure::CATEGORY, $category, [
            'link without a slash at the beginning|shop-page' => $page('<a href="n5garten/">x</a>'),
            'link without quotes|shop-page' => $page('<a href=/n5garten>x</a>'),
            'full link|shop-page' => $page('https://example.com/de/n5garten.'),
            'style|shop-page' => $page('background: url(n5garten/)'),
            'column for a link|shop-page' => fn () => $this->insert('s_cms_static', ['link' => 'n5garten/']),
            'JSON|n5_test_names' => $json(['banner' => ['link' => 'n5garten']]),
            'key and value|n5_test_names' => $json([['key' => 'bannerLink', 'value' => 'n5garten/']]),
            'serialized|n5_test_names' => fn () => $this->insert('n5_test_names', ['data' => serialize(['link' => 'n5garten/'])]),
            'attribute|shop-page' => $page('<div data-category-id="' . $category . '">'),
        ]);

        // Alone it is a word, and a longer address is another one
        foreach (['Unser n5garten ist schön', '"n5garten"', '<a href="/n5garten-moebel/">n5garten</a>', 'Haus/n5garten', 'n5-eigene/adresse-77', 'x/n5-eigene-adresse-7'] as $text) {
            $this->insert('s_cms_static', ['html' => $text]);
        }
        $this->insert('n5_test_names', ['data' => '{"label":"n5garten"}']);
        static::assertSame(DemoDataRemoval::DELETE, $this->decision(DemoDataStructure::CATEGORY, $category)['action']);
        static::assertSame(DemoDataRemoval::DELETE, $this->decision(DemoDataStructure::ARTICLE, $article)['action']);
    }

    /**
     * Removing takes a while. What somebody does in the meantime counts as well, also between two records of one step.
     */
    public function testWhatIsChangedOrUsedDuringTheRemovalStays(): void
    {
        $manufacturer = $this->noted(DemoDataStructure::MANUFACTURER)[0];
        $categories = $this->noted(DemoDataStructure::CATEGORY);
        $image = $this->noted(DemoDataStructure::MEDIA)[0];
        $path = (string) $this->connection->fetchOne('SELECT path FROM s_media WHERE id = ?', [$image]);
        $done = false;
        $during = function () use (&$done, $manufacturer, $image, $path): void {
            if (!$done) {
                $done = true;
                $this->update('s_articles_supplier', $manufacturer, 'description');
                $this->insert('s_cms_static', ['html' => '<img src="' . $path . '">']);
                static::assertSame([$image], $this->ids('SELECT id FROM s_media WHERE id = ?', [$image]));
            }
        };
        $events = $this->getContainer()->get('events');
        $name = Category::class . '::preRemove';
        $events->addListener($name, $during);
        try {
            $installer = $this->installer();
            static::assertSame([], $installer->willKeep());
            $installer->remove();
        } finally {
            $events->removeListener(new Enlight_Event_Handler_Default($name, $during));
        }
        static::assertTrue($done);
        static::assertSame([], $this->ids('SELECT id FROM s_categories WHERE id IN (' . implode(',', $categories) . ')', []));
        static::assertSame([$manufacturer], $this->ids('SELECT id FROM s_articles_supplier WHERE id = ?', [$manufacturer]));
        static::assertSame([$image], $this->ids('SELECT id FROM s_media WHERE id = ?', [$image]));
        static::assertEqualsCanonicalizing([[DemoDataRemoval::CHANGED], ['shop-page']], array_column($this->described($installer->kept()), 2));
    }

    public function testAnOrderedArticleInUseStaysActive(): void
    {
        $page = $this->articleId('N5-1001');
        $accessory = $this->articleId('N5-1002');
        $unused = $this->articleId('N5-4001');
        foreach (['N5-1001' => $page, 'N5-1002' => $accessory, 'N5-4001' => $unused] as $number => $id) {
            $order = $this->insert('s_order', ['ordernumber' => 'n5-' . $number, 'status' => 0, 'ordertime' => '2027-01-01 00:00:00']);
            $this->insert('s_order_details', ['orderID' => $order, 'ordernumber' => 'n5-' . $number, 'articleID' => $id, 'articleordernumber' => $number, 'modus' => 0]);
        }
        $this->insert('s_cms_static', ['html' => '<a href="shopware.php?sViewport=detail&sArticle=' . $page . '">x</a>']);
        $this->insert('s_articles_relationships', ['articleID' => $this->ownArticle(), 'relatedarticle' => $accessory]);
        $decisions = array_column(array_filter($this->decisions(), static fn (array $decision): bool => $decision['table'] === DemoDataStructure::ARTICLE), null, 'id');
        static::assertSame([DemoDataRemoval::KEEP, ['shop-page']], [$decisions[$page]['action'], array_column($decisions[$page]['reasons'], 'type')]);
        static::assertSame([DemoDataRemoval::KEEP, ['article']], [$decisions[$accessory]['action'], array_column($decisions[$accessory]['reasons'], 'type')]);
        static::assertSame(DemoDataRemoval::DEACTIVATE, $decisions[$unused]['action']);

        $this->installer()->remove();
        foreach ([[$page, 1], [$accessory, 1], [$unused, 0]] as [$id, $active]) {
            static::assertSame($active, (int) $this->connection->fetchOne('SELECT active FROM s_articles WHERE id = ?', [$id]));
            static::assertSame($active === 1, $this->ids('SELECT ac.id FROM s_articles_categories ac INNER JOIN s_categories c ON c.id = ac.categoryID WHERE ac.articleID = ?', [$id]) !== []);
        }
    }

    public function testOwnContentOfPropertiesAndVariantGroupsKeepsThem(): void
    {
        $own = $this->ownArticle();
        $set = $this->noted(DemoDataStructure::PROPERTY_SET)[0];
        $property = $this->noted(DemoDataStructure::PROPERTY)[0];
        $value = $this->noted(DemoDataStructure::PROPERTY_VALUE)[0];
        $group = $this->noted(DemoDataStructure::CONFIGURATOR_GROUP)[0];
        $option = (int) $this->connection->fetchOne('SELECT id FROM s_article_configurator_options WHERE group_id = ? LIMIT 1', [$group]);

        $changes = [
            [DemoDataStructure::CONFIGURATOR_GROUP, $group, 'description', fn () => $this->update('s_article_configurator_groups', $group, 'description')],
            [DemoDataStructure::CONFIGURATOR_GROUP, $group, 'image of an option', fn () => $this->update('s_article_configurator_options', $option, 'media_id', 1)],
            [DemoDataStructure::CONFIGURATOR_GROUP, $group, 'translated free text of an option', fn () => $this->translate('s_article_configurator_options_attributes', $option, ['__attribute_own' => self::OWN])],
            [DemoDataStructure::CONFIGURATOR_GROUP, $group, 'own option', fn () => $this->insert('s_article_configurator_options', ['group_id' => $group, 'name' => self::OWN])],
            [DemoDataStructure::CONFIGURATOR_GROUP, $group, 'own article', fn () => $this->insert('s_article_configurator_set_group_relations', ['set_id' => 999999, 'group_id' => $group])],
            [DemoDataStructure::PROPERTY_SET, $set, 'image of a value', fn () => $this->update('s_filter_values', $value, 'media_id', 1)],
            [DemoDataStructure::PROPERTY_SET, $set, 'translated free text of a value', fn () => $this->translate('s_filter_values_attributes', $value, ['__attribute_own' => self::OWN])],
            [DemoDataStructure::PROPERTY_SET, $set, 'translated free text of the property', fn () => $this->translate('s_filter_options_attributes', $property, ['__attribute_own' => self::OWN])],
            [DemoDataStructure::PROPERTY_SET, $set, 'own property', fn () => $this->connection->insert('s_filter_relations', ['groupID' => $set, 'optionID' => $this->insert('s_filter_options', ['name' => self::OWN]), 'position' => 1])],
            [DemoDataStructure::PROPERTY_SET, $set, 'own value', fn () => $this->insert('s_filter_values', ['optionID' => $property, 'value' => self::OWN])],
            [DemoDataStructure::PROPERTY_SET, $set, 'own article', fn () => $this->update('s_articles', $own, 'filtergroupID', $set)],
            [DemoDataStructure::PROPERTY_SET, $set, 'own article with a value', fn () => $this->insert('s_filter_articles', ['articleID' => $own, 'valueID' => $value])],
            [DemoDataStructure::PROPERTY, $property, 'property of an own set', fn () => $this->connection->insert('s_filter_relations', ['groupID' => 999999, 'optionID' => $property, 'position' => 1])],
        ];
        foreach ([[DemoDataStructure::CONFIGURATOR_GROUP, $group], [DemoDataStructure::PROPERTY_SET, $set], [DemoDataStructure::PROPERTY, $property]] as [$table, $id]) {
            static::assertSame(DemoDataRemoval::DELETE, $this->decision($table, $id)['action']);
        }
        $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($changes as [$table, $id, $name, $change]) {
            $this->connection->beginTransaction();
            try {
                $change();
                static::assertSame(DemoDataRemoval::KEEP, $this->decision($table, $id)['action'], $name);
                // A property without its set or a value without its property would be of no use
                $parts = $table === DemoDataStructure::CONFIGURATOR_GROUP ? [DemoDataStructure::CONFIGURATOR_OPTION, $option] : [DemoDataStructure::PROPERTY_VALUE, $value];
                static::assertSame(DemoDataRemoval::KEEP, $this->decision(...$parts)['action'], $name);
            } finally {
                $this->connection->rollBack();
            }
        }
        $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function testRemovesWhatIsSaidBefore(): void
    {
        $ordered = $this->articleId('N5-1001');
        $variants = $this->articleId('N5-2001');
        $renamed = $this->articleId('N5-1003');
        $cancelled = $this->articleId('N5-4001');
        $premium = $this->articleId('N5-9001');
        foreach ([[$ordered, 'N5-1001'], [0, 'N5-2001.3']] as [$articleId, $number]) {
            $order = $this->insert('s_order', ['ordernumber' => 'n5-' . $number, 'status' => 0, 'ordertime' => '2027-01-01 00:00:00']);
            $this->insert('s_order_details', ['orderID' => $order, 'ordernumber' => 'n5-' . $number, 'articleID' => $articleId, 'articleordernumber' => $number, 'modus' => 0]);
        }
        $order = $this->insert('s_order', ['ordernumber' => '0', 'status' => -1, 'ordertime' => '2027-01-01 00:00:00']);
        $this->insert('s_order_details', ['orderID' => $order, 'articleID' => $cancelled, 'articleordernumber' => 'N5-4001', 'modus' => 0]);
        // A test order changes the stock and the sales
        $this->connection->executeStatement('UPDATE s_articles_details SET instock = instock - 1, sales = sales + 1 WHERE articleID = ?', [$ordered]);
        $this->connection->executeStatement('UPDATE s_articles SET name = ? WHERE id IN (?, ?)', [self::OWN, $renamed, $premium]);
        $image = (int) $this->connection->fetchOne('SELECT media_id FROM s_articles_img WHERE articleID = ? AND media_id > 0 LIMIT 1', [$renamed]);

        $installer = $this->installer();
        $expected = $installer->willKeep();
        // Accessories of a changed article stay with it
        $articles = array_filter($this->described($expected), static fn (array $kept): bool => $kept[0] === 'article' && $kept[2] !== ['article']);
        static::assertEqualsCanonicalizing([
            ['article', 'N5-1001 ' . $this->articleName('N5-1001'), [DemoDataRemoval::ORDERED]],
            ['article', 'N5-2001 ' . $this->articleName('N5-2001'), [DemoDataRemoval::ORDERED]],
            ['article', 'N5-1003 ' . self::OWN, [DemoDataRemoval::CHANGED]],
            ['article', 'N5-9001 ' . self::OWN, [DemoDataRemoval::CHANGED]],
        ], array_values($articles));

        $installer->remove();
        static::assertSame($this->described($expected), $this->described($installer->kept()));
        foreach ([$ordered, $variants] as $id) {
            static::assertSame(0, (int) $this->connection->fetchOne('SELECT active FROM s_articles WHERE id = ?', [$id]));
            static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_articles_categories WHERE articleID = ?', [$id]));
            static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_articles_categories_ro WHERE articleID = ?', [$id]));
        }
        static::assertSame(6, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ?', [$variants]));
        static::assertSame('1', (string) $this->connection->fetchOne('SELECT active FROM s_articles WHERE id = ?', [$renamed]));
        static::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM s_articles_categories WHERE articleID = ?', [$renamed]), 'Its category stays');
        static::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM s_media WHERE id = ?', [$image]), 'Its image stays');
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_articles WHERE id = ?', [$cancelled]), 'Only in a basket');
        static::assertSame(['N5-9001'], $this->connection->fetchFirstColumn("SELECT ordernumber FROM s_addon_premiums WHERE ordernumber LIKE 'N5-%'"), 'The entry of the kept article');

        // What has stayed belongs to the operator from now on
        static::assertFalse($installer->hasData());
        static::assertTrue($installer->hasUnknownData());
        $before = self::counts($this->connection, ['s_articles', 's_media', 's_categories']);
        static::assertSame([], $installer->remove());
        static::assertSame($before, self::counts($this->connection, ['s_articles', 's_media', 's_categories']));
    }

    public function testDemoDataWithoutANoteAreNotRemoved(): void
    {
        $this->connection->executeStatement('DELETE FROM ' . DemoDataRecords::TABLE);
        $installer = $this->installer();
        static::assertFalse($installer->hasData());
        static::assertTrue($installer->hasUnknownData());
        static::assertFalse($installer->isIncomplete());
        static::assertSame([], $installer->willKeep());
        static::assertSame([], $installer->remove());
        static::assertSame(\count($this->catalog->getArticles()), $installer->countInstalledArticles());

        // Installing again does not take them over
        static::assertSame([], $installer->install());
        static::assertFalse($installer->hasData());
    }

    public function testAPreviewOfTheShoppingWorldIsNotTheShoppingWorld(): void
    {
        $installer = $this->installer();
        $original = $this->noted(DemoDataStructure::EMOTION)[0];
        // Looking at it is no change, saving is
        $copy = $this->insert('s_emotion', ['name' => $this->catalog->getEmotion()['name'], 'preview_id' => $original]);
        $this->elementValue($copy, 'N5-1001');
        static::assertSame([], $installer->willKeep());
        $this->connection->beginTransaction();
        try {
            $this->update('s_emotion', $original, 'seo_title');
            $reasons = static fn (string $type): array => array_values(array_unique(array_map(
                static fn (array $kept): string => $kept['type'] === $type ? $kept['reasons'][0]['type'] : '',
                $installer->willKeep()
            )));
            static::assertEqualsCanonicalizing(['', DemoDataRemoval::CHANGED], $reasons('emotion'));
            static::assertEqualsCanonicalizing(['', 'emotion'], $reasons('article'));
        } finally {
            $this->connection->rollBack();
        }

        $installer->remove();
        static::assertSame([], $this->ids('SELECT id FROM s_emotion WHERE id IN (?, ?)', [$original, $copy]));
        static::assertSame([], $this->ids('SELECT id FROM s_emotion_element WHERE emotionID IN (?, ?)', [$original, $copy]));
    }

    public function testInstallsBesideRecordsOfTheOperatorWithoutNotingThem(): void
    {
        $this->installer()->remove();
        $shop = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $active = (int) $this->connection->fetchOne("SELECT id FROM s_core_templates_config_elements WHERE name = 'n5UspActive'");
        $header = $this->insert('s_core_templates_config_values', ['element_id' => $active, 'shop_id' => $shop, 'value' => serialize(true)]);
        $manufacturer = $this->insert('s_articles_supplier', ['name' => array_values($this->catalog->getManufacturers())[0]['name']]);
        $article = $this->ownArticle('N5-9002');
        // Left from before: does not replace the original
        $preview = $this->insert('s_emotion', ['name' => $this->catalog->getEmotion()['name'], 'preview_id' => 999999]);

        $installer = $this->installer();
        $articles = $this->catalog->getArticles();
        foreach (range(0, \count($articles)) as $step) {
            $installer->installStep($step);
        }
        $number = array_values(array_filter($articles, static fn (array $one): bool => $one['related'] !== []))[0]['number'];
        $changed = $this->articleId($number);
        $this->update('s_articles', $changed, 'keywords');
        $this->installer()->install();
        static::assertFalse($this->installer()->isIncomplete());
        static::assertSame([], $this->ids('SELECT id FROM s_articles_relationships WHERE articleID = ?', [$changed]), 'Changed during the installation');
        static::assertSame([DemoDataRemoval::CHANGED], $this->reasons(DemoDataStructure::ARTICLE, $changed));
        static::assertSame([], $this->ids('SELECT id FROM s_addon_premiums WHERE ordernumber = ?', ['N5-9002']), 'Not given away');
        static::assertCount(1, $this->noted(DemoDataStructure::EMOTION));
        foreach ([DemoDataStructure::THEME_VALUE => $header, DemoDataStructure::MANUFACTURER => $manufacturer, DemoDataStructure::ARTICLE => $article, DemoDataStructure::EMOTION => $preview] as $table => $id) {
            static::assertNotContains($id, $this->noted($table));
        }

        $this->installer()->remove();
        foreach ([DemoDataStructure::THEME_VALUE => $header, DemoDataStructure::MANUFACTURER => $manufacturer, DemoDataStructure::ARTICLE => $article, DemoDataStructure::EMOTION => $preview] as $table => $id) {
            static::assertSame([$id], $this->ids('SELECT id FROM ' . $table . ' WHERE id = ?', [$id]));
        }
        static::assertSame(DemoTheme::TEMPLATE, $this->connection->fetchOne('SELECT t.template FROM s_core_shops s INNER JOIN s_core_templates t ON t.id = s.template_id WHERE s.id = ?', [$shop]));
    }

    public function testAnAbortedInstallationOrRemovalCanAlwaysBeFinished(): void
    {
        $installer = $this->installer();
        $steps = $installer->countRemoveSteps();
        for ($step = 0; $step < $steps; ++$step) {
            static::assertTrue($installer->hasData(), 'Before step ' . $step . ' of the removal');
            $installer->removeStep($step);
        }
        static::assertFalse($installer->hasData());
        static::assertSame([], $installer->kept());

        $steps = $installer->countInstallSteps();
        for ($step = 0; $step < $steps; ++$step) {
            static::assertTrue($installer->isIncomplete(), 'Before step ' . $step . ' of the installation');
            $installer->installStep($step);
            static::assertTrue($installer->hasData(), 'After step ' . $step . ' of the installation');
        }
        static::assertSame(\count($this->catalog->getArticles()), $installer->countInstalledArticles());
        static::assertFalse($installer->isIncomplete());
        static::assertSame([], $installer->willKeep());
    }

    /**
     * @param array<string, callable(): mixed> $uses "name|expected reason" => creates the use
     */
    private function assertUsesKeep(string $table, int $id, array $uses): void
    {
        static::assertSame(DemoDataRemoval::DELETE, $this->decision($table, $id)['action']);
        foreach ($uses as $name => $use) {
            [$name, $reason] = explode('|', $name, 2);
            $this->connection->beginTransaction();
            try {
                $use();
                static::assertSame([$reason], $this->reasons($table, $id), $table . ': ' . $name);
            } finally {
                $this->connection->rollBack();
            }
        }
    }

    /**
     * @param array<string, callable(): mixed> $changes
     */
    private function assertChangesKeep(string $table, int $id, array $changes): void
    {
        $this->assertUsesKeep($table, $id, array_combine(array_map(static fn (string $name): string => $name . '|' . DemoDataRemoval::CHANGED, array_keys($changes)), $changes));
    }

    /**
     * @return list<Decision>
     */
    private function decisions(): array
    {
        return $this->getContainer()->get(DemoDataRemoval::class)->decisions();
    }

    /**
     * @return Decision
     */
    private function decision(string $table, int $id): array
    {
        foreach ($this->decisions() as $decision) {
            if ($decision['table'] === $table && $decision['id'] === $id) {
                return $decision;
            }
        }
        static::fail(sprintf('No decision about %s %d.', $table, $id));
    }

    /**
     * @return list<string>
     */
    private function reasons(string $table, int $id): array
    {
        $decision = $this->decision($table, $id);
        static::assertSame($decision['reasons'] === [] ? DemoDataRemoval::DELETE : DemoDataRemoval::KEEP, $decision['action']);

        return array_column($decision['reasons'], 'type');
    }

    /**
     * @param list<Kept> $kept
     *
     * @return list<array{string, string, list<string>}>
     */
    private function described(array $kept): array
    {
        return array_map(static fn (array $one): array => [$one['type'], $one['name'], array_column($one['reasons'], 'type')], $kept);
    }

    private function records(): DemoDataRecords
    {
        return $this->getContainer()->get(DemoDataRecords::class);
    }

    /**
     * @return list<int>
     */
    private function noted(string $table): array
    {
        return array_keys($this->records()->notes()[$table] ?? []);
    }

    private function articleName(string $number): string
    {
        return (string) $this->connection->fetchOne('SELECT a.name FROM s_articles a INNER JOIN s_articles_details d ON d.articleID = a.id WHERE d.ordernumber = ?', [$number]);
    }

    /**
     * @param list<string> $tables
     *
     * @return array<string, int>
     */
    private static function counts(Connection $connection, array $tables): array
    {
        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = (int) $connection->fetchOne('SELECT COUNT(*) FROM `' . $table . '`');
        }

        return $counts;
    }

    /**
     * @param list<string> $except paths
     */
    private static function deleteFiles(array $except = []): void
    {
        $container = Shopware()->Container();
        $ids = $container->get(Connection::class)->fetchFirstColumn('SELECT id FROM s_media WHERE name LIKE ?', [DemoDataCatalog::MEDIA_PREFIX . '%']);
        $media = $container->get(MediaServiceInterface::class);
        $models = $container->get('models');
        $models->clear();
        foreach ($models->getRepository(Media::class)->findBy(['id' => $ids]) as $image) {
            foreach (\in_array($image->getPath(), $except, true) ? [] : [$image->getPath(), ...array_values($image->getThumbnailFilePaths())] as $path) {
                if ($media->has($path)) {
                    $media->delete($path);
                }
            }
        }
        $models->clear();
    }

    private static function dropPluginTables(Connection $connection): void
    {
        $connection->executeStatement('DROP TABLE IF EXISTS n5_test_keys, n5_test_names, s_user_n5_test');
    }

    private function textBlock(int $shop, string $name, string $value, int $dirty): void
    {
        $this->connection->executeStatement(
            'INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty) VALUES (?, ?, 1, ?, ?, NOW(), NOW(), ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), dirty = VALUES(dirty)',
            [DemoTheme::SNIPPET_NAMESPACE, $shop, $name, $value, $dirty]
        );
    }

    private function update(string $table, int $id, string $column, int|string $value = self::OWN): void
    {
        $this->connection->executeStatement('UPDATE `' . $table . '` SET `' . $column . '` = ? WHERE id = ?', [$value, $id]);
    }

    private function setFreeText(string $table, string $key, int $id): void
    {
        $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE ' . $key . ' = ?', [$id]);
        $this->insert($table, [$key => $id, $this->textColumn($table) => self::OWN]);
    }

    /**
     * @param array<string, string> $data
     */
    private function translate(string $type, int $id, array $data): void
    {
        $this->getContainer()->get(Shopware_Components_Translation::class)->write(2, $type, $id, $data);
    }

    /**
     * Sets a value that differs from the current one and that the column can hold.
     */
    private function change(string $table, string $column, string $key, ?string $value): void
    {
        $primary = $this->connection->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_KEY = 'PRI' ORDER BY ORDINAL_POSITION", [$table]);
        [$type, $definition, $length] = $this->connection->fetchNumeric('SELECT DATA_TYPE, COLUMN_TYPE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]) ?: ['', '', 0];
        if ($type === 'enum') {
            preg_match_all("/'([^']*)'/", (string) $definition, $options);
            $new = array_values(array_diff($options[1], [(string) $value]))[0];
        } elseif (\in_array($type, ['date', 'datetime', 'timestamp'], true)) {
            $new = '2031-07-07';
        } elseif (str_contains((string) $type, 'int') || \in_array($type, ['decimal', 'double', 'float'], true)) {
            // Large enough not to be the key of another row
            $new = $type === 'int' ? 999997 : 97;
            $new += (float) $value === (float) $new ? 1 : 0;
        } else {
            $new = str_starts_with((string) $value, '7') ? '8' : '7';
            static::assertGreaterThan(0, $length);
        }
        $where = implode(' AND ', array_map(static fn (string $name): string => '`' . $name . '` = ?', $primary));
        $this->connection->executeStatement('UPDATE `' . $table . '` SET `' . $column . '` = ? WHERE ' . $where, [$new, ...explode('-', $key, \count($primary))]);
    }

    private function isIgnored(string $table, string $column): bool
    {
        foreach (DemoDataRecords::IGNORED as $tables) {
            if (\in_array($column, $tables[$table] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether rows of $table name a row of $parent in this column
     */
    private function belongs(string $root, string $parent, string $table, string $column): bool
    {
        $rows = (new ReflectionClassConstant(DemoDataStructure::class, 'ROWS'))->getValue();

        return ($rows[$root][$table][$column] ?? null) === $parent;
    }

    private function textColumn(string $table): ?string
    {
        $column = $this->connection->fetchOne("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND DATA_TYPE IN ('varchar', 'text', 'mediumtext', 'longtext') ORDER BY ORDINAL_POSITION LIMIT 1", [$table]);

        return $column === false ? null : (string) $column;
    }

    private function installer(): DemoDataInstaller
    {
        $this->getContainer()->get('models')->clear();

        return new DemoDataInstaller($this->getContainer(), $this->catalog);
    }

    private function ownArticle(string $number = 'n5-own-article'): int
    {
        $id = $this->insert('s_articles', ['name' => self::OWN, 'taxID' => 1, 'active' => 1]);
        $detail = $this->insert('s_articles_details', ['articleID' => $id, 'ordernumber' => $number, 'kind' => 1, 'active' => 1]);
        $this->insert('s_articles_attributes', ['articledetailsID' => $detail]);
        $this->connection->executeStatement('UPDATE s_articles SET main_detail_id = ? WHERE id = ?', [$detail, $id]);

        return $id;
    }

    private function elementValue(int $emotionId, string $value, string $field = 'article'): void
    {
        $type = $this->connection->fetchAssociative('SELECT id, componentID FROM s_library_component_field WHERE name LIKE ? ORDER BY id LIMIT 1', ['%' . $field . '%']);
        static::assertIsArray($type);
        $element = $this->insert('s_emotion_element', ['emotionID' => $emotionId, 'componentID' => $type['componentID']]);
        $this->insert('s_emotion_element_value', ['emotionID' => $emotionId, 'elementID' => $element, 'componentID' => $type['componentID'], 'fieldID' => $type['id'], 'value' => $value]);
    }

    /**
     * Uses a column that is there already: another column would end the transaction.
     *
     * @param class-string $entity
     */
    private function freeText(string $table, string $entity, string $key, int $record, string $value): void
    {
        $this->connection->executeStatement('DELETE FROM s_attribute_configuration WHERE table_name = ? AND column_name = ?', [$table, 'attr20']);
        $this->insert('s_attribute_configuration', ['table_name' => $table, 'column_name' => 'attr20', 'column_type' => 'multi_selection', 'entity' => $entity, 'label' => self::OWN]);
        $this->connection->executeStatement('UPDATE ' . $table . ' SET attr20 = ? WHERE ' . $key . ' = ?', [$value, $record]);
    }

    private function articleId(string $number): int
    {
        return (int) $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE ordernumber = ?', [$number]);
    }

    private function detailId(string $number): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_articles_details WHERE ordernumber = ?', [$number]);
    }

    /**
     * Inserts a row; columns without default get an empty value.
     *
     * @param array<string, int|string> $values
     */
    private function insert(string $table, array $values): int
    {
        $row = [];
        foreach ($this->connection->fetchAllNumeric(
            "SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND IS_NULLABLE = 'NO' AND COLUMN_DEFAULT IS NULL AND EXTRA NOT LIKE '%auto_increment%'",
            [$table]
        ) as [$column, $type]) {
            $row['`' . $column . '`'] = match (true) {
                \in_array($type, ['date', 'datetime', 'timestamp'], true) => '2027-01-01',
                str_contains((string) $type, 'int') || \in_array($type, ['double', 'decimal', 'float'], true) => 0,
                default => '',
            };
        }
        foreach ($values as $column => $value) {
            $row['`' . $column . '`'] = $value;
        }
        $this->connection->executeStatement('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')', array_values($row));

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param list<mixed> $params
     *
     * @return list<int>
     */
    private function ids(string $sql, array $params): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn($sql, $params));
    }
}
