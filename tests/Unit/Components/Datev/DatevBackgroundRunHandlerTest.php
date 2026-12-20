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

namespace Shopware\Tests\Unit\Components\Datev;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Datev\DatevBackgroundRunHandler;
use Nuevo5\Components\Datev\DatevException;
use Nuevo5\Components\Datev\DatevRuns;
use PHPUnit\Framework\TestCase;

/**
 * DATEV runs in the common background processing: steps of 100, busy skipped, closed finished, other refusals stop.
 */
class DatevBackgroundRunHandlerTest extends TestCase
{
    public function testStepsAndRefusals(): void
    {
        $runs = static::createStub(DatevRuns::class);
        $runs->method('step')->willReturnCallback(static fn (int $runId, int $limit): int => match ($runId) {
            1 => $limit,
            2 => throw new DatevException('busy', 'busy'),
            3 => throw new DatevException('closed', 'closed'),
            default => throw new DatevException('fiscal_year', 'other'),
        });
        $handler = new DatevBackgroundRunHandler(static::createStub(Connection::class), $runs);

        static::assertSame('datev', $handler->runType());
        static::assertSame(['open'], $handler->workingStatuses());
        static::assertSame(DatevBackgroundRunHandler::STEP, $handler->workStep(1, 'open'));
        static::assertSame('busy', $this->code(fn () => $handler->workStep(2, 'open')), 'the browser or the console works on it');
        static::assertSame(0, $handler->workStep(3, 'open'), 'closed meanwhile: finished');
        static::assertSame('fiscal_year', $this->code(fn () => $handler->workStep(4, 'open')));
    }

    public function testPendingRunsAndStop(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAllAssociative')->willReturnCallback(static function (string $sql): array {
            static::assertStringContainsString("background = 1 AND status = 'open'", $sql);
            static::assertStringContainsString('LIMIT 20', $sql);

            return [['id' => '5', 'status' => 'open']];
        });
        $connection->expects(static::once())->method('update')->with(DatevRuns::RUNS, ['background' => 0, 'background_error' => 'stalled'], ['id' => 5]);
        $handler = new DatevBackgroundRunHandler($connection, static::createStub(DatevRuns::class));

        static::assertSame([['id' => 5, 'status' => 'open']], $handler->pendingRuns(20));
        $handler->stopRun(5, 'stalled');
    }

    /**
     * @param callable(): mixed $action
     */
    private function code(callable $action): ?string
    {
        try {
            $action();
        } catch (ProblemException $exception) {
            static::assertSame(409, $exception->getStatus());
            $code = $exception->toArray()['code'] ?? null;

            return \is_string($code) ? $code : null;
        }
        static::fail('ProblemException expected');
    }
}
