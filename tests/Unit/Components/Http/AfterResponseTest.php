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

namespace Shopware\Tests\Unit\Components\Http;

use Enlight_Event_EventManager;
use Nuevo5\Components\Http\AfterResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\KernelEvents;

class AfterResponseTest extends TestCase
{
    public function testWorksAtOnceIfTheAnswerCannotEndEarlier(): void
    {
        $done = 0;
        $after = new AfterResponse(new Container(), new Enlight_Event_EventManager(), self::logger(), false);
        $after->run('A', static function () use (&$done): void {
            ++$done;
        });
        static::assertSame(1, $done);

        $this->expectException(RuntimeException::class);
        $after->run('B', static fn () => throw new RuntimeException('shown as before'));
    }

    public function testWorksOnceAfterTheAnswerAndLogsErrors(): void
    {
        $events = new Enlight_Event_EventManager();
        $logger = self::logger();
        $after = new AfterResponse(new Container(), $events, $logger, true);
        $done = [];
        foreach (['first request', 'second request'] as $request) {
            $after->run('Mail', static fn () => throw new RuntimeException('to customer@example.org', 550));
            $after->run('Mail', static function () use (&$done, $request): void {
                $done[] = $request;
            });
            static::assertNotContains($request, $done);
            $events->notify(KernelEvents::TERMINATE);
            $events->notify(KernelEvents::TERMINATE);
        }

        static::assertSame(['first request', 'second request'], $done);
        static::assertCount(2, $logger->messages);
        static::assertStringStartsWith('Mail failed after the answer was sent.', $logger->messages[0]);
        static::assertStringContainsString('550', $logger->messages[0]);
        static::assertStringNotContainsString('example.org', implode('', $logger->messages));
    }

    /**
     * @return AbstractLogger&object{messages: list<string>}
     */
    private static function logger(): AbstractLogger
    {
        return new class() extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $messages = [];

            /**
             * @param array<string, mixed> $context
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->messages[] = $message . json_encode($context, JSON_THROW_ON_ERROR);
            }
        };
    }
}
