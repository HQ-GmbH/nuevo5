<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Bundle\SearchBundleDBAL;

use Doctrine\DBAL\DriverManager;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchIndexer;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class SearchIndexerTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    /**
     * Tests building the search index.
     * Example data is loaded and search index is populated with these values (see data.sql).
     *
     * @throws \Doctrine\DBAL\Exception
     */
    public function testSearchIndexer(): void
    {
        $connection = Shopware()->Models()->getConnection();

        // Load example content
        $connection->executeStatement(file_get_contents(__DIR__ . '/fixtures/data.sql'));

        // Build search index with populated values, without the protection of small shops
        $indexer = new class(Shopware()->Container()->get('config'), $connection, Shopware()->Container()->get('shopware_searchdbal.search_term_helper')) extends SearchIndexer {
            public const INDEX_DELETE_MINIMUM = 0;
        };
        $indexer->build();

        // If keyword/index cleanup wouldn't work, we'd have 10 keywords indexed overall:
        // - testarticle (10 matches) / examplearticle (1 match)
        // - testcategory (10 matches) / examplecategory (1 match)
        // - testsupplier (10 matches) / examplesupplier (1 match)
        // - testordernumber (10 matches) / exampleordernumber (1 match)
        // - foo (5 matches) / bar (6 matches)

        // As keywords matching on more than 90% of the referenced table should be deleted, all keywords beginning with "test" should've disappeared.
        // "foo" and "bar" should both be retained, as they match on less than 90% of translations.

        $keywords = array_column($connection->fetchAllAssociative('SELECT * FROM s_search_keywords'), 'keyword');
        $index = $connection->fetchAllAssociative('SELECT * FROM s_search_index');

        static::assertEquals(['examplearticle', 'examplecategory', 'examplesupplier', 'exampleordernumber', 'foo', 'bar'], $keywords);

        // The 4 "example..." keywords + all "foo" (5) and "bar" (6) keywords
        static::assertCount(15, $index);
    }

    public function testASmallShopFindsWordsOfAllItsArticles(): void
    {
        $connection = Shopware()->Models()->getConnection();
        $connection->executeStatement((string) file_get_contents(__DIR__ . '/fixtures/data.sql'));

        Shopware()->Container()->get('shopware_searchdbal.search_indexer')->build();

        static::assertContains('testarticle', $connection->fetchFirstColumn('SELECT keyword FROM s_search_keywords'));
    }

    public function testARowWithoutArticleAtTheEndLosesNoKeywords(): void
    {
        $connection = Shopware()->Models()->getConnection();
        $connection->executeStatement((string) file_get_contents(__DIR__ . '/fixtures/data.sql'));
        $connection->executeStatement('DELETE FROM s_search_fields');
        $connection->executeStatement('DELETE FROM s_search_tables');
        $connection->insert('s_search_tables', ['id' => 1, '`table`' => 's_articles_attributes']);
        $connection->insert('s_search_fields', ['name' => 'N5', 'relevance' => 10, 'field' => 'attr1', 'tableID' => 1]);
        $detailId = (int) $connection->fetchOne('SELECT MIN(d.id) FROM s_articles_details d INNER JOIN s_articles a ON a.id = d.articleID');
        $connection->executeStatement('DELETE FROM s_articles_attributes');
        $connection->insert('s_articles_attributes', ['id' => 900000001, 'articledetailsID' => $detailId, 'attr1' => 'n5lastblock']);
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $connection->insert('s_articles_attributes', ['id' => 900000002, 'articledetailsID' => 900000002, 'attr1' => 'n5orphan']);
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }

        Shopware()->Container()->get('shopware_searchdbal.search_indexer')->build();

        static::assertContains('n5lastblock', $connection->fetchFirstColumn('SELECT keyword FROM s_search_keywords'));
    }

    public function testEveryTranslatedFieldOfACategoryIsSearched(): void
    {
        $connection = Shopware()->Models()->getConnection();
        $connection->executeStatement((string) file_get_contents(__DIR__ . '/fixtures/data.sql'));
        $connection->insert('s_search_fields', ['id' => 6, 'name' => 'N5', 'relevance' => 10, 'field' => 'metakeywords', 'tableID' => 2]);
        $categoryId = (int) $connection->fetchOne("SELECT id FROM s_categories WHERE metakeywords IS NULL OR metakeywords = '' ORDER BY id DESC LIMIT 1");
        static::assertGreaterThan(0, $categoryId);
        $connection->update('s_categories', ['metakeywords' => 'n5original'], ['id' => $categoryId]);
        $connection->executeStatement("DELETE FROM s_core_translations WHERE objecttype = 'category'");
        foreach ([
            2 => ['description' => 'n5translatedname'],
            3 => ['metakeywords' => 'n5translatedkeyword'],
            4 => ['description' => 'n5bothname', 'metakeywords' => 'n5bothkeyword'],
            5 => ['cmstext' => 'n5unrelated'],
        ] as $shopId => $translation) {
            $connection->insert('s_core_translations', ['objecttype' => 'category', 'objectdata' => serialize($translation), 'objectkey' => $categoryId, 'objectlanguage' => (string) $shopId]);
        }

        $warnings = [];
        set_error_handler(static function (int $code, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            Shopware()->Container()->get('shopware_searchdbal.search_indexer')->build();
        } finally {
            restore_error_handler();
        }

        static::assertSame([], $warnings);
        $found = $connection->fetchFirstColumn(
            "SELECT k.keyword FROM s_search_index i INNER JOIN s_search_keywords k ON k.id = i.keywordID WHERE i.elementID = ? AND i.fieldID IN (1, 6) AND k.keyword LIKE 'n5%' ORDER BY k.keyword",
            [$categoryId]
        );
        static::assertSame(['n5bothkeyword', 'n5bothname', 'n5original', 'n5translatedkeyword', 'n5translatedname'], $found);
    }

    public function testSimultaneousRequestsDoNotBuildTheIndexTwice(): void
    {
        $connection = Shopware()->Models()->getConnection();
        $connection->executeStatement('DELETE FROM s_search_index');
        $connection->executeStatement("DELETE FROM s_core_config_values WHERE element_id = (SELECT id FROM s_core_config_elements WHERE name = 'fuzzysearchlastupdate')");
        $indexer = Shopware()->Container()->get('shopware_searchdbal.search_indexer');
        // A connection of its own: the one of the shop wraps the shared PDO instance
        $config = Shopware()->Container()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = DriverManager::getConnection(array_filter([
            'driver' => 'pdo_mysql',
            'host' => (string) $config['host'],
            'port' => (int) ($config['port'] ?? 0),
            'unix_socket' => (string) ($config['unix_socket'] ?? ''),
            'dbname' => (string) $config['dbname'],
            'user' => (string) $config['username'],
            'password' => (string) $config['password'],
        ]));

        static::assertTrue(ShopLock::acquire($other, 'nuevo5_search_index'));
        try {
            $indexer->validate();
            static::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_search_index'));
        } finally {
            ShopLock::release($other, 'nuevo5_search_index');
            $other->close();
        }

        $indexer->validate();
        static::assertGreaterThan(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_search_index'));
        static::assertSame(1, (int) $connection->fetchOne('SELECT IS_FREE_LOCK(' . sprintf(ShopLock::NAME, '?') . ')', ['nuevo5_search_index']));
    }
}
