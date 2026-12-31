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

namespace Nuevo5\Components\Withdrawal;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight_Components_Mail;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Validator\EmailValidatorInterface;
use Shopware_Components_Config;
use Shopware_Components_TemplateMail;
use Throwable;

/**
 * Electronic withdrawal function (docs/ROADMAP.md, R1): § 356a BGB, which implements Art. 11a of directive
 * 2011/83/EU as inserted by directive (EU) 2023/2673.
 *
 * The consumer gives the information of § 356a (2) BGB (name, identification of the contract or of the part of it,
 * electronic means for the acknowledgement: here the email address), confirms it in a second step (§ 356a (3)) and
 * receives the acknowledgement of receipt with the content of the declaration and date and time of receipt by email
 * (§ 356a (4)). The declaration is stored with the time of receipt, whether or not it matches an order: refusing
 * it because the details do not match would make the withdrawal harder than the law allows. Matching orders get a
 * line in their internal comment, so the classic backend shows the withdrawal; the shop gets a notice by email.
 *
 * Only the information required by law is asked for. No reason, no login; the email address is the one given in
 * the form, not the one of the customer account.
 */
class WithdrawalService
{
    public const CONFIG_ELEMENT = 'nuevo5WithdrawalFunction';

    public const RECEIPT_MAIL = 'sNUEVO5WITHDRAWAL';

    public const SHOP_MAIL = 'sNUEVO5WITHDRAWALSHOP';

    /**
     * Declarations per email address and hour. Protects third parties against mail bombing through the
     * acknowledgement; far above what a consumer needs (one declaration per order).
     */
    public const MAX_PER_EMAIL_AND_HOUR = 10;

    public const MAX_NAME = 255;

    public const MAX_EMAIL = 254;

    public const MAX_ORDER_NUMBER = 50;

    public const MAX_SCOPE = 2000;

    /**
     * An order a withdrawal may belong to (alias "o"): ordered, neither a cancelled checkout nor deleted
     */
    private const REAL_ORDER = "o.status <> -1 AND o.ordernumber IS NOT NULL AND o.ordernumber <> '0'";

