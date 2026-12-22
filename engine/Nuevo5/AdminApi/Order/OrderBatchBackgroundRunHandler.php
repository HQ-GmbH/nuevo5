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

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunUsers;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MailBundle\Service\LogServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Repository as ShopRepository;
use Shopware\Models\Shop\Shop;
use Throwable;

/**
 * Batch processing of orders in the common background processing: the worker
 * ({@see \Nuevo5\AdminApi\Runs\BackgroundRuns}, cron job and "nuevo5:runs:work") continues every run of
 * s_nuevo5_order_batch_runs with background = 1 and status "open", a few orders per step.
 *
 * Before each order it reads the run again, so that cancelling and pausing take effect after the order being worked
 * on, and checks the user of the run: if the user is locked or lost the privilege "order" "update", the run stops
 * with the reason ("user_locked", "privilege_missing"). It also stops if a status or the document type was deleted
 * ("order_batch_invalid") and if sending failed several times in a row ("mail_server").
 */
final class OrderBatchBackgroundRunHandler implements OwnTableRunHandler
{
    public const TYPE = 'order_batch';

    /**
     * Orders per step; a document takes about a second.
     */
    public const STEP = 5;

    /**
     * Stop after sending ended with an error for so many orders in a row.
     */
    public const MAIL_ERRORS = 3;

    public function __construct(
        private readonly OrderBatchRuns $runs,
        private readonly OrderBatchProcessor $processor,
        private readonly OrderBatchInput $input,
        private readonly RunUsers $users,
        private readonly ModelManager $models,
        private readonly ShopRegistrationServiceInterface $shops,
        private readonly LogServiceInterface $mailLog,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return [OrderBatchRuns::OPEN];
    }

    public function workStep(int $runId, string $status): int
    {
        return $this->runs->locked($runId, function () use ($runId): int {
            try {
                return $this->work($runId);
            } finally {
                $this->restoreShop();
            }
        });
    }

    public function pendingRuns(int $limit): array
    {
        return $this->runs->pending($limit);
    }

    public function pendingCount(): int
    {
        return $this->runs->pendingCount();
    }

    public function runStatus(int $runId): ?string
    {
        $run = $this->runs->find($runId);

        return $run === null ? null : (string) $run['status'];
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->runs->stop($runId, $reason);
    }

    /**
     * Ends a cancelled run: an order that was interrupted before gets its result ("unclear", "interrupted") instead of
     * looking as if nothing had happened to it. 409 "busy" while a worker is on it; then the worker does it.
     */
    public function settle(int $runId): void
    {
        $this->runs->locked($runId, function () use ($runId): void {
            $run = $this->runs->find($runId);
            if ($run !== null && $run['status'] === OrderBatchRuns::CANCELLED) {
                $this->settleCancelled($run);
            }
        });
    }

    private function work(int $runId): int
    {
        $orders = 0;
        while ($orders < self::STEP) {
            $run = $this->runs->find($runId);
            if ($run !== null && $run['status'] === OrderBatchRuns::CANCELLED) {
                $this->settleCancelled($run);

                return $orders;
            }
            if ($run === null || $run['status'] !== OrderBatchRuns::OPEN || (int) $run['background'] !== 1) {
                return $orders;
            }
            $item = $this->runs->next($runId);
            if ($item === null) {
                break;
            }
            $operations = $this->input->restore(OrderBatchRuns::decode($run['operations']));
            if ($operations === null) {
                throw self::refused('A status or the document type of the run no longer exists.', 'order_batch_invalid');
            }
            $context = $this->users->context(
                $run['worker_user_id'] === null ? null : (int) $run['worker_user_id'],
                $run['worker_token_id'] === null ? null : (int) $run['worker_token_id']
            );
            if (!$context->isAllowed('order', 'update')) {
                throw self::refused('The user of the run may no longer change orders.', 'privilege_missing');
            }

            $this->users->actAs($context, function () use ($item, $operations, $context): void {
                $this->processor->process($item, $operations, $context);
            });
            ++$orders;
            $this->writeMailLog($runId);
            if (!$this->models->isOpen()) {
                // After a database error; the worker ends and the next one goes on
                return $orders;
            }
            $this->models->clear();

            if ($item->error === 'mail_error' && $this->runs->next($runId) !== null && $this->runs->lastMailsFailed($runId, self::MAIL_ERRORS)) {
                throw self::refused('The mail server did not take the last mails.', 'mail_server');
            }
        }
        $this->runs->finishIfComplete($runId);

        return $orders;
    }

    /**
     * @param array<string, mixed> $run
     */
    private function settleCancelled(array $run): void
    {
        $runId = (int) $run['id'];
        $typeId = OrderBatchRuns::decode($run['operations'])['document']['typeId'] ?? null;
        foreach ($this->runs->interrupted($runId) as $item) {
            $this->processor->abandon($item, \is_int($typeId) ? $typeId : null);
        }
        $this->runs->settled($runId);
    }

    /**
     * The mail log is otherwise only written when the process ends; after a crash of the worker it would miss all
     * mails since its start.
     */
    private function writeMailLog(int $runId): void
    {
        try {
            $this->mailLog->flush();
        } catch (Throwable $exception) {
            $this->logger->error('Batch processing of orders: the mail log could not be written.', ['run' => $runId, 'exception' => $exception]);
        }
    }

    /**
     * Documents and mails register the shop of the order (configuration, texts, mail server); the other runs of the
     * worker need the default shop again.
     */
    private function restoreShop(): void
    {
        if (!$this->models->isOpen()) {
            return;
        }
        try {
            $repository = $this->models->getRepository(Shop::class);
            \assert($repository instanceof ShopRepository);
            $shop = $repository->getActiveDefault();
            if ($shop instanceof Shop) {
                $this->shops->registerShop($shop);
            }
        } catch (Throwable $exception) {
            $this->logger->error('Batch processing of orders: the default shop could not be restored.', ['exception' => $exception]);
        }
    }

    private static function refused(string $detail, string $code): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code]);
    }
}
