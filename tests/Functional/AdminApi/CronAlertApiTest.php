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
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cronjob\CronjobTitles;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlert;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlertMailer;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlertSettings;
use Nuevo5\AdminApi\SystemCheck\Cron\CronWatch;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Zend_Mail_Transport_Abstract;

/**
 * E-mail warning if the cron jobs stop (docs/backend/system-check.md). No test sends a mail: the transport is replaced.
 *
 * @phpstan-import-type Problem from CronWatch
 */
class CronAlertApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PATH = '/v1/system-checks/cron-alert';

    private Connection $connection;

    private CronAlertMailer $mailer;

    /**
     * @var list<array{recipients: string, header: string, body: string}>
     */
    private array $sent = [];

    private bool $broken = false;

    /**
     * What someone else does while the mail is on its way
     */
    private ?Closure $meanwhile = null;

    private DateTimeImmutable $now;

    /**
     * @var list<Problem>
     */
    private array $problems = [];

    /**
     * @var list<int>
     */
    private array $working = [];

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->sent = [];
        $this->broken = false;
        $this->meanwhile = null;
        $transport = new class($this->deliver(...)) extends Zend_Mail_Transport_Abstract {
            /**
             * @param Closure(string, string, string): void $deliver
             */
            public function __construct(private readonly Closure $deliver)
            {
            }

            protected function _sendMail(): void
            {
                ($this->deliver)((string) $this->recipients, (string) $this->header, quoted_printable_decode((string) $this->body));
            }
        };
        $this->mailer = $this->getContainer()->get(CronAlertMailer::class);
        $this->mailer->transport = $transport;
        $this->now = new DateTimeImmutable('2026-12-22 08:00:00');
        // A healthy shop: every job has run and is not due
        $this->connection->executeStatement("UPDATE s_crontab SET `next` = DATE_ADD(NOW(), INTERVAL 1 DAY), `start` = NOW(), `end` = NOW(), data = ''");
        $this->connection->executeStatement("REPLACE INTO s_nuevo5_background_worker (name, started_at, finished_at) VALUES ('cron', ?, ?)", [date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
        $this->connection->executeStatement("UPDATE s_core_shops SET host = 'shop.test' WHERE `default` = 1");
        $this->connection->executeStatement('DELETE FROM ' . CronAlert::TABLE);
    }

    protected function tearDown(): void
    {
        $this->mailer->transport = null;
    }

    public function testSwitchingOnNeedsAMailThatArrives(): void
    {
        $this->signIn();
        $state = $this->requestJson(200, 'GET', self::PATH);
        // Off until someone wants it
        static::assertSame([false, [], 60, false], [$state['active'], $state['recipients'], $state['thresholdMinutes'], $state['copied']]);

        $body = ['active' => true, 'recipients' => [], 'thresholdMinutes' => 5, 'changed' => $state['changed']];
        $errors = array_column($this->requestJson(422, 'PUT', self::PATH, $body)['errors'], 'code', 'field');
        static::assertSame(['thresholdMinutes' => 'min', 'recipients' => 'required'], $errors);
        $this->requestJson(422, 'PUT', self::PATH, ['recipients' => ['no address'], 'thresholdMinutes' => 60] + $body);
        $this->requestJson(422, 'POST', self::PATH . '/test');

        $body = ['active' => true, 'recipients' => ['a@example.org', 'b@example.org'], 'thresholdMinutes' => 30, 'changed' => $state['changed']];
        $this->broken = true;
        static::assertSame('send_failed', $this->requestJson(502, 'PUT', self::PATH, $body)['code']);
        static::assertFalse($this->requestJson(200, 'GET', self::PATH)['active']);

        $this->broken = false;
        $saved = $this->requestJson(200, 'PUT', self::PATH, $body);
        static::assertSame([true, ['a@example.org', 'b@example.org'], 30], [$saved['active'], $saved['recipients'], $saved['thresholdMinutes']]);
        static::assertCount(1, $this->sent);
        static::assertStringContainsString('b@example.org', $this->sent[0]['recipients']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', self::PATH, $body)['code']);

        // Another threshold needs no mail, another address does
        $saved = $this->requestJson(200, 'PUT', self::PATH, ['thresholdMinutes' => 90, 'changed' => $saved['changed']] + $body);
        static::assertCount(1, $this->sent);
        $saved = $this->requestJson(200, 'PUT', self::PATH, ['recipients' => ['c@example.org'], 'changed' => $saved['changed']] + $body);
        static::assertCount(2, $this->sent);
        static::assertSame(1, $this->requestJson(200, 'POST', self::PATH . '/test')['recipients']);

        // The database of the shop on another domain
        $this->connection->executeStatement("UPDATE s_core_shops SET host = 'copy.test' WHERE `default` = 1");
        static::assertTrue($this->requestJson(200, 'GET', self::PATH)['copied']);
        $this->requestJson(200, 'PUT', self::PATH, ['active' => false, 'changed' => $saved['changed']] + $body);
        static::assertCount(3, $this->sent);
    }

    public function testAChangeWhileTheMailIsSentIsNotOverwritten(): void
    {
        $this->signIn();
        $settings = $this->getContainer()->get(CronAlertSettings::class);
        $changed = $this->requestJson(200, 'GET', self::PATH)['changed'];
        $body = ['active' => true, 'recipients' => ['a@example.org'], 'thresholdMinutes' => 60, 'changed' => $changed];
        $this->meanwhile = fn () => $settings->save(false, ['other@example.org'], 120, null, $this->now);
        static::assertSame('changed', $this->requestJson(409, 'PUT', self::PATH, $body)['code']);
        static::assertSame([false, ['other@example.org'], 120], [$settings->read()['active'], $settings->read()['recipients'], $settings->read()['thresholdMinutes']]);
        $this->meanwhile = null;
        static::assertTrue($this->requestJson(200, 'PUT', self::PATH, ['force' => true] + $body)['active']);
    }

    public function testHeartbeat(): void
    {
        $this->signInWithPrivileges(['systeminfo' => ['heartbeat']]);
        static::assertSame(['status' => 'ok'], $this->requestJson(200, 'GET', '/v1/system-checks/heartbeat'));
        $this->requestJson(403, 'GET', '/v1/system-checks');
        $this->connection->executeStatement("UPDATE s_crontab SET `next` = '2020-01-01 00:00:00', `start` = '2020-01-01 00:00:00'");
        $problem = $this->requestJson(503, 'GET', '/v1/system-checks/heartbeat');
        static::assertSame(['cron_late', ['cron']], [$problem['code'], $problem['problems']]);
        static::assertSame([], $this->getContainer()->get(CronAlert::class)->stored());
    }

    public function testAJobThatStaysOffOnPurposeCanBeMarked(): void
    {
        $id = (int) $this->connection->fetchOne("SELECT id FROM s_crontab WHERE action = 'Nuevo5PriceHistory'");
        $this->connection->update('s_crontab', ['active' => 0, 'disable_on_error' => 1, 'data' => serialize(['error' => 'x'])], ['id' => $id]);
        $this->signIn();
        $title = $this->requestJson(200, 'GET', '/v1/cronjobs/' . $id)['title'];
        static::assertContains($title, CronjobTitles::TITLES['nuevo5pricehistory']);
        $this->connection->update('s_crontab', ['name' => 'n5 raw name'], ['id' => $id]);
        $findings = $this->requestJson(200, 'GET', '/v1/system-checks/results/cron/findings')['data'];
        static::assertSame([$title], array_column($findings, 'label'), 'the name of the list');
        static::assertSame([$title], array_column($this->requestJson(200, 'GET', self::PATH)['problems'], 'jobName'));
        static::assertSame([['disabled', $id, 'cronjob', true]], array_map(static fn (array $finding): array => [$finding['code'], $finding['entityId'], $finding['record']['type'], $finding['acknowledgeable']], $findings));
        $entry = $this->requestJson(200, 'POST', '/v1/system-checks/results/cron/acknowledgements', ['findings' => [['entityId' => $id, 'reason' => 'disabled']], 'comment' => 'x'])['data'][0];
        static::assertSame(['ok', 1], [$entry['status'], $entry['acknowledged']]);
        $this->requestJson(200, 'GET', '/v1/system-checks/heartbeat');
    }

    public function testOneMailForAllProblemsThenRemindersThenAllClear(): void
    {
        $this->switchOn();
        $alert = $this->alert();
        $this->problems = [self::problem('cron')];
        static::assertNull($alert->run(CronAlert::VIA_CONSOLE, $this->now)['mail']);
        // Too early: after a restart everything is late for a moment
        static::assertNull($alert->run(CronAlert::VIA_CONSOLE, $this->now->modify('+9 minutes'))['mail']);
        static::assertSame('warning', $alert->run(CronAlert::VIA_CONSOLE, $this->now->modify('+15 minutes'))['mail']);
        static::assertCount(1, $this->sent);
        static::assertStringContainsString('/admin/system-checks?tab=cron', $this->sent[0]['body']);

        // A new problem waits until an hour has passed
        $this->problems[] = self::problem('long', 7);
        static::assertNull($alert->run(CronAlert::VIA_CONSOLE, $this->now->modify('+30 minutes'))['mail']);
        static::assertSame('warning', $alert->run(CronAlert::VIA_CONSOLE, $this->now->modify('+80 minutes'))['mail']);
        static::assertSame([false, true], array_map(static fn (array $mail): bool => str_contains($mail['body'], 'Job 7'), $this->sent));

        $time = $this->now;
        for ($day = 1; $day <= 6; ++$day) {
            $time = $time->modify('+25 hours');
            $alert->run(CronAlert::VIA_CONSOLE, $time);
        }
        // Three reminders for each, sent together where both are due
        $reminders = \count($this->sent) - 2;
        static::assertGreaterThanOrEqual(3, $reminders);
        static::assertLessThanOrEqual(6, $reminders);
        $alert->run(CronAlert::VIA_CONSOLE, $time->modify('+30 hours'));
        static::assertCount(2 + $reminders, $this->sent);

        $this->problems = [self::problem('cron')];
        static::assertNull($alert->run(CronAlert::VIA_CONSOLE, $time->modify('+31 hours'))['mail']);
        $this->problems = [];
        static::assertSame('resolved', $alert->run(CronAlert::VIA_CONSOLE, $time->modify('+32 hours'))['mail']);
        static::assertSame([], $alert->stored());
        static::assertNull($alert->run(CronAlert::VIA_CONSOLE, $time->modify('+33 hours'))['mail']);
    }

    public function testARunningJobKeepsItsProblem(): void
    {
        $this->switchOn();
        $alert = $this->alert();
        $this->problems = [self::problem('failed', 7)];
        $alert->run(CronAlert::VIA_CRON, $this->now);
        $this->problems = [];
        $this->working = [7];
        $alert->run(CronAlert::VIA_CRON, $this->now->modify('+30 minutes'));
        $this->problems = [self::problem('failed', 7)];
        $this->working = [];
        // Failed for an hour although it was running in between
        static::assertSame('warning', $alert->run(CronAlert::VIA_CRON, $this->now->modify('+61 minutes'))['mail']);
        // Over before anybody was told: no mail
        $this->problems = [self::problem('failed', 7), self::problem('stuck', 8)];
        $alert->run(CronAlert::VIA_CRON, $this->now->modify('+65 minutes'));
        $this->problems = [self::problem('failed', 7)];
        $alert->run(CronAlert::VIA_CRON, $this->now->modify('+70 minutes'));
        static::assertSame(['failed-7'], array_keys($alert->stored()));
    }

    public function testFailedMailIsTriedAgainLater(): void
    {
        $this->switchOn();
        $alert = $this->alert();
        $this->problems = [self::problem('long', 7)];
        $this->broken = true;
        static::assertSame('failed', $alert->run(CronAlert::VIA_CRON, $this->now)['mail']);
        static::assertNull($alert->stored()['long-7']['notifiedAt']);
        static::assertNull($alert->run(CronAlert::VIA_CRON, $this->now->modify('+10 minutes'))['mail']);
        static::assertSame('failed', $alert->run(CronAlert::VIA_CRON, $this->now->modify('+16 minutes'))['mail']);
        static::assertNull($alert->run(CronAlert::VIA_CRON, $this->now->modify('+40 minutes'))['mail']);
        $this->broken = false;
        static::assertSame('warning', $alert->run(CronAlert::VIA_CRON, $this->now->modify('+77 minutes'))['mail']);
        static::assertNull($this->getContainer()->get(CronAlertSettings::class)->read()['lastErrorAt']);

        // The all-clear is tried again as well
        $this->problems = [];
        $this->broken = true;
        static::assertSame('failed', $alert->run(CronAlert::VIA_CRON, $this->now->modify('+90 minutes'))['mail']);
        $this->broken = false;
        static::assertSame('resolved', $alert->run(CronAlert::VIA_CRON, $this->now->modify('+106 minutes'))['mail']);
    }

    public function testNoMailWhileSwitchedOffOrInACopy(): void
    {
        $alert = $this->alert();
        $this->problems = [self::problem('long', 7)];
        static::assertNull($alert->run(CronAlert::VIA_CRON, $this->now)['mail']);
        $this->switchOn('original.test');
        static::assertNull($alert->run(CronAlert::VIA_CRON, $this->now->modify('+1 day'))['mail']);
        $this->switchOn();
        // Known to whoever switches it on
        $alert->acceptExisting($this->now->modify('+1 day'));
        static::assertNull($alert->run(CronAlert::VIA_CRON, $this->now->modify('+25 hours'))['mail']);
        static::assertSame([], $this->sent);
    }

    private function alert(): CronAlert
    {
        $watch = static::createStub(CronWatch::class);
        $watch->method('read')->willReturnCallback(fn (): array => ['problems' => $this->problems, 'working' => $this->working]);
        $container = $this->getContainer();

        return new CronAlert($this->connection, $watch, $container->get(CronAlertSettings::class), $this->mailer, $container->get('corelogger'));
    }

    private function switchOn(string $host = 'shop.test'): void
    {
        $this->getContainer()->get(CronAlertSettings::class)->save(true, ['a@example.org'], 60, $host, $this->now);
    }

    /**
     * @return Problem
     */
    private static function problem(string $type, int $jobId = 0): array
    {
        return ['key' => $type . ($jobId > 0 ? '-' . $jobId : ''), 'type' => $type, 'jobId' => $jobId, 'jobName' => $jobId > 0 ? ['de' => 'Job ' . $jobId, 'en' => 'Job no. ' . $jobId] : null, 'detail' => null, 'since' => '2026-12-22 01:00:00', 'count' => 1];
    }

    private function deliver(string $recipients, string $header, string $body): void
    {
        if ($this->broken) {
            throw new RuntimeException('mail server');
        }
        ($this->meanwhile ?? static fn (): null => null)();
        $this->sent[] = ['recipients' => $recipients, 'header' => $header, 'body' => $body];
    }
}
