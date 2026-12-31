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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class BlogTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private int $blogId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->blogId = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_blog');
    }

    public function testTagsAreTrimmed(): void
    {
        $result = $this->callBackend('blog/saveBlogArticle', [
            'id' => $this->blogId, 'title' => 'Test', 'active' => 1, 'shortDescription' => '', 'description' => '', 'categoryId' => $this->connection->fetchOne('SELECT category_id FROM s_blog WHERE id = ?', [$this->blogId]),
            'displayDate' => '01.02.2026', 'displayTime' => '10:00', 'tags' => 'Sommer, Farbe ,, Farbe', 'shopIds' => '', 'media' => [], 'assignedArticles' => [], 'authorId' => 0, 'template' => '',
        ]);

        static::assertTrue($result['success'], (string) ($result['message'] ?? ''));
        static::assertSame(['Farbe', 'Sommer'], $this->connection->fetchFirstColumn('SELECT name FROM s_blog_tags WHERE blog_id = ? ORDER BY name', [$this->blogId]));
    }

    public function testCommentsStayWhenTheArticleIsSaved(): void
    {
        $this->connection->insert('s_blog_comments', [
            'blog_id' => $this->blogId, 'name' => 'Besucher', 'headline' => 'Titel', 'comment' => 'Original', 'creation_date' => '2026-01-01 10:00:00', 'active' => 0, 'email' => 'test@example.com', 'points' => 5,
        ]);
        $comments = fn (): array => $this->connection->fetchAllAssociative('SELECT * FROM s_blog_comments WHERE blog_id = ? ORDER BY id', [$this->blogId]);
        $before = $comments();

        foreach (['comments', 'Comments'] as $field) {
            $result = $this->callBackend('blog/saveBlogArticle', [
                'id' => $this->blogId, 'title' => 'Test ' . $field, 'active' => 1, 'shortDescription' => '', 'description' => '', 'categoryId' => $this->connection->fetchOne('SELECT category_id FROM s_blog WHERE id = ?', [$this->blogId]),
                'displayDate' => '01.02.2026', 'displayTime' => '10:00', 'tags' => '', 'shopIds' => '', 'media' => [], 'assignedArticles' => [], 'authorId' => 0, 'template' => '',
                $field => [['id' => $before[0]['id'], 'headline' => 'n5', 'active' => 1]],
            ]);
            static::assertTrue($result['success'], (string) ($result['message'] ?? ''));
            static::assertSame('Test ' . $field, $this->connection->fetchOne('SELECT title FROM s_blog WHERE id = ?', [$this->blogId]));
            static::assertSame($before, $comments());
        }
    }

    public function testUnknownIds(): void
    {
        static::assertFalse($this->callBackend('blog/saveBlogArticle', ['id' => 999999, 'title' => 'x', 'tags' => ''])['success']);
        static::assertFalse($this->callBackend('blog/getDetail', ['filter' => [['property' => 'id', 'value' => 999999]]])['success']);
        static::assertTrue($this->callBackend('blog/deleteBlogArticle', ['id' => 999999])['success']);
        static::assertTrue($this->callBackend('blog/deleteBlogComment', ['id' => 999999])['success']);
        static::assertTrue($this->callBackend('blog/acceptBlogComment', ['id' => 999999])['success']);
        static::assertFalse($this->callBackend('blog/updateBlogComment', ['id' => 999999, 'active' => 1])['success']);
    }

    public function testCommentKeepsTheWordsOfTheVisitor(): void
    {
        $this->connection->insert('s_blog_comments', [
            'blog_id' => $this->blogId, 'name' => 'Besucher', 'headline' => 'Titel', 'comment' => 'Original', 'creation_date' => '2026-01-01 10:00:00', 'active' => 0, 'email' => 'test@example.com', 'points' => 5,
        ]);
        $id = (int) $this->connection->lastInsertId();

        static::assertTrue($this->callBackend('blog/updateBlogComment', ['id' => $id, 'active' => 'true', 'shopId' => 1, 'comment' => 'Anders', 'points' => 1])['success']);
        static::assertEquals(
            ['active' => 1, 'shop_id' => 1, 'comment' => 'Original', 'points' => 5],
            $this->connection->fetchAssociative('SELECT active, shop_id, comment, points FROM s_blog_comments WHERE id = ?', [$id])
        );

        static::assertTrue($this->callBackend('blog/updateBlogComment', ['blogComments' => [['id' => $id, 'active' => 0]]])['success']);
        static::assertEquals(0, $this->connection->fetchOne('SELECT active FROM s_blog_comments WHERE id = ?', [$id]));
        static::assertTrue($this->callBackend('blog/acceptBlogComment', ['id' => $id])['success']);
        static::assertEquals(1, $this->connection->fetchOne('SELECT active FROM s_blog_comments WHERE id = ?', [$id]));
        static::assertTrue($this->callBackend('blog/deleteBlogComment', ['blogComments' => [['id' => $id]]])['success']);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_blog_comments WHERE id = ?', [$id]));
    }
}