    private const MAX_POSITIONS = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Config $config,
        private readonly EmailValidatorInterface $emailValidator,
        private readonly LoggerInterface $logger,
        private readonly Container $container,
        private readonly ?ChangeReports $changes = null,
    ) {
    }

    public function isActive(): bool
    {
        // Enabled unless explicitly switched off; missing setting (migration not run) counts as enabled
        $value = $this->config->get(self::CONFIG_ELEMENT, true);

        return $value === null || (bool) $value;
    }

    /**
     * Checks and normalizes the form input.
     *
     * @param array<string, mixed> $input name, email, orderNumber, scope, positions (list of ids of order positions)
     *
     * @return array{0: WithdrawalInput|null, 1: array<string, string>} input or null, errors per field (required, length, invalid)
     */
    public function validate(array $input, ?int $customerId): array
    {
        $errors = [];
        $name = self::text($input['name'] ?? null);
        $email = self::text($input['email'] ?? null);
        $orderNumber = self::text($input['orderNumber'] ?? null);
        $scope = self::text($input['scope'] ?? null, true);

        if ($name === '') {
            $errors['name'] = 'required';
        } elseif (mb_strlen($name) > self::MAX_NAME) {
            $errors['name'] = 'length';
        }
        if ($email === '') {
            $errors['email'] = 'required';
        } elseif (\strlen($email) > self::MAX_EMAIL || !$this->emailValidator->isValid($email)) {
            $errors['email'] = 'invalid';
        }
        if ($orderNumber === '') {
            $errors['orderNumber'] = 'required';
        } elseif (mb_strlen($orderNumber) > self::MAX_ORDER_NUMBER) {
            $errors['orderNumber'] = 'length';
        }
        if (mb_strlen($scope) > self::MAX_SCOPE) {
            $errors['scope'] = 'length';
        }

        $positionIds = [];
        $raw = $input['positions'] ?? [];
        if (!\is_array($raw) || \count($raw) > self::MAX_POSITIONS) {
            $errors['positions'] = 'invalid';
        } else {
            foreach ($raw as $id) {
                if (!\is_scalar($id) || !preg_match('/^[1-9][0-9]{0,9}$/', (string) $id)) {
                    $errors['positions'] = 'invalid';
                    break;
                }
                $positionIds[(int) $id] = (int) $id;
            }
        }
        $positionIds = array_values($positionIds);

        // Positions can only be chosen by a logged-in customer for an own order
        if ($positionIds !== [] && !isset($errors['positions']) && !isset($errors['orderNumber'])) {
            $orderId = $customerId !== null ? $this->customerOrderId($orderNumber, $customerId) : null;
            $known = $orderId !== null ? array_column($this->positions($orderId), 'id') : [];
            if (array_diff($positionIds, $known) !== []) {
                $errors['positions'] = 'invalid';
            }
        }

        if ($errors !== []) {
            return [null, $errors];
        }

        return [new WithdrawalInput($name, $email, $orderNumber, $scope, $positionIds), []];
    }

    /**
     * Orders of a customer for the choice in the form, newest first.
     *
     * @return list<array{number: string, orderTime: string}>
     */
    public function customerOrders(int $customerId, int $limit = 100): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ordernumber, ordertime FROM s_order
             WHERE userID = ? AND status != -1 AND ordernumber IS NOT NULL AND ordernumber != \'0\'
             ORDER BY ordertime DESC, id DESC LIMIT ' . max(1, min(500, $limit)),
            [$customerId]
        );

        return array_map(static fn (array $row): array => ['number' => (string) $row['ordernumber'], 'orderTime' => (string) $row['ordertime']], $rows);
    }

    public function customerOrderId(string $orderNumber, int $customerId): ?int
    {
        $id = $this->connection->fetchOne(
            'SELECT id FROM s_order WHERE ordernumber = ? AND userID = ? AND status != -1 ORDER BY id DESC LIMIT 1',
            [$orderNumber, $customerId]
        );

        return $id !== false && $id !== null ? (int) $id : null;
    }

    /**
     * The order the declaration refers to: for a logged-in customer an own order with this number, otherwise an
     * order with this number whose customer (also a guest account) has this email address.
     */
    public function findOrder(string $orderNumber, string $email, ?int $customerId): ?int
    {
        if ($customerId !== null) {
            $id = $this->customerOrderId($orderNumber, $customerId);
            if ($id !== null) {
                return $id;
            }
        }
        $id = $this->connection->fetchOne(
            'SELECT o.id FROM s_order o JOIN s_user u ON u.id = o.userID
             WHERE o.ordernumber = ? AND LOWER(u.email) = LOWER(?) AND o.status != -1 ORDER BY o.id DESC LIMIT 1',
            [$orderNumber, $email]
        );

        return $id !== false && $id !== null ? (int) $id : null;
    }

    /**
     * Product positions of an order that can be withdrawn individually.
     *
     * @return list<array{id: int, number: string, name: string, quantity: int}>
     */
    public function positions(int $orderId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, articleordernumber, name, quantity FROM s_order_details WHERE orderID = ? AND modus = 0 ORDER BY id',
            [$orderId]
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'number' => (string) $row['articleordernumber'],
            'name' => (string) $row['name'],
            'quantity' => (int) $row['quantity'],
        ], $rows);
    }

    public function isThrottled(string $email, ?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable();
        $count = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM s_nuevo5_withdrawal WHERE email = ? AND received_at > ?',
            [$email, $now->modify('-1 hour')->format('Y-m-d H:i:s')]
        );

        return $count >= self::MAX_PER_EMAIL_AND_HOUR;
    }

    /**
     * Stores the declaration, notes it at the order and sends the acknowledgement of receipt and the notice to the
     * shop.
     *
     * @throws WithdrawalThrottledException
     *
     * @return array<string, mixed> the stored declaration (see self::load()), with "receiptSent"
     */
    public function submit(WithdrawalInput $input, ?int $shopId, ?int $customerId, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        if ($this->isThrottled($input->email, $now)) {
            throw new WithdrawalThrottledException('Too many withdrawals for this email address.');
        }

        $orderId = $this->findOrder($input->orderNumber, $input->email, $customerId);
        $positions = [];
        if ($orderId !== null && $input->positionIds !== []) {
            foreach ($this->positions($orderId) as $position) {
                if (\in_array($position['id'], $input->positionIds, true)) {
                    $positions[] = $position;
                }
            }
        }

        $receivedAt = $now->format('Y-m-d H:i:s');
        $this->connection->insert('s_nuevo5_withdrawal', [
            'shop_id' => $shopId,
            'order_id' => $orderId,
            'customer_id' => $customerId,
            'order_number' => $input->orderNumber,
            'name' => $input->name,
            'email' => $input->email,
            'scope' => $input->scope !== '' ? $input->scope : null,
            'positions' => $positions !== [] ? json_encode($positions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            'received_at' => $receivedAt,
        ]);
        $id = (int) $this->connection->lastInsertId();

        if ($orderId !== null) {
            $this->noteAtOrder($orderId, sprintf('Widerruf über die Widerrufsfunktion eingegangen am %s um %s Uhr.', $now->format('d.m.Y'), $now->format('H:i:s')), $now);
        }

        $withdrawal = $this->load($id);
        if ($withdrawal === null) {
            throw new RuntimeException('The withdrawal was not stored.');
        }

        $receiptSent = $this->sendMail(self::RECEIPT_MAIL, $withdrawal, $input->email);
        if ($receiptSent) {
            $this->connection->update('s_nuevo5_withdrawal', ['receipt_sent_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s')], ['id' => $id]);
        }
        $shopAddress = (string) $this->config->get('mail');
        if ($shopAddress !== '' && $this->emailValidator->isValid($shopAddress)) {
            $this->sendMail(self::SHOP_MAIL, $withdrawal + ['receiptSent' => $receiptSent], $shopAddress);
        }

        return ($this->load($id) ?? $withdrawal) + ['receiptSent' => $receiptSent];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function load(int $id): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_nuevo5_withdrawal WHERE id = ?', [$id]);

        return $row !== false ? self::present($row) : null;
    }

    /**
     * Declarations about an order, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function forOrder(int $orderId): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM s_nuevo5_withdrawal WHERE order_id = ? ORDER BY received_at DESC, id DESC', [$orderId]);

        return array_map(self::present(...), $rows);
    }

    /**
     * Marks a declaration as processed, or as open again. Marking it twice keeps the first time and name.
     *
     * @param int|null $orderId null for a declaration without an order
     *
     * @return array<string, mixed>|null the declaration, null if the order has none with this id
     */
    public function markProcessed(int $id, ?int $orderId, bool $processed, string $user, ?DateTimeImmutable $now = null): ?array
    {
        $now ??= new DateTimeImmutable();
        if ($processed) {
            $this->connection->executeStatement(
                'UPDATE s_nuevo5_withdrawal SET processed_at = ?, processed_by = ? WHERE id = ? AND order_id <=> ? AND processed_at IS NULL',
                [$now->format('Y-m-d H:i:s'), self::userOrNull($user), $id, $orderId]
            );
        } else {
            $this->connection->executeStatement(
                'UPDATE s_nuevo5_withdrawal SET processed_at = NULL, processed_by = NULL WHERE id = ? AND order_id <=> ?',
                [$id, $orderId]
            );
        }
        $withdrawal = $this->load($id);

        return $withdrawal !== null && $withdrawal['orderId'] === $orderId ? $withdrawal : null;
    }

    /**
     * Assigns a declaration without an order to an order, e.g. after a typing error in the order number. The declaration
     * keeps everything the consumer entered; only the link to the order, the time and the user are stored.
     *
     * @throws WithdrawalAssignmentException
     *
     * @return array<string, mixed> the declaration
     */
    public function assign(int $id, int $orderId, string $user, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();

        return $this->connection->transactional(function () use ($id, $orderId, $user, $now): array {
            if ($this->connection->fetchOne('SELECT o.id FROM s_order o WHERE o.id = ? AND ' . self::REAL_ORDER, [$orderId]) === false) {
                throw new WithdrawalAssignmentException(WithdrawalAssignmentException::UNKNOWN_ORDER);
            }
            $changed = $this->connection->executeStatement(
                'UPDATE s_nuevo5_withdrawal SET order_id = ?, assigned_at = ?, assigned_by = ? WHERE id = ? AND order_id IS NULL',
                [$orderId, $now->format('Y-m-d H:i:s'), self::userOrNull($user), $id]
            );
            $withdrawal = $this->load($id);
            if ($withdrawal === null) {
                throw new WithdrawalAssignmentException(WithdrawalAssignmentException::UNKNOWN_WITHDRAWAL);
            }
            if ($changed !== 1) {
                throw new WithdrawalAssignmentException(WithdrawalAssignmentException::ALREADY_ASSIGNED);
            }
            $this->noteAtOrder($orderId, sprintf('Widerruf vom %s um %s Uhr von Hand zugeordnet.', $withdrawal['receivedDate'], $withdrawal['receivedTime']), $now);

            return $withdrawal;
        });
    }

    /**
     * Takes an assignment made by hand back. Declarations matched on receipt stay with their order.
     *
     * @return array<string, mixed>|null the declaration, null if the order has none with this id that was assigned by hand
     */
    public function unassign(int $id, int $orderId, ?DateTimeImmutable $now = null): ?array
    {
        $now ??= new DateTimeImmutable();

        return $this->connection->transactional(function () use ($id, $orderId, $now): ?array {
            $changed = $this->connection->executeStatement(
                'UPDATE s_nuevo5_withdrawal SET order_id = NULL, assigned_at = NULL, assigned_by = NULL WHERE id = ? AND order_id = ? AND assigned_at IS NOT NULL',
                [$id, $orderId]
            );
            $withdrawal = $changed === 1 ? $this->load($id) : null;
            if ($withdrawal !== null) {
                $this->noteAtOrder($orderId, sprintf('Zuordnung des Widerrufs vom %s um %s Uhr aufgehoben.', $withdrawal['receivedDate'], $withdrawal['receivedTime']), $now);
            }

            return $withdrawal;
        });
    }

    /**
     * Orders a declaration without an order may belong to, newest first: with the order number given, or of the customer
     * with the email address given or signed in on receipt.
     *
     * @return list<array{id: int, number: string, orderTime: string, customer: string, email: string, numberMatches: bool, emailMatches: bool}>|null null if there is no such declaration
     */
    public function suggestions(int $id, int $limit = 10): ?array
    {
        $withdrawal = $this->connection->fetchAssociative('SELECT order_number, email, customer_id FROM s_nuevo5_withdrawal WHERE id = ? AND order_id IS NULL', [$id]);
        if ($withdrawal === false) {
            return null;
        }
        $rows = [];
        // One query each, so that every one can use its index
        foreach (['o.ordernumber = ?' => $withdrawal['order_number'], 'u.email = ?' => $withdrawal['email'], 'o.userID = ?' => $withdrawal['customer_id']] as $condition => $value) {
            if ($value === null) {
                continue;
            }
            foreach ($this->connection->fetchAllAssociative(
                'SELECT o.id, o.ordernumber, o.ordertime, u.email, u.firstname, u.lastname FROM s_order o INNER JOIN s_user u ON u.id = o.userID
                 WHERE ' . $condition . ' AND ' . self::REAL_ORDER . ' ORDER BY o.ordertime DESC, o.id DESC LIMIT ' . max(1, min(50, $limit)),
                [$value]
            ) as $row) {
                $rows[(int) $row['id']] = [
                    'id' => (int) $row['id'],
                    'number' => (string) $row['ordernumber'],
                    'orderTime' => (string) $row['ordertime'],
                    'customer' => trim($row['firstname'] . ' ' . $row['lastname']),
                    'email' => (string) $row['email'],
                    'numberMatches' => mb_strtolower((string) $row['ordernumber']) === mb_strtolower((string) $withdrawal['order_number']),
                    'emailMatches' => mb_strtolower((string) $row['email']) === mb_strtolower((string) $withdrawal['email']),
                ];
            }
        }
        usort($rows, static fn (array $a, array $b): int => [$b['numberMatches'], $b['orderTime'], $b['id']] <=> [$a['numberMatches'], $a['orderTime'], $a['id']]);

        return \array_slice($rows, 0, $limit);
    }

    /**
     * Declarations by ids, for the confirmation page of the storefront.
     *
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function byIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM s_nuevo5_withdrawal WHERE id IN (?) ORDER BY id',
            [$ids],
            [ArrayParameterType::INTEGER]
        );

        return array_map(self::present(...), $rows);
    }

    /**
     * The mail with the given template and the declaration as context variable "withdrawal".
     *
     * @param array<string, mixed> $withdrawal
     */
    public function createMail(string $template, array $withdrawal, string $recipient): Enlight_Components_Mail
    {
        // fetched late: the template mail service takes the shop of the request when it is created
        $templateMail = $this->container->get('templatemail');
        if (!$templateMail instanceof Shopware_Components_TemplateMail) {
            throw new RuntimeException('Service "templatemail" not available.');
        }
        $mail = $templateMail->createMail($template, ['withdrawal' => $withdrawal]);
        $mail->addTo($recipient);

        return $mail;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        $received = new DateTimeImmutable((string) $row['received_at']);
        $positions = $row['positions'] !== null ? json_decode((string) $row['positions'], true) : [];

        return [
            'id' => (int) $row['id'],
            'shopId' => $row['shop_id'] !== null ? (int) $row['shop_id'] : null,
            'orderId' => $row['order_id'] !== null ? (int) $row['order_id'] : null,
            'customerId' => $row['customer_id'] !== null ? (int) $row['customer_id'] : null,
            'orderNumber' => (string) $row['order_number'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'scope' => (string) ($row['scope'] ?? ''),
            'positions' => \is_array($positions) ? array_values($positions) : [],
            'receivedAt' => $received->format('Y-m-d H:i:s'),
            'receivedDate' => $received->format('d.m.Y'),
            'receivedTime' => $received->format('H:i:s'),
            'receiptSentAt' => $row['receipt_sent_at'] !== null ? (string) $row['receipt_sent_at'] : null,
            'processedAt' => isset($row['processed_at']) ? (string) $row['processed_at'] : null,
            'processedBy' => isset($row['processed_by']) ? (string) $row['processed_by'] : null,
            'assignedAt' => isset($row['assigned_at']) ? (string) $row['assigned_at'] : null,
            'assignedBy' => isset($row['assigned_by']) ? (string) $row['assigned_by'] : null,
        ];
    }

    private static function userOrNull(string $user): ?string
    {
        return $user !== '' ? mb_substr($user, 0, 255) : null;
    }

    private function noteAtOrder(int $orderId, string $note, DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            "UPDATE s_order SET internalcomment = TRIM(LEADING '\n' FROM CONCAT(COALESCE(internalcomment, ''), '\n', ?)), changed = ? WHERE id = ?",
            [$note, $now->format('Y-m-d H:i:s'), $orderId]
        );
        $this->changes?->updated(ChangedEntity::Order, [$orderId], 'internalComment');
    }

    /**
     * @param array<string, mixed> $withdrawal
     */
    private function sendMail(string $template, array $withdrawal, string $recipient): bool
    {
        try {
            $this->createMail($template, $withdrawal, $recipient)->send();

            return true;
        } catch (Throwable $e) {
            $this->logger->error('nuevo5 withdrawal: sending the mail ' . $template . ' failed: ' . $e->getMessage(), ['withdrawal' => $withdrawal['id'] ?? null]);

            return false;
        }
    }

    private static function text(mixed $value, bool $multiline = false): string
    {
        if (!\is_string($value)) {
            return '';
        }
        // no control characters (header injection, invisible text); line breaks only where allowed
        $value = $multiline
            ? (string) preg_replace('/[^\P{C}\n]/u', '', str_replace("\r\n", "\n", $value))
            : (string) preg_replace('/\p{C}/u', '', $value);

        return trim($value);
    }
}
