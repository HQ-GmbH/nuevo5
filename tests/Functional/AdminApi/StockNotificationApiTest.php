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

use Closure;
use Doctrine\DBAL\Connection;
use Enlight_Components_Cron_Job;
use Enlight_Components_Mail;
use Enlight_Event_Handler_Default;
use Nuevo5\AdminApi\Cronjob\CronjobRepository;
use Nuevo5\AdminApi\StockNotification\NotificationRetention;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware_Components_Cron_CronJob;
use Shopware_Plugins_Frontend_Notification_Bootstrap;
use Zend_Mail_Transport_Abstract;
use Zend_Mail_Transport_Exception;

/**
 * Availability notifications in the Admin API and the cron job that sends them (docs/backend/stock-notifications.md).
 * No test sends a mail: the transport is replaced.
 */
class StockNotificationApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM s_articles_notification');
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('stock-notifications');
    }

    public function testListsArticlesAndRegistrations(): void
    {
        $article = $this->article();
        $customer = $this->connection->fetchAssociative("SELECT id, email FROM s_user WHERE email <> '' AND accountmode = 0 ORDER BY id LIMIT 1");
        static::assertIsArray($customer);
        $this->register($article['ordernumber'], 'n5a@example.org');
        $known = $this->register($article['ordernumber'], (string) $customer['email']);
        $this->register($article['ordernumber'], 'n5b@example.org', ['send' => 1, 'sent_at' => '2026-06-02 08:00:00']);
        $this->register('N5-GONE', 'n5a@example.org', ['language' => '999999']);

        $this->signIn();
        $rows = $this->requestJson(200, 'GET', '/v1/stock-notifications/articles')['data'];
        static::assertSame([[$article['ordernumber'], 2, 1, 'ready'], ['N5-GONE', 1, 0, 'missing']], array_map(static fn (array $row): array => [$row['articleNumber'], $row['waiting'], $row['sent'], $row['state']], $rows));
        static::assertCount(1, $this->requestJson(200, 'GET', '/v1/stock-notifications/articles?filter[waiting][gte]=2&q=' . urlencode($article['ordernumber']))['data']);

        $this->connection->update('s_articles_details', ['active' => 0], ['ordernumber' => $article['ordernumber']]);
        static::assertSame('inactive', $this->requestJson(200, 'GET', '/v1/stock-notifications/articles?q=' . urlencode($article['ordernumber']))['data'][0]['state']);

        $rows = array_column($this->requestJson(200, 'GET', '/v1/stock-notifications?filter[articleNumber]=' . urlencode($article['ordernumber']))['data'], null, 'id');
        static::assertCount(3, $rows);
        static::assertSame([(int) $customer['id'], 1, false], [$rows[$known]['customer']['id'], $rows[$known]['shopId'], $rows[$known]['sent']]);
        static::assertCount(1, $this->requestJson(200, 'GET', '/v1/stock-notifications?q=n5a@&filter[shopId]=1')['data']);
        $overview = $this->requestJson(200, 'GET', '/v1/stock-notifications/overview');
        static::assertSame([3, 1, 2], [$overview['waiting'], $overview['sent'], $overview['articles']]);
        static::assertIsArray($overview['cronjob']);

        $this->signInWithPrivileges(['notification' => ['read']]);
        static::assertSame([null], array_values(array_unique(array_column($this->requestJson(200, 'GET', '/v1/stock-notifications')['data'], 'customer'))));
    }

    public function testDeletesRegistrations(): void
    {
        $first = $this->register('N5-1', 'n5a@example.org');
        $second = $this->register('N5-1', 'n5b@example.org');
        $this->connection->insert('s_articles_notification_attributes', ['notificationID' => $first]);
        $this->signIn();
        $this->requestJson(204, 'DELETE', '/v1/stock-notifications/' . $first);
        $this->requestJson(404, 'DELETE', '/v1/stock-notifications/' . $first);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_articles_notification_attributes WHERE notificationID = ?', [$first]));
        static::assertSame(['deleted' => 1], $this->requestJson(200, 'POST', '/v1/stock-notifications/delete', ['ids' => [$first, $second]]));
    }

    public function testDeletesRegistrationsSomeTimeAfterTheMail(): void
    {
        $waiting = $this->register('N5-1', 'n5a@example.org', ['date' => '2020-01-01 00:00:00']);
        $recent = $this->register('N5-1', 'n5b@example.org', ['date' => '2020-01-01 00:00:00', 'send' => 1, 'sent_at' => date('Y-m-d H:i:s', time() - 86400)]);
        $this->register('N5-1', 'n5c@example.org', ['send' => 1, 'sent_at' => date('Y-m-d H:i:s', time() - 40 * 86400)]);
        $this->register('N5-1', 'n5d@example.org', ['date' => '2020-01-01 00:00:00', 'send' => 1]);
        $this->signIn();
        $overview = $this->requestJson(200, 'GET', '/v1/stock-notifications/overview');
        $overview = $this->requestJson(200, 'PUT', '/v1/stock-notifications/settings', ['retentionDays' => 0, 'changed' => $overview['changed'], 'force' => true]);
        $retention = $this->getContainer()->get(NotificationRetention::class);
        static::assertSame(0, $retention->cleanup());
        $this->requestJson(422, 'PUT', '/v1/stock-notifications/settings', ['retentionDays' => -1, 'changed' => $overview['changed']]);
        $saved = $this->requestJson(200, 'PUT', '/v1/stock-notifications/settings', ['retentionDays' => 30, 'changed' => $overview['changed']]);
        static::assertSame(30, $saved['retentionDays']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/stock-notifications/settings', ['retentionDays' => 5, 'changed' => $overview['changed']])['code']);
        static::assertSame(2, $retention->cleanup());
        static::assertSame([$waiting, $recent], array_map(\intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_articles_notification ORDER BY id')));
    }

    /**
     * Everybody who waits gets a mail; an address the mail server refuses does not stop the others.
     */
    public function testCronJobInformsEverybody(): void
    {
        $article = $this->article();
        $first = $this->register($article['ordernumber'], 'n5a@example.org');
        $refused = $this->register($article['ordernumber'], 'n5refused@example.org');
        $second = $this->register($article['ordernumber'], 'n5b@example.org');
        $transport = $this->runCronJob();
        sort($transport->delivered);
        static::assertSame(['n5a@example.org', 'n5b@example.org'], $transport->delivered);
        $rows = $this->connection->fetchAllAssociativeIndexed('SELECT id, send, sent_at FROM s_articles_notification');
        static::assertSame([1, 1, 0], [(int) $rows[$first]['send'], (int) $rows[$second]['send'], (int) $rows[$refused]['send']]);
        static::assertNotNull($rows[$first]['sent_at']);
        static::assertNull($rows[$refused]['sent_at']);
    }

    /**
     * Somebody who has registered several times gets one mail; similar addresses are different people.
     */
    public function testCronJobSendsOneMailPerAddress(): void
    {
        $article = $this->article();
        foreach (['n5a@example.org', 'N5A@example.org', 'n5ä@example.org'] as $email) {
            $this->register($article['ordernumber'], $email);
        }
        $this->register('N5-GONE', 'n5a@example.org');
        static::assertCount(2, $this->runCronJob()->delivered);
        static::assertSame(['N5-GONE'], $this->connection->fetchFirstColumn('SELECT ordernumber FROM s_articles_notification WHERE send = 0'));
        static::assertSame([], $this->runCronJob()->delivered);
    }

    public function testDeletedDuringTheRunGetsNoMail(): void
    {
        $article = $this->article();
        $this->register($article['ordernumber'], 'n5a@example.org');
        $this->register($article['ordernumber'], 'n5b@example.org');
        $transport = $this->runCronJob(function (): void {
            $this->connection->executeStatement('DELETE FROM s_articles_notification WHERE send = 0');
        });
        static::assertCount(1, $transport->delivered);
    }

    /**
     * A second start while the job runs must not send the same mails again.
     */
    public function testCronJobDoesNotRunTwiceAtTheSameTime(): void
    {
        $article = $this->article();
        $this->register($article['ordernumber'], 'n5a@example.org');
        // Another database session, as a second process has it; the connection of the shop shares one PDO instance
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = Db::createPDO($config);
        $lock = $other->prepare('SELECT GET_LOCK(' . \sprintf(ShopLock::NAME, '?') . ', 0)');
        static::assertNotFalse($lock);
        $lock->execute(['nuevo5_stock_notification']);
        static::assertSame(1, (int) $lock->fetchColumn());
        try {
            static::assertSame([], $this->runCronJob()->delivered);
        } finally {
            $other->prepare('SELECT RELEASE_LOCK(' . \sprintf(ShopLock::NAME, '?') . ')')->execute(['nuevo5_stock_notification']);
        }
        static::assertSame(['n5a@example.org'], $this->runCronJob()->delivered);
    }

    /**
     * Without an exception, which would switch the cron job off.
     */
    public function testCronJobSaysThatNoMailsGoOut(): void
    {
        $article = $this->article();
        $this->register($article['ordernumber'], 'n5refused@example.org');
        $job = new Enlight_Components_Cron_Job(['id' => 1, 'name' => 'n5', 'action' => 'notification', 'data' => '', 'interval' => 86400, 'active' => true]);
        $this->runCronJob(null, $job);
        static::assertNotNull(CronjobRepository::error(serialize($job->getData())));
        $this->register($article['ordernumber'], 'n5a@example.org');
        $this->runCronJob(null, $job);
        static::assertNull(CronjobRepository::error(serialize($job->getData())));
    }

    /**
     * Runs the cron job with a transport that keeps the mails and refuses addresses with "refused".
     *
     * @param (Closure(): void)|null $afterMail called after each delivered mail
     */
    private function runCronJob(?Closure $afterMail = null, ?Enlight_Components_Cron_Job $job = null): StockNotificationTestTransport
    {
        $transport = new StockNotificationTestTransport($afterMail);
        // Right before each mail: registering the shop of a registration creates the transport of the shop again
        $listener = new Enlight_Event_Handler_Default('Enlight_Components_Mail_Send', static fn () => Enlight_Components_Mail::setDefaultTransport($transport));
        $this->getContainer()->get('events')->registerListener($listener);
        try {
            $this->plugin()->onRunCronJob(new Shopware_Components_Cron_CronJob($job !== null ? ['job' => $job] : []));
        } finally {
            $this->getContainer()->get('events')->removeListener($listener);
            $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
            $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
            $this->getContainer()->reset('mailtransport');
            $this->getContainer()->load('mailtransport');
        }

        return $transport;
    }

    private function plugin(): Shopware_Plugins_Frontend_Notification_Bootstrap
    {
        $plugin = Shopware()->Plugins()->Frontend()->get('Notification');
        static::assertInstanceOf(Shopware_Plugins_Frontend_Notification_Bootstrap::class, $plugin);

        return $plugin;
    }

    /**
     * An article of the default shop that is available and allows notifications.
     *
     * @return array{ordernumber: string}
     */
    private function article(): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT d.id, d.articleID, d.ordernumber FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id
             INNER JOIN s_articles_categories_ro c ON c.articleID = a.id AND c.categoryID = 3
             WHERE a.active = 1 AND d.active = 1 AND a.configurator_set_id IS NULL ORDER BY a.id LIMIT 1'
        );
        static::assertIsArray($row);
        $this->connection->update('s_articles', ['notification' => 1], ['id' => (int) $row['articleID']]);
        $this->connection->update('s_articles_details', ['instock' => 10, 'minpurchase' => 1], ['id' => (int) $row['id']]);

        return ['ordernumber' => (string) $row['ordernumber']];
    }

    /**
     * @param array<string, mixed> $values
     */
    private function register(string $number, string $email, array $values = []): int
    {
        $row = $values + [
            'ordernumber' => $number, 'mail' => $email, 'date' => '2026-06-01 10:00:00', 'send' => 0, 'language' => '1', 'shopLink' => 'http://localhost/',
        ];
        $builder = $this->connection->createQueryBuilder()->insert('s_articles_notification');
        foreach ($row as $column => $value) {
            $builder->setValue($column, $builder->createNamedParameter($value));
        }
        $builder->executeStatement();

        return (int) $this->connection->lastInsertId();
    }
}

/**
 * Keeps the addresses instead of sending the mails.
 */
class StockNotificationTestTransport extends Zend_Mail_Transport_Abstract
{
    /**
     * @var list<string>
     */
    public array $delivered = [];

    /**
     * @param (Closure(): void)|null $afterMail
     */
    public function __construct(private readonly ?Closure $afterMail = null)
    {
    }

    protected function _sendMail(): void
    {
        if (str_contains((string) $this->recipients, 'refused')) {
            throw new Zend_Mail_Transport_Exception('550 unknown');
        }
        $this->delivered[] = (string) $this->recipients;
        if ($this->afterMail !== null) {
            ($this->afterMail)();
        }
    }
}
