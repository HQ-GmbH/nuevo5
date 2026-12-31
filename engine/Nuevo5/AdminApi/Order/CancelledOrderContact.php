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

namespace Nuevo5\AdminApi\Order;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\MailTemplate\MailTemplateRenderer;
use Nuevo5\AdminApi\Voucher\VoucherCodeRuns;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MailBundle\Service\LogEntryBuilder;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Mail\Mail;
use Shopware\Models\Order\Order;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Snippet_Manager;
use Shopware_Components_TemplateMail;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;
use Zend_Mail_Transport_Abstract;

/**
 * Asks the customer of a cancelled order for the reason or sends a voucher, with the mail templates of the classic module.
 *
 * What was sent is kept in the comment of the order with the words of the classic module, so both modules know it. The
 * mark is written before the mail is sent, under a lock on the order: two requests at the same time send one mail. If the
 * mail server refuses the mail, the mark is taken back.
 *
 * @phpstan-type Voucher array{id: int, name: string, value: float, percental: bool, minimumCharge: float, validFrom: string|null, validTo: string|null, free: bool}
 */
class CancelledOrderContact
{
    public const QUESTION = 'question';
    public const VOUCHER = 'voucher';

    /**
     * Marks in s_order.comment, as the classic module writes them
     */
    private const MARKS = [self::QUESTION => 'Frage gesendet', self::VOUCHER => 'Gutschein gesendet'];

    /**
     * A code nobody has: neither reserved nor used nor in a cart
     */
    private const FREE_CODE = 'c.cashed = 0 AND c.userID IS NULL AND NOT EXISTS (SELECT 1 FROM s_order_basket b WHERE b.articleID = c.id AND ' . VoucherCodeRuns::CART_POSITION . ')';

    private const TEMPLATES = [self::QUESTION => 'sCANCELEDQUESTION', self::VOUCHER => 'sCANCELEDVOUCHER'];

    /**
     * Used instead of the transport of the shop, for tests.
     */
    public ?Zend_Mail_Transport_Abstract $transport = null;

    /**
     * The container gives the services that depend on the current shop, after the shop is registered.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly MailTemplateRenderer $renderer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * State for the list: "none", "question", "voucher" or "both".
     *
     * @param string $column SQL name of the comment of the order
     */
    public static function stateExpression(string $column): string
    {
        $question = $column . " LIKE '%" . self::MARKS[self::QUESTION] . "%'";
        $voucher = $column . " LIKE '%" . self::MARKS[self::VOUCHER] . "%'";

        return "(CASE WHEN $question AND $voucher THEN 'both' WHEN $question THEN 'question' WHEN $voucher THEN 'voucher' ELSE 'none' END)";
    }

    /**
     * @return list<'question'|'voucher'>
     */
    public static function sent(string $comment): array
    {
        return array_values(array_filter([self::QUESTION, self::VOUCHER], static fn (string $type): bool => str_contains($comment, self::MARKS[$type])));
    }

    /**
     * What was entered in the comment besides the marks.
     */
    public static function commentWithoutMarks(string $comment): string
    {
        return trim(str_replace(array_values(self::MARKS), '', $comment));
    }

    /**
     * After a voucher the question makes no sense any more, as in the classic module; the voucher can follow the question.
     *
     * @param list<string> $sent
     *
     * @return list<'question'|'voucher'>
     */
    public static function possible(array $sent): array
    {
        return \in_array(self::VOUCHER, $sent, true) ? [] : ($sent === [] ? [self::QUESTION, self::VOUCHER] : [self::VOUCHER]);
    }

