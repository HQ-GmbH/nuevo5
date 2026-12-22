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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Reviews in the Admin API (docs/backend/reviews.md).
 */
class ReviewApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get('models')->clear();
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('reviews');
    }

    public function testListAndDetail(): void
    {
        $order = $this->connection->fetchAssociative("SELECT id, userID, ordernumber FROM s_order WHERE userID > 0 AND ordernumber <> '0' AND ordernumber <> '' LIMIT 1");
        static::assertIsArray($order);
        $id = $this->insertReview(['customer_id' => $order['userID'], 'order_id' => $order['id'], 'verified_purchase' => 1]);
        $this->insertReview(['headline' => 'N5 Zweite', 'active' => 1, 'answer' => 'Danke']);

        $this->signIn();
        $filter = '/v1/reviews?q=N5&filter[active]=false&filter[verified]=true&filter[answered]=false';
        $answer = $this->requestJson(200, 'GET', $filter);
        static::assertSame([$id], array_column($answer['data'], 'id'));
        static::assertArrayNotHasKey('email', $answer['data'][0]);
        static::assertSame([$id], array_column($this->requestJson(200, 'GET', '/v1/reviews?filter[email]=n5@example.org&filter[headline]=N5%20Erste')['data'], 'id'));

        $review = $this->requestJson(200, 'GET', '/v1/reviews/' . $id);
        static::assertSame([4.5, true, 'n5@example.org', null, null], [$review['points'], $review['verified'], $review['email'], $review['answer'], $review['answerDate']]);
        static::assertSame([(int) $order['userID'], $order['ordernumber']], [$review['customer']['id'], $review['order']['number']]);
        $this->requestJson(404, 'GET', '/v1/reviews/2000000000');

        $this->signInWithPrivileges(['vote' => ['read']]);
        $review = $this->requestJson(200, 'GET', '/v1/reviews/' . $id);
        static::assertSame([true, null, null], [$review['verified'], $review['customer'], $review['order']]);
    }

    public function testAnswersButNeverChangesTheReview(): void
    {
        $id = $this->insertReview();
        $before = $this->row($id);
        $this->signInWithPrivileges(['vote' => ['read', 'comment']]);
        $review = $this->requestJson(200, 'GET', '/v1/reviews/' . $id);

        foreach (['comment' => 'x', 'points' => 1, 'verified' => true, 'active' => true, 'author' => 'x', 'answerDate' => '2020-01-01'] as $field => $value) {
            $problem = $this->requestJson(422, 'PUT', '/v1/reviews/' . $id, [$field => $value, 'changed' => $review['changed']]);
            static::assertSame([['field' => $field, 'code' => 'unknown']], $problem['errors']);
        }
        foreach (['<p onclick="x()">Danke</p>' => 'markup', '<p>Danke 😀</p>' => 'characters'] as $answer => $code) {
            static::assertSame([['field' => 'answer', 'code' => $code]], $this->requestJson(422, 'PUT', '/v1/reviews/' . $id, ['answer' => $answer, 'changed' => $review['changed']])['errors']);
        }
        static::assertSame([['field' => 'shopId', 'code' => 'notFound']], $this->requestJson(422, 'PUT', '/v1/reviews/' . $id, ['shopId' => 2000000000, 'changed' => $review['changed']])['errors']);

        $answered = $this->requestJson(200, 'PUT', '/v1/reviews/' . $id, ['answer' => '<p>Vielen <strong>Dank</strong>, Ömer</p>', 'shopId' => 1, 'changed' => $review['changed']]);
        static::assertSame(['<p>Vielen <strong>Dank</strong>, Ömer</p>', 1, true], [$answered['answer'], $answered['shopId'], $answered['answered']]);
        static::assertSame(date('Y-m-d'), substr((string) $answered['answerDate'], 0, 10));
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/reviews/' . $id, ['answer' => 'x', 'changed' => $review['changed']])['code']);

        // Without text there is no answer and no date
        $removed = $this->requestJson(200, 'PUT', '/v1/reviews/' . $id, ['answer' => '<p></p>', 'shopId' => null, 'changed' => $answered['changed']]);
        static::assertSame([null, null, null], [$removed['answer'], $removed['answerDate'], $removed['shopId']]);
        static::assertSame($before, $this->row($id));
        $this->requestJson(403, 'POST', '/v1/reviews/approve', ['ids' => [$id], 'approved' => true]);
        $this->requestJson(403, 'DELETE', '/v1/reviews/' . $id);
    }

    public function testMarkupOfAnUntouchedAnswerStays(): void
    {
        $id = $this->insertReview(['answer' => '<div class="alt">Danke</div>', 'answer_date' => '2020-05-01 10:00:00']);
        $this->signIn();
        $review = $this->requestJson(200, 'GET', '/v1/reviews/' . $id);
        $saved = $this->requestJson(200, 'PUT', '/v1/reviews/' . $id, ['answer' => $review['answer'], 'shopId' => 1, 'changed' => $review['changed']]);
        static::assertSame(['<div class="alt">Danke</div>', $review['answerDate'], 1], [$saved['answer'], $saved['answerDate'], $saved['shopId']]);
    }

    public function testApprovesHidesAndDeletes(): void
    {
        $first = $this->insertReview();
        $second = $this->insertReview(['active' => 1]);
        $this->signIn();
        static::assertSame(['changed' => [$first], 'notFound' => [2000000000]], $this->requestJson(200, 'POST', '/v1/reviews/approve', ['ids' => [$first, $second, 2000000000], 'approved' => true]));
        static::assertTrue($this->requestJson(200, 'GET', '/v1/reviews/' . $first)['active']);
        static::assertSame([$first, $second], $this->requestJson(200, 'POST', '/v1/reviews/approve', ['ids' => [$first, $second], 'approved' => false])['changed']);
        $this->requestJson(400, 'POST', '/v1/reviews/approve', ['ids' => [$first]]);

        $this->requestJson(204, 'DELETE', '/v1/reviews/' . $first);
        $this->requestJson(404, 'DELETE', '/v1/reviews/' . $first);
        static::assertSame(['deleted' => [$second], 'notFound' => [$first]], $this->requestJson(200, 'POST', '/v1/reviews/delete', ['ids' => [$first, $second]]));
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_articles_vote WHERE id IN (?, ?)', [$first, $second]));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insertReview(array $values = []): int
    {
        $row = $values + [
            'articleID' => (int) $this->connection->fetchOne('SELECT id FROM s_articles ORDER BY id LIMIT 1'),
            'name' => 'N5 Test',
            'headline' => 'N5 Erste',
            'comment' => 'Gutes Produkt',
            'points' => 4.5,
            'datum' => '2026-05-01 10:00:00',
            'active' => 0,
            'email' => 'n5@example.org',
            'answer' => '',
        ];
        $builder = $this->connection->createQueryBuilder()->insert('s_articles_vote');
        foreach ($row as $column => $value) {
            $builder->setValue($column, $builder->createNamedParameter($value));
        }
        $builder->executeStatement();

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_articles_vote WHERE id = ?', [$id]);
        static::assertIsArray($row);

        return $row;
    }
}
