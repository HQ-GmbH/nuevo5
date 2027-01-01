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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Webhook\WebhookDeliveries;
use Nuevo5\AdminApi\Webhook\WebhookResult;
use Nuevo5\AdminApi\Webhook\WebhookRuns;
use Nuevo5\AdminApi\Webhook\Webhooks;
use Nuevo5\AdminApi\Webhook\WebhookSchedule;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Sending with a clock that is set by hand: merging, repetition, pause, switching off, cleaning up. No request leaves
 * the test ({@see WebhookWorld}).
 */
class WebhookSendingTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private WebhookWorld $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook');
        $this->world = new WebhookWorld($this->getContainer(), $this->connection);
    }

    protected function tearDown(): void
    {
        WebhookWorld::forget($this->getContainer());
        parent::tearDown();
    }

    public function testManySingleChangesBecomeFewMessages(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, range(1, 10000));

        static::assertSame(100, $this->world->sendAll($webhook));
        $ids = array_merge(...array_map(static fn (array $message): array => $message['body']['data']['ids'], $this->world->received));
        sort($ids);
        static::assertSame(range(1, 10000), $ids, 'every record once');
        static::assertSame([100], array_values(array_unique(array_map(static fn (array $message): int => \count($message['body']['data']['ids']), $this->world->received))));
        static::assertSame(['done' => 10000], $this->world->statuses($webhook));
    }

    public function testOnlyWhatBelongsTogetherIsMerged(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, [1, 2]);
        $this->world->addChanges($webhook, [3], ['fields' => ['price']]);
        $this->world->addChanges($webhook, [4], ['fields' => []]);
        $this->world->addChanges($webhook, [5], [], ['kind' => 'token', 'tokenId' => 7]);
        $this->world->addChanges($webhook, [6], [], ['kind' => 'token', 'tokenId' => 8]);
        $this->world->addChanges($webhook, [7, 8], ['status' => ['orderFrom' => 0, 'orderTo' => 1]], type: 'order.updated');
        $this->world->sendAll($webhook);

        $sent = array_map(static fn (array $message): array => [$message['body']['type'], $message['body']['data']['ids'], $message['body']['data']['fields']], $this->world->received);
        static::assertSame([
            ['article.updated', [1, 2, 3], ['name', 'price']],
            ['article.updated', [4], []],
            ['article.updated', [5], ['name']],
            ['article.updated', [6], ['name']],
            ['order.updated', [7], ['name']],
            ['order.updated', [8], ['name']],
        ], $sent);
        foreach ($this->world->received as $message) {
            static::assertSame($message['id'], $message['body']['id']);
        }
    }

    public function testRepetitionsAreTheSameMessage(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, [3, 1, 2]);
        $this->world->answer = static fn (): WebhookResult => WebhookResult::ofStatus(404, 5);
        $attempts = [];
        for ($minute = 0; $minute < 60 * 24 * 3; ++$minute) {
            if ($this->world->sender->sendNext($webhook)) {
                $attempts[] = $minute;
            }
            $this->world->now = $this->world->now->modify('+1 minute');
        }

        // 1, 5, 30 minutes, 2, 6, 12, 24 hours, each up to 10 % later (and up to a minute, the step of this test)
        static::assertCount(WebhookSchedule::MAX_ATTEMPTS, $attempts);
        foreach (WebhookSchedule::RETRIES as $index => $seconds) {
            $waited = $attempts[$index + 1] - $attempts[$index];
            static::assertGreaterThanOrEqual($seconds / 60, $waited);
            static::assertLessThanOrEqual($seconds / 60 * 1.1 + 1, $waited);
        }
        static::assertCount(1, array_unique(array_column($this->world->received, 'text')), 'same id, same content');
        static::assertSame(['failed' => 3], $this->world->statuses($webhook));
        static::assertSame(1, (int) $this->world->webhook($webhook)['active'], 'less than five days and ten failures');

        // By hand, all entries of the message
        $entry = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_nuevo5_webhook_delivery WHERE webhook_id = ?', [$webhook]);
        $this->world->answer = static fn (): WebhookResult => WebhookResult::ofStatus(200, 5);
        static::assertSame(3, $this->world->deliveries->resend([$entry], $this->world->now));
        static::assertSame(1, $this->world->sendAll($webhook));
        static::assertCount(1, array_unique(array_column($this->world->received, 'text')));
        static::assertSame(['done' => 3], $this->world->statuses($webhook));
        static::assertSame([0, null], [(int) $this->world->webhook($webhook)['failures'], $this->world->webhook($webhook)['failing_since']]);
    }

    public function testAReceiverThatIsAwayPausesTheWholeWebhook(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, range(1, 1000));
        $this->world->answer = static fn (): WebhookResult => new WebhookResult(null, 10000, 'timeout');

        static::assertSame(1, $this->world->sendAll($webhook), 'the other messages wait as well');
        static::assertSame($this->world->now->modify('+60 seconds')->format('Y-m-d H:i:s'), $this->world->webhook($webhook)['paused_until']);
        for ($attempt = 0; $attempt < 6; ++$attempt) {
            $this->world->now = $this->world->now->modify('+1 hour');
            static::assertSame(1, $this->world->sendAll($webhook));
        }
        static::assertSame($this->world->now->modify('+1 hour')->format('Y-m-d H:i:s'), $this->world->webhook($webhook)['paused_until'], 'never longer than an hour');

        $this->world->now = $this->world->now->modify('+2 days');
        $this->world->answer = static fn (): WebhookResult => WebhookResult::ofStatus(204, 5);
        $this->world->sendAll($webhook);
        static::assertSame(['done' => 1000], $this->world->statuses($webhook));
        static::assertNull($this->world->webhook($webhook)['paused_until']);
    }

    public function testSwitchedOffAfterFiveDaysOfFailures(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->answer = static fn (): WebhookResult => WebhookResult::ofStatus(500, 5);
        for ($day = 0; $day < 5; ++$day) {
            for ($hour = 0; $hour < 3; ++$hour) {
                $this->world->addChanges($webhook, [100 * $day + $hour]);
                $this->world->sender->sendNext($webhook);
                $this->world->now = $this->world->now->modify('+8 hours');
            }
        }
        static::assertSame(1, (int) $this->world->webhook($webhook)['active']);
        $this->world->addChanges($webhook, [999]);
        $this->world->sender->sendNext($webhook);

        $row = $this->world->webhook($webhook);
        static::assertSame([0, Webhooks::FAILING], [(int) $row['active'], $row['disabled_reason']]);
        static::assertSame(['failed'], array_keys($this->world->statuses($webhook)), 'nothing waits any more');
        static::assertFalse($this->world->sender->sendNext($webhook));
        static::assertSame([['id' => $webhook, 'name' => 'ERP', 'reason' => Webhooks::FAILING]], array_map(static fn (array $disabled): array => \array_slice($disabled, 0, 3), $this->world->webhooks->disabled()));
        static::assertCount(1, $this->world->log);
        static::assertStringNotContainsString('whsec_', $this->world->log[0]);
        static::assertStringNotContainsString('192.0.2.1', $this->world->log[0]);
        $entry = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_nuevo5_webhook_delivery WHERE webhook_id = ?', [$webhook]);
        static::assertSame(0, $this->world->deliveries->resend([$entry], $this->world->now), 'only to webhooks in use');
    }

    public function testAReceiverThatWantsNoMoreMessages(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, range(1, 300));
        $this->world->answer = static fn (): WebhookResult => WebhookResult::ofStatus(410, 5);

        static::assertSame(1, $this->world->sendAll($webhook));
        static::assertSame([0, Webhooks::GONE], [(int) $this->world->webhook($webhook)['active'], $this->world->webhook($webhook)['disabled_reason']]);
        static::assertSame(['failed' => 300], $this->world->statuses($webhook));
    }

    public function testAMessageOfAnInterruptedProcessIsSentAgain(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, [1]);
        $first = $this->world->deliveries->next($webhook, $this->world->now);
        static::assertNotNull($first);
        // A change saved meanwhile is another message
        $this->world->addChanges($webhook, [2]);
        static::assertSame(1, $this->world->sendAll($webhook));
        $this->world->now = $this->world->now->modify('+2 minutes');
        static::assertSame(1, $this->world->sendAll($webhook));
        static::assertSame($first['body'], $this->world->received[1]['text']);
    }

    /**
     * The first process hangs longer than the time until the next attempt.
     */
    public function testALateResultDoesNotReplaceTheNextAttempt(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, [1, 2]);
        $first = $this->world->deliveries->next($webhook, $this->world->now);
        $this->world->now = $this->world->now->modify('+2 minutes');
        $second = $this->world->deliveries->next($webhook, $this->world->now);
        static::assertNotNull($first);
        static::assertNotNull($second);
        static::assertSame([$first['id'], 1, 2], [$second['id'], $first['attempts'], $second['attempts']]);

        $failed = new WebhookResult(null, 10000, 'timeout');
        $this->world->deliveries->finish($first, $failed, $this->world->now);
        static::assertNull($this->connection->fetchOne('SELECT MAX(error) FROM s_nuevo5_webhook_delivery WHERE webhook_id = ?', [$webhook]));
        $this->world->deliveries->finish($second, WebhookResult::ofStatus(200, 5), $this->world->now);
        $this->world->deliveries->finish($first, $failed, $this->world->now);
        $this->world->deliveries->finish($second, $failed, $this->world->now);
        static::assertSame(['done' => 2], $this->world->statuses($webhook));
    }

    public function testAMessageAnotherProcessHasTakenIsNotSent(): void
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['id' => 7, 'message_id' => 'msg_1', 'attempts' => 1, 'type' => 'article.updated', 'payload' => '{"time":"2027-01-01T10:00:00+01:00","data":{"entity":"article","ids":[1],"fields":[]},"origin":{"kind":"console"}}']);
        $connection->method('fetchAllAssociative')->willReturn([['id' => 7, 'payload' => '{"time":"2027-01-01T10:00:00+01:00","data":{"entity":"article","ids":[1],"fields":[]},"origin":{"kind":"console"}}']]);
        $connection->method('executeStatement')->willReturnOnConsecutiveCalls(1, 0);
        $deliveries = new WebhookDeliveries($connection);

        static::assertNotNull($deliveries->next(1, $this->world->now));
        static::assertNull($deliveries->next(1, $this->world->now));
    }

    public function testTheLastAttemptWasInterrupted(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, [1]);
        for ($attempt = 0; $attempt < WebhookSchedule::MAX_ATTEMPTS; ++$attempt) {
            static::assertNotNull($this->world->deliveries->next($webhook, $this->world->now));
            $this->world->now = $this->world->now->modify('+2 days');
        }

        static::assertNull($this->world->deliveries->next($webhook, $this->world->now));
        static::assertSame(['failed' => 1], $this->world->statuses($webhook));
        static::assertSame('interrupted', $this->connection->fetchOne('SELECT error FROM s_nuevo5_webhook_delivery WHERE webhook_id = ?', [$webhook]));
    }

    public function testBothSecretsForADay(): void
    {
        $webhook = $this->world->addWebhook();
        $old = $this->world->webhook($webhook)['secret'];
        $new = $this->world->webhooks->renewSecret($webhook)['secret'];
        $this->world->addChanges($webhook, [1]);
        $this->world->sendAll($webhook);
        $this->world->now = $this->world->now->modify('+25 hours');
        $this->world->addChanges($webhook, [2]);
        $this->world->sendAll($webhook);

        static::assertSame([[$new, $old], [$new]], array_column($this->world->received, 'secrets'));
    }

    public function testStepsOfTheBackgroundWorker(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, range(1, 2500));
        static::assertSame([[], 0], [$this->world->runs->pendingRuns(5), $this->world->runs->pendingCount()], 'off by default');
        $this->world->switchOn();
        static::assertSame([['id' => $webhook, 'status' => 'active']], $this->world->runs->pendingRuns(5));

        static::assertSame(10, $this->world->runs->workStep($webhook, 'active'));
        // A slow receiver: no further message after five seconds
        $this->world->answer = static function (): WebhookResult {
            usleep(2600000);

            return WebhookResult::ofStatus(204, 2600);
        };
        static::assertSame(2, $this->world->runs->workStep($webhook, 'active'));

        // Failed attempts count, otherwise the worker would take the run out
        $this->world->answer = static fn (): WebhookResult => new WebhookResult(null, 5, 'connection');
        static::assertSame(1, $this->world->runs->workStep($webhook, 'active'));
        static::assertSame([], $this->world->runs->pendingRuns(5), 'pauses');
        $this->assertBusy($webhook);

        $this->world->now = $this->world->now->modify('+2 minutes');
        static::assertSame(1, $this->world->runs->pendingCount());
        $this->world->runs->stopRun($webhook, 'error');
        static::assertSame([0, 1], [$this->world->runs->pendingCount(), (int) $this->world->webhook($webhook)['active']]);
        static::assertSame([], (new WebhookRuns($this->connection, $this->world->settings(['enabled' => false]), $this->world->webhooks, $this->world->sender))->pendingRuns(5), 'forbidden in config.php');
    }

    public function testTwoWorkersDoNotSendTheSameWebhook(): void
    {
        $webhook = $this->world->addWebhook();
        $this->world->addChanges($webhook, [1]);
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = Db::createPDO($config);
        $name = \sprintf(ShopLock::NAME, "'" . WebhookRuns::LOCK . $webhook . "'");
        $locked = $other->query('SELECT GET_LOCK(' . $name . ', 0)');
        static::assertNotFalse($locked);
        static::assertSame(1, (int) $locked->fetchColumn());

        $this->assertBusy($webhook);
        static::assertSame([], $this->world->received);
        $locked->closeCursor();
        $other->exec('DO RELEASE_LOCK(' . $name . ')');
        static::assertSame(1, $this->world->runs->workStep($webhook, 'active'));
    }

    public function testOldEntriesAreDeleted(): void
    {
        $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook_event');
        $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook_delivery');
        $today = $this->world->now;
        $webhook = $this->world->addWebhook();
        foreach ([31 => 'failed', 29 => 'failed', 15 => 'done', 13 => 'done'] as $days => $status) {
            $this->world->now = $today->modify('-' . $days . ' days');
            $this->world->addChanges($webhook, [$days]);
            $this->connection->executeStatement("UPDATE s_nuevo5_webhook_delivery SET status = ? WHERE status = 'open'", [$status]);
        }
        $this->world->addChanges($webhook + 1, [1]);
        $this->world->now = $today;
        $this->world->addChanges($webhook, [0]);

        static::assertSame(3, $this->world->deliveries->cleanUp($today));
        static::assertSame(['done' => 1, 'failed' => 1, 'open' => 1], $this->world->statuses($webhook));
        static::assertSame(3, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_webhook_event'), 'changes without an entry are gone');
    }

    private function assertBusy(int $webhook): void
    {
        try {
            $this->world->runs->workStep($webhook, 'active');
            static::fail('The step must be refused.');
        } catch (ProblemException $exception) {
            static::assertSame([409, 'busy'], [$exception->getStatus(), $exception->toArray()['code'] ?? null]);
        }
    }
}
