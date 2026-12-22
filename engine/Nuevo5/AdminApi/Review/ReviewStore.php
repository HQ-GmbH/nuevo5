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

namespace Nuevo5\AdminApi\Review;

use Closure;
use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Shopware\Bundle\ESIndexingBundle\BacklogProcessorInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\Backlog;
use Shopware\Bundle\ESIndexingBundle\Subscriber\ORMBacklogSubscriber;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Vote;
use Shopware\Models\Shop\Shop;
use Throwable;

/**
 * Reads reviews and changes what the shop may change: visibility, answer and shop. What the customer has written, the
 * stars and the mark "verified purchase" are never changed (docs/backend/reviews.md).
 */
final class ReviewStore
{
    public const MAX_ANSWER = 20000;

    /**
     * @param Closure(): BacklogProcessorInterface $backlog
     * @param bool                                 $searchIndex  shopware.es.enabled
     * @param bool                                 $writeBacklog shopware.es.write_backlog
     */
    public function __construct(
        private readonly ModelManager $models,
        private readonly Connection $connection,
        private readonly ContentRefresh $refresh,
        private readonly Closure $backlog,
        private readonly bool $searchIndex,
        private readonly bool $writeBacklog,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT v.*, a.name AS article, a.active AS article_active, s.name AS shop,
                    u.id AS user_id, u.customernumber, u.firstname, u.lastname, o.ordernumber, o.ordertime
             FROM s_articles_vote v
             LEFT JOIN s_articles a ON a.id = v.articleID
             LEFT JOIN s_core_shops s ON s.id = v.shop_id
             LEFT JOIN s_user u ON u.id = v.customer_id
             LEFT JOIN s_order o ON o.id = v.order_id
             WHERE v.id = ?',
            [$id]
        );
        if ($row === false) {
            throw self::unknown();
        }