    /**
     * Vouchers with individual codes the customer could redeem in the shop of the order: valid today, for the shop, the
     * customer group and the customer streams, and with a free code or one that is already reserved for the customer.
     *
     * @return list<Voucher>
     */
    public function vouchers(int $customerId, int $shopId, ?int $voucherId = null): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT v.id, v.description, v.value, v.percental, v.minimumcharge, v.valid_from, v.valid_to, v.customer_stream_ids,
                    EXISTS (SELECT 1 FROM s_emarketing_voucher_codes c WHERE c.voucherID = v.id AND c.cashed = 0 AND c.userID = :customer) AS reserved,
                    EXISTS (SELECT 1 FROM s_emarketing_voucher_codes c WHERE c.voucherID = v.id AND ' . self::FREE_CODE . ') AS free
             FROM s_emarketing_vouchers v
             WHERE v.modus = 1
               AND (:voucher = 0 OR v.id = :voucher)
               AND (v.valid_from IS NULL OR v.valid_from <= :today)
               AND (v.valid_to IS NULL OR v.valid_to >= :today)
               AND (v.subshopID IS NULL OR v.subshopID IN (0, :shop))
               AND (v.customergroup IS NULL OR v.customergroup = 0 OR v.customergroup = (
                   SELECT g.id FROM s_user u INNER JOIN s_core_customergroups g ON g.groupkey = u.customergroup WHERE u.id = :customer
               ))
             ORDER BY v.description, v.id',
            ['customer' => $customerId, 'shop' => $shopId, 'voucher' => $voucherId ?? 0, 'today' => date('Y-m-d')]
        );
        $streams = null;
        $vouchers = [];
        foreach ($rows as $row) {
            if ((int) $row['reserved'] === 0 && (int) $row['free'] === 0) {
                continue;
            }
            $wanted = array_filter(explode('|', (string) $row['customer_stream_ids']));
            if ($wanted !== []) {
                $streams ??= array_map(strval(...), $this->connection->fetchFirstColumn('SELECT stream_id FROM s_customer_streams_mapping WHERE customer_id = ?', [$customerId]));
                if (array_intersect($wanted, $streams) === []) {
                    continue;
                }
            }
            $vouchers[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['description'],
                'value' => (float) $row['value'],
                'percental' => (int) $row['percental'] === 1,
                'minimumCharge' => (float) $row['minimumcharge'],
                'validFrom' => $row['valid_from'] === null ? null : (string) $row['valid_from'],
                'validTo' => $row['valid_to'] === null ? null : (string) $row['valid_to'],
                'free' => (int) $row['reserved'] === 0,
            ];
        }

        return $vouchers;
    }

    /**
     * The mail with an example code. Nothing is sent, saved or reserved. "fixedDetails" are amounts, periods and dates the
     * template states whatever voucher is chosen.
     *
     * @param Voucher|null $voucher
     *
     * @return array<string, mixed>
     */
    public function preview(string $type, int $shopId, ?array $voucher): array
    {
        $stored = $this->template($type);
        $shop = $this->shop($shopId);
        $rendered = $this->renderer->render($stored, [], $shop->getId(), false, self::context($voucher, 'XXXXXXXX'));

        return $rendered->toArray() + ['fixedDetails' => FixedVoucherDetails::find($this->renderer->sources($stored, $shop))];
    }

    /**
     * Sends the mail to the address of the customer account.
     */
    public function send(int $orderId, string $type, ?int $voucherId): void
    {
        $this->template($type);
        ['before' => $before, 'after' => $after, 'email' => $email, 'shopId' => $shopId, 'voucher' => $voucher, 'code' => $code] = $this->connection->transactional(
            fn (): array => $this->reserve($orderId, $type, $voucherId)
        );

        try {
            $order = $this->models->find(Order::class, $orderId);
            $shop = $this->shop($shopId);
            $this->container->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
            $templateMail = $this->container->get('templatemail');
            \assert($templateMail instanceof Shopware_Components_TemplateMail);
            $mail = $templateMail->createMail(self::TEMPLATES[$type], self::context($voucher, $code), $shop);
            $mail->addTo($email);
            if ($order instanceof Order) {
                $mail->setAssociation(LogEntryBuilder::ORDER_ASSOCIATION, $order);
            }
            $mail->send($this->transport);
        } catch (Throwable $exception) {
            // The code stays reserved for the customer and is used for the next attempt
            $this->connection->executeStatement('UPDATE s_order SET comment = ? WHERE id = ? AND comment = ?', [$before, $orderId, $after]);
            // Answers of the mail server often repeat the address
            $reason = (string) preg_replace('/[^\s<>"\'(),;:]+@[^\s<>"\'(),;:]+/', '(address)', $exception->getMessage());
            $this->logger->error('Sending a mail for a cancelled order failed: ' . $reason, ['orderId' => $orderId, 'template' => self::TEMPLATES[$type]]);
            throw new ProblemException(502, 'Bad Gateway', 'The mail could not be sent. The log of the shop has the reason.', extensions: ['code' => 'send_failed']);
        } finally {
            // Texts of the backend do not depend on a shop
            $snippets = $this->container->get('snippets');
            \assert($snippets instanceof Shopware_Components_Snippet_Manager);
            $snippets->resetShop();
        }
    }

    /**
     * Marks the order and reserves the code, inside a transaction.
     *
     * @return array{before: string, after: string, email: string, shopId: int, voucher: Voucher|null, code: string}
     */
    private function reserve(int $orderId, string $type, ?int $voucherId): array
    {
        if (!CancelledOrders::lock($this->connection, $orderId)) {
            throw ProblemException::notFound('Unknown cancelled order.');
        }
        $row = $this->connection->fetchAssociative(
            'SELECT o.comment, o.language, u.id AS customer_id, u.email FROM s_order o LEFT JOIN s_user u ON u.id = o.userID WHERE o.id = ?',
            [$orderId]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown cancelled order.');
        }
        $before = (string) $row['comment'];
        if (!\in_array($type, self::possible(self::sent($before)), true)) {
            throw self::conflict('already_sent', 'The customer has already received this mail for the order.');
        }
        $email = (string) $row['email'];
        if ($email === '') {
            throw self::conflict('customer_missing', 'The order has no customer account with an e-mail address.');
        }
        $customerId = (int) $row['customer_id'];
        $shopId = (int) $row['language'];
        $voucher = null;
        $code = '';
        if ($type === self::VOUCHER) {
            $voucher = $this->vouchers($customerId, $shopId, (int) $voucherId)[0] ?? null;
            $code = $voucher !== null ? $this->reserveCode($voucher['id'], $customerId) : null;
            if ($voucher === null || $code === null) {
                throw self::conflict('voucher_unavailable', 'The voucher is not valid for this customer or has no free code left.');
            }
        }
        // Added to what is there; the classic module replaced it with the question
        $after = trim($before . ' ' . self::MARKS[$type]);
        $this->connection->update('s_order', ['comment' => $after], ['id' => $orderId]);

        return ['before' => $before, 'after' => $after, 'email' => $email, 'shopId' => $shopId, 'voucher' => $voucher, 'code' => $code];
    }

    /**
     * An unused code the customer already has, so that nobody collects codes with several cancelled orders; else a free one.
     */
    private function reserveCode(int $voucherId, int $customerId): ?string
    {
        $reserved = $this->connection->fetchOne(
            'SELECT code FROM s_emarketing_voucher_codes WHERE voucherID = ? AND cashed = 0 AND userID = ? ORDER BY id LIMIT 1 FOR UPDATE',
            [$voucherId, $customerId]
        );
        if ($reserved !== false) {
            return (string) $reserved;
        }
        $free = $this->connection->fetchAssociative(
            'SELECT c.id, c.code FROM s_emarketing_voucher_codes c WHERE c.voucherID = ? AND ' . self::FREE_CODE . ' ORDER BY c.id LIMIT 1 FOR UPDATE',
            [$voucherId]
        );
        if ($free === false) {
            return null;
        }
        $this->connection->update('s_emarketing_voucher_codes', ['userID' => $customerId], ['id' => (int) $free['id']]);

        return (string) $free['code'];
    }

    private function template(string $type): Mail
    {
        $mail = $this->models->getRepository(Mail::class)->findOneBy(['name' => self::TEMPLATES[$type] ?? '']);
        if (!$mail instanceof Mail) {
            throw self::conflict('template_missing', 'The mail template does not exist.');
        }

        return $mail;
    }

    /**
     * Shop of the order; the default shop if it was deleted.
     */
    private function shop(int $id): Shop
    {
        $repository = $this->models->getRepository(Shop::class);
        $shop = $repository->getById($id) ?? $repository->getActiveDefault();
        if (!$shop instanceof Shop) {
            throw self::conflict('shop_missing', 'The shop of the order does not exist.');
        }

        return $shop;
    }

    /**
     * Variables of the templates, as the classic module names them.
     *
     * @param Voucher|null $voucher
     *
     * @return array<string, string|float|int|null>
     */
    private static function context(?array $voucher, string $code): array
    {
        return $voucher === null ? [] : [
            'sVouchercode' => $code,
            'sVouchervalue' => $voucher['value'],
            'sVouchervalidto' => $voucher['validTo'],
            'sVouchervalidfrom' => $voucher['validFrom'],
            'sVoucherpercental' => $voucher['percental'] ? 1 : 0,
        ];
    }

    private static function conflict(string $code, string $detail): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code]);
    }
}
