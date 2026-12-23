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

namespace Shopware\Tests\Unit\PluginSdk;

use Nuevo5\PluginSdk\Internal\PluginFaults;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Zend_Cache_Core;

/**
 * A mistake of a plugin is in the core log once an hour, not with every request.
 */
class PluginFaultsTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $log = [];

    /**
     * @var array<string, string>
     */
    private array $saved = [];

    private int $asked = 0;

    public function testTheNextRequestsDoNotWriteAgain(): void
    {
        $faults = $this->request();
        $faults->error('broken', ['plugin' => 'Acme']);
        $faults->error('broken', ['plugin' => 'Acme']);
        static::assertSame(['broken'], $this->log);

        $faults = $this->request();
        $faults->error('broken', ['plugin' => 'Acme']);
        static::assertCount(1, $this->log);
        static::assertCount(1, $faults->of('Acme'), 'the check command still learns of it');
        $faults->error('broken', ['plugin' => 'Other']);
        $faults->warning('broken', ['plugin' => 'Acme']);
        static::assertCount(3, $this->log, 'other mistakes');

        $this->saved = [];
        $this->request()->error('broken', ['plugin' => 'Acme']);
        static::assertCount(4, $this->log, 'after an hour or with an empty cache');
    }

    public function testNothingIsAskedWithoutAMistakeOfAPlugin(): void
    {
        $this->request()->error('core');
        static::assertSame([['core'], 0], [$this->log, $this->asked]);
    }

    public function testWithoutACacheEveryMistakeIsWritten(): void
    {
        for ($request = 0; $request < 2; ++$request) {
            (new PluginFaults($this->logger(), static fn (): Zend_Cache_Core => throw new RuntimeException('no cache')))->error('broken', ['plugin' => 'Acme']);
        }
        static::assertSame(['broken', 'broken'], $this->log);
    }

    private function request(): PluginFaults
    {
        $cache = static::createStub(Zend_Cache_Core::class);
        $cache->method('load')->willReturnCallback(fn (string $id): string|false => $this->saved[$id] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $id, array $tags, int $seconds): bool {
            static::assertSame(3600, $seconds);
            $this->saved[$id] = $data;

            return true;
        });

        return new PluginFaults($this->logger(), function () use ($cache): Zend_Cache_Core {
            ++$this->asked;

            return $cache;
        });
    }

    private function logger(): LoggerInterface
    {
        $logger = static::createStub(LoggerInterface::class);
        $logger->method('log')->willReturnCallback(function (string $level, string $message): void {
            $this->log[] = $message;
        });

        return $logger;
    }
}
