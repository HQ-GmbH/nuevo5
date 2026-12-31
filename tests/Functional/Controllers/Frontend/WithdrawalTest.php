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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Enlight_Controller_Exception;
use Nuevo5\Components\Withdrawal\WithdrawalService;
use Nuevo5\Controllers\Frontend\WithdrawalController;
use Shopware\Tests\Functional\Components\Withdrawal\WithdrawalFixtureTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\CustomerLoginTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\HttpFoundation\Request;

/**
 * Storefront pages of the withdrawal function (R1, § 356a BGB): form without login, confirmation step with the
 * button "Widerruf bestätigen", storing and the page with date and time of receipt.
 */
class WithdrawalTest extends ControllerTestCase
{
    use ContainerTrait;
    use CustomerLoginTrait;
    use DatabaseTransactionBehaviour;
    use WithdrawalFixtureTrait;

    private Connection $connection;

    private string $number;

    public function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->number = 'N5W' . bin2hex(random_bytes(4));
        $session = $this->getContainer()->get('session');
        $session->offsetUnset(WithdrawalController::TOKEN_KEY);
        $session->offsetUnset(WithdrawalController::LAST_KEY);
    }

    public function tearDown(): void
    {
        $this->logOutCustomer();
        $this->Template()->clearAllAssign();
        parent::tearDown();
    }

    public function testFormIsAvailableWithoutLogin(): void
    {
        $this->dispatch('/withdrawal');

        static::assertSame(200, $this->Response()->getHttpResponseCode());
        $body = $this->body();
        static::assertStringContainsString('Vertrag widerrufen', $body);
        static::assertStringContainsString('name="orderNumber"', $body);
        static::assertStringContainsString('name="email"', $body);
        static::assertStringContainsString('withdrawal--button', $body, 'button in the footer');
        static::assertMatchesRegularExpression('/name="token" value="[0-9a-f]{64}"/', $body);
    }

    public function testGuestDeclarationInTwoSteps(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, 1);
        $token = $this->token();
        $values = ['token' => $token, 'name' => 'Max Mustermann', 'email' => 'test@example.com', 'orderNumber' => $this->number, 'scope' => ''];

        // step 1: summary with the confirmation button, nothing stored yet
        $this->post('/withdrawal/confirm', $values);
        $body = $this->body();
        static::assertStringContainsString('Widerruf bestätigen', $body);
        static::assertStringContainsString('Max Mustermann', $body);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_withdrawal WHERE order_number = ?', [$this->number]));

        // step 2: stored, assigned to the order, redirect to the page with the time of receipt
        $this->reset();
        $this->post('/withdrawal/save', $values);
        static::assertTrue($this->Response()->isRedirect());
        $row = $this->connection->fetchAssociative('SELECT * FROM s_nuevo5_withdrawal WHERE order_number = ?', [$this->number]);
        static::assertIsArray($row);
        static::assertSame($orderId, (int) $row['order_id']);
        static::assertNotNull($row['receipt_sent_at']);

        // sending again (back button) does not create a second declaration
        $this->reset();
        $this->post('/withdrawal/save', $values);
        static::assertFalse($this->Response()->isRedirect());
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_withdrawal WHERE order_number = ?', [$this->number]));

        $this->reset();
        $this->Request()->setMethod(Request::METHOD_GET);
        $this->dispatch('/withdrawal/finish');
        $body = $this->body();
        static::assertStringContainsString('Widerruf eingegangen', $body);
        static::assertStringContainsString((new DateTimeImmutable((string) $row['received_at']))->format('H:i:s'), $body);
    }

    /**
     * Whoever fills in the form must not find out which order numbers exist.
     */
    public function testAnswerIsTheSameWithAndWithoutAMatchingOrder(): void
    {
        $this->createOrder($this->connection, $this->number, 1);
        $pages = [];
        foreach ([$this->number, strrev($this->number)] as $number) {
            $values = ['token' => $this->token(), 'name' => 'Max Mustermann', 'email' => 'test@example.com', 'orderNumber' => $number, 'scope' => ''];
            $this->reset();
            $this->post('/withdrawal/confirm', $values);
            $confirm = $this->body();
            $this->reset();
            $this->post('/withdrawal/save', $values);
            static::assertTrue($this->Response()->isRedirect());
            $this->reset();
            $this->Request()->setMethod(Request::METHOD_GET);
            $this->dispatch('/withdrawal/finish');
            $pages[] = array_map(
                static fn (string $body): string => trim((string) preg_replace(['#^.*(?=<div class="content withdrawal--content")|<footer class="footer-main".*$#s', '/\b[0-9a-f]{64}\b/', '/\d{2}:\d{2}:\d{2}/', '/' . $number . '/'], ['', 'token', 'time', 'number'], $body)),
                [$confirm, $this->body()]
            );
        }
        static::assertSame([false, true], array_map(static fn (mixed $orderId): bool => $orderId === null, $this->connection->fetchFirstColumn('SELECT order_id FROM s_nuevo5_withdrawal WHERE order_number IN (?, ?) ORDER BY id', [$this->number, strrev($this->number)])));
        static::assertStringStartsWith('<div class="content withdrawal--content"', $pages[0][0]);
        static::assertStringContainsString('Widerruf eingegangen', $pages[0][1]);
        static::assertSame($pages[0], $pages[1]);
    }

    public function testInvalidInputShowsTheFormWithErrors(): void
    {
        $this->post('/withdrawal/confirm', ['token' => $this->token(), 'name' => '', 'email' => 'no-address', 'orderNumber' => '']);

        $body = $this->body();
        static::assertStringContainsString('role="alert"', $body);
        static::assertStringContainsString('aria-invalid="true"', $body);
        static::assertStringNotContainsString('withdrawal--confirm"', $body);
    }

    public function testWrongTokenIsRefused(): void
    {
        $this->token();
        $this->post('/withdrawal/save', ['token' => str_repeat('0', 64), 'name' => 'Max', 'email' => 'test@example.com', 'orderNumber' => $this->number]);

        static::assertFalse($this->Response()->isRedirect());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_withdrawal WHERE order_number = ?', [$this->number]));
    }

    public function testCustomerChoosesOrderAndPositions(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, 1);
        $this->loginCustomer();

        $this->dispatch('/withdrawal?order=' . $this->number);
        $body = $this->body();
        static::assertStringContainsString('value="test@example.com"', $body, 'filled in from the account');
        static::assertStringContainsString('<select id="withdrawal-order"', $body);
        foreach ($this->positionIds($this->connection, $orderId) as $positionId) {
            static::assertStringContainsString('id="withdrawal-position-' . $positionId . '"', $body);
        }
    }

    public function testDisabledFunctionIsNotFound(): void
    {
        $config = $this->getContainer()->get('config');
        $service = $this->getContainer()->get(WithdrawalService::class);
        $config->offsetSet('nuevo5WithdrawalFunction', false);
        try {
            static::assertFalse($service->isActive());
            $this->expectException(Enlight_Controller_Exception::class);
            $this->expectExceptionCode(404);
            (new WithdrawalController($service))->preDispatch();
        } finally {
            $config->offsetSet('nuevo5WithdrawalFunction', true);
        }
    }

    private function body(): string
    {
        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return $body;
    }

    private function token(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->getContainer()->get('session')->offsetSet(WithdrawalController::TOKEN_KEY, $token);

        return $token;
    }

    /**
     * @param array<string, string> $values
     */
    private function post(string $url, array $values): void
    {
        $this->Request()->setMethod(Request::METHOD_POST);
        $this->Request()->setPost($values);
        $this->dispatch($url);
    }
}
