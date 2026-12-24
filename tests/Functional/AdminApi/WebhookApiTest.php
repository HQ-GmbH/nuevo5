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
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use Nuevo5\AdminApi\Webhook\Webhooks;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\PluginSdk\ChangeListenerTrait;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Receivers of webhooks, their log and what a saved change leaves for them. The addresses are numbers and nothing is sent
 * to them.
 */
class WebhookApiTest extends TestCase
{
    use AdminApiBehaviour;
    use ChangeListenerTrait;

    private const WEBHOOK = ['name' => 'ERP', 'url' => 'https://93.184.216.34/hook?key=n5-hidden', 'events' => ['manufacturer.updated', 'order.created'], 'ignoreTokenId' => null, 'active' => true];

    private Connection $connection;

    private WebhookWorld $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook');
        $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook_delivery');
        $this->world = new WebhookWorld($this->getContainer(), $this->connection);
    }

    protected function tearDown(): void
    {
        WebhookWorld::forget($this->getContainer());
        parent::tearDown();
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('webhooks');
    }

    public function testOffUntilSomebodySwitchesItOn(): void
    {
        $this->signIn();
        $settings = $this->requestJson(200, 'GET', '/v1/webhooks/settings');
        static::assertSame([false, true], [$settings['enabled'], $settings['allowed']]);
        $on = ['enabled' => true, 'changed' => $settings['changed']];
        static::assertSame('password_required', $this->requestJson(403, 'PUT', '/v1/webhooks/settings', $on)['code']);

        $this->confirmPassword();
        $settings = $this->requestJson(200, 'PUT', '/v1/webhooks/settings', $on);
        static::assertTrue($settings['enabled']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/webhooks/settings', ['enabled' => false, 'changed' => $on['changed']])['code']);

        try {
            $this->world->settings(['enabled' => false])->save(['enabled' => true, 'changed' => null, 'force' => true]);
            static::fail('config.php forbids it.');
        } catch (ProblemException $exception) {
            static::assertSame('blocked', $exception->toArray()['code'] ?? null);
        }
        static::assertFalse($this->world->settings(['enabled' => false])->isOn());
    }

    public function testTheSecretIsShownOnce(): void
    {
        $this->signIn();
        static::assertSame('password_required', $this->requestJson(403, 'POST', '/v1/webhooks', self::WEBHOOK)['code']);
        $this->confirmPassword();
        $created = $this->requestJson(201, 'POST', '/v1/webhooks', self::WEBHOOK);
        static::assertMatchesRegularExpression('~^whsec_[A-Za-z0-9+/]{43}=$~D', $created['secret']);
        $renewed = $this->requestJson(200, 'POST', '/v1/webhooks/' . $created['id'] . '/secret');
        static::assertNotSame($created['secret'], $renewed['secret']);

        $detail = $this->requestJson(200, 'GET', '/v1/webhooks/' . $created['id']);
        static::assertSame([self::WEBHOOK['url'], $renewed['previousSecretUntil']], [$detail['url'], $detail['previousSecretUntil']]);
        $list = $this->requestJson(200, 'GET', '/v1/webhooks');
        static::assertSame('93.184.216.34', $list['data'][0]['host']);
        static::assertStringNotContainsString('n5-hidden', (string) json_encode($list), 'an address may hold a key');
        static::assertStringNotContainsString('whsec_', (string) json_encode([$detail, $list]));
        static::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_core_log WHERE CONCAT(`key`, `text`) LIKE '%whsec\\_%'"));
    }

    public function testInvalidFields(): void
    {
        $this->signIn();
        // The fields come first, the password is asked for once they are valid
        static::assertSame(['name' => 'required'], array_column($this->requestJson(422, 'POST', '/v1/webhooks', ['name' => ''] + self::WEBHOOK)['errors'], 'code', 'field'));
        static::assertSame('password_required', $this->requestJson(403, 'POST', '/v1/webhooks', self::WEBHOOK)['code']);
        $this->confirmPassword();
        foreach ([
            [['url' => 'http://93.184.216.34/'], ['url' => 'https']],
            [['url' => 'https://127.0.0.1/'], ['url' => 'host']],
            [['url' => 'https://[::ffff:10.0.0.1]/'], ['url' => 'host']],
            [['url' => 'https://93.184.216.34:22/'], ['url' => 'port']],
            [['url' => 'https://user:secret@93.184.216.34/'], ['url' => 'invalid']],
            [['events' => []], ['events' => 'required']],
            [['events' => ['webhook.test']], ['events' => 'invalid']],
            [['ignoreTokenId' => 999999], ['ignoreTokenId' => 'invalid']],
            [['name' => ' '], ['name' => 'required']],
        ] as [$values, $expected]) {
            $errors = $this->requestJson(422, 'POST', '/v1/webhooks', $values + self::WEBHOOK)['errors'];
            static::assertSame($expected, array_column($errors, 'code', 'field'));
        }
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/webhooks')['data']);
    }

    public function testChangeAndDelete(): void
    {
        $id = $this->world->addWebhook(self::WEBHOOK['events'], ['url' => self::WEBHOOK['url'], 'active' => 0, 'disabled_reason' => Webhooks::GONE, 'failures' => 3]);
        $this->signIn();
        $changed = $this->requestJson(200, 'GET', '/v1/webhooks/' . $id)['changed'];
        static::assertSame('password_required', $this->requestJson(403, 'PUT', '/v1/webhooks/' . $id, ['url' => 'https://93.184.216.34/other', 'changed' => $changed] + self::WEBHOOK)['code']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/webhooks/' . $id, ['changed' => 'x'] + self::WEBHOOK)['code']);

        // Everything but the address goes without the password; switching on is a new start
        $detail = $this->requestJson(200, 'PUT', '/v1/webhooks/' . $id, ['name' => 'Neu', 'changed' => $changed] + self::WEBHOOK);
        static::assertSame(['Neu', true, null, 0], [$detail['name'], $detail['active'], $detail['disabledReason'], $detail['failures']]);

        $this->world->addChanges($id, [1, 2]);
        $this->requestJson(204, 'DELETE', '/v1/webhooks/' . $id);
        $this->requestJson(404, 'GET', '/v1/webhooks/' . $id);
        static::assertSame([], $this->world->statuses($id));
    }

    public function testAnAccessTokenReadsButChangesNothing(): void
    {
        $id = $this->world->addWebhook();
        $token = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->getContainer()->get(IntegrationTokenRepository::class)->create('n5', 1, null, null)['token']];
        $this->requestJson(200, 'GET', '/v1/webhooks/' . $id, signedIn: false, server: $token);
        foreach ([
            ['PUT', '/v1/webhooks/settings', ['enabled' => false]], ['POST', '/v1/webhooks', self::WEBHOOK], ['PUT', '/v1/webhooks/' . $id, self::WEBHOOK + ['force' => true]],
            ['DELETE', '/v1/webhooks/' . $id, null], ['POST', '/v1/webhooks/' . $id . '/secret', null], ['POST', '/v1/webhooks/' . $id . '/test', null],
            ['POST', '/v1/webhook-deliveries/resend', ['ids' => [1]]],
        ] as [$method, $path, $body]) {
            $this->requestJson(403, $method, $path, $body, signedIn: false, server: $token);
        }
        static::assertNotSame([], $this->world->webhook($id));
    }

    public function testTestMessage(): void
    {
        // An internal address in the database is refused as well, right before the request
        $id = $this->world->addWebhook(values: ['url' => 'https://127.0.0.1/']);
        $this->signIn();
        static::assertSame('off', $this->requestJson(409, 'POST', '/v1/webhooks/' . $id . '/test')['code']);
        $this->world->switchOn();
        $this->requestJson(404, 'POST', '/v1/webhooks/999999999/test');

        $result = $this->requestJson(200, 'POST', '/v1/webhooks/' . $id . '/test');
        static::assertSame([false, null, 'host'], [$result['delivered'], $result['status'], $result['error']]);
        $entry = $this->requestJson(200, 'GET', '/v1/webhook-deliveries?filter[webhookId]=' . $id)['data'][0];
        static::assertSame(['webhook.test', 'failed', 'host'], [$entry['type'], $entry['status'], $entry['error']]);
        static::assertSame(0, $this->requestJson(200, 'GET', '/v1/webhooks/' . $id)['failures']);
        static::assertSame(0, $this->requestJson(200, 'POST', '/v1/webhook-deliveries/resend', ['ids' => [$entry['id']]])['count']);
    }

    public function testASavedChangeWaitsForItsReceivers(): void
    {
        $token = $this->getContainer()->get(IntegrationTokenRepository::class)->create('n5', 1, null, null);
        $tokenId = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_nuevo5_admin_api_token');
        $all = $this->world->addWebhook(['manufacturer.updated']);
        $others = $this->world->addWebhook(['manufacturer.updated'], ['ignore_token_id' => $tokenId]);
        $this->world->addWebhook(['manufacturer.deleted']);
        $this->world->addWebhook(['manufacturer.updated'], ['active' => 0]);
        $manufacturer = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_articles_supplier');

        $this->saveManufacturer($manufacturer, $token['token']);
        static::assertSame([], $this->deliveries(), 'off by default');

        $this->world->switchOn();
        $this->saveManufacturer($manufacturer, $token['token']);
        static::assertSame([$all], array_column($this->deliveries(), 'webhookId'), 'not to the receiver that has made the change');
        $this->world->catchUp();
        $this->world->sendAll($all);
        $body = $this->world->received[0]['body'];
        static::assertSame(['id', 'type', 'time', 'data', 'origin'], array_keys($body));
        static::assertSame(['manufacturer.updated', 'manufacturer', [$manufacturer]], [$body['type'], $body['data']['entity'], $body['data']['ids']]);
        static::assertSame(['kind' => 'token', 'tokenId' => $tokenId], $body['origin']);
        static::assertStringNotContainsString('N5 Webhook', $this->world->received[0]['text'], 'names of fields, never values');

        $this->signIn();
        $this->saveManufacturer($manufacturer);
        static::assertEqualsCanonicalizing([$all, $all, $others], array_column($this->deliveries(), 'webhookId'));
        $this->world->catchUp();
        $this->world->sendAll($others);
        static::assertSame(['kind' => 'user'], $this->world->received[1]['body']['origin'], 'not which user it was');
    }

    public function testLogAndSendingAgain(): void
    {
        $id = $this->world->addWebhook();
        $this->world->addChanges($id, [5, 6]);
        $this->world->sendAll($id);
        $this->world->addChanges($id, [7]);
        $this->signIn();

        $done = $this->requestJson(200, 'GET', '/v1/webhook-deliveries?filter[status]=done&sort=id')['data'];
        static::assertSame([[5], [6]], array_column($done, 'recordIds'));
        static::assertSame([204, 1, 'article.updated', null], [$done[0]['responseStatus'], $done[0]['attempts'], $done[0]['type'], $done[0]['nextAttemptAt']]);
        static::assertSame($done[0]['messageId'], $done[1]['messageId']);
        $open = $this->requestJson(200, 'GET', '/v1/webhook-deliveries?filter[status]=open&filter[type]=article.updated')['data'];
        static::assertSame([[7]], array_column($open, 'recordIds'));
        static::assertSame(1, $this->requestJson(200, 'GET', '/v1/webhooks/' . $id)['open']);

        static::assertSame(2, $this->requestJson(200, 'POST', '/v1/webhook-deliveries/resend', ['ids' => [$done[0]['id'], $open[0]['id']]])['count'], 'both entries of the message, not the open one');
        $this->requestJson(200, 'GET', '/v1/webhook-deliveries/schema');
        $this->requestJson(200, 'GET', '/v1/webhooks/schema');
        static::assertContains('order.created', array_column($this->requestJson(200, 'GET', '/v1/webhooks/event-types')['data'], 'type'));
    }

    public function testSwitchedOffWebhooksAreReported(): void
    {
        $this->world->addWebhook(values: ['name' => 'Lager', 'active' => 0, 'disabled_reason' => Webhooks::FAILING, 'failing_since' => '2026-12-01 10:00:00']);
        $this->world->addWebhook(values: ['name' => 'Von Hand aus', 'active' => 0]);
        $this->signIn();

        $tasks = array_column($this->requestJson(200, 'GET', '/v1/dashboard/tiles/todo')['data']['tasks'], null, 'name');
        static::assertSame(1, $tasks['webhooks-disabled']['count']);
        $check = $this->requestJson(200, 'POST', '/v1/system-checks/check', ['keys' => ['webhooks-disabled']])['data'][0];
        static::assertSame(1, $check['count']);
        $findings = $this->requestJson(200, 'GET', '/v1/system-checks/results/webhooks-disabled/findings')['data'];
        static::assertSame(['Lager'], array_column($findings, 'label'));
    }

    /**
     * Saves another name and commits it, as far as the collector of changes can tell.
     */
    private function saveManufacturer(int $id, ?string $token = null): void
    {
        $server = $token !== null ? ['HTTP_AUTHORIZATION' => 'Bearer ' . $token] : [];
        $this->getContainer()->get('models')->clear();
        $this->listen();
        $this->requestJson(200, 'PUT', '/v1/manufacturers/' . $id, ['name' => 'N5 Webhook ' . bin2hex(random_bytes(3)), 'changed' => null, 'force' => true], signedIn: $token === null, server: $server);
        $this->changes();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function deliveries(): array
    {
        return array_map(static fn (array $row): array => ['webhookId' => (int) $row['webhook_id']], $this->connection->fetchAllAssociative('SELECT webhook_id FROM s_nuevo5_webhook_delivery ORDER BY id'));
    }
}
