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

namespace Shopware\Tests\Functional\Components\HttpCache;

use DateTime;
use Enlight_Components_Test_Controller_TestCase;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Vote;
use Shopware\Models\Blog\Blog;
use Shopware\Models\Blog\Comment;

/**
 * Pages of a product or blog article follow its reviews and comments.
 */
class ReviewSubscriberTest extends Enlight_Components_Test_Controller_TestCase
{
    private const NAME = 'nuevo5 review test';

    /**
     * Pages are renewed after the commit, so these tests cannot run in a transaction.
     */
    protected function tearDown(): void
    {
        foreach (['s_articles_vote', 's_blog_comments'] as $table) {
            Shopware()->Db()->executeUpdate('DELETE FROM ' . $table . ' WHERE name = ?', [self::NAME]);
        }
        Shopware()->Container()->get('session')->offsetUnset('sArticleCommentInserts');
        Shopware()->Config()->setShop(Shopware()->Shop());
        parent::tearDown();
    }

    public function testOnlyVisibleEntriesRenewPages(): void
    {
        $models = Shopware()->Models();
        $product = $models->find(Article::class, 170);
        $blog = $models->find(Blog::class, 3);
        static::assertInstanceOf(Article::class, $product);
        static::assertInstanceOf(Blog::class, $blog);

        $vote = new Vote();
        $vote->setArticle($product);
        $vote->setDatum(new DateTime());
        $vote->setAnswer('');
        $comment = new Comment();
        $comment->setBlog($blog);
        $comment->setCreationDate(new DateTime());

        foreach (['a170' => $vote, 'c' . $blog->getCategoryId() => $comment] as $cacheId => $entry) {
            $entry->setName(self::NAME);
            $entry->setHeadline('Headline');
            $entry->setComment('Text');
            $entry->setPoints(5);
            $entry->setEmail('');

            $entry->setActive(false);
            $models->persist($entry);
            static::assertSame([], $this->renewedBy($models->flush(...)), 'waits for approval');

            $entry->setActive(true);
            static::assertSame([$cacheId], $this->renewedBy($models->flush(...)), 'approved');

            $entry->setHeadline('Changed');
            static::assertSame([$cacheId], $this->renewedBy($models->flush(...)), 'changed');

            $entry->setActive(false);
            static::assertSame([$cacheId], $this->renewedBy($models->flush(...)), 'withdrawn');

            $entry->setActive(true);
            $models->flush();
            $models->remove($entry);
            static::assertSame([$cacheId], $this->renewedBy($models->flush(...)), 'deleted');
        }
    }

    public function testReviewWithoutApprovalIsShownAtOnce(): void
    {
        $this->Request()->setPost(['sVoteName' => self::NAME, 'sVoteSummary' => 'Headline', 'sVoteComment' => 'Text', 'sVoteStars' => 10, 'sVoteMail' => '']);
        Shopware()->Container()->get('front')->setRequest($this->Request());
        $products = Shopware()->Modules()->Articles();

        foreach ([[true, []], [false, ['a170']]] as [$approval, $expected]) {
            Shopware()->Config()->offsetSet('voteunlock', $approval);
            static::assertSame($expected, $this->renewedBy(static fn () => $products->sSaveComment(170)));
        }
    }

    /**
     * @param callable(): mixed $change
     *
     * @return list<string>
     */
    private function renewedBy(callable $change): array
    {
        $cacheIds = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$cacheIds): void {
            $cacheIds[] = (string) $args->get('cacheId');
        };
        $events = Shopware()->Events();
        $events->addListener('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener);
        try {
            $change();
        } finally {
            $events->removeListener(new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener));
        }

        return $cacheIds;
    }
}
