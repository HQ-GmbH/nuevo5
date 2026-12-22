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
use Nuevo5\AdminApi\Customer\MerchantRequests;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Zend_Mail;
use Zend_Mail_Transport_Abstract;

/**
 * Requests of customers for a merchant group: read, accept and reject with the mail to the customer.
 */
class MerchantRequestApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PATH = '/v1/customers/1/merchant-request';
    private const MAIL = ['fromMail' => 'shop@example.com', 'fromName' => 'Mein Shop', 'subject' => 'Freischaltung', 'content' => 'Hallo {config name=mail}'];

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->update('s_user', ['validation' => 'H', 'customergroup' => 'EK'], ['id' => 1]);
        $this->getContainer()->get('models')->clear();
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get(MerchantRequests::class)->transport = null;
        parent::tearDown();
    }

    public function testNeedsBothRights(): void
    {
        $this->signInWithPrivileges(['customer' => ['read']]);
        $this->requestJson(403, 'GET', self::PATH . '?decision=accept');
        $this->requestJson(403, 'POST', self::PATH . '/accept', ['customerGroup' => 'H'] + self::MAIL);
        $this->signInWithPrivileges(['widgets' => ['swag-merchant-widget']]);
        $this->requestJson(403, 'GET', self::PATH . '?decision=accept');
        $this->signInWithPrivileges(['customer' => ['read'], 'widgets' => ['swag-merchant-widget']]);
        $this->requestJson(200, 'GET', self::PATH . '?decision=accept');
    }

    public function testRequestWithPreparedMail(): void
    {
        $this->signIn();
        $request = $this->requestJson(200, 'GET', self::PATH . '?decision=accept');
        static::assertSame('H', $request['customerGroup']['key']);
        static::assertStringNotContainsString('{config', implode('', $request['mail']));
        $this->requestJson(400, 'GET', self::PATH);
        $this->requestJson(400, 'GET', self::PATH . '?decision=perhaps');

        $row = $this->requestJson(200, 'GET', '/v1/customers?filter[merchantRequest]=true&filter[id]=1')['data'][0] ?? null;
        static::assertIsArray($row);
        static::assertSame($request['customerGroup']['name'], $row['requestedGroup']);
    }

    public function testAcceptChangesTheGroupAndSendsTheMail(): void
    {
        $transport = $this->transport();
        $this->signIn();
        $this->requestJson(204, 'POST', self::PATH . '/accept', ['customerGroup' => 'H'] + self::MAIL);

        static::assertSame(['customergroup' => 'H', 'validation' => ''], $this->customer());
        static::assertSame([(string) $this->connection->fetchOne('SELECT email FROM s_user WHERE id = 1')], $transport->sent);
        static::assertSame('no_request', $this->requestJson(404, 'POST', self::PATH . '/accept', ['customerGroup' => 'H'] + self::MAIL)['code']);
        static::assertNull($this->requestJson(200, 'GET', '/v1/customers?filter[id]=1')['data'][0]['requestedGroup']);
    }

    public function testRejectKeepsTheGroup(): void
    {
        $transport = $this->transport();
        $this->signIn();
        $this->requestJson(204, 'POST', self::PATH . '/reject', ['customerGroup' => 'H'] + self::MAIL);

        static::assertSame(['customergroup' => 'EK', 'validation' => ''], $this->customer());
        static::assertCount(1, $transport->sent);
    }

    public function testNothingChangesIfTheMailCannotBeSent(): void
    {
        $this->transport(true);
        $this->signIn();
        static::assertSame('send_failed', $this->requestJson(502, 'POST', self::PATH . '/accept', ['customerGroup' => 'H'] + self::MAIL)['code']);

        static::assertSame(['customergroup' => 'EK', 'validation' => 'H'], $this->customer());
    }

    public function testConflictsAndInvalidFields(): void
    {
        $transport = $this->transport();
        $this->signIn();
        static::assertSame('changed', $this->requestJson(409, 'POST', self::PATH . '/accept', ['customerGroup' => 'EK'] + self::MAIL)['code']);
        $errors = $this->requestJson(422, 'POST', self::PATH . '/accept', ['customerGroup' => 'H', 'fromMail' => 'nobody', 'subject' => "a\r\nBcc: x@example.com", 'content' => ' '] + self::MAIL)['errors'];
        static::assertSame([['field' => 'fromMail', 'code' => 'email'], ['field' => 'subject', 'code' => 'invalid'], ['field' => 'content', 'code' => 'required']], $errors);
        $this->connection->update('s_user', ['validation' => 'GONE'], ['id' => 1]);
        $this->getContainer()->get('models')->clear();
        static::assertSame('group_missing', $this->requestJson(409, 'POST', self::PATH . '/accept', ['customerGroup' => 'GONE'] + self::MAIL)['code']);

        static::assertSame([], $transport->sent);
        static::assertSame(['customergroup' => 'EK', 'validation' => 'GONE'], $this->customer());
    }

    /**
     * @return array<string, mixed>
     */
    private function customer(): array
    {
        $row = $this->connection->fetchAssociative('SELECT customergroup, validation FROM s_user WHERE id = 1');
        static::assertIsArray($row);

        return $row;
    }

    private function transport(bool $fail = false): MerchantRequestTransport
    {
        $transport = new MerchantRequestTransport($fail);
        $this->getContainer()->get(MerchantRequests::class)->transport = $transport;

        return $transport;
    }
}

/**
 * Keeps the recipients instead of sending.
 */
final class MerchantRequestTransport extends Zend_Mail_Transport_Abstract
{
    /**
     * @var list<string>
     */
    public array $sent = [];

    public function __construct(private readonly bool $fail)
    {
    }

    public function send(Zend_Mail $mail): void
    {
        $this->_sendMail();
        array_push($this->sent, ...array_values(array_map('strval', $mail->getRecipients())));
    }

    protected function _sendMail(): void
    {
        if ($this->fail) {
            throw new RuntimeException('refused');
        }
    }
}
