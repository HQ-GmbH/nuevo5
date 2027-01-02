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
use Nuevo5\AdminApi\MailLog\MailResender;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Zend_Mail_Transport_Abstract;
use Zend_Mail_Transport_Exception;

/**
 * Mail log in the Admin API (docs/backend/mail-log.md). No test sends a mail: the transport is replaced.
 */
class MailLogApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const SECRET = 'k3J9xQ2mP7vL5tR8wZ1cN6bY4hD0fGsA';

    private Connection $connection;

    private MailLogTestTransport $transport;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->transport = new MailLogTestTransport();
        $this->getContainer()->get(MailResender::class)->transport = $this->transport;
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get(MailResender::class)->transport = null;
        $this->getContainer()->get('models')->clear();
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('mail-log');
    }

    public function testListAndDetail(): void
    {
        $order = $this->connection->fetchAssociative("SELECT id, ordernumber FROM s_order WHERE ordernumber <> '0' AND ordernumber <> '' LIMIT 1");
        static::assertIsArray($order);
        $id = $this->insertMail(['subject' => 'N5 Bestellung Grün', 'order_id' => $order['id'], 'shop_id' => 1], ['n5a@example.org', 'n5b@example.org']);
        $this->insertMail(['subject' => 'N5 andere'], ['n5c@example.org']);

        $this->signIn();
        $answer = $this->requestJson(200, 'GET', '/v1/mail-log?q=n5b@example.org');
        static::assertSame([$id], array_column($answer['data'], 'id'));
        static::assertSame([['n5a@example.org', 'n5b@example.org'], $order['ordernumber'], 1], [$answer['data'][0]['recipients'], $answer['data'][0]['orderNumber'], $answer['data'][0]['shopId']]);
        static::assertSame([$id], array_column($this->requestJson(200, 'GET', '/v1/mail-log?filter[recipient][contains]=n5a@&filter[sentAt][gte]=2026-01-01')['data'], 'id'));
        // The content cannot be searched
        $this->requestJson(400, 'GET', '/v1/mail-log?filter[content][contains]=x');
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/mail-log?q=' . self::SECRET)['data']);

        $mail = $this->requestJson(200, 'GET', '/v1/mail-log/' . $id);
        static::assertStringContainsString('Passwort', $mail['html']);
        static::assertStringNotContainsString(self::SECRET, json_encode($mail, \JSON_THROW_ON_ERROR));
        static::assertStringNotContainsString('<script', $mail['html']);
        static::assertTrue($mail['secretLinks']);
        static::assertSame([true], array_column($mail['links'], 'secret'));
        $this->requestJson(404, 'GET', '/v1/mail-log/2000000000');

        // Without the right to see orders
        $this->signInWithPrivileges(['maillog' => ['read']]);
        $mail = $this->requestJson(200, 'GET', '/v1/mail-log/' . $id);
        static::assertSame([null, null], [$mail['orderId'], $mail['orderNumber']]);
        static::assertNotContains('orderNumber', array_column($this->requestJson(200, 'GET', '/v1/mail-log/schema')['columns'], 'name'));
        $this->requestJson(400, 'GET', '/v1/mail-log?filter[orderNumber]=' . $order['ordernumber']);
    }

    public function testContentForTheFrame(): void
    {
        $id = $this->insertMail();
        $this->signIn();
        $response = $this->request('GET', '/v1/mail-log/' . $id . '/content');
        static::assertSame(200, $response->getStatusCode());
        static::assertStringStartsWith('text/html', (string) $response->headers->get('Content-Type'));
        static::assertStringStartsWith("sandbox; default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        static::assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        static::assertStringContainsString('https://cdn.example/logo.png', (string) $response->getContent());
        static::assertStringNotContainsString(self::SECRET, (string) $response->getContent());
    }

    public function testResend(): void
    {
        $secret = $this->insertMail([], ['n5a@example.org']);
        $plain = $this->insertMail(['content_html' => '<p>Ihre Bestellung</p>', 'content_text' => 'Ihre Bestellung'], ['n5a@example.org']);
        $this->signIn();

        $this->requestJson(422, 'POST', '/v1/mail-log/' . $plain . '/resend', []);
        $problem = $this->requestJson(422, 'POST', '/v1/mail-log/' . $plain . '/resend', ['recipients' => ['n5a@example.org', 'keine']]);
        static::assertSame([['field' => 'recipients.1', 'code' => 'address']], $problem['errors']);
        $this->requestJson(422, 'POST', '/v1/mail-log/' . $plain . '/resend', ['recipients' => ["n5a@example.org\r\nBcc: x@example.org"]]);
        $this->requestJson(422, 'POST', '/v1/mail-log/' . $plain . '/resend', ['recipients' => ['n5a@example.org'], 'subject' => 'x']);
        $many = array_map(static fn (int $number): string => 'n5' . $number . '@example.org', range(1, MailResender::MAX_RECIPIENTS + 1));
        static::assertSame([['field' => 'recipients', 'code' => 'too_many']], $this->requestJson(422, 'POST', '/v1/mail-log/' . $plain . '/resend', ['recipients' => $many])['errors']);
        static::assertSame('secret_links', $this->requestJson(409, 'POST', '/v1/mail-log/' . $secret . '/resend', ['recipients' => ['n5a@example.org', 'n5x@example.org']])['code']);
        static::assertSame([], $this->transport->sent);

        static::assertSame(['recipients' => ['n5x@example.org']], $this->requestJson(200, 'POST', '/v1/mail-log/' . $plain . '/resend', ['recipients' => ['n5x@example.org']]));
        $this->requestJson(200, 'POST', '/v1/mail-log/' . $secret . '/resend', ['recipients' => ['N5A@example.org']]);
        // The same address twice is one recipient
        $allowed = \array_slice($many, 1);
        static::assertSame(['recipients' => $allowed], $this->requestJson(200, 'POST', '/v1/mail-log/' . $plain . '/resend', ['recipients' => [...$allowed, $allowed[0]]]));
        static::assertCount(3, $this->transport->sent);
        static::assertSame('n5x@example.org', $this->transport->sent[0]['recipients']);
        static::assertStringNotContainsString('n5a@example.org', $this->transport->sent[0]['header']);
        // The recipient gets the link as it was
        static::assertStringContainsString(self::SECRET, strtr($this->transport->sent[1]['body'], ["=\r\n" => '', "=\n" => '']));

        $this->transport->fails = true;
        $problem = $this->requestJson(502, 'POST', '/v1/mail-log/' . $plain . '/resend', ['recipients' => ['n5x@example.org']]);
        static::assertSame('send_failed', $problem['code']);
        static::assertStringNotContainsString('550', json_encode($problem, \JSON_THROW_ON_ERROR));
        $nobody = $this->insertMail(['sender' => '', 'content_html' => null, 'content_text' => 'x']);
        static::assertSame('sender_missing', $this->requestJson(409, 'POST', '/v1/mail-log/' . $nobody . '/resend', ['recipients' => ['n5a@example.org']])['code']);
    }

    public function testDeletesMailsWithTheirAddresses(): void
    {
        $first = $this->insertMail([], ['n5a@example.org', 'n5b@example.org']);
        $second = $this->insertMail([], ['n5a@example.org']);
        $this->signIn();
        static::assertSame(['deleted' => 1], $this->requestJson(200, 'POST', '/v1/mail-log/delete', ['ids' => [$first, 2000000000]]));
        static::assertSame(['n5a@example.org'], $this->connection->fetchFirstColumn("SELECT mail_address FROM s_mail_log_contact WHERE mail_address LIKE 'n5_@example.org'"));
        static::assertSame($second, (int) $this->connection->fetchOne('SELECT id FROM s_mail_log WHERE id = ?', [$second]));
    }

    public function testSettings(): void
    {
        $this->signInWithPrivileges(['maillog' => ['read', 'manage']]);
        $settings = $this->requestJson(200, 'GET', '/v1/mail-log/settings');
        static::assertContains('NewsletterMailFilter', $settings['kinds']);
        static::assertIsArray($settings['cleanup']);
        $body = ['active' => true, 'skipped' => ['NewsletterMailFilter'], 'maximumAgeInDays' => 90, 'cleanupActive' => !$settings['cleanup']['active'], 'changed' => $settings['changed']];
        $saved = $this->requestJson(200, 'PUT', '/v1/mail-log/settings', $body);
        static::assertSame([true, ['NewsletterMailFilter'], 90, !$settings['cleanup']['active']], [$saved['active'], $saved['skipped'], $saved['maximumAgeInDays'], $saved['cleanup']['active']]);
        static::assertSame(serialize(['NewsletterMailFilter']), $this->connection->fetchOne("SELECT v.value FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = 'mailLogActiveFilters'"));

        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/mail-log/settings', $body)['code']);
        $problem = $this->requestJson(422, 'PUT', '/v1/mail-log/settings', ['active' => 1, 'skipped' => ['Unbekannt'], 'maximumAgeInDays' => 0, 'changed' => $saved['changed']]);
        static::assertSame(['active', 'maximumAgeInDays', 'skipped', 'cleanupActive'], array_column($problem['errors'], 'field'));
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string>         $recipients
     */
    private function insertMail(array $values = [], array $recipients = []): int
    {
        $url = 'https://shop.example/account/resetPassword/hash/' . self::SECRET;
        $row = $values + [
            'subject' => 'N5 Test',
            'sender' => 'shop@example.org',
            'sent_at' => '2026-06-01 10:00:00',
            'content_html' => '<p>Passwort: <a href="' . $url . '">ändern</a></p><img src="https://cdn.example/logo.png"><script>alert(1)</script>',
            'content_text' => 'Passwort: ' . $url,
        ];
        $builder = $this->connection->createQueryBuilder()->insert('s_mail_log');
        foreach ($row as $column => $value) {
            $builder->setValue($column, $builder->createNamedParameter($value));
        }
        $builder->executeStatement();
        $id = (int) $this->connection->lastInsertId();
        foreach ($recipients as $address) {
            $contact = $this->connection->fetchOne('SELECT id FROM s_mail_log_contact WHERE mail_address = ?', [$address]);
            if ($contact === false) {
                $this->connection->insert('s_mail_log_contact', ['mail_address' => $address]);
                $contact = $this->connection->lastInsertId();
            }
            $this->connection->insert('s_mail_log_recipient', ['log_id' => $id, 'contact_id' => (int) $contact]);
        }

        return $id;
    }
}

/**
 * Keeps the mails instead of sending them.
 */
class MailLogTestTransport extends Zend_Mail_Transport_Abstract
{
    /**
     * @var list<array{recipients: string, header: string, body: string}>
     */
    public array $sent = [];

    public bool $fails = false;

    protected function _sendMail(): void
    {
        if ($this->fails) {
            throw new Zend_Mail_Transport_Exception('550 kunde@example.org unknown');
        }
        $this->sent[] = ['recipients' => (string) $this->recipients, 'header' => (string) $this->header, 'body' => (string) $this->body];
    }
}
