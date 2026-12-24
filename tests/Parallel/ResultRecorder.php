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

namespace Shopware\Tests\Parallel;

use PHPUnit\Event\Code\Test;
use PHPUnit\Event\Test\ConsideredRisky;
use PHPUnit\Event\Test\ConsideredRiskySubscriber;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\ErroredSubscriber;
use PHPUnit\Event\Test\Failed;
use PHPUnit\Event\Test\FailedSubscriber;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;
use PHPUnit\Event\Test\MarkedIncomplete;
use PHPUnit\Event\Test\MarkedIncompleteSubscriber;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Event\Test\Skipped;
use PHPUnit\Event\Test\SkippedSubscriber;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use PHPUnit\Event\TestSuite\Skipped as SuiteSkipped;
use PHPUnit\Event\TestSuite\SkippedSubscriber as SuiteSkippedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use RuntimeException;

/**
 * PHPUnit extension of {@see SuiteRunner}: writes every test that really ran into the file named in the environment
 * variable NUEVO5_TEST_RESULTS, one JSON object per line. The lines are written while the tests run, so after a crash
 * the last line names the test that was running; the line {"end":true} exists only if PHPUnit reached the end.
 */
final class ResultRecorder implements Extension
{
    /**
     * @var resource
     */
    private $file;

    /**
     * @var array<string, string>
     */
    private array $status = [];

    private float $started;

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $file = fopen((string) getenv('NUEVO5_TEST_RESULTS'), 'wb');
        if ($file === false) {
            throw new RuntimeException('NUEVO5_TEST_RESULTS does not name a writable file.');
        }
        $this->file = $file;
        $this->started = microtime(true);

        $facade->registerSubscribers(
            new class($this) implements PreparationStartedSubscriber {
                public function __construct(private readonly ResultRecorder $recorder)
                {
                }

                public function notify(PreparationStarted $event): void
                {
                    $this->recorder->start($event->test());
                }
            },
            new class($this) implements FinishedSubscriber {
                public function __construct(private readonly ResultRecorder $recorder)
                {
                }

                public function notify(Finished $event): void
                {
                    $this->recorder->finish($event->test(), $event->numberOfAssertionsPerformed());
                }
            },
            new class($this) implements ErroredSubscriber {
                public function __construct(private readonly ResultRecorder $recorder)
                {
                }

                public function notify(Errored $event): void
                {
                    $this->recorder->mark($event->test(), 'error');
                }
            },
            new class($this) implements FailedSubscriber {
                public function __construct(private readonly ResultRecorder $recorder)
                {
                }

                public function notify(Failed $event): void
                {
                    $this->recorder->mark($event->test(), 'failure');
                }
            },
            new class($this) implements SkippedSubscriber {
                public function __construct(private readonly ResultRecorder $recorder)
                {
                }

                public function notify(Skipped $event): void
                {
                    $this->recorder->mark($event->test(), 'skipped');
                }
            },
            new class($this) implements MarkedIncompleteSubscriber {
                public function __construct(private readonly ResultRecorder $recorder)
                {
                }

                public function notify(MarkedIncomplete $event): void
                {
                    $this->recorder->mark($event->test(), 'incomplete');
                }
            },
            new class($this) implements ConsideredRiskySubscriber {
                public function __construct(private readonly ResultRecorder $recorder)
                {
                }

                public function notify(ConsideredRisky $event): void
                {
                    $this->recorder->mark($event->test(), 'risky');
                }
            },
            new class($this) implements SuiteSkippedSubscriber {
                public function __construct(private readonly ResultRecorder $recorder)
                {
                }

                public function notify(SuiteSkipped $event): void
                {
                    foreach ($event->testSuite()->tests() as $test) {
                        $this->recorder->mark($test, 'skipped');
                    }
                }
            },
            new class($this) implements ExecutionFinishedSubscriber {
                public function __construct(private readonly ResultRecorder $recorder)
                {
                }

                public function notify(ExecutionFinished $event): void
                {
                    $this->recorder->end();
                }
            }
        );
    }

    public function start(Test $test): void
    {
        $this->write(['start' => $test->id()]);
    }

    public function mark(Test $test, string $status): void
    {
        $this->status[$test->id()] = $status;
    }

    public function finish(Test $test, int $assertions): void
    {
        $id = $test->id();
        // Since the end of the previous test, so that setUpBeforeClass() counts, too
        $now = microtime(true);
        $this->write([
            'test' => $id,
            'status' => $this->status[$id] ?? 'passed',
            'assertions' => $assertions,
            'seconds' => round($now - $this->started, 3),
        ]);
        $this->started = $now;
        unset($this->status[$id]);
    }

    /**
     * Tests without an event "finished" (requirement or dependency not met) are still open here.
     */
    public function end(): void
    {
        foreach ($this->status as $id => $status) {
            $this->write(['test' => $id, 'status' => $status, 'assertions' => 0, 'seconds' => 0]);
        }
        $this->status = [];
        $this->write(['end' => true]);
    }

    /**
     * @param array<string, string|int|float|bool> $line
     */
    private function write(array $line): void
    {
        fwrite($this->file, json_encode($line, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_UNESCAPED_SLASHES) . "\n");
    }
}
