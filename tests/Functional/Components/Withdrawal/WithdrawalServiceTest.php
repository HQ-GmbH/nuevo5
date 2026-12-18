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

namespace Shopware\Tests\Functional\Components\Withdrawal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Withdrawal\WithdrawalInput;
use Nuevo5\Components\Withdrawal\WithdrawalService;
use Nuevo5\Components\Withdrawal\WithdrawalThrottledException;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Electronic withdrawal function (R1, § 356a BGB): checking the input, storing the declaration, assignment to the
 * order and the acknowledgement of receipt.
 */
class WithdrawalServiceTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use WithdrawalFixtureTrait;

    private const CUSTOMER_ID = 1;

    private const CUSTOMER_EMAIL = 'test@example.com';

    private WithdrawalService $service;

    private Connection $connection;

    private string $number;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = $this->getContainer()->get(WithdrawalService::class);
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->number = 'N5W' . bin2hex(random_bytes(4));
    }

    public function testMigrationCreatedSettingAndMailTemplates(): void
    {
        static::assertTrue($this->service->isActive());
        foreach ([WithdrawalService::RECEIPT_MAIL, WithdrawalService::SHOP_MAIL] as $template) {
            static::assertNotFalse($this->connection->fetchOne('SELECT id FROM s_core_config_mails WHERE name = ?', [$template]), $template);
        }
        static::assertSame('b:1;', $this->connection->fetchOne('SELECT value FROM s_core_config_elements WHERE name = ?', [WithdrawalService::CONFIG_ELEMENT]));
    }

    public function testValidationRequiresTheInformationOfTheLaw(): void
    {
        [$input, $errors] = $this->service->validate([], null);
        static::assertNull($input);
        static::assertSame(['name' => 'required', 'email' => 'required', 'orderNumber' => 'required'], $errors);

        [, $errors] = $this->service->validate([
            'name' => str_repeat('a', WithdrawalService::MAX_NAME + 1),
            'email' => 'no-address',
            'orderNumber' => str_repeat('1', WithdrawalService::MAX_ORDER_NUMBER + 1),
            'scope' => str_repeat('x', WithdrawalService::MAX_SCOPE + 1),
            'positions' => ['abc'],
        ], null);
        static::assertSame(['name' => 'length', 'email' => 'invalid', 'orderNumber' => 'length', 'scope' => 'length', 'positions' => 'invalid'], $errors);

        // control characters are removed, line breaks only kept in the description of the part
        [$input, $errors] = $this->service->validate([
            'name' => " Max\r\nMuster\u{0007}mann ",
            'email' => 'max@example.com',
            'orderNumber' => '20001',
            'scope' => "Zeile 1\r\nZeile 2",
        ], null);
        static::assertSame([], $errors);
        static::assertInstanceOf(WithdrawalInput::class, $input);
        static::assertSame('MaxMustermann', $input->name);
        static::assertSame("Zeile 1\nZeile 2", $input->scope);
        static::assertSame([], $input->positionIds);
    }

    public function testPositionsOnlyOfAnOwnOrder(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, self::CUSTOMER_ID);
        $positions = $this->positionIds($this->connection, $orderId);
        $values = ['name' => 'Max Mustermann', 'email' => 'max@example.com', 'orderNumber' => $this->number, 'positions' => [(string) $positions[1]]];

        // a guest cannot choose positions
        [, $errors] = $this->service->validate($values, null);
        static::assertSame(['positions' => 'invalid'], $errors);
        // nor a customer for an order of someone else
        [, $errors] = $this->service->validate($values, self::CUSTOMER_ID + 1000000);
        static::assertSame(['positions' => 'invalid'], $errors);

        [$input, $errors] = $this->service->validate($values, self::CUSTOMER_ID);
        static::assertSame([], $errors);
        static::assertInstanceOf(WithdrawalInput::class, $input);
        static::assertSame([$positions[1]], $input->positionIds);
    }

    public function testGuestWithdrawalIsAssignedToTheOrderAndAcknowledged(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, self::CUSTOMER_ID);
        $now = new DateTimeImmutable('2026-12-18 14:05:09');
        $withdrawal = $this->service->submit(new WithdrawalInput('Max Mustermann', strtoupper(self::CUSTOMER_EMAIL), $this->number, '', []), 1, null, $now);

        static::assertSame($orderId, $withdrawal['orderId']);
        static::assertNull($withdrawal['customerId']);
        static::assertSame('2026-12-18 14:05:09', $withdrawal['receivedAt']);
        static::assertSame('18.12.2026', $withdrawal['receivedDate']);
        static::assertSame('14:05:09', $withdrawal['receivedTime']);
        static::assertTrue($withdrawal['receiptSent']);
        static::assertNotNull($withdrawal['receiptSentAt']);

        $order = $this->connection->fetchAssociative('SELECT internalcomment, changed FROM s_order WHERE id = ?', [$orderId]);
        static::assertIsArray($order);
        static::assertSame('Widerruf über die Widerrufsfunktion eingegangen am 18.12.2026 um 14:05:09 Uhr.', $order['internalcomment']);
        static::assertSame('2026-12-18 14:05:09', $order['changed']);

        $list = $this->service->forOrder($orderId);
        static::assertCount(1, $list);
        static::assertSame($withdrawal['id'], $list[0]['id']);
    }

    public function testCustomerWithdrawsSinglePositions(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, self::CUSTOMER_ID);
        $positions = $this->positionIds($this->connection, $orderId);
        $withdrawal = $this->service->submit(new WithdrawalInput('Max Mustermann', 'other@example.com', $this->number, '', [$positions[0]]), 1, self::CUSTOMER_ID);

        static::assertSame($orderId, $withdrawal['orderId']);
        static::assertSame(self::CUSTOMER_ID, $withdrawal['customerId']);
        static::assertSame([['id' => $positions[0], 'number' => 'N5W-A', 'name' => 'Becher', 'quantity' => 2]], $withdrawal['positions']);
    }

    public function testUnknownOrderIsStoredWithoutAssignment(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, self::CUSTOMER_ID);
        // matching number, but the email address of someone else: stored, not assigned, nothing revealed
        $withdrawal = $this->service->submit(new WithdrawalInput('Erika Muster', 'erika@example.com', $this->number, 'nur der Teller', []), 1, null);

        static::assertNull($withdrawal['orderId']);
        static::assertSame('nur der Teller', $withdrawal['scope']);
        static::assertSame('', $this->connection->fetchOne('SELECT internalcomment FROM s_order WHERE id = ?', [$orderId]));
        static::assertSame([], $this->service->forOrder($orderId));
        static::assertNotNull($this->service->load($withdrawal['id']));
    }

    public function testCancelledOrdersAreNotMatched(): void
    {
        $this->createOrder($this->connection, $this->number, self::CUSTOMER_ID, -1);
        static::assertNull($this->service->findOrder($this->number, self::CUSTOMER_EMAIL, null));
        static::assertNull($this->service->findOrder($this->number, self::CUSTOMER_EMAIL, self::CUSTOMER_ID));
    }

    public function testAcknowledgementContainsTheDeclarationWithDateAndTime(): void
    {
        $withdrawal = [
            'id' => 1,
            'orderId' => null,
            'orderNumber' => $this->number,
            'name' => 'Max Mustermann',
            'email' => 'max@example.com',
            'scope' => '',
            'positions' => [['id' => 5, 'number' => 'N5W-A', 'name' => 'Becher', 'quantity' => 2]],
            'receivedDate' => '18.12.2026',
            'receivedTime' => '14:05:09',
        ];
        $mail = $this->service->createMail(WithdrawalService::RECEIPT_MAIL, $withdrawal, 'max@example.com');

        static::assertSame(['max@example.com'], $mail->getTo());
        static::assertStringContainsString($this->number, (string) $mail->getPlainSubject());
        $body = (string) $mail->getPlainBodyText();
        foreach (['Max Mustermann', $this->number, '18.12.2026', '14:05:09', '2 x Becher (N5W-A)', 'max@example.com', 'Hiermit widerrufe ich'] as $expected) {
            static::assertStringContainsString($expected, $body);
        }

        $notice = $this->service->createMail(WithdrawalService::SHOP_MAIL, $withdrawal + ['receiptSent' => true], 'shop@example.com');
        static::assertStringContainsString('von Hand zuordnen', (string) $notice->getPlainBodyText());
    }

    public function testTooManyDeclarationsForOneAddressAreRefused(): void
    {
        $now = new DateTimeImmutable('2026-12-18 10:00:00');
        for ($i = 0; $i < WithdrawalService::MAX_PER_EMAIL_AND_HOUR; ++$i) {
            $this->connection->insert('s_nuevo5_withdrawal', [
                'order_number' => $this->number,
                'name' => 'X',
                'email' => 'flood@example.com',
                'received_at' => $now->modify('-' . ($i + 1) . ' minutes')->format('Y-m-d H:i:s'),
            ]);
        }
        static::assertTrue($this->service->isThrottled('flood@example.com', $now));
        static::assertFalse($this->service->isThrottled('flood@example.com', $now->modify('+2 hours')));
        static::assertFalse($this->service->isThrottled('other@example.com', $now));

        $this->expectException(WithdrawalThrottledException::class);
        $this->service->submit(new WithdrawalInput('X', 'flood@example.com', $this->number, '', []), 1, null, $now);
    }
}
