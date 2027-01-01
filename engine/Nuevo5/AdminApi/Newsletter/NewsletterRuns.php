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

namespace Nuevo5\AdminApi\Newsletter;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Enlight_Controller_Request_RequestHttp;
use Enlight_Controller_Response_ResponseHttp;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Newsletter\NewsletterDeliveries;
use Nuevo5\Components\Newsletter\NewsletterSender;
use Nuevo5\Components\Newsletter\NewsletterVouchers;
use Shopware\Components\DependencyInjection\Container;
use Shopware_Controllers_Backend_Newsletter;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Sends released newsletters with the background worker (docs/backend/newsletters.md; table s_nuevo5_newsletter_runs,
 * migration 3221). A run starts with the release and waits for the term of the newsletter. The cron address may send the
 * same newsletter: both use NewsletterSender with one lock, and every address is claimed before its mail is sent.
 */
class NewsletterRuns implements OwnTableRunHandler, RunProgressProvider
{
    public const TYPE = 'newsletters';

    public const TABLE = 's_nuevo5_newsletter_runs';

    public const SENDING = 'sending';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    /**
     * Mails and seconds of one step, so that other runs get their turn
     */
    private const STEP = 100;

    private const STEP_SECONDS = 20.0;

    /**
     * Within this time not more mails than the basic setting "MailCampaignsPerCall" allows for one call of the cron
     * address: mail providers have limits, and refused mails are not repeated.
     */
    private const LIMIT_SECONDS = 60;

