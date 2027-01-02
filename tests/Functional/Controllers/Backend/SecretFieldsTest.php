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

namespace Shopware\Tests\Functional\Controllers\Backend;

use ArrayIterator;
use ArrayObject;
use Doctrine\DBAL\Connection;
use Enlight_Components_Mail;
use Enlight_Components_Test_Controller_TestCase;
use Enlight_View_Default;
use Nuevo5\AdminApi\MailLog\MailContent;
use Nuevo5\AdminApi\MailLog\MailResender;
use Nuevo5\Components\Config\SecretSetting;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\MailBundle\Controllers\Backend\MailLog;
use Shopware\Bundle\MailBundle\Service\LogEntryMailBuilder;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Mail\Log;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Passwords, keys and sessions are in no answer of the lists and detail views of the classic backend, and no list is
 * filtered or sorted by them, see EntityAccess. Bank data are still shown.
 */
class SecretFieldsTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const MARK = 'n5mark';
    private const IBAN = 'DE02120300000000202051';
    private const CUSTOMER = 995001;
    private const SECOND_CUSTOMER = 995002;
    private const ORDER = 995011;
    private const SECOND_ORDER = 995012;
    private const CANCELLED_ORDER = 995013;
    private const SECOND_CANCELLED_ORDER = 995014;
    private const USER = 995021;
    private const SECOND_USER = 995022;
    private const PARTNER = 995031;
    private const VOUCHER = 995032;
    private const ESD = 995033;
    private const OPT_IN = 995034;
    private const MAIL_LOG = 995041;
    private const SECOND_MAIL_LOG = 995042;

    public function setUp(): void
    {
        parent::setUp();
        $this->addRecords();
        $this->resetAccess();
    }

    /**
     * @param array<string, mixed> $params
     * @param string               $expected text that the answer contains
     */
    #[DataProvider('answers')]
    public function testAnswersContainNoSecrets(string $action, array $params, string $expected): void
    {
        $answer = (string) json_encode($this->call($action, $params), \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);

        static::assertStringContainsString($expected, $answer);
        static::assertStringNotContainsString(self::MARK, $answer);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function answers(): iterable
    {
        $cancelled = ['fromDate' => '2021-01-01', 'toDate' => '2021-12-31'];
        $actions = [
            'Order/getList' => [['filter' => [['property' => 'orders.id', 'value' => self::ORDER]]], self::IBAN],
            'Order/loadStores' => [['orderId' => self::ORDER], 'success'],
            'Order/getStatusHistory' => [['orderID' => self::ORDER], 'Admin One'],
            'Order/createDocument' => [['orderId' => self::ORDER], self::IBAN],
            'Order/getMailTemplates' => [[], 'sORDER'],
            'CanceledOrder/getOrder' => [$cancelled, 'n5one@example.com'],
            'Customer/getDetail' => [['customerID' => self::CUSTOMER], self::IBAN],
            'Customer/getOrders' => [['customerID' => self::CUSTOMER], 'n5order1'],
            'CustomerQuickView/list' => [['limit' => 500], 'n5one@example.com'],
            'CustomerQuickView/detail' => [['id' => self::CUSTOMER], 'n5one@example.com'],
            'Address/list' => [['customerId' => self::CUSTOMER], 'success'],
            'NewsletterManager/listRecipients' => [['limit' => 500], 'n5one@example.com'],
            'MailLog/list' => [['limit' => 500], 'n5order1'],
            'MailLog/detail' => [['id' => self::MAIL_LOG], 'n5order1'],
            'Partner/getStatisticList' => [['partnerId' => self::PARTNER, 'fromDate' => '2021-01-01', 'toDate' => '2021-12-31'], 'n5order1'],
            'Voucher/getVoucherCodes' => [['voucherID' => self::VOUCHER, 'start' => 0, 'limit' => 20], 'n5code1'],
            'Article/getSerials' => [['esdId' => self::ESD], 'n5serial1'],
            'UserManager/getUsers' => [['limit' => 500], 'Admin One'],
            'UserManager/getUserDetails' => [['id' => self::USER], 'Admin One'],
            'Base/getUsers' => [['limit' => 500], 'Admin One'],
            'Search/search' => [['entity' => 'Shopware\\Models\\CommentConfirm\\CommentConfirm', 'ids' => json_encode([self::OPT_IN])], (string) self::OPT_IN],
        ];
        foreach ($actions as $action => [$params, $expected]) {
            yield $action => [$action, $params, $expected];
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('sortings')]
    public function testListsAreNotSortedBySecrets(string $action, array $params, string $field): void
    {
        $lists = [];
        foreach (['ASC', 'DESC'] as $direction) {
            $answer = $this->call($action, $params + ['sort' => json_encode([['property' => $field, 'direction' => $direction]])]);
            static::assertTrue($answer['success'], $answer['errorMsg'] ?? '');
            $lists[] = $answer['data'];
        }

        static::assertGreaterThan(1, \count($lists[0]));
        static::assertEquals($lists[0], $lists[1]);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function sortings(): iterable
    {
        $partner = ['partnerId' => self::PARTNER, 'fromDate' => '2021-01-01', 'toDate' => '2021-12-31'];
        foreach ([
            ['Order/getList', ['filter' => [['property' => 'orders.partnerId', 'value' => 'n5partner']]], 'orders.temporaryId'],
            ['Order/getList', ['filter' => [['property' => 'orders.partnerId', 'value' => 'n5partner']]], 'customer.hashPassword'],
            ['Order/getStatusHistory', ['orderID' => self::ORDER], 'user.password'],
            ['Order/getStatusHistory', ['orderID' => self::ORDER], 'user.sessionId'],
            ['CanceledOrder/getOrder', ['fromDate' => '2021-01-01', 'toDate' => '2021-12-31'], 'orders.temporaryId'],
            ['CanceledOrder/getOrder', ['fromDate' => '2021-01-01', 'toDate' => '2021-12-31'], 'customer.sessionId'],
            ['Customer/getOrders', ['customerID' => self::CUSTOMER], 'orders.temporaryId'],
            ['CustomerQuickView/list', ['limit' => 500], 'hashPassword'],
            ['CustomerQuickView/list', ['limit' => 500], 'sessionId'],
            ['NewsletterManager/listRecipients', ['limit' => 500], 'customer.hashPassword'],
            ['MailLog/list', ['limit' => 500], 'order.temporaryId'],
            ['MailLog/list', ['limit' => 500], 'contentHtml'],
            ['MailLog/list', ['limit' => 500], 'contentText'],
            ['Notification/getCustomerList', ['orderNumber' => 'n5notify'], 'customer.hashPassword'],
            ['Notification/getCustomerList', ['orderNumber' => 'n5notify'], 'customer.sessionId'],
            ['Partner/getStatisticList', $partner, 'customer.hashPassword'],
            ['Partner/getStatisticList', $partner, 'o.temporaryId'],
            ['Voucher/getVoucherCodes', ['voucherID' => self::VOUCHER, 'start' => 0, 'limit' => 20], 'customer.hashPassword'],
            ['Article/getSerials', ['esdId' => self::ESD], 'customer.hashPassword'],
        ] as [$action, $params, $field]) {
            yield $action . ' ' . $field => [$action, $params, $field];
        }
    }

    public function testListsAreNotFilteredBySecrets(): void
    {
        foreach ([
            ['CustomerQuickView/list', 'hashPassword'],
            ['CustomerQuickView/list', 'sessionId'],
            ['MailLog/list', 'order.temporaryId'],
            ['MailLog/list', 'contentHtml'],
            ['MailLog/list', 'mailLog.contentText'],
            ['Order/getList', 'customer.hashPassword'],
            ['Order/getMailTemplates', 'mails.context'],
        ] as [$action, $field]) {
            $answer = $this->call($action, ['filter' => [['property' => $field, 'value' => 'no record has this value']]]);
            static::assertTrue($answer['success'], $action);
            static::assertNotEmpty($answer['data'], $action . ' ' . $field);
        }
    }

    public function testContentOfLoggedMailsIsMaskedAndNotSearched(): void
    {
        $detail = $this->call('MailLog/detail', ['id' => self::MAIL_LOG])['data'];
        $list = array_column($this->call('MailLog/list', ['limit' => 500])['data'], null, 'id');
        foreach ([$detail, $list[self::MAIL_LOG]] as $mail) {
            static::assertStringContainsString('n5content', $mail['contentHtml']);
            static::assertStringContainsString(MailContent::MASK, $mail['contentHtml']);
            static::assertStringContainsString('n5content', $mail['contentText']);
            static::assertStringContainsString(MailContent::MASK, $mail['contentText']);
        }

        $search = fn (string $value): array => $this->call('MailLog/list', ['filter' => [['property' => 'search', 'value' => $value]]])['data'];
        static::assertSame([], $search('n5content'));
        static::assertNotEmpty($search('n5@example.com'));
        $found = $this->call('Search/search', ['entity' => Log::class, 'ids' => json_encode([self::MAIL_LOG])])['data'];
        static::assertCount(1, $found);
        static::assertStringNotContainsString('n5content', (string) json_encode($found));
    }

    public function testMailsAreOnlySentAgainToAllowedRecipients(): void
    {
        $sent = new ArrayObject();
        $builder = static::createStub(LogEntryMailBuilder::class);
        $builder->method('build')->willReturnCallback(static function () use ($sent): Enlight_Components_Mail {
            $mail = static::createStub(Enlight_Components_Mail::class);
            $mail->method('addTo')->willReturnCallback(static function (array $addresses) use ($sent, $mail): Enlight_Components_Mail {
                $sent->append($addresses);

                return $mail;
            });

            return $mail;
        });
        $resend = function (int $id, array $addresses) use ($builder): array {
            $container = $this->getContainer();
            $controller = new MailLog($builder, $container->get('config'), $container->get('config_writer'), $container->get('shopware.cache_manager'), $container->get('snippets'), new ArrayIterator());
            $controller->setContainer($container);
            $controller->setView(new Enlight_View_Default(clone $container->get('template')));
            $controller->resendMailAction($id, array_map(static fn (string $address): array => ['mailAddress' => $address], $addresses));

            return $controller->View()->getAssign();
        };

        $many = array_map(static fn (int $number): string => 'n5' . $number . '@example.com', range(1, MailResender::MAX_RECIPIENTS + 1));
        // Personal links only go to the original recipients
        static::assertFalse($resend(self::MAIL_LOG, ['n5other@example.com'])['success']);
        // The same rules as in the new backend (MailLogApiTest)
        $tooMany = $resend(self::SECOND_MAIL_LOG, $many);
        static::assertFalse($tooMany['success']);
        static::assertStringContainsString((string) MailResender::MAX_RECIPIENTS, $tooMany['message']);
        static::assertFalse($resend(self::SECOND_MAIL_LOG, [])['success']);
        static::assertFalse($resend(self::SECOND_MAIL_LOG, ['n5other@example.com', 'n5'])['success']);
        static::assertCount(0, $sent);

        static::assertTrue($resend(self::MAIL_LOG, ['N5one@example.com'])['success']);
        static::assertTrue($resend(self::SECOND_MAIL_LOG, [...\array_slice($many, 1), $many[1]])['success']);
        static::assertSame([['N5one@example.com'], \array_slice($many, 1)], $sent->getArrayCopy());
    }

    /**
     * Forms send back empty values for fields that they have not received.
     */
    public function testSavingKeepsSecrets(): void
    {
        $changed = $this->connection()->fetchOne('SELECT changed FROM s_order WHERE id = ?', [self::ORDER]);
        $answer = $this->call('Order/save', [
            'id' => self::ORDER,
            'changed' => $changed,
            'temporaryId' => '',
            'internalComment' => 'n5 changed',
            'customerId' => self::CUSTOMER,
            'billing' => [[]],
            'shipping' => [[]],
        ], 'POST');
        static::assertTrue($answer['success']);
        static::assertSame(
            ['temporaryID' => self::MARK . '-order1', 'internalcomment' => 'n5 changed'],
            $this->connection()->fetchAssociative('SELECT temporaryID, internalcomment FROM s_order WHERE id = ?', [self::ORDER])
        );
        static::assertStringNotContainsString(self::MARK, (string) json_encode($answer));

        $changed = $this->connection()->fetchOne('SELECT changed FROM s_user WHERE id = ?', [self::CUSTOMER]);
        $answer = $this->call('Customer/save', ['id' => self::CUSTOMER, 'changed' => $changed, 'confirmationKey' => '', 'internalComment' => 'n5 changed'], 'POST');
        static::assertTrue($answer['success']);
        static::assertSame(
            ['password' => self::MARK . '-password1', 'confirmationkey' => self::MARK . '-key1', 'internalcomment' => 'n5 changed'],
            $this->connection()->fetchAssociative('SELECT password, confirmationkey, internalcomment FROM s_user WHERE id = ?', [self::CUSTOMER])
        );
        static::assertStringNotContainsString(self::MARK, (string) json_encode($answer));
    }

    /**
     * The form of the users only needs to know whether there is a key.
     */
    public function testApiKeyOfAUserIsMasked(): void
    {
        static::assertSame(SecretSetting::MASK, $this->call('UserManager/getUserDetails', ['id' => self::USER])['data']['apiKey']);
        static::assertNull($this->call('UserManager/getUserDetails', ['id' => self::SECOND_USER])['data']['apiKey']);

        $answer = $this->call('UserManager/updateUser', ['id' => self::USER, 'name' => 'Admin Three', 'apiKey' => SecretSetting::MASK], 'POST');
        static::assertTrue($answer['success']);
        static::assertSame(SecretSetting::MASK, $answer['data']['apiKey']);
        static::assertSame(self::MARK . '-api', $this->apiKey());

        $this->call('UserManager/updateUser', ['id' => self::USER, 'apiKey' => 'n5-new-key'], 'POST');
        static::assertSame('n5-new-key', $this->apiKey());

        $this->call('UserManager/updateUser', ['id' => self::USER, 'apiKey' => ''], 'POST');
        static::assertContains($this->apiKey(), ['', null]);
    }

    private function apiKey(): mixed
    {
        return $this->connection()->fetchAssociative('SELECT apiKey FROM s_core_auth WHERE id = ?', [self::USER])['apiKey'] ?? null;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function call(string $action, array $params, string $method = 'GET'): array
    {
        $this->reset();
        $this->resetAccess();
        $this->getContainer()->get(ModelManager::class)->clear();
        // Other tests may have left the controller initialized
        $service = strtolower('shopware_controllers_backend_' . explode('/', $action)[0]);
        if ($this->getContainer()->initialized($service)) {
            $this->getContainer()->reset($service);
        }
        $this->Request()->setMethod($method);
        $method === 'POST' ? $this->Request()->setPost($params) : $this->Request()->setQuery($params);
        $this->dispatch('backend/' . $action);

        return $this->View()->getAssign();
    }

    private function resetAccess(): void
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }

    /**
     * Two records each, so that a sorting by a secret field would be visible.
     */
    private function addRecords(): void
    {
        $connection = $this->connection();
        $copy = static function (string $table, int $from, array $values) use ($connection): void {
            $row = $connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE id = ?', [$from]);
            static::assertIsArray($row, $table);
            $fields = array_merge($row, $values);
            $connection->executeStatement(
                'INSERT INTO ' . $table . ' (' . implode(', ', array_map($connection->quoteSingleIdentifier(...), array_keys($fields))) . ') VALUES (' . implode(', ', array_fill(0, \count($fields), '?')) . ')',
                array_values($fields)
            );
        };
        $number = 0;
        foreach ([self::CUSTOMER => 'one', self::SECOND_CUSTOMER => 'two'] as $id => $name) {
            ++$number;
            $copy('s_user', 1, [
                'id' => $id, 'email' => 'n5' . $name . '@example.com', 'customernumber' => 'n5' . $number, 'paymentID' => 6, 'changed' => '2021-05-01 10:00:00',
                'password' => self::MARK . '-password' . $number, 'sessionID' => self::MARK . '-session' . $number, 'confirmationkey' => self::MARK . '-key' . $number,
            ]);
            $connection->insert('s_campaigns_mailaddresses', ['customer' => 1, 'groupID' => 1, 'email' => 'n5' . $name . '@example.com', 'lastmailing' => 0, 'lastread' => 0, 'added' => '2021-05-01 10:00:00']);
        }
        $connection->insert('s_core_payment_data', ['payment_mean_id' => 6, 'user_id' => self::CUSTOMER, 'iban' => self::IBAN, 'bic' => 'BYLADEM1001', 'created_at' => '2021-05-01']);

        $connection->insert('s_emarketing_partner', array_fill_keys(['contact', 'street', 'zipcode', 'city', 'phone', 'fax', 'country', 'email', 'web', 'profil'], '') + ['id' => self::PARTNER, 'idcode' => 'n5partner', 'datum' => '2021-05-01', 'company' => 'N5', 'active' => 1]);
        foreach ([self::ORDER => 0, self::SECOND_ORDER => 0, self::CANCELLED_ORDER => -1, self::SECOND_CANCELLED_ORDER => -1] as $id => $status) {
            $number = $id - self::ORDER + 1;
            $copy('s_order', 57, [
                'id' => $id, 'ordernumber' => 'n5order' . $number, 'userID' => $number % 2 === 1 ? self::CUSTOMER : self::SECOND_CUSTOMER, 'status' => $status,
                'ordertime' => '2021-05-01 10:00:00', 'changed' => '2021-05-01 10:00:00', 'partnerID' => 'n5partner', 'temporaryID' => self::MARK . '-order' . $number,
            ]);
        }
        $copy('s_order', 57, ['id' => 995015, 'ordernumber' => 'n5order5', 'userID' => self::CUSTOMER, 'ordertime' => '2021-05-01 10:00:00', 'changed' => '2021-05-01 10:00:00', 'temporaryID' => self::MARK . '-order5']);
        $connection->insert('s_core_payment_instance', ['payment_mean_id' => 6, 'order_id' => self::ORDER, 'user_id' => self::CUSTOMER, 'iban' => self::IBAN, 'amount' => '1', 'created_at' => '2021-05-01']);

        $admin = (int) $connection->fetchOne('SELECT MIN(id) FROM s_core_auth');
        foreach ([self::USER => 'One', self::SECOND_USER => 'Two'] as $id => $name) {
            $copy('s_core_auth', $admin, [
                'id' => $id, 'username' => 'n5' . $name, 'name' => 'Admin ' . $name, 'password' => self::MARK . '-' . $name, 'sessionID' => self::MARK . '-' . $name,
                'apiKey' => $id === self::USER ? self::MARK . '-api' : null,
            ]);
            $connection->insert('s_order_history', ['orderID' => self::ORDER, 'userID' => $id, 'previous_order_status_id' => 0, 'order_status_id' => 0, 'previous_payment_status_id' => 17, 'payment_status_id' => 17, 'comment' => '', 'change_date' => '2021-05-01 10:00:00']);
        }

        foreach ([1 => self::CUSTOMER, 2 => self::SECOND_CUSTOMER] as $number => $customer) {
            $connection->insert('s_emarketing_voucher_codes', ['voucherID' => self::VOUCHER, 'userID' => $customer, 'code' => 'n5code' . $number, 'cashed' => 1]);
            $connection->insert('s_articles_esd_serials', ['serialnumber' => 'n5serial' . $number, 'esdID' => self::ESD]);
            $connection->insert('s_order_esd', ['serialID' => (int) $connection->lastInsertId(), 'esdID' => self::ESD, 'userID' => $customer, 'orderID' => $number === 1 ? self::ORDER : self::SECOND_ORDER, 'datum' => '2021-05-01']);
        }
        $connection->executeStatement('UPDATE s_core_config_mails SET context = ?', [serialize(['link' => self::MARK . '-link'])]);
        $connection->insert('s_core_optin', ['id' => self::OPT_IN, 'type' => 'password', 'datum' => '2021-05-01', 'hash' => self::MARK . '-hash', 'data' => self::MARK . '-data']);
        $link = 'https://shop.example/account/resetPassword/hash/' . self::MARK . '-link';
        foreach ([
            self::MAIL_LOG => [self::ORDER, '<p>n5content <a href="' . $link . '">' . $link . '</a></p>', 'n5content ' . $link],
            self::SECOND_MAIL_LOG => [self::SECOND_ORDER, '<p>n5text</p>', 'n5text'],
        ] as $id => [$order, $html, $text]) {
            $connection->insert('s_mail_log', ['id' => $id, 'order_id' => $order, 'subject' => 'n5', 'sender' => 'n5@example.com', 'sent_at' => '2021-05-01 10:00:00', 'content_html' => $html, 'content_text' => $text]);
        }
        $connection->insert('s_mail_log_contact', ['mail_address' => 'n5one@example.com']);
        $connection->insert('s_mail_log_recipient', ['log_id' => self::MAIL_LOG, 'contact_id' => (int) $connection->lastInsertId()]);

        $language = (string) $connection->fetchOne('SELECT language FROM s_user WHERE id = ?', [self::CUSTOMER]);
        foreach (['one', 'two'] as $name) {
            $connection->insert('s_articles_notification', ['ordernumber' => 'n5notify', 'date' => '2021-05-01 10:00:00', 'mail' => 'n5' . $name . '@example.com', 'send' => 0, 'language' => $language, 'shopLink' => 'https://shop.example/']);
        }
    }
}
