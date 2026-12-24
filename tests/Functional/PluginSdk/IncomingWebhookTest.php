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

namespace Shopware\Tests\Functional\PluginSdk;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\PluginSdk\Internal\IncomingWebhookGuard;
use Nuevo5\PluginSdk\Internal\WebhookSignature;
use Nuevo5\PluginSdk\Webhook\IncomingSecrets;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Tests\Functional\PluginSdk\Fixtures\IncomingController;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Messages of another service to a route with the attribute IncomingWebhook, as a plugin has it.
 */
class IncomingWebhookTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private IncomingController $controller;

    private AdminApiHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $this->connection = $container->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook_received');
        $this->controller = new IncomingController();
        $this->handler = new AdminApiHandler([$this->controller], $container, $container->get(AdminPaths::class), $container->get(BackendSessionManager::class), new NullLogger());
    }

    public function testASignedMessageArrivesOnce(): void
    {
        $this->assertStatus(202, $this->message('msg_1', '{"a":1}'));
        $again = $this->message('msg_1', '{"a":1}');
        $this->assertStatus(200, $again);
        static::assertSame(['duplicate' => true], json_decode((string) $again->getContent(), true));
        $this->assertStatus(202, $this->message('msg_2', '{"a":2}'));

        static::assertSame(['{"a":1}', '{"a":2}'], $this->controller->received);
    }

    public function testWrongMessagesNeverReachThePlugin(): void
    {
        $secret = $this->getContainer()->get(IncomingSecrets::class)->get('n5-incoming');
        $now = time();
        $signature = WebhookSignature::sign('msg_1', $now, '{}', [$secret]);
        foreach ([
            'no headers' => ['{}', []],
            'other body' => ['{"a":1}', ['msg_1', $now, $signature]],
            'other id' => ['{}', ['msg_2', $now, $signature]],
            'other time' => ['{}', ['msg_1', $now + 1, $signature]],
            'other secret' => ['{}', ['msg_1', $now, WebhookSignature::sign('msg_1', $now, '{}', [WebhookSignature::newSecret()])]],
            'too old' => ['{}', ['msg_1', $now - 400, WebhookSignature::sign('msg_1', $now - 400, '{}', [$secret])]],
            'from the future' => ['{}', ['msg_1', $now + 400, WebhookSignature::sign('msg_1', $now + 400, '{}', [$secret])]],
        ] as $case => [$body, $headers]) {
            $response = $this->send('hook', $body, $headers);
            static::assertSame(401, $response->getStatusCode(), $case);
            static::assertStringNotContainsString('signature', strtolower((string) $response->getContent()), 'no reason');
        }
        $this->assertStatus(413, $this->message('msg_1', str_repeat('x', 1001)));
        static::assertSame([], $this->controller->received);
        static::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_nuevo5_webhook_received WHERE state <> 'rejected'"));
    }

    public function testANewSecretReplacesTheOldOne(): void
    {
        $secrets = $this->getContainer()->get(IncomingSecrets::class);
        $old = $secrets->get('n5-incoming');
        $new = $secrets->renew('n5-incoming');
        static::assertSame([$new, true], [$secrets->get('n5-incoming'), $old !== $new]);
        $now = time();
        $this->assertStatus(401, $this->send('hook', '{}', ['msg_1', $now, WebhookSignature::sign('msg_1', $now, '{}', [$old])]));
        $this->assertStatus(202, $this->message('msg_1', '{}'));
    }

    public function testAMessageThePluginCouldNotProcessMayComeAgain(): void
    {
        foreach ([503, 0] as $answer) {
            $this->controller->answer = $answer;
            static::assertGreaterThanOrEqual(500, $this->message('msg_1', '{}')->getStatusCode());
        }
        $this->controller->answer = 202;
        $this->assertStatus(202, $this->message('msg_1', '{}'));
        static::assertCount(3, $this->controller->received);
    }

    public function testTheSameMessageAtTheSameTime(): void
    {
        $this->message('msg_1', '{}');
        $this->connection->executeStatement("UPDATE s_nuevo5_webhook_received SET state = 'open'");
        $busy = $this->message('msg_1', '{}');
        $this->assertStatus(409, $busy);
        static::assertSame('60', $busy->headers->get('Retry-After'));

        // PHP ended while the first one was processed
        $this->connection->executeStatement('UPDATE s_nuevo5_webhook_received SET received_at = ?', [date('Y-m-d H:i:s', time() - 301)]);
        $this->assertStatus(202, $this->message('msg_1', '{}'));
        $this->assertStatus(200, $this->message('msg_1', '{}'));
        static::assertCount(2, $this->controller->received);
    }

    public function testManyWrongSignaturesSlowDownTheirSender(): void
    {
        $statuses = [];
        for ($attempt = 0; $attempt < 45; ++$attempt) {
            $statuses[] = $this->send('hook', '{}', ['msg_1', time(), 'v1,x'])->getStatusCode();
        }
        // Up to two minutes begin during the test
        static::assertSame(array_fill(0, 20, 401), \array_slice($statuses, 0, 20));
        static::assertContains(429, $statuses);
        static::assertStringNotContainsString('203.0.113.9', (string) json_encode($this->connection->fetchAllAssociative('SELECT * FROM s_nuevo5_webhook_received')));
        $this->assertStatus(202, $this->message('msg_1', '{}', '203.0.113.10'));
    }

    /**
     * Neither may one sender stop all others, nor get around the brake with other addresses of the same connection.
     */
    public function testTheBrakeDistinguishesSenders(): void
    {
        do {
            // The brake counts by minute
            $minute = intdiv(time(), 60);
            $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook_received');
            foreach (['::ffff:203.0.113.9', '203.0.113.9', '::ffff:203.0.113.10', '2001:db8:1:2::1', '2001:db8:1:2:3:4:5:6', '2001:db8:1:3::1'] as $address) {
                $this->assertStatus(401, $this->send('hook', '{}', ['msg_1', time(), 'v1,x'], $address));
            }
        } while ($minute !== intdiv(time(), 60));
        $hits = array_map(intval(...), $this->connection->fetchFirstColumn("SELECT hits FROM s_nuevo5_webhook_received WHERE state = 'rejected'"));
        sort($hits);
        static::assertSame([1, 1, 2, 2], $hits);
    }

    public function testASignatureOfAnotherKind(): void
    {
        $container = $this->getContainer();
        $container->set(IncomingController::class, $this->controller);
        $this->assertStatus(202, $this->send('own', 'right', []));
        $this->assertStatus(200, $this->send('own', 'right', []));
        $this->assertStatus(401, $this->send('own', 'wrong', []));
        $this->assertStatus(401, $this->send('own', 'old', []));
        static::assertSame(['right'], $this->controller->received);
    }

    public function testOldEntriesAreDeleted(): void
    {
        $this->message('msg_1', '{}');
        $this->send('hook', '{}', []);
        $guard = $this->getContainer()->get(IncomingWebhookGuard::class);
        static::assertSame(0, $guard->cleanUp(new DateTimeImmutable('+50 minutes')));
        static::assertSame(1, $guard->cleanUp(new DateTimeImmutable('+70 minutes')), 'the address');
        static::assertSame(1, $guard->cleanUp(new DateTimeImmutable('+25 hours')));
    }

    private function message(string $id, string $body, string $address = '203.0.113.9'): Response
    {
        $now = time();

        return $this->send('hook', $body, [$id, $now, WebhookSignature::sign($id, $now, $body, [$this->getContainer()->get(IncomingSecrets::class)->get('n5-incoming')])], $address);
    }

    /**
     * @param array{0?: string, 1?: int, 2?: string} $headers id, time, signature
     */
    private function send(string $path, string $body, array $headers, string $address = '203.0.113.9'): Response
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $address, 'HTTP_AUTHORIZATION' => 'Bearer of-the-other-service'];
        if ($headers !== []) {
            $server += ['HTTP_WEBHOOK_ID' => $headers[0] ?? '', 'HTTP_WEBHOOK_TIMESTAMP' => (string) ($headers[1] ?? ''), 'HTTP_WEBHOOK_SIGNATURE' => $headers[2] ?? ''];
        }

        return $this->handler->handle(Request::create('/admin-api/v1/plugins/n5-incoming/' . $path, 'POST', [], [], [], $server, $body));
    }

    private function assertStatus(int $status, Response $response): void
    {
        static::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
    }
}