    /**
     * SQL of runs "r" of newsletters "m" with work to do now; the parameter is the time of PHP, as in the term
     */
    private const DUE = 'FROM ' . self::TABLE . " r INNER JOIN s_campaigns_mailings m ON m.id = r.newsletter_id
        WHERE r.background = 1 AND r.status = 'sending' AND (m.timed_delivery IS NULL OR m.timed_delivery <= ?)";

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly NewsletterShop $shop,
        private readonly NewsletterSender $sender,
        private readonly NewsletterDeliveries $deliveries,
    ) {
    }

    /**
     * Starts sending in the background, in the transaction of the caller. An open run goes on.
     */
    public function create(int $newsletterId, int $recipients): void
    {
        $values = ['background' => 1, 'background_error' => null, 'total' => $recipients];
        $open = $this->connection->fetchOne('SELECT id FROM ' . self::TABLE . ' WHERE newsletter_id = ? AND status = ? LIMIT 1', [$newsletterId, self::SENDING]);
        if ($open !== false) {
            $this->connection->update(self::TABLE, $values, ['id' => (int) $open]);

            return;
        }
        $this->connection->insert(self::TABLE, $values + ['newsletter_id' => $newsletterId, 'status' => self::SENDING, 'created_at' => self::now()]);
    }

    /**
     * Goes on with a run that stopped with an error, after a release in the classic backend.
     */
    public function resume(int $newsletterId): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET background = 1, background_error = NULL WHERE newsletter_id = ? AND status = ? AND background_error IS NOT NULL',
            [$newsletterId, self::SENDING]
        );
    }

    /**
     * Newsletters that wait for codes of their voucher.
     *
     * @param list<int> $newsletterIds
     *
     * @return array<int, string> reason from NewsletterVouchers by id
     */
    public function halted(array $newsletterIds): array
    {
        $halted = [];
        foreach ($this->connection->fetchAllKeyValue(
            'SELECT newsletter_id, background_error FROM ' . self::TABLE . ' WHERE newsletter_id IN (?) AND status = ? AND background_error IN (?)',
            [$newsletterIds, self::SENDING, array_keys(NewsletterVouchers::MESSAGES)],
            [ArrayParameterType::INTEGER, ParameterType::STRING, ArrayParameterType::STRING]
        ) as $id => $reason) {
            $halted[(int) $id] = (string) $reason;
        }

        return $halted;
    }

    public function cancel(int $newsletterId): void
    {
        $this->connection->update(
            self::TABLE,
            ['status' => self::CANCELLED, 'background' => 0, 'background_error' => null, 'finished_at' => self::now()],
            ['newsletter_id' => $newsletterId, 'status' => self::SENDING]
        );
    }

    public function forget(int $newsletterId): void
    {
        $this->connection->delete(self::TABLE, ['newsletter_id' => $newsletterId]);
    }

    /**
     * Last run of a newsletter, null if it was only sent by the cron address.
     *
     * @return array{type: string, id: int, status: string, done: int, total: int|null, background: bool, backgroundError: string|null, finished: bool, result: object|null, startedAt: string|null, finishedAt: string|null}|null
     */
    public function latest(int $newsletterId): ?array
    {
        $id = $this->connection->fetchOne('SELECT id FROM ' . self::TABLE . ' WHERE newsletter_id = ? ORDER BY id DESC LIMIT 1', [$newsletterId]);

        return $id !== false ? $this->runProgress((int) $id)?->toArray(self::TYPE, (int) $id) : null;
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    /**
     * @return non-empty-list<string>
     */
    public function workingStatuses(): array
    {
        return [self::SENDING];
    }

    public function workStep(int $runId, string $status): int
    {
        if (!ShopLock::acquire($this->connection, NewsletterDeliveries::LOCK)) {
            throw self::problem('busy', 'Newsletters are being sent by another process.');
        }
        try {
            $run = $this->row($runId);
            if ($run === null || $run['status'] !== self::SENDING) {
                throw self::problem('closed', 'The run is finished.');
            }
            $newsletterId = (int) $run['newsletter_id'];
            $newsletter = $this->connection->fetchAssociative('SELECT status, languageID, customergroup, timed_delivery > ? AS early FROM s_campaigns_mailings WHERE id = ?', [self::now(), $newsletterId]);
            if ($newsletter === false || (int) $newsletter['status'] === 0) {
                $this->finish($runId, self::CANCELLED);

                return 0;
            }
            if ((int) $newsletter['status'] === 2) {
                // Finished by the cron address
                $this->finish($runId, self::DONE);

                return 0;
            }
            if ((int) $newsletter['early'] === 1) {
                throw self::problem('busy', 'The newsletter is not due yet.');
            }
            if ($this->connection->fetchOne('SELECT 1 FROM s_core_shops WHERE id = ? AND active = 1', [$newsletter['languageID']]) === false) {
                throw self::problem('shop_inactive', 'The shop of the newsletter is not active.');
            }
            $sent = $this->shop->in((int) $newsletter['languageID'], (string) $newsletter['customergroup'], fn (): ?int => $this->send($newsletterId));
            if ($sent === null) {
                $this->sender->complete($newsletterId);
            }

            return $sent ?? 0;
        } finally {
            ShopLock::release($this->connection, NewsletterDeliveries::LOCK);
        }
    }

    public function pendingRuns(int $limit): array
    {
        return array_map(
            static fn (mixed $id): array => ['id' => (int) $id, 'status' => self::SENDING],
            $this->connection->fetchFirstColumn('SELECT r.id ' . self::DUE . ' ORDER BY r.id LIMIT ' . max(1, $limit), [self::now()])
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) ' . self::DUE, [self::now()]);
    }

    public function runStatus(int $runId): ?string
    {
        $run = $this->row($runId);

        return $run !== null ? (string) $run['status'] : null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->connection->update(self::TABLE, ['background' => 0, 'background_error' => $reason], ['id' => $runId]);
    }

    public function runRights(): array
    {
        return [['newslettermanager', 'read']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->row($runId);
        if ($run === null) {
            return null;
        }
        $counts = $this->deliveries->counts((int) $run['newsletter_id']);
        $done = array_sum($counts);
        $finished = $run['status'] !== self::SENDING;

        // People may subscribe or unsubscribe while the newsletter is sent
        return RunProgress::ofRow($run, $done, $run['status'] === self::DONE ? $done : max($done, (int) $run['total']), $finished, $counts);
    }

    /**
     * @return int|null number of addresses worked on, null if there are no more
     */
    private function send(int $newsletterId): ?int
    {
        // As for a request: plugins hook into this controller, which gives the shop its own request
        $controller = clone $this->container->get('shopware_controllers_backend_newsletter');
        \assert($controller instanceof Shopware_Controllers_Backend_Newsletter);
        \assert($this->container instanceof Container);
        $controller->setContainer($this->container);
        $controller->setRequest(new Enlight_Controller_Request_RequestHttp())->setResponse(new Enlight_Controller_Response_ResponseHttp());
        $mailing = $controller->initMailing($newsletterId);
        if (!\is_array($mailing) || $mailing === []) {
            throw self::problem('template_missing', 'The template of the newsletter does not exist.');
        }
        $limit = min(self::STEP, ((int) $this->container->get('config')->get('MailCampaignsPerCall') ?: 1000) - $this->deliveries->recent(self::LIMIT_SECONDS));
        if ($limit < 1) {
            throw self::problem('busy', 'The limit of mails is reached for the moment.');
        }
        $emails = array_values($controller->getMailingEmails($newsletterId, $limit) ?: []);
        if ($emails === []) {
            return null;
        }
        $result = $this->sender->send($controller, $mailing, $emails, self::STEP_SECONDS, $limit);
        if ($result['refused']) {
            throw self::problem('send_failed', 'The mail server does not accept the mails.');
        }
        if ($result['halted'] !== null) {
            throw self::problem($result['halted'], 'There is no voucher code for the next recipient.');
        }

        // Plugins may name addresses that have the newsletter already: without a new one it is finished
        return $result['claimed'] === 0 && $result['complete'] ? null : $result['claimed'];
    }

    private function finish(int $runId, string $status): void
    {
        $this->connection->update(self::TABLE, ['status' => $status, 'background' => 0, 'background_error' => null, 'finished_at' => self::now()], ['id' => $runId]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $runId): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$runId]) ?: null;
    }

    private static function problem(string $code, string $detail): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code]);
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
