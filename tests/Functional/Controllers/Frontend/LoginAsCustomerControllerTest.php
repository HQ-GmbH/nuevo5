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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Nuevo5\Components\CustomerLogin\LoginAsCustomerService;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Shop side of "Log in as customer" (step C3a8): the one-time link signs the browser in as the customer.
 */
class LoginAsCustomerControllerTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private LoginAsCustomerService $service;

    private int $backendUserId;

    public function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->service = $this->getContainer()->get(LoginAsCustomerService::class);
        $this->backendUserId = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        static::assertGreaterThan(0, $this->backendUserId);
        $this->connection->executeStatement('UPDATE s_user SET active = 1, lockeduntil = NULL WHERE id = 1');
    }

    public function tearDown(): void
    {
        $session = $this->getContainer()->get('session');
        $session->offsetUnset('sUserId');
        $session->offsetUnset('sUserMail');
        $session->offsetUnset('sUserPasswordChangeDate');
        $session->offsetUnset('Admin');
        parent::tearDown();
    }

    public function testSignsInOnceAndOpensTheStartPage(): void
    {
        $passwordBefore = $this->connection->fetchOne('SELECT password FROM s_user WHERE id = 1');
        $token = $this->service->issue($this->backendUserId, 1, 1);

        $this->dispatch('/loginascustomer?customerId=1&token=' . $token);

        $response = $this->Response();
        static::assertSame(302, $response->getStatusCode(), (string) $response->getContent());
        static::assertStringContainsString('no-store', (string) $response->getHeader('Cache-Control'));
        static::assertSame('no-referrer', $response->getHeader('Referrer-Policy'));
        $session = $this->getContainer()->get('session');
        static::assertSame(1, $session->offsetGet('sUserId'));
        static::assertSame('test@example.com', $session->offsetGet('sUserMail'));
        static::assertTrue($session->offsetGet('Admin'));
        static::assertSame($passwordBefore, $this->connection->fetchOne('SELECT password FROM s_user WHERE id = 1'), 'the password is not touched');
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [LoginAsCustomerService::OPTIN_TYPE]));

        $log = $this->connection->fetchOne("SELECT text FROM s_core_log WHERE `key` = 'Login as customer' ORDER BY id DESC LIMIT 1");
        static::assertIsString($log);
        static::assertStringStartsWith('signed in: customer 1', $log);
        static::assertStringNotContainsString($token, $log);

        // The same link a second time
        $this->reset();
        $session->offsetUnset('sUserId');
        $this->dispatch('/loginascustomer?customerId=1&token=' . $token);
        static::assertSame(403, $this->Response()->getStatusCode());
        static::assertNull($session->offsetGet('sUserId'));
        static::assertStringStartsWith('rejected (unknown)', (string) $this->connection->fetchOne("SELECT text FROM s_core_log WHERE `key` = 'Login as customer' ORDER BY id DESC LIMIT 1"));
    }

    public function testRejectsAnotherCustomerAndAnInactiveAccount(): void
    {
        $token = $this->service->issue($this->backendUserId, 1, 1);
        $this->dispatch('/loginascustomer?customerId=2&token=' . $token);
        static::assertSame(403, $this->Response()->getStatusCode());
        static::assertNull($this->getContainer()->get('session')->offsetGet('sUserId'));

        $this->reset();
        $token = $this->service->issue($this->backendUserId, 1, 1);
        $this->connection->executeStatement('UPDATE s_user SET active = 0 WHERE id = 1');
        $this->dispatch('/loginascustomer?customerId=1&token=' . $token);
        static::assertSame(403, $this->Response()->getStatusCode());
        static::assertNull($this->getContainer()->get('session')->offsetGet('sUserId'));
        static::assertStringStartsWith(
            'rejected (customer_unavailable)',
            (string) $this->connection->fetchOne("SELECT text FROM s_core_log WHERE `key` = 'Login as customer' ORDER BY id DESC LIMIT 1")
        );
    }
}
