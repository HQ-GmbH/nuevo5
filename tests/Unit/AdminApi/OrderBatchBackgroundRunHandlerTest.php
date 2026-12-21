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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Order\OrderBatchBackgroundRunHandler;
use Nuevo5\AdminApi\Order\OrderBatchInput;
use Nuevo5\AdminApi\Order\OrderBatchItem;
use Nuevo5\AdminApi\Order\OrderBatchJournal;
use Nuevo5\AdminApi\Order\OrderBatchOperations;
use Nuevo5\AdminApi\Order\OrderBatchProcessor;
use Nuevo5\AdminApi\Order\OrderBatchRuns;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\AdminApi\Security\AdminApiContext;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Bundle\MailBundle\Service\LogServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Repository;
use Shopware\Models\Shop\Shop;
use Shopware\Models\User\Role;
use Shopware_Components_Acl;
use stdClass;

/**
 * Steps of a batch run in the background: pausing and cancelling between two orders, privileges checked before each
 * order, stop after repeated errors of the mail server, default shop restored.
 */
class OrderBatchBackgroundRunHandlerTest extends TestCase
{
    /**
     * @var list<int>
     */
    private array $worked = [];

    /**
     * @var array<string, mixed>
     */
    private array $run = ['id' => 1, 'status' => 'open', 'background' => 1, 'operations' => '{}', 'worker_user_id' => 3, 'worker_token_id' => null];

    private int $orders = 12;

    private bool $allowed = true;

    private bool $valid = true;

    private bool $mailsFail = false;

    private bool $finished = false;

    private int $logged = 0;

    private int $restored = 0;

    /**
     * @var list<OrderBatchItem>
     */
    private array $interrupted = [];

    private int $settled = 0;

    public function testWorksInSteps(): void
    {
        $handler = $this->handler();
        static::assertSame('order_batch', $handler->runType());
        static::assertLessThanOrEqual(20, \strlen($handler->runType()));
        static::assertSame(['open'], $handler->workingStatuses());
        static::assertSame(5, $handler->workStep(1, 'open'));
        static::assertSame([1, 2, 3, 4, 5], $this->worked);
        static::assertSame(5, $handler->workStep(1, 'open'));
        static::assertFalse($this->finished);
        static::assertSame(2, $handler->workStep(1, 'open'));
        static::assertTrue($this->finished);
        static::assertSame(12, $this->logged, 'the mail log is written after each order');
        static::assertSame(3, $this->restored, 'the default shop is registered again after each step');
    }

    public function testPauseTakesEffectAfterTheOrder(): void
    {
        $handler = $this->handler(function (int $position): void {
            if ($position === 2) {
                $this->run['background'] = 0;
            }
        });
        static::assertSame(2, $handler->workStep(1, 'open'));
        static::assertSame([1, 2], $this->worked);
        static::assertFalse($this->finished);
    }

    public function testCancelledRunReportsTheInterruptedOrder(): void
    {
        $item = new OrderBatchItem(1, 4, 104);
        $item->step = OrderBatchItem::STEP_MAIL_STARTED;
        $this->interrupted = [$item];
        $this->handler()->settle(1);
        static::assertSame(0, $this->settled, 'an open run goes on');

        $this->run['status'] = 'cancelled';
        $this->allowed = false;
        static::assertSame(0, $this->handler()->workStep(1, 'cancelled'), 'nothing is worked on, so no privilege is needed');
        static::assertSame([4], $this->worked);
        static::assertSame([OrderBatchItem::STATE_UNCLEAR, 'mail_unclear'], [$item->state, $item->error]);
        static::assertSame(1, $this->settled);
        $this->interrupted = [];
        $this->handler()->settle(1);
        static::assertSame(2, $this->settled);
    }

    public function testPrivilegeLostDuringTheRun(): void
    {
        $handler = $this->handler(function (int $position): void {
            if ($position === 3) {
                $this->allowed = false;
            }
        });
        static::assertSame('privilege_missing', $this->code($handler));
        static::assertSame([1, 2, 3], $this->worked);
        static::assertSame(1, $this->restored);
    }

    public function testUserLockedAndDeletedStatus(): void
    {
        $this->run['worker_user_id'] = 99;
        static::assertSame('user_locked', $this->code($this->handler()));
        $this->run['worker_user_id'] = 3;
        $this->valid = false;
        static::assertSame('order_batch_invalid', $this->code($this->handler()));
        static::assertSame([], $this->worked);
    }

