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
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Webhook\WebhookClient;
use Nuevo5\AdminApi\Webhook\WebhookOutbox;
use Nuevo5\AdminApi\Webhook\WebhookRuns;
use Nuevo5\AdminApi\Webhook\Webhooks;
use Nuevo5\AdminApi\Webhook\WebhookSender;
use Nuevo5\AdminApi\Webhook\WebhookTarget;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Nuevo5\Components\Http\PublicAddress;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Process\Process;
use WebhookSignature;

/**
 * The whole way from an entry in the database over the background worker to a receiver on this computer, which checks the
 * signature with the file for receivers.
 */
class WebhookWorkerTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Process $server;

    private int $port;

    private string $requests;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../../plugin-sdk/webhook/WebhookSignature.php';
        $this->requests = (string) tempnam(sys_get_temp_dir(), 'n5_webhook_');
        $this->port = random_int(20000, 32000);
        $this->server = new Process([\PHP_BINARY, '-S', '127.0.0.1:' . $this->port, __DIR__ . '/../../Unit/AdminApi/_files/webhook-receiver.php'], null, ['N5_REQUESTS' => $this->requests]);
        $this->server->start();
        for ($wait = 0; $wait < 50 && $this->server->isRunning(); ++$wait) {
            usleep(100000);
            $socket = @fsockopen('127.0.0.1', $this->port, $code, $message, 1.0);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
        }
        static::markTestSkipped('No local server.');
    }

    protected function tearDown(): void
    {
        $this->server->stop(1);
        unlink($this->requests);
        WebhookWorld::forget($this->getContainer());
        parent::tearDown();
    }

    public function testFromTheEntryToTheReceiver(): void
    {
        $container = $this->getContainer();
        $connection = $container->get(Connection::class);
        $connection->executeStatement('DELETE FROM s_nuevo5_webhook');
        $world = new WebhookWorld($container, $connection);
        $target = new WebhookTarget(new PublicAddress(), ['127.0.0.1:' . $this->port]);
        $webhooks = new Webhooks($connection, $target, $world->deliveries, $container->get(WebhookOutbox::class), $container->get(SettingSecrets::class));
        $sender = new WebhookSender($webhooks, $world->deliveries, new WebhookClient($target), new NullLogger());
        $worker = new BackgroundRuns($connection, $container->get('models'), [new WebhookRuns($connection, $world->settings(), $webhooks, $sender)], new NullLogger());

        $world->switchOn();
        $good = $world->addWebhook(values: ['url' => $this->url('/ok')]);
        $broken = $world->addWebhook(values: ['url' => $this->url('/status/503')]);
        $gone = $world->addWebhook(values: ['url' => $this->url('/status/410')]);
        // Not allowed in config.php: must not be asked
        $internal = $world->addWebhook(values: ['url' => 'https://127.0.0.1:' . ($this->port + 1) . '/ok']);
        foreach ([$good, $broken, $gone, $internal] as $webhook) {
            $world->addChanges($webhook, range(1, 250));
        }

        $result = $worker->work(20.0, BackgroundRuns::VIA_CRON);
        static::assertSame([false, 4, null], [$result['busy'], $result['runs'], $result['stopped']]);
        static::assertSame(['done' => 250], $world->statuses($good));
        static::assertSame(['open' => 250], $world->statuses($broken));
        static::assertNotNull($world->webhook($broken)['paused_until']);
        static::assertSame(['failed' => 250], $world->statuses($gone));
        static::assertSame([0, Webhooks::GONE], [(int) $world->webhook($gone)['active'], $world->webhook($gone)['disabled_reason']]);
        static::assertSame('host', $connection->fetchOne('SELECT error FROM s_nuevo5_webhook_delivery WHERE webhook_id = ? AND error IS NOT NULL LIMIT 1', [$internal]));

        $secret = (string) $world->webhook($good)['secret'];
        $received = [];
        $paths = [];
        foreach (file($this->requests, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            /** @var array{path: string, headers: array<string, string>, body: string} $request */
            $request = json_decode($line, true, 16, \JSON_THROW_ON_ERROR);
            $paths[] = $request['path'];
            $headers = $request['headers'];
            static::assertTrue(WebhookSignature::verify($request['body'], $headers['webhook-id'], $headers['webhook-timestamp'], $headers['webhook-signature'], $secret));
            if ($request['path'] === '/ok') {
                /** @var array{id: string, data: array{ids: list<int>}} $body */
                $body = json_decode($request['body'], true, 16, \JSON_THROW_ON_ERROR);
                static::assertSame($headers['webhook-id'], $body['id']);
                array_push($received, ...$body['data']['ids']);
            }
        }
        static::assertSame(['/ok' => 3, '/status/410' => 1, '/status/503' => 1], $this->sorted(array_count_values($paths)));
        sort($received);
        static::assertSame(range(1, 250), $received, 'every record once');

        // Everybody waits or is off
        static::assertSame(0, $worker->work(5.0, BackgroundRuns::VIA_CRON)['runs']);
    }

    /**
     * @param array<string, int> $counts
     *
     * @return array<string, int>
     */
    private function sorted(array $counts): array
    {
        ksort($counts);

        return $counts;
    }

    private function url(string $path): string
    {
        return 'http://127.0.0.1:' . $this->port . $path;
    }
}
