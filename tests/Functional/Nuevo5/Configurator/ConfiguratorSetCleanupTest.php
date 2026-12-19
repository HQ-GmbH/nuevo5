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

namespace Shopware\Tests\Functional\Nuevo5\Configurator;

use Doctrine\DBAL\Connection;
use Nuevo5\Commands\ConfiguratorCleanupCommand;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article as Product;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Configurator sets of deleted articles (ConfiguratorSetSubscriber) and the console command
 * nuevo5:configurator:cleanup for sets left behind earlier.
 */
class ConfiguratorSetCleanupTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private ModelManager $models;

    private ArticleResource $resource;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->models = $this->getContainer()->get(ModelManager::class);
        $this->models->clear();
        $this->resource = new ArticleResource();
        $this->resource->setManager($this->models);
    }

    protected function tearDown(): void
    {
        $this->models->clear();
    }

    public function testDeletingArticleRemovesItsSet(): void
    {
        $articleId = $this->createArticle();
        $setId = $this->setIdOf($articleId);
        $groupIds = $this->connection->fetchFirstColumn('SELECT group_id FROM s_article_configurator_set_group_relations WHERE set_id = ?', [$setId]);
        static::assertCount(2, $groupIds);
        static::assertSame(6, $this->countRelations($setId));

        $this->resource->delete($articleId);

        static::assertFalse($this->setExists($setId));
        static::assertSame(0, $this->countRelations($setId));
        // The groups are shared by all articles and stay.
        static::assertSame(2, (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM s_article_configurator_groups WHERE id IN (?, ?)',
            [$groupIds[0], $groupIds[1]]
        ));
    }

    public function testDeletingThroughModelsRemovesSet(): void
    {
        // As the classic article module (Article::deleteAction) and plugins do.
        $articleId = $this->createArticle();
        $setId = $this->setIdOf($articleId);
        $this->models->clear();

        $product = $this->models->find(Product::class, $articleId);
        static::assertInstanceOf(Product::class, $product);
        $this->connection->executeStatement('DELETE FROM s_articles_details WHERE articleID = ? AND kind != 1', [$articleId]);
        $this->models->remove($product);
        $this->models->flush();

        static::assertFalse($this->setExists($setId));
        static::assertSame(0, $this->countRelations($setId));
    }

    public function testPublicSetStays(): void
    {
        $articleId = $this->createArticle();
        $setId = $this->setIdOf($articleId);
        $this->connection->executeStatement('UPDATE s_article_configurator_sets SET public = 1 WHERE id = ?', [$setId]);
        $this->models->clear();

        $this->resource->delete($articleId);

        static::assertTrue($this->setExists($setId));
        static::assertSame(6, $this->countRelations($setId));
    }

    public function testSharedSetStaysUntilLastArticleIsDeleted(): void
    {
        $first = $this->createArticle();
        $second = $this->createArticle();
        $setId = $this->setIdOf($first);
        $this->connection->executeStatement('UPDATE s_articles SET configurator_set_id = ? WHERE id = ?', [$setId, $second]);
        $this->models->clear();

        $this->resource->delete($first);
        static::assertTrue($this->setExists($setId));
        static::assertSame(6, $this->countRelations($setId));

        $this->models->clear();
        $this->resource->delete($second);
        static::assertFalse($this->setExists($setId));
        static::assertSame(0, $this->countRelations($setId));
    }

    public function testCleanupCommandListsAndRemovesOrphanedSets(): void
    {
        $orphan = $this->insertSet('Set-orphan-' . uniqid(), false);
        $template = $this->insertSet('Template-' . uniqid(), true);
        $articleId = $this->createArticle();
        $usedSet = $this->setIdOf($articleId);

        $tester = new CommandTester($this->getContainer()->get(ConfiguratorCleanupCommand::class));

        static::assertSame(0, $tester->execute([]));
        $display = $tester->getDisplay();
        static::assertStringContainsString(sprintf('#%d Set-orphan-', $orphan), $display);
        static::assertStringNotContainsString(sprintf('#%d ', $template), $display);
        static::assertStringNotContainsString(sprintf('#%d ', $usedSet), $display);
        static::assertStringContainsString('Dry run', $display);
        static::assertTrue($this->setExists($orphan));

        static::assertSame(0, $tester->execute(['--force' => true]));
        static::assertStringContainsString('removed', $tester->getDisplay());
        static::assertFalse($this->setExists($orphan));
        static::assertSame(0, $this->countRelations($orphan));
        static::assertTrue($this->setExists($template));
        static::assertSame(2, $this->countRelations($template));
        static::assertTrue($this->setExists($usedSet));

        static::assertSame(0, $tester->execute([]));
        static::assertStringContainsString('0 configurator set(s) without article', $tester->getDisplay());
    }

    private function createArticle(): int
    {
        $number = 'n5cfg' . uniqid();
        $price = [['customerGroupKey' => 'EK', 'price' => 10]];
        $variants = [];
        foreach ([['Rot', 'S'], ['Blau', 'M']] as $i => [$color, $size]) {
            $variants[] = [
                'number' => $number . '.' . ($i + 1),
                'prices' => $price,
                'configuratorOptions' => [
                    ['group' => 'N5 Farbe', 'option' => $color],
                    ['group' => 'N5 Größe', 'option' => $size],
                ],
            ];
        }

        $product = $this->resource->create([
            'name' => 'Konfigurator-Test',
            'active' => true,
            'taxId' => 1,
            'supplierId' => 2,
            'mainDetail' => ['number' => $number, 'prices' => $price],
            'configuratorSet' => [
                'groups' => [
                    ['name' => 'N5 Farbe', 'options' => [['name' => 'Rot'], ['name' => 'Blau']]],
                    ['name' => 'N5 Größe', 'options' => [['name' => 'S'], ['name' => 'M']]],
                ],
            ],
            'variants' => $variants,
        ]);
        $id = (int) $product->getId();
        $this->models->clear();

        return $id;
    }

    private function setIdOf(int $articleId): int
    {
        $setId = (int) $this->connection->fetchOne('SELECT configurator_set_id FROM s_articles WHERE id = ?', [$articleId]);
        static::assertGreaterThan(0, $setId);

        return $setId;
    }

    private function setExists(int $setId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_article_configurator_sets WHERE id = ?', [$setId]) !== false;
    }

    /**
     * Group plus option relations of a set (the test article: 2 groups with 2 options each = 6).
     */
    private function countRelations(int $setId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_article_configurator_set_group_relations WHERE set_id = ?', [$setId])
            + (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_article_configurator_set_option_relations WHERE set_id = ?', [$setId]);
    }

    /**
     * A set without article with one group and one option relation (ids need not exist: there are no foreign keys).
     */
    private function insertSet(string $name, bool $public): int
    {
        $this->connection->insert('s_article_configurator_sets', ['name' => $name, 'public' => (int) $public, 'type' => 0]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_article_configurator_set_group_relations', ['set_id' => $id, 'group_id' => 999901]);
        $this->connection->insert('s_article_configurator_set_option_relations', ['set_id' => $id, 'option_id' => 999901]);

        return $id;
    }
}
