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

namespace Shopware\Tests\Unit\Commands;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Commands\StoreCommand;
use Shopware\Commands\StoreDownloadCommand;
use Shopware\Commands\StoreListCommand;
use Shopware\Commands\StoreListDomainsCommand;
use Shopware\Commands\StoreListIntegratedCommand;
use Shopware\Commands\StoreListUpdatesCommand;
use Shopware\Components\DependencyInjection\Container;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The sw:store:* commands stay registered but refuse to run while the store is disabled: clear message, exit code 1,
 * no access to the store client.
 */
class StoreCommandDisabledTest extends TestCase
{
    /**
     * @return iterable<string, array{0: StoreCommand}>
     */
    public static function provideStoreCommands(): iterable
    {
        yield 'sw:store:download' => [new StoreDownloadCommand()];
        yield 'sw:store:list' => [new StoreListCommand()];
        yield 'sw:store:list:domains' => [new StoreListDomainsCommand()];
        yield 'sw:store:list:integrated' => [new StoreListIntegratedCommand()];
        yield 'sw:store:list:updates' => [new StoreListUpdatesCommand()];
    }

    #[DataProvider('provideStoreCommands')]
    public function testCommandRefusesToRunWhileStoreIsDisabled(StoreCommand $command): void
    {
        $container = $this->createMock(Container::class);
        $container->method('getParameter')->willReturnMap([['shopware.store.enabled', false]]);
        $container->expects(static::never())->method('get');
        $command->setContainer($container);

        $output = new BufferedOutput();
        $exitCode = $command->run(new ArrayInput([]), $output);
        $text = $output->fetch();

        static::assertSame(1, $exitCode);
        static::assertStringContainsString((string) $command->getName() . ' is not available in nuevo5: the store is disabled', $text);
        static::assertStringContainsString('deprecated', $text);
    }

    #[DataProvider('provideStoreCommands')]
    public function testCommandIsMarkedAsDeprecated(StoreCommand $command): void
    {
        static::assertStringStartsWith(StoreCommand::DEPRECATION_NOTE, $command->getDescription());
    }
}
