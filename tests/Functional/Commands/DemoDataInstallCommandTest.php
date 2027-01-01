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

namespace Shopware\Tests\Functional\Commands;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\ParameterType;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;
use Nuevo5\Commands\DemoDataInstallCommand;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\DemoData\DemoDataCatalog;
use Nuevo5\DemoData\DemoDataRecords;
use Nuevo5\DemoData\DemoTheme;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ListProductServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Installer as ThemeInstaller;
use Shopware\Models\Media\Media;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\OldDemoDataBehaviour;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs nuevo5:demodata:install against the test database (which contains the old demo data used by the CI):
 * install, second run without duplicates, --remove. Also covers the premiums and the handling of the premiums of the
 * old demo data. The database changes are rolled back afterwards, the media files are removed by --remove.
 */
class DemoDataInstallCommandTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use OldDemoDataBehaviour;

    private const OPERATOR_PREMIUM_START_PRICE = 300.0;

    private DemoDataCatalog $catalog;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->catalog = new DemoDataCatalog();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testInstallIsIdempotentAndRemoveCleansUp(): void
    {
        self::deleteSelectionOfMissingBlogPost($this->connection);
        // Leftovers of an aborted earlier run would falsify the counts.
        $this->runCommand(['--remove' => true]);
        $articlesBefore = $this->countRows('SELECT COUNT(*) FROM s_articles');
        $mediaBefore = $this->countRows('SELECT COUNT(*) FROM s_media');
        $this->prepareUpstreamPremiums();

        $output = $this->runCommand([]);
        static::assertStringContainsString('nuevo5 demo data installed', $output);

        $snapshot = $this->snapshot();
        $articleCount = \count($this->catalog->getArticles()) + \count($this->catalog->getPremiums());
        static::assertSame(\count($this->catalog->getAllNumbers()), $snapshot['details']);
        static::assertSame($articlesBefore + $articleCount, $this->countRows('SELECT COUNT(*) FROM s_articles'));
        static::assertSame(\count($this->catalog->getCategories()) + 1, $snapshot['categories'], 'Catalogue categories and the blog category');
        static::assertSame(\count($this->catalog->getManufacturers()), $snapshot['manufacturers']);
        static::assertSame(1, $snapshot['blog']);
        static::assertGreaterThanOrEqual(\count($this->catalog->getAllImages()) - 1, $snapshot['media']);
        static::assertSame($mediaBefore + $snapshot['media'], $this->countRows('SELECT COUNT(*) FROM s_media'));

        $this->assertArticlesAreComplete();
        $this->assertPremiumsAreComplete();
        $this->assertUpstreamPremiumsAfterInstall();
        $this->assertVariantImagesExist();
        $mediaPaths = $this->assertMediaFilesAndThumbnailsExist();
        $this->assertDemoThemeIsInstalled();

        // Second run: nothing is created twice.
        $output = $this->runCommand([]);
        static::assertStringContainsString('Nothing to do', $output);
        static::assertSame($snapshot, $this->snapshot());

        // Remove: everything created above is gone, including the files.
        $this->runCommand(['--remove' => true]);
        static::assertSame(
            ['details' => 0, 'categories' => 0, 'manufacturers' => 0, 'media' => 0, 'blog' => 0, 'propertyGroups' => 0, 'configuratorSets' => 0, 'emotions' => 0, 'premiums' => 0],
            $this->snapshot()
        );
        static::assertSame($articlesBefore, $this->countRows('SELECT COUNT(*) FROM s_articles'));
        static::assertSame($mediaBefore, $this->countRows('SELECT COUNT(*) FROM s_media'));
        // Removed premiums of the old demo data are not restored, premiums of the operator stay.
        $this->assertUpstreamPremiumsAfterInstall();
        static::assertSame(0, $this->countRows(
            'SELECT COUNT(*) FROM s_article_configurator_groups WHERE name IN (:names)',
            ['names' => ['Bezugsfarbe', 'Kissenmaß']],
            ['names' => ArrayParameterType::STRING]
        ));

        $mediaService = $this->getContainer()->get(MediaServiceInterface::class);
        foreach ($mediaPaths as $path) {
            static::assertFalse($mediaService->has($path), $path . ' should be deleted');
        }

        // The theme stays, the demo texts of the conversion header are gone.
        static::assertSame(DemoTheme::TEMPLATE, $this->getDefaultShopTemplate());
        static::assertSame([], $this->getHeaderValues());
        static::assertSame(0, $this->countRows(
            'SELECT COUNT(*) FROM s_core_snippets WHERE `namespace` = :namespace AND `value` IN (:values)',
            ['namespace' => DemoTheme::SNIPPET_NAMESPACE, 'values' => array_values(DemoTheme::ENGLISH_SNIPPETS)],
            ['values' => ArrayParameterType::STRING]
        ));
    }

    public function testRefusesToWorkBesideARun(): void
    {
        $tester = new CommandTester($this->getContainer()->get(DemoDataInstallCommand::class));
        $lock = MaintenanceKind::lock(MaintenanceKind::DEMO_DATA);
        $articles = $this->countRows('SELECT COUNT(*) FROM s_articles');

        $other = $this->otherConnection();
        static::assertTrue(ShopLock::acquire($other, $lock));
        foreach ([[], ['--remove' => true]] as $input) {
            static::assertSame(1, $tester->execute($input));
            static::assertStringContainsString('Nothing has been changed', $tester->getDisplay());
        }
        ShopLock::release($other, $lock);

        // Between two steps nobody has the lock
        $runs = $this->getContainer()->get(MaintenanceRuns::class);
        $runs->create(MaintenanceKind::DEMO_DATA, null, ['action' => 'install']);
        static::assertSame(1, $tester->execute([]));
        static::assertMatchesRegularExpression('/not\s+finished yet/', $tester->getDisplay());
        static::assertSame($articles, $this->countRows('SELECT COUNT(*) FROM s_articles'));
        static::assertTrue(ShopLock::acquire($other, $lock), 'The command has released the lock');
        $other->close();
    }

    public function testListsWhatStays(): void
    {
        $this->runCommand([]);
        static::assertStringNotContainsString('Kept', $this->runCommand([]));
        $this->connection->executeStatement("UPDATE s_articles a INNER JOIN s_articles_details d ON d.articleID = a.id SET a.name = 'Eigener Artikel' WHERE d.ordernumber = 'N5-1001'");
        static::assertMatchesRegularExpression('/article\s+N5-1001 Eigener Artikel\s+changed by you/', $this->runCommand(['--remove' => true]));

        // From now on it belongs to the operator, also under its old name
        $this->connection->executeStatement("UPDATE s_articles SET name = ? WHERE name = 'Eigener Artikel'", [$this->catalog->getArticles()[0]['name']['de']]);
        static::assertMatchesRegularExpression('/without\s+a\s+record\s+of\s+their\s+origin/', $this->runCommand(['--remove' => true]));
        static::assertSame(1, $this->countRows("SELECT COUNT(*) FROM s_articles_details WHERE ordernumber = 'N5-1001'"));
    }

    public function testDemoThemeKeepsValuesOfTheOperator(): void
    {
        $demoTheme = new DemoTheme($this->connection, $this->getContainer()->get(ThemeInstaller::class), $this->getContainer()->get(DemoDataRecords::class));
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $this->connection->insert('s_core_templates_config_values', [
            'element_id' => $this->getHeaderElementId('n5Usp2Text'),
            'shop_id' => $shopId,
            'value' => serialize('Eigener Text'),
        ]);

        $demoTheme->install($shopId, null);
        $values = $this->getHeaderValues();
        static::assertSame('Eigener Text', $values['n5Usp2Text']);
        static::assertSame(DemoTheme::CONFIG_VALUES['n5Usp1Text'], $values['n5Usp1Text']);
        static::assertTrue($values['n5UspActive']);

        // The text is his, the others belong to it: without them it would not be shown
        $this->runCommand(['--remove' => true]);
        static::assertSame($values, $this->getHeaderValues());
    }

    private function otherConnection(): Connection
    {
        // The connection of the shop wraps the shared PDO instance
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);

        return DriverManager::getConnection(array_filter([
            'driver' => 'pdo_mysql',
            'host' => (string) $config['host'],
            'port' => (int) ($config['port'] ?? 0),
            'unix_socket' => (string) ($config['unix_socket'] ?? ''),
            'dbname' => (string) $config['dbname'],
            'user' => (string) $config['username'],
            'password' => (string) $config['password'],
        ]));
    }

    private function assertDemoThemeIsInstalled(): void
    {
        static::assertSame(DemoTheme::TEMPLATE, $this->getDefaultShopTemplate());
        static::assertEquals(DemoTheme::CONFIG_VALUES, $this->getHeaderValues());

        // The old demo data of the CI has the language shop "English" (en_GB): it gets the English texts.
        $englishShopId = $this->connection->fetchOne(
            "SELECT s.id FROM s_core_shops s JOIN s_core_locales l ON l.id = s.locale_id WHERE l.locale = 'en_GB' AND s.`default` = 0 LIMIT 1"
        );
        if ($englishShopId === false) {
            return;
        }
        foreach (DemoTheme::ENGLISH_SNIPPETS as $name => $value) {
            static::assertSame($value, $this->connection->fetchOne(
                'SELECT `value` FROM s_core_snippets WHERE `namespace` = ? AND `name` = ? AND shopID = ?',
                [DemoTheme::SNIPPET_NAMESPACE, $name, $englishShopId]
            ), $name);
        }
    }

    private function getDefaultShopTemplate(): string
    {
        return (string) $this->connection->fetchOne(
            'SELECT t.template FROM s_core_shops s JOIN s_core_templates t ON t.id = s.template_id WHERE s.`default` = 1'
        );
    }

    /**
     * @return array<string, mixed> conversion header values of the default shop (element name => value)
     */
    private function getHeaderValues(): array
    {
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT e.name, v.value FROM s_core_templates_config_values v
             JOIN s_core_templates_config_elements e ON e.id = v.element_id
             JOIN s_core_templates t ON t.id = e.template_id
             JOIN s_core_shops s ON s.id = v.shop_id AND s.`default` = 1
             WHERE t.template = :template AND e.name LIKE :prefix',
            ['template' => DemoTheme::TEMPLATE, 'prefix' => 'n5Usp%']
        );

        $values = [];
        foreach ($rows as $name => $value) {
            $values[(string) $name] = unserialize((string) $value, ['allowed_classes' => false]);
        }

        return $values;
    }

    private function getHeaderElementId(string $name): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT e.id FROM s_core_templates_config_elements e JOIN s_core_templates t ON t.id = e.template_id
             WHERE t.template = ? AND e.name = ?',
            [DemoTheme::TEMPLATE, $name]
        );
    }

    private function assertArticlesAreComplete(): void
    {
        foreach ($this->catalog->getArticles() as $article) {
            $row = $this->connection->fetchAssociative(
                'SELECT a.id, a.name, a.supplierID, a.filtergroupID, d.instock, p.price
                 FROM s_articles_details d
                 INNER JOIN s_articles a ON a.id = d.articleID
                 INNER JOIN s_articles_prices p ON p.articledetailsID = d.id AND p.pricegroup = :group
                 WHERE d.ordernumber = :number',
                ['number' => $article['number'], 'group' => 'EK']
            );
            static::assertIsArray($row, $article['number']);
            static::assertSame($article['name']['de'], $row['name']);
            static::assertNotNull($row['supplierID']);
            static::assertNotNull($row['filtergroupID']);
            static::assertGreaterThan(0, (float) $row['price']);
            // Prices are gross in the catalogue and stored net.
            static::assertLessThan($article['price'], (float) $row['price'], $article['number']);

            $images = $this->countRows('SELECT COUNT(*) FROM s_articles_img WHERE articleID = :id', ['id' => (int) $row['id']]);
            static::assertSame(\count($article['images']), $images, $article['number']);

            $categories = $this->countRows('SELECT COUNT(*) FROM s_articles_categories WHERE articleID = :id', ['id' => (int) $row['id']]);
            static::assertSame(1, $categories, $article['number']);

            $properties = $this->countRows('SELECT COUNT(*) FROM s_filter_articles WHERE articleID = :id', ['id' => (int) $row['id']]);
            static::assertSame(1, $properties, $article['number']);

            $similar = $this->countRows('SELECT COUNT(*) FROM s_articles_similar WHERE articleID = :id', ['id' => (int) $row['id']]);
            static::assertSame(\count($article['similar']), $similar, $article['number']);
        }

        $englishShop = $this->connection->fetchOne(
            'SELECT s.id FROM s_core_shops s INNER JOIN s_core_locales l ON l.id = s.locale_id WHERE l.locale = :locale AND s.`default` = 0',
            ['locale' => 'en_GB']
        );
        if ($englishShop !== false) {
            $translations = $this->countRows(
                'SELECT COUNT(*) FROM s_core_translations t
                 INNER JOIN s_articles_details d ON d.articleID = t.objectkey AND d.kind = 1
                 WHERE t.objecttype = :type AND t.objectlanguage = :shop AND d.ordernumber IN (:numbers)',
                ['type' => 'article', 'shop' => (int) $englishShop, 'numbers' => $this->catalog->getAllNumbers()],
                ['numbers' => ArrayParameterType::STRING]
            );
            static::assertSame(\count($this->catalog->getArticles()) + \count($this->catalog->getPremiums()), $translations);
        }
    }

    /**
     * Premium articles: inactive and without category (not shown in the store front, offered in the basket by
     * sMarketing::sGetPremiums()), normal price, one image, one entry in s_addon_premiums for all shops.
     */
    private function assertPremiumsAreComplete(): void
    {
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext($shopId);
        $listProductService = $this->getContainer()->get(ListProductServiceInterface::class);
        foreach ($this->catalog->getPremiums() as $premium) {
            $row = $this->connection->fetchAssociative(
                'SELECT a.id, a.name, a.active, d.active AS detailActive, p.price
                 FROM s_articles_details d
                 INNER JOIN s_articles a ON a.id = d.articleID AND a.main_detail_id = d.id
                 INNER JOIN s_articles_prices p ON p.articledetailsID = d.id AND p.pricegroup = :group
                 WHERE d.ordernumber = :number',
                ['number' => $premium['number'], 'group' => 'EK']
            );
            static::assertIsArray($row, $premium['number']);
            static::assertSame($premium['name']['de'], $row['name']);
            static::assertSame(0, (int) $row['active'], $premium['number']);
            static::assertSame(1, (int) $row['detailActive'], $premium['number']);
            static::assertGreaterThan(0, (float) $row['price']);
            static::assertLessThan($premium['price'], (float) $row['price'], $premium['number']);

            $id = (int) $row['id'];
            static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM s_articles_categories WHERE articleID = :id', ['id' => $id]), $premium['number']);
            static::assertSame(1, $this->countRows('SELECT COUNT(*) FROM s_articles_img WHERE articleID = :id', ['id' => $id]), $premium['number']);
            static::assertSame(1, $this->countRows('SELECT COUNT(*) FROM s_filter_articles WHERE articleID = :id', ['id' => $id]), $premium['number']);

            static::assertNull($listProductService->get($premium['number'], $context), $premium['number'] . ' is not shown in the store front');

            $entries = $this->connection->fetchAllAssociative(
                'SELECT startprice, ordernumber_export, subshopID FROM s_addon_premiums WHERE ordernumber = :number',
                ['number' => $premium['number']]
            );
            static::assertCount(1, $entries, $premium['number']);
            static::assertEqualsWithDelta($premium['startprice'], (float) $entries[0]['startprice'], 0.001);
            static::assertSame($premium['number'], $entries[0]['ordernumber_export']);
            static::assertSame(0, (int) $entries[0]['subshopID']);
        }
    }

    /**
     * Premiums as in the old demo data: SW10209 with an inactive but renamed article (premium of the operator),
     * SW10238 with an active article, SW10221 with an inactive main variant of the unchanged old demo article, plus a
     * premium of the operator for SW10221 with another basket value.
     */
    private function prepareUpstreamPremiums(): void
    {
        $numbers = ['SW10209', 'SW10238', 'SW10221'];
        $this->connection->executeStatement(
            'DELETE FROM s_addon_premiums WHERE ordernumber IN (:numbers)',
            ['numbers' => $numbers],
            ['numbers' => ArrayParameterType::STRING]
        );
        foreach (['SW10209' => 50, 'SW10238' => 100, 'SW10221' => 250] as $number => $startPrice) {
            $this->connection->insert('s_addon_premiums', ['startprice' => $startPrice, 'ordernumber' => $number, 'ordernumber_export' => $number, 'subshopID' => 0]);
        }
        $this->connection->insert('s_addon_premiums', ['startprice' => self::OPERATOR_PREMIUM_START_PRICE, 'ordernumber' => 'SW10221', 'ordernumber_export' => 'SW10221', 'subshopID' => 0]);

        $this->connection->executeStatement(
            'UPDATE s_articles a INNER JOIN s_articles_details d ON d.articleID = a.id SET a.active = 0, a.name = :name WHERE d.ordernumber = :number',
            ['number' => 'SW10209', 'name' => 'Eigener Prämienartikel']
        );
        static::assertSame(
            1,
            $this->countRows('SELECT COUNT(*) FROM s_articles_details WHERE ordernumber = :number', ['number' => 'SW10238']),
            'The test database contains the old demo article SW10238'
        );
        $this->connection->executeStatement(
            'UPDATE s_articles a
             INNER JOIN s_articles_details d ON d.articleID = a.id
             INNER JOIN s_articles_details main ON main.id = a.main_detail_id
             SET a.active = 1, main.active = 1
             WHERE d.ordernumber = :number',
            ['number' => 'SW10238']
        );
        $this->connection->executeStatement(
            'UPDATE s_articles_details main
             INNER JOIN s_articles a ON a.main_detail_id = main.id
             INNER JOIN s_articles_details d ON d.articleID = a.id
             SET main.active = 0
             WHERE d.ordernumber = :number',
            ['number' => 'SW10221']
        );
    }

    private function assertUpstreamPremiumsAfterInstall(): void
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ordernumber, startprice FROM s_addon_premiums WHERE ordernumber IN (:numbers) ORDER BY startprice',
            ['numbers' => ['SW10209', 'SW10238', 'SW10221']],
            ['numbers' => ArrayParameterType::STRING]
        );
        $entries = array_map(static function (array $row): string {
            return $row['ordernumber'] . '@' . (int) $row['startprice'];
        }, $rows);
        static::assertSame(['SW10209@50', 'SW10238@100', 'SW10221@' . (int) self::OPERATOR_PREMIUM_START_PRICE], $entries);
    }

    private function assertVariantImagesExist(): void
    {
        foreach ($this->catalog->getArticles() as $article) {
            foreach ($article['configurator']['variants'] ?? [] as $variant) {
                $images = $this->countRows(
                    'SELECT COUNT(*) FROM s_articles_img i
                     INNER JOIN s_articles_details d ON d.id = i.article_detail_id
                     WHERE d.ordernumber = :number',
                    ['number' => $variant['number']]
                );
                static::assertSame(1, $images, $variant['number'] . ' has its colour image');
            }
        }
    }

    /**
     * @return list<string> paths of the media files and their thumbnails
     */
    private function assertMediaFilesAndThumbnailsExist(): array
    {
        $mediaService = $this->getContainer()->get(MediaServiceInterface::class);
        $models = $this->getContainer()->get(ModelManager::class);
        $ids = $this->connection->fetchFirstColumn(
            'SELECT id FROM s_media WHERE name LIKE :name AND albumID = -1',
            ['name' => DemoDataCatalog::MEDIA_PREFIX . '%']
        );
        static::assertNotEmpty($ids);

        $paths = [];
        foreach ($ids as $id) {
            $media = $models->find(Media::class, (int) $id);
            static::assertInstanceOf(Media::class, $media);
            static::assertTrue($mediaService->has($media->getPath()), $media->getPath());
            $paths[] = $media->getPath();
            $thumbnails = $media->getThumbnailFilePaths();
            static::assertNotEmpty($thumbnails, 'Thumbnails for ' . $media->getPath());
            foreach ($thumbnails as $thumbnail) {
                static::assertTrue($mediaService->has($thumbnail), $thumbnail);
                $paths[] = $thumbnail;
            }
        }

        return $paths;
    }

    /**
     * @return array{details: int, categories: int, manufacturers: int, media: int, blog: int, propertyGroups: int, configuratorSets: int, emotions: int, premiums: int}
     */
    private function snapshot(): array
    {
        $names = array_map(static function (array $manufacturer): string {
            return $manufacturer['name'];
        }, array_values($this->catalog->getManufacturers()));

        return [
            'details' => $this->countRows(
                'SELECT COUNT(*) FROM s_articles_details WHERE ordernumber IN (:numbers)',
                ['numbers' => $this->catalog->getAllNumbers()],
                ['numbers' => ArrayParameterType::STRING]
            ),
            'categories' => $this->countRows(
                'SELECT COUNT(*) FROM s_categories_attributes WHERE attribute1 LIKE :marker',
                ['marker' => DemoDataCatalog::CATEGORY_MARKER . ':%']
            ),
            'manufacturers' => $this->countRows(
                'SELECT COUNT(*) FROM s_articles_supplier WHERE name IN (:names)',
                ['names' => $names],
                ['names' => ArrayParameterType::STRING]
            ),
            'media' => $this->countRows('SELECT COUNT(*) FROM s_media WHERE name LIKE :name', ['name' => '%' . DemoDataCatalog::MEDIA_PREFIX . '%']),
            'blog' => $this->countRows('SELECT COUNT(*) FROM s_blog WHERE title = :title', ['title' => $this->catalog->getBlog()['title']['de']]),
            'propertyGroups' => $this->countRows('SELECT COUNT(*) FROM s_filter WHERE name = :name', ['name' => $this->catalog->getPropertyGroup()['name']['de']]),
            'configuratorSets' => $this->countRows('SELECT COUNT(*) FROM s_article_configurator_sets WHERE name LIKE :name', ['name' => 'nuevo5-demo-set-%']),
            'emotions' => $this->countRows('SELECT COUNT(*) FROM s_emotion WHERE name = :name', ['name' => $this->catalog->getEmotion()['name']]),
            'premiums' => $this->countRows(
                'SELECT COUNT(*) FROM s_addon_premiums WHERE ordernumber IN (:numbers)',
                ['numbers' => array_column($this->catalog->getPremiums(), 'number')],
                ['numbers' => ArrayParameterType::STRING]
            ),
        ];
    }

    /**
     * @param array<string, bool> $input
     */
    private function runCommand(array $input): string
    {
        $tester = new CommandTester($this->getContainer()->get(DemoDataInstallCommand::class));
        $tester->execute($input);
        static::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        return $tester->getDisplay();
    }

    /**
     * @param array<string, mixed>                                   $params
     * @param array<string, ArrayParameterType|ParameterType|string> $types
     */
    private function countRows(string $sql, array $params = [], array $types = []): int
    {
        return (int) $this->connection->fetchOne($sql, $params, $types);
    }
}
