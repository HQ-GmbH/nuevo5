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

use Doctrine\DBAL\Connection;
use Nuevo5\Commands\DemoDataInstallCommand;
use Nuevo5\DemoData\DemoDataCatalog;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Media\Media;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs nuevo5:demodata:install against the test database (which contains the old demo data used by the CI):
 * install, second run without duplicates, --remove. The database changes are rolled back afterwards, the media
 * files are removed by --remove.
 */
class DemoDataInstallCommandTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private DemoDataCatalog $catalog;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->catalog = new DemoDataCatalog();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testInstallIsIdempotentAndRemoveCleansUp(): void
    {
        // Leftovers of an aborted earlier run would falsify the counts.
        $this->runCommand(['--remove' => true]);
        $articlesBefore = $this->countRows('SELECT COUNT(*) FROM s_articles');
        $mediaBefore = $this->countRows('SELECT COUNT(*) FROM s_media');

        $output = $this->runCommand([]);
        static::assertStringContainsString('nuevo5 demo data installed', $output);

        $snapshot = $this->snapshot();
        $articleCount = \count($this->catalog->getArticles());
        static::assertSame(\count($this->catalog->getAllNumbers()), $snapshot['details']);
        static::assertSame($articlesBefore + $articleCount, $this->countRows('SELECT COUNT(*) FROM s_articles'));
        static::assertSame(\count($this->catalog->getCategories()) + 1, $snapshot['categories'], 'Catalogue categories and the blog category');
        static::assertSame(\count($this->catalog->getManufacturers()), $snapshot['manufacturers']);
        static::assertSame(1, $snapshot['blog']);
        static::assertGreaterThanOrEqual(\count($this->catalog->getAllImages()) - 1, $snapshot['media']);
        static::assertSame($mediaBefore + $snapshot['media'], $this->countRows('SELECT COUNT(*) FROM s_media'));

        $this->assertArticlesAreComplete();
        $this->assertVariantImagesExist();
        $mediaPaths = $this->assertMediaFilesAndThumbnailsExist();

        // Second run: nothing is created twice.
        $output = $this->runCommand([]);
        static::assertStringContainsString('Nothing to do', $output);
        static::assertSame($snapshot, $this->snapshot());

        // Remove: everything created above is gone, including the files.
        $this->runCommand(['--remove' => true]);
        static::assertSame(
            ['details' => 0, 'categories' => 0, 'manufacturers' => 0, 'media' => 0, 'blog' => 0, 'propertyGroups' => 0, 'configuratorSets' => 0, 'emotions' => 0],
            $this->snapshot()
        );
        static::assertSame($articlesBefore, $this->countRows('SELECT COUNT(*) FROM s_articles'));
        static::assertSame($mediaBefore, $this->countRows('SELECT COUNT(*) FROM s_media'));
        static::assertSame(0, $this->countRows(
            'SELECT COUNT(*) FROM s_article_configurator_groups WHERE name IN (:names)',
            ['names' => ['Bezugsfarbe', 'Kissenmaß']],
            ['names' => Connection::PARAM_STR_ARRAY]
        ));

        $mediaService = $this->getContainer()->get(MediaServiceInterface::class);
        foreach ($mediaPaths as $path) {
            static::assertFalse($mediaService->has($path), $path . ' should be deleted');
        }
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
                ['numbers' => Connection::PARAM_STR_ARRAY]
            );
            static::assertSame(\count($this->catalog->getArticles()), $translations);
        }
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
     * @return array{details: int, categories: int, manufacturers: int, media: int, blog: int, propertyGroups: int, configuratorSets: int, emotions: int}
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
                ['numbers' => Connection::PARAM_STR_ARRAY]
            ),
            'categories' => $this->countRows(
                'SELECT COUNT(*) FROM s_categories_attributes WHERE attribute1 LIKE :marker',
                ['marker' => DemoDataCatalog::CATEGORY_MARKER . ':%']
            ),
            'manufacturers' => $this->countRows(
                'SELECT COUNT(*) FROM s_articles_supplier WHERE name IN (:names)',
                ['names' => $names],
                ['names' => Connection::PARAM_STR_ARRAY]
            ),
            'media' => $this->countRows('SELECT COUNT(*) FROM s_media WHERE name LIKE :name', ['name' => '%' . DemoDataCatalog::MEDIA_PREFIX . '%']),
            'blog' => $this->countRows('SELECT COUNT(*) FROM s_blog WHERE title = :title', ['title' => $this->catalog->getBlog()['title']['de']]),
            'propertyGroups' => $this->countRows('SELECT COUNT(*) FROM s_filter WHERE name = :name', ['name' => $this->catalog->getPropertyGroup()['name']['de']]),
            'configuratorSets' => $this->countRows('SELECT COUNT(*) FROM s_article_configurator_sets WHERE name LIKE :name', ['name' => 'nuevo5-demo-set-%']),
            'emotions' => $this->countRows('SELECT COUNT(*) FROM s_emotion WHERE name = :name', ['name' => $this->catalog->getEmotion()['name']]),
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
     * @param array<string, mixed>      $params
     * @param array<string, int|string> $types
     */
    private function countRows(string $sql, array $params = [], array $types = []): int
    {
        return (int) $this->connection->fetchOne($sql, $params, $types);
    }
}