    public function testStopsWhenTheMailServerFails(): void
    {
        $this->mailsFail = true;
        static::assertSame('mail_server', $this->code($this->handler()));
        static::assertSame([1, 2, 3], $this->worked);

        // The last orders of a run: finished, nothing left to stop
        $this->worked = [];
        $this->orders = 3;
        static::assertSame(3, $this->handler()->workStep(1, 'open'));
        static::assertTrue($this->finished);
    }

    /**
     * @param (callable(int): void)|null $after called after each order with its position
     */
    private function handler(?callable $after = null): OrderBatchBackgroundRunHandler
    {
        $runs = static::createStub(OrderBatchRuns::class);
        $runs->method('locked')->willReturnCallback(static fn (int $runId, callable $work): mixed => $work());
        $runs->method('find')->willReturnCallback(fn (): array => $this->run);
        $runs->method('next')->willReturnCallback(fn (): ?OrderBatchItem => \count($this->worked) < $this->orders ? new OrderBatchItem(1, \count($this->worked) + 1, 100 + \count($this->worked)) : null);
        $runs->method('lastMailsFailed')->willReturnCallback(fn (int $runId, int $count): bool => \count($this->worked) >= $count);
        $runs->method('finishIfComplete')->willReturnCallback(function (): void {
            $this->finished = \count($this->worked) >= $this->orders;
        });

        $runs->method('interrupted')->willReturnCallback(fn (): array => $this->interrupted);
        $runs->method('settled')->willReturnCallback(function (): void {
            ++$this->settled;
        });

        $world = new OrderBatchWorld();
        $journal = static::createStub(OrderBatchJournal::class);
        $journal->method('save')->willReturnCallback(function (OrderBatchItem $item) use ($after): void {
            if ($item->state !== OrderBatchItem::STATE_OPEN) {
                $this->worked[] = $item->position;
                if ($after !== null) {
                    $after($item->position);
                }
            }
        });
        if ($this->mailsFail) {
            $world->failure = 'send';
        }

        $input = static::createStub(OrderBatchInput::class);
        $input->method('restore')->willReturnCallback(fn (): ?OrderBatchOperations => $this->valid ? new OrderBatchOperations(mail: true, sendMail: true) : null);

        $acl = static::createStub(Shopware_Components_Acl::class);
        $acl->method('hasRole')->willReturn(true);
        $acl->method('has')->willReturn(true);
        $acl->method('isAllowed')->willReturnCallback(fn (mixed $role, string $resource, string $privilege): bool => $this->allowed && $resource === 'order' && $privilege === 'update');
        $identity = new stdClass();
        $identity->role = new Role();
        $users = static::createStub(RunUsers::class);
        $users->method('context')->willReturnCallback(static fn (?int $userId): AdminApiContext => $userId === 3
            ? new AdminApiContext($identity, null, $acl)
            : throw new ProblemException(409, 'Conflict', null, extensions: ['code' => 'user_locked']));
        $users->method('actAs')->willReturnCallback(static fn (AdminApiContext $context, callable $work): mixed => $work());

        $repository = static::createStub(Repository::class);
        $repository->method('getActiveDefault')->willReturn(new Shop());
        $models = static::createStub(ModelManager::class);
        $models->method('isOpen')->willReturn(true);
        $models->method('getRepository')->willReturn($repository);
        $shops = static::createStub(ShopRegistrationServiceInterface::class);
        $shops->method('registerShop')->willReturnCallback(function (): void {
            ++$this->restored;
        });
        $log = static::createStub(LogServiceInterface::class);
        $log->method('flush')->willReturnCallback(function (): void {
            ++$this->logged;
        });

        return new OrderBatchBackgroundRunHandler($runs, new OrderBatchProcessor($world, $journal, new NullLogger()), $input, $users, $models, $shops, $log, new NullLogger());
    }

    private function code(OrderBatchBackgroundRunHandler $handler): ?string
    {
        try {
            $handler->workStep(1, 'open');
        } catch (ProblemException $exception) {
            static::assertSame(409, $exception->getStatus());
            $code = $exception->toArray()['code'] ?? null;

            return \is_string($code) ? $code : null;
        }

        return null;
    }
}