        return self::summary($row) + [
            'articleActive' => (int) $row['article_active'] === 1,
            'email' => (string) $row['email'],
            'comment' => (string) $row['comment'],
            'answer' => trim((string) $row['answer']) !== '' ? (string) $row['answer'] : null,
            'answerDate' => self::date($row['answer_date']),
            'customer' => $row['user_id'] !== null && $context->isAllowed('customer', 'read') ? [
                'id' => (int) $row['user_id'],
                'number' => (string) $row['customernumber'],
                'name' => trim($row['firstname'] . ' ' . $row['lastname']),
            ] : null,
            'order' => $row['ordernumber'] !== null && $context->isAllowed('order', 'read') ? [
                'id' => (int) $row['order_id'],
                'number' => (string) $row['ordernumber'],
                'date' => self::date($row['ordertime']),
            ] : null,
            'changed' => self::fingerprint((string) $row['answer'], $row['shop_id'] !== null ? (int) $row['shop_id'] : null),
        ];
    }

    /**
     * Fields of list and detail.
     *
     * @param array<string, mixed> $row row of s_articles_vote with article and shop
     *
     * @return array{id: int, date: string|null, active: bool, points: float, headline: string, author: string, articleId: int, article: string|null, shopId: int|null, shop: string|null, verified: bool, answered: bool}
     */
    public static function summary(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'date' => self::date($row['datum']),
            'active' => (int) $row['active'] === 1,
            'points' => (float) $row['points'],
            'headline' => (string) $row['headline'],
            'author' => (string) $row['name'],
            'articleId' => (int) $row['articleID'],
            'article' => $row['article'] !== null ? (string) $row['article'] : null,
            'shopId' => $row['shop_id'] !== null ? (int) $row['shop_id'] : null,
            'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
            'verified' => (int) $row['verified_purchase'] === 1,
            'answered' => trim((string) $row['answer']) !== '',
        ];
    }

    /**
     * Saves answer and shop. The date of the answer follows its text: now for a new or changed one, none without.
     *
     * @param array<string, mixed> $body
     */
    public function update(int $id, array $body): void
    {
        $articleId = $this->connection->transactional(function () use ($id, $body): ?int {
            $vote = $this->lock([$id])[0] ?? throw self::unknown();
            $answer = (string) $vote->getAnswer();
            $shop = $vote->getShop()?->getId();
            $body = ChangeGuard::check(self::fingerprint($answer, $shop), $body);
            $fields = new BodyFields($body, ['answer', 'shopId']);
            $newAnswer = \array_key_exists('answer', $body) ? self::answer($fields, $body['answer'], $answer) : $answer;
            $newShop = \array_key_exists('shopId', $body) ? $fields->id('shopId') : $shop;
            $entity = $newShop !== null ? $this->models->find(Shop::class, $newShop) : null;
            if ($newShop !== null && $entity === null) {
                $fields->error('shopId', 'notFound');
            }
            $fields->assertValid();
            if ($newAnswer === $answer && $newShop === $shop) {
                return null;
            }
            if ($newAnswer !== $answer) {
                $vote->setAnswer($newAnswer);
                $vote->setAnswerDate($newAnswer !== '' ? new DateTime() : null);
            }
            $vote->setShop($entity);

            return $this->finish([$vote], ORMBacklogSubscriber::EVENT_VOTE_UPDATED)[0];
        });
        if ($articleId !== null) {
            $this->refresh->article($articleId);
        }
    }

    /**
     * Shows reviews in the shop or hides them.
     *
     * @param list<int> $ids
     *
     * @return array{changed: list<int>, notFound: list<int>}
     */
    public function approve(array $ids, bool $approved): array
    {
        $changed = [];
        $found = [];
        $articles = $this->connection->transactional(function () use ($ids, $approved, &$changed, &$found): array {
            $votes = [];
            foreach ($this->lock($ids) as $vote) {
                $found[] = $vote->getId();
                if ((bool) $vote->getActive() !== $approved) {
                    $vote->setActive($approved);
                    $changed[] = $vote->getId();
                    $votes[] = $vote;
                }
            }

            return $this->finish($votes, ORMBacklogSubscriber::EVENT_VOTE_UPDATED);
        });
        $this->refresh->articles($articles);

        return ['changed' => $changed, 'notFound' => array_values(array_diff($ids, $found))];
    }

    /**
     * @param list<int> $ids
     *
     * @return array{deleted: list<int>, notFound: list<int>}
     */
    public function delete(array $ids): array
    {
        $deleted = [];
        $articles = $this->connection->transactional(function () use ($ids, &$deleted): array {
            $votes = $this->lock($ids);
            foreach ($votes as $vote) {
                $deleted[] = $vote->getId();
                $this->models->remove($vote);
            }

            return $this->finish($votes, ORMBacklogSubscriber::EVENT_VOTE_DELETED);
        });
        $this->refresh->articles($articles);

        return ['deleted' => $deleted, 'notFound' => array_values(array_diff($ids, $deleted))];
    }

    public static function unknown(): ProblemException
    {
        return ProblemException::notFound('Unknown review.');
    }

    private static function answer(BodyFields $fields, mixed $value, string $stored): string
    {
        if ($value === null) {
            return '';
        }
        // An unchanged answer of the classic module stays as it is
        if ($value === $stored) {
            return $stored;
        }
        $answer = ReviewAnswer::normalize($fields->optionalText('answer', self::MAX_ANSWER)) ?? '';
        if (!TranslationStore::isStorable($answer)) {
            $fields->error('answer', 'characters');
        } elseif (!ReviewAnswer::isAllowed($answer)) {
            $fields->error('answer', 'markup');
        }

        return $answer;
    }

    /**
     * Entities with the values as they are now, locked until the end of the transaction. Unknown ids are left out.
     *
     * @param list<int> $ids
     *
     * @return list<Vote>
     */
    private function lock(array $ids): array
    {
        $votes = [];
        sort($ids);
        foreach ($ids as $id) {
            if ($this->connection->fetchOne('SELECT id FROM s_articles_vote WHERE id = ? FOR UPDATE', [$id]) === false) {
                continue;
            }
            $vote = $this->models->find(Vote::class, $id);
            if ($vote instanceof Vote) {
                $this->models->refresh($vote);
                $votes[] = $vote;
            }
        }

        return $votes;
    }

    /**
     * Writes the changes and marks the articles for the search index. The ORM subscriber stores its entries at the end
     * of the dispatch loop, which the Admin API does not run.
     *
     * @param list<Vote>                          $votes
     * @param ORMBacklogSubscriber::EVENT_VOTE_* $event
     *
     * @return list<int> ids of the articles
     */
    private function finish(array $votes, string $event): array
    {
        $articles = array_values(array_unique(array_map(static fn (Vote $vote): int => (int) $vote->getArticle()->getId(), $votes)));
        try {
            $this->models->flush();
        } catch (Throwable $exception) {
            $this->models->clear();
            throw $exception;
        }
        if ($articles !== [] && $this->searchIndex && $this->writeBacklog) {
            ($this->backlog)()->add(array_map(static fn (int $id): Backlog => new Backlog($event, ['articleId' => $id]), $articles));
        }

        return $articles;
    }

    private static function fingerprint(string $answer, ?int $shopId): string
    {
        return ChangeGuard::fingerprint(['answer' => $answer, 'shopId' => $shopId]);
    }

    private static function date(mixed $value): ?string
    {
        // Old reviews may have the date 0000-00-00
        $date = \is_string($value) && !str_starts_with($value, '0000') ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value) : false;

        return $date !== false ? $date->format(\DATE_ATOM) : null;
    }
}
